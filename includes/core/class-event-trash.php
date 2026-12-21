<?php
/**
 * Trashing a program's future events when they no longer belong on the
 * calendar, restoring them when they do again, and keeping a deleted event
 * from coming back.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Core;

defined( 'ABSPATH' ) || exit;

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
 *
 * A generated event **deleted permanently** would otherwise come back:
 * generation skips a date only while an event with that date's hash exists
 * (#20). So its date is added to the program's blackout dates, where staff
 * can see it and remove it to undo. Only dates still ahead on a day the
 * program runs are added, and not for events the plugin trashed itself, which
 * the trash empties without anyone deciding the date should go.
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
	 * Transient, per user, listing the blackout dates just added for that
	 * user's deletions, shown once as an admin notice.
	 */
	private const NOTICE_KEY = 'shelter_events_blackout_notice_';

	/**
	 * Register the trash, restore and delete hooks.
	 */
	public static function init(): void {
		add_action( 'trashed_post', array( __CLASS__, 'on_trashed' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'on_untrashed' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'on_before_delete' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'print_blackout_notice' ) );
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
	 * A post is being deleted for good.
	 *
	 * A generated event: remember its date (#20). A program that skipped the
	 * trash: its future events are still published, so trash them; one
	 * deleted from the trash has already had them trashed.
	 *
	 * @param int   $post_id Post being deleted.
	 * @param mixed $post    The post (WordPress 5.5+).
	 */
	public static function on_before_delete( int $post_id, $post = null ): void {
		$post = $post instanceof \WP_Post ? $post : get_post( $post_id );
		if ( ! $post ) {
			return;
		}

		if ( 'tribe_events' === $post->post_type ) {
			$date = self::remember_deleted_date( $post_id );
			if ( null !== $date ) {
				self::queue_notice( (int) get_post_meta( $post_id, '_shelter_program_post_id', true ), $date );
			}
			return;
		}

		if ( Program_CPT::POST_TYPE !== $post->post_type || 'trash' === $post->post_status ) {
			return;
		}

		self::on_trashed( $post_id );
	}

	/**
	 * Add a deleted generated event's date to its program's blackout dates,
	 * so generation does not recreate it.
	 *
	 * The date is the one the event was generated for, which its hash names:
	 * an event staff moved to another day would be regenerated on its
	 * original date, not where it was.
	 *
	 * @param int $event_id Event being deleted.
	 * @return string|null The date added, or null if none was.
	 */
	public static function remember_deleted_date( int $event_id ): ?string {
		// The plugin trashed it (#11, #18), and the trash is now emptying.
		if ( '' !== (string) get_post_meta( $event_id, self::TRASHED_BY, true ) ) {
			return null;
		}

		$hash       = (string) get_post_meta( $event_id, '_shelter_generated_hash', true );
		$program_id = (int) get_post_meta( $event_id, '_shelter_program_post_id', true );
		if ( '' === $hash || $program_id <= 0 || Program_CPT::POST_TYPE !== get_post_type( $program_id ) || 'trash' === get_post_status( $program_id ) ) {
			return null;
		}

		$start = Event_Generator::get_event_start( $event_id );
		if ( ! $start ) {
			return null;
		}
		$date = Hash_Migration::recover_date( $hash, '', $program_id, $start->format( 'Y-m-d' ) )[1];
		if ( null === $date ) {
			return null;
		}

		$meta  = Program_CPT::get_all_meta( $program_id );
		$today = ( new \DateTimeImmutable( 'today', Event_Generator::timezone_for( (string) $meta['timezone'] ) ) )->format( 'Y-m-d' );
		$day   = strtolower( ( new \DateTimeImmutable( $date ) )->format( 'l' ) );
		if ( $date < $today || ! in_array( $day, (array) $meta['recurrence_days'], true ) ) {
			return null;
		}
		// Generation already skips a global blackout date.
		if ( in_array( $date, (array) \Shelter_Events_Admin::get_global_blackout_dates(), true ) ) {
			return null;
		}

		return Program_CPT::add_blackout_date( $program_id, $date ) ? $date : null;
	}

	/**
	 * Remember a blackout date added for the current user's deletion, to say
	 * so on their next admin screen. The trash emptying on its own (WP-Cron,
	 * no user) has no one to tell.
	 *
	 * @param int    $program_id Program post ID.
	 * @param string $date       YYYY-MM-DD.
	 */
	private static function queue_notice( int $program_id, string $date ): void {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return;
		}
		$queued   = get_transient( self::NOTICE_KEY . $user_id );
		$queued   = is_array( $queued ) ? $queued : array();
		$queued[] = array(
			'program' => $program_id,
			'date'    => $date,
		);
		set_transient( self::NOTICE_KEY . $user_id, $queued, DAY_IN_SECONDS );
	}

	/**
	 * Tell staff which dates their deletions added to blackout dates, once.
	 */
	public static function print_blackout_notice(): void {
		$user_id = get_current_user_id();
		$queued  = $user_id > 0 ? get_transient( self::NOTICE_KEY . $user_id ) : false;
		if ( ! is_array( $queued ) || array() === $queued ) {
			return;
		}
		delete_transient( self::NOTICE_KEY . $user_id );

		foreach ( $queued as $item ) {
			$program_id = (int) ( $item['program'] ?? 0 );
			$date       = (string) ( $item['date'] ?? '' );
			$timestamp  = strtotime( $date . ' 12:00:00 UTC' );
			if ( $program_id <= 0 || false === $timestamp || ! current_user_can( 'edit_post', $program_id ) ) {
				continue;
			}
			printf(
				'<div class="notice notice-info is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
				esc_html(
					sprintf(
						/* translators: 1: date, 2: program title. */
						__( '%1$s was added to the blackout dates of “%2$s”, so the deleted event is not generated again. To bring it back, remove the date from the program.', 'shelterkit-events' ),
						wp_date( (string) get_option( 'date_format' ), $timestamp, new \DateTimeZone( 'UTC' ) ),
						get_the_title( $program_id )
					)
				),
				esc_url( (string) get_edit_post_link( $program_id ) ),
				esc_html__( 'Edit program', 'shelterkit-events' )
			);
		}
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
