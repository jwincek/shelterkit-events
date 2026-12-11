<?php
/**
 * Trashing a program's future events when they no longer belong on the
 * calendar, and restoring them when they do again.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Core;

/**
 * Moves a program's future events to the trash, and back (#11, #18).
 *
 * Two things take a program's events off the calendar:
 *
 * - **The program is trashed or deleted** (#11). Its future events go to the
 *   trash with it. Restoring the program restores them, each to the status
 *   it had. A program deleted outright, without passing through the trash,
 *   still trashes them rather than deleting them.
 * - **The program stops running on a day** (#18). On save, its future events
 *   on days it no longer runs go to the trash. If a later save adds the day
 *   back, they are restored and updated, rather than left blocking their
 *   dates: generation skips any date that already has an event, trashed ones
 *   included.
 *
 * Past events are never touched. Each event the plugin trashes is marked with
 * why, so only those come back: an event staff trashed themselves stays in
 * the trash. WordPress records each event's previous status when trashing it
 * (`_wp_trash_meta_status`), and restoring uses that status rather than
 * core's default of draft.
 */
final class Event_Trash {

	/**
	 * Why the plugin trashed an event: one of the BY_* values.
	 */
	public const TRASHED_BY = '_shelter_trashed_by';

	/**
	 * Trashed along with its program.
	 */
	public const BY_PROGRAM = 'program';

	/**
	 * Trashed because the program no longer runs on its day.
	 */
	public const BY_SCHEDULE = 'schedule';

	/**
	 * Register the program trash, restore and delete hooks.
	 */
	public static function init(): void {
		add_action( 'trashed_post', array( __CLASS__, 'on_trashed' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'on_untrashed' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'on_before_delete' ), 10, 2 );
	}

	/**
	 * A program went to the trash: trash its future events too.
	 *
	 * @param int $post_id Trashed post ID.
	 */
	public static function on_trashed( int $post_id ): void {
		if ( Program_CPT::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}

		foreach ( self::linked_events( $post_id ) as $event_id ) {
			if ( self::is_future( $event_id ) ) {
				self::trash( $event_id, self::BY_PROGRAM );
			}
		}
	}

	/**
	 * A program came back from the trash: restore the events trashed with it,
	 * past ones included, each to the status it had.
	 *
	 * @param int $post_id Restored post ID.
	 */
	public static function on_untrashed( int $post_id ): void {
		if ( Program_CPT::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}

		foreach ( self::linked_events( $post_id, true ) as $event_id ) {
			if ( self::BY_PROGRAM === get_post_meta( $event_id, self::TRASHED_BY, true ) ) {
				self::untrash( $event_id );
			}
		}
	}

	/**
	 * A program is being deleted for good. If it skipped the trash, its
	 * future events are still published: trash them. One deleted from the
	 * trash has already had them trashed.
	 *
	 * @param int   $post_id Post being deleted.
	 * @param mixed $post    The post (WordPress 5.5+).
	 */
	public static function on_before_delete( int $post_id, $post = null ): void {
		$post = $post instanceof \WP_Post ? $post : get_post( $post_id );
		if ( ! $post || Program_CPT::POST_TYPE !== $post->post_type || 'trash' === $post->post_status ) {
			return;
		}

		self::on_trashed( $post_id );
	}

	/**
	 * Trash a program's future events on days it no longer runs.
	 *
	 * Only events still on the date they were generated for count. One staff
	 * moved to another day was put there on purpose, and is left alone, as is
	 * a replaced event, whose replacement stands in for it.
	 *
	 * @param int      $program_id Program post ID.
	 * @param string[] $days       Weekdays the program runs on, lowercase.
	 * @return int Events trashed.
	 */
	public static function trash_off_schedule( int $program_id, array $days ): int {
		$trashed = 0;
		foreach ( self::linked_events( $program_id ) as $event_id ) {
			$day = self::generated_weekday( $program_id, $event_id );
			if ( null === $day || in_array( $day, $days, true ) || ! self::is_future( $event_id ) ) {
				continue;
			}
			if ( get_post_meta( $event_id, Replacements::REPLACED_BY, true ) ) {
				continue;
			}
			if ( self::trash( $event_id, self::BY_SCHEDULE ) ) {
				++$trashed;
			}
		}
		return $trashed;
	}

