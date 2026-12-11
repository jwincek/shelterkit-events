<?php
/**
 * Replacement events: a special event standing in for one generated date.
 *
 * Replace cancels a generated event and creates a draft event in its place.
 * The pair is linked both ways: `_shelter_replaced_by` on the original and
 * `_shelter_replaces_event` on the replacement. Until the replacement is
 * published, the original keeps its place in event lists, shown as
 * cancelled, so the date never silently disappears.
 *
 * @package Shelter_Events\Core
 */

declare( strict_types=1 );

namespace Shelter_Events\Core;

/**
 * Reads replacement pairs for the event lists and the editor.
 */
final class Replacements {

	/**
	 * Meta on the original: the replacement's post ID.
	 */
	public const REPLACED_BY = '_shelter_replaced_by';

	/**
	 * Meta on the replacement: the original's post ID.
	 */
	public const REPLACES = '_shelter_replaces_event';

	/**
	 * An event's replacement, if it has one and it is published.
	 *
	 * @param int $event_id Original event post ID.
	 * @return \WP_Post|null Null when there is no replacement, or it is a
	 *                       draft, pending, scheduled, trashed or deleted.
	 */
	public static function published_replacement( int $event_id ): ?\WP_Post {
		$replacement_id = (int) get_post_meta( $event_id, self::REPLACED_BY, true );
		if ( $replacement_id <= 0 ) {
			return null;
		}

		$replacement = get_post( $replacement_id );
		return ( $replacement instanceof \WP_Post && 'publish' === $replacement->post_status ) ? $replacement : null;
	}

	/**
	 * Put each published replacement in its original's place in an event list.
	 *
	 * An original whose replacement isn't published stays in the list, where
	 * it shows as cancelled. A list filtered to one program never contains the
	 * replacement, which isn't linked to the program, so it is swapped in
	 * here. A list that already contains it just loses the original.
	 *
	 * @param \WP_Post[] $events Events in list order.
	 * @return \WP_Post[] Ordered by start date; events with unreadable dates
	 *                    keep their relative order at the end.
	 */
	public static function apply_to_list( array $events ): array {
		$out = array();
		foreach ( $events as $event ) {
			$replacement = self::published_replacement( $event->ID );
			$shown       = $replacement ?? $event;
			// Keyed by ID, so a replacement the list already had appears once.
			$out[ $shown->ID ] = $shown;
		}

		$out = array_values( $out );
		usort(
			$out,
			static function ( \WP_Post $a, \WP_Post $b ): int {
				$a_start = Event_Generator::get_event_start( $a->ID );
				$b_start = Event_Generator::get_event_start( $b->ID );
				if ( ! $a_start || ! $b_start ) {
					return (int) ! $a_start - (int) ! $b_start;
				}
				return $a_start <=> $b_start;
			}
		);
		return $out;
	}

	/**
	 * What to tell staff editing a replacement that isn't published yet.
	 *
	 * @param \WP_Post $post The event being edited.
	 * @return string Empty when the post isn't an unpublished replacement.
	 */
	public static function editor_notice( \WP_Post $post ): string {
		if ( 'tribe_events' !== $post->post_type || 'publish' === $post->post_status ) {
			return '';
		}

		$original_id = (int) get_post_meta( $post->ID, self::REPLACES, true );
		$original    = $original_id > 0 ? get_post( $original_id ) : null;
		if ( ! $original instanceof \WP_Post ) {
			return '';
		}

		// The original's title carries the cancellation prefix; name the event.
		$title = (string) preg_replace( '/^\[CANCELLED\]\s*/', '', $original->post_title );

		return sprintf(
			/* translators: %s: title of the event this one replaces. */
			__( 'This event replaces “%s”, which is now cancelled. Event lists keep showing that event, marked cancelled, until you publish this one.', 'shelterkit-events' ),
			$title
		);
	}
}
