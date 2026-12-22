<?php
/**
 * Cancelling a generated event, through The Events Calendar's event status.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Core;

defined( 'ABSPATH' ) || exit;

use WP_Post;

/**
 * One place that knows whether an event is cancelled and why (#21).
 *
 * A cancelled event carries The Events Calendar's own status: the meta TEC's
 * status box writes, which its JSON-LD (schema.org `eventStatus`), its event
 * page notice and its list-view labels all read. So staff can also cancel or
 * un-cancel an event from TEC's own Event Status box, and this plugin follows.
 *
 * Before 2.3.0 the plugin kept its own flag, stored the reason where nothing
 * read it, and put "[CANCELLED] " in front of the title. migrate() converts
 * those events once.
 */
final class Cancellation {

	/**
	 * TEC's event status meta (`Tribe\Events\Event_Status\Event_Meta::$key_status`).
	 */
	public const STATUS = '_tribe_events_status';

	/**
	 * TEC's status reason meta (`Event_Meta::$key_status_reason`).
	 */
	public const REASON = '_tribe_events_status_reason';

	/**
	 * TEC's value for a cancelled event. TEC spells it with one L.
	 */
	public const CANCELED = 'canceled';

	/**
	 * Option recording that the pre-2.3.0 cancellations were converted.
	 */
	public const OPTION = 'shelter_events_cancel_version';

	/**
	 * Current version of the stored cancellation format.
	 */
	public const VERSION = 1;

	/**
	 * Pre-2.3.0 flag and reason keys, and the title prefix.
	 */
	private const LEGACY_FLAG   = '_shelter_cancelled';
	private const LEGACY_REASON = '_shelter_cancel_reason';
	private const LEGACY_PREFIX = '/^(?:\[CANCELLED\]\s*)+/';

	/**
	 * Whether an event is cancelled.
	 *
	 * @param int $event_id Event post ID.
	 * @return bool
	 */
	public static function is_cancelled( int $event_id ): bool {
		return self::CANCELED === get_post_meta( $event_id, self::STATUS, true );
	}

	/**
	 * Why an event was cancelled, or '' if it isn't or no reason was given.
	 *
	 * @param int $event_id Event post ID.
	 * @return string
	 */
	public static function reason( int $event_id ): string {
		return self::is_cancelled( $event_id ) ? (string) get_post_meta( $event_id, self::REASON, true ) : '';
	}

	/**
	 * Cancel an event. An event already cancelled is left as it is, reason
	 * included.
	 *
	 * The title is left alone: TEC shows the status itself, in every language.
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $reason   Reason shown to visitors; may be empty.
	 * @return bool Whether the event was cancelled now, rather than before.
	 */
	public static function cancel( int $event_id, string $reason ): bool {
		if ( self::is_cancelled( $event_id ) ) {
			return false;
		}

		update_post_meta( $event_id, self::STATUS, self::CANCELED );
		$reason = sanitize_text_field( $reason );
		if ( '' !== $reason ) {
			// update_post_meta() unslashes, which would drop a backslash.
			update_post_meta( $event_id, self::REASON, wp_slash( $reason ) );
		} else {
			delete_post_meta( $event_id, self::REASON );
		}
		return true;
	}

	/**
	 * Convert the pre-2.3.0 cancellations unless that was done already.
	 *
	 * Runs on `init` after TEC registers its post type, since it rewrites
	 * titles with wp_update_post().
	 */
	public static function maybe_migrate(): void {
		if ( (int) get_option( self::OPTION, 0 ) >= self::VERSION ) {
			return;
		}

		self::migrate();
		update_option( self::OPTION, self::VERSION, true );
	}

	/**
	 * Give every event cancelled the old way TEC's status and reason, take
	 * "[CANCELLED] " off its title, and remove the old keys.
	 *
	 * Safe to repeat: an event already converted has no old flag left.
	 *
	 * @return int Events converted.
	 */
	public static function migrate(): int {
		global $wpdb;

		// Every status, trash included, so nothing is left half-converted.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time upgrade; get_posts() cannot match every post status at once.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", self::LEGACY_FLAG ) );

		$converted = 0;
		foreach ( array_map( 'intval', $ids ) as $event_id ) {
			if ( get_post_meta( $event_id, self::LEGACY_FLAG, true ) ) {
				self::cancel( $event_id, (string) get_post_meta( $event_id, self::LEGACY_REASON, true ) );
			}

			$post = get_post( $event_id );
			if ( $post instanceof WP_Post ) {
				$title = self::strip_legacy_prefix( $post->post_title );
				if ( $title !== $post->post_title ) {
					wp_update_post(
						wp_slash(
							array(
								'ID'         => $event_id,
								'post_title' => $title,
							)
						)
					);
				}
			}

			delete_post_meta( $event_id, self::LEGACY_FLAG );
			delete_post_meta( $event_id, self::LEGACY_REASON );
			++$converted;
		}

		return $converted;
	}

	/**
	 * A title without the "[CANCELLED] " prefix older versions added, once
	 * or, after a second cancel, twice.
	 *
	 * @param string $title Event title.
	 * @return string
	 */
	public static function strip_legacy_prefix( string $title ): string {
		return (string) preg_replace( self::LEGACY_PREFIX, '', $title );
	}

	/**
	 * Mark a cancelled generated event as cancelled in TEC's iCal feed.
	 *
	 * TEC's feed has no status, so a subscribed calendar would keep showing
	 * the event as on. Only events this plugin generated are touched.
	 *
	 * @param array<string, string> $item  The event's iCal lines, keyed by property.
	 * @param mixed                 $event The event post.
	 * @return array<string, string>
	 */
	public static function filter_ical_item( $item, $event ) {
		if ( ! is_array( $item ) || ! $event instanceof WP_Post ) {
			return $item;
		}
		if ( '' === (string) get_post_meta( $event->ID, '_shelter_generated_hash', true ) || ! self::is_cancelled( $event->ID ) ) {
			return $item;
		}

		$item['STATUS'] = 'STATUS:CANCELLED';
		return $item;
	}
}