	/**
	 * Restore future events trashed by trash_off_schedule() whose day the
	 * program runs on again.
	 *
	 * Call before syncing, so sync brings them up to date.
	 *
	 * @param int      $program_id Program post ID.
	 * @param string[] $days       Weekdays the program runs on, lowercase.
	 * @return int Events restored.
	 */
	public static function restore_rescheduled( int $program_id, array $days ): int {
		$restored = 0;
		foreach ( self::linked_events( $program_id, true ) as $event_id ) {
			if ( self::BY_SCHEDULE !== get_post_meta( $event_id, self::TRASHED_BY, true ) ) {
				continue;
			}
			$day = self::generated_weekday( $program_id, $event_id );
			if ( null === $day || ! in_array( $day, $days, true ) || ! self::is_future( $event_id ) ) {
				continue;
			}
			if ( self::untrash( $event_id ) ) {
				++$restored;
			}
		}
		return $restored;
	}

	/**
	 * A program's events: those not in the trash, or only those in it.
	 *
	 * @param int  $program_id Program post ID.
	 * @param bool $in_trash   Whether to list trashed events instead.
	 * @return int[]
	 */
	private static function linked_events( int $program_id, bool $in_trash = false ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'   => 'tribe_events',
					'post_status' => $in_trash ? 'trash' : 'any',
					'numberposts' => -1,
					'fields'      => 'ids',
					'meta_key'    => '_shelter_program_post_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- events are only linked to programs via meta; runs on program save, trash and restore.
					'meta_value'  => $program_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- as above.
				)
			)
		);
	}

	/**
	 * Whether an event has yet to start.
	 *
	 * @param int $event_id Event post ID.
	 * @return bool
	 */
	private static function is_future( int $event_id ): bool {
		$start = Event_Generator::get_event_start( $event_id );
		return $start && $start->getTimestamp() > time();
	}

	/**
	 * The weekday of an event's date, if that is still the date it was
	 * generated for; null for an event staff moved, or one not generated.
	 *
	 * @param int $program_id Program post ID.
	 * @param int $event_id   Event post ID.
	 * @return string|null Lowercase English weekday.
	 */
	private static function generated_weekday( int $program_id, int $event_id ): ?string {
		$start = Event_Generator::get_event_start( $event_id );
		if ( ! $start ) {
			return null;
		}
		$date = $start->format( 'Y-m-d' );
		if ( Event_Generator::make_hash( $program_id, $date ) !== get_post_meta( $event_id, '_shelter_generated_hash', true ) ) {
			return null;
		}
		return strtolower( $start->format( 'l' ) );
	}

	/**
	 * Trash an event, recording why.
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $by       One of the BY_* values.
	 * @return bool Whether it was trashed.
	 */
	private static function trash( int $event_id, string $by ): bool {
		update_post_meta( $event_id, self::TRASHED_BY, $by );
		if ( wp_trash_post( $event_id ) ) {
			return true;
		}
		delete_post_meta( $event_id, self::TRASHED_BY );
		return false;
	}

	/**
	 * Restore an event to the status it had before it was trashed.
	 *
	 * @param int $event_id Event post ID.
	 * @return bool Whether it was restored.
	 */
	private static function untrash( int $event_id ): bool {
		// Core restores to draft unless this filter is on; leave it as found.
		$added = false === has_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status' );
		if ( $added ) {
			add_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10, 3 );
		}
		$restored = (bool) wp_untrash_post( $event_id );
		if ( $added ) {
			remove_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10 );
		}

		if ( $restored ) {
			delete_post_meta( $event_id, self::TRASHED_BY );
		}
		return $restored;
	}
}
