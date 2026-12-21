<?php
/**
 * Event Generator v2 — reads programs from the shelter_program CPT.
 *
 * The generator queries published, active shelter_program posts via
 * Program_CPT::get_active_programs(), then creates individual TEC
 * event instances via the ORM for the configured lookahead period.
 *
 * @package Shelter_Events\Core
 */

declare( strict_types=1 );

namespace Shelter_Events\Core;

defined( 'ABSPATH' ) || exit;

use DateInterval;
use DatePeriod;
use DateTime;
use DateTimeZone;

/**
 * Creates individual TEC event instances from active program definitions.
 */
final class Event_Generator {

	/**
	 * The most weeks one run looks ahead, whichever way it is started.
	 */
	public const MAX_WEEKS = 52;

	/**
	 * Run the generation for all active programs (WP-Cron entry point).
	 */
	public static function run(): void {
		$gen_config = Config::get_item( 'events', 'generation', array() );
		$weeks      = (int) ( $gen_config['lookahead_weeks'] ?? 8 );
		$programs   = Program_CPT::get_active_programs();

		foreach ( $programs as $program ) {
			self::generate_for_program( $program, $weeks );
		}
	}

	/**
	 * Generate event instances for a single program.
	 *
	 * @param array $program  Program definition from Program_CPT::get_active_programs().
	 * @param int   $weeks    Weeks to look ahead, 1 to MAX_WEEKS.
	 * @param bool  $dry_run  If true, return planned events without creating.
	 * @return array List of created (or planned) event data.
	 */
	public static function generate_for_program( array $program, int $weeks = 8, bool $dry_run = false ): array {
		// Occurrences are keyed to the program's post ID. Without one there is
		// nothing stable to key them to, and every such program would share
		// hashes, so generate nothing rather than guess.
		$program_id = (int) ( $program['post_id'] ?? 0 );
		if ( $program_id <= 0 ) {
			return array();
		}

		$weeks      = max( 1, min( self::MAX_WEEKS, $weeks ) );
		$gen_config = Config::get_item( 'events', 'generation', array() );
		$hash_key   = $gen_config['duplicate_check_meta_key'] ?? '_shelter_generated_hash';
		$recurrence = $program['recurrence'];
		$tz         = self::timezone_for( (string) ( $recurrence['timezone'] ?? '' ) );
		$now_utc    = gmdate( 'Y-m-d H:i:s' );

		$start  = new DateTime( 'today', $tz );
		$end    = ( clone $start )->add( new DateInterval( "P{$weeks}W" ) );
		$period = new DatePeriod( $start, new DateInterval( 'P1D' ), $end );

		$target_days = array_map( 'strtolower', $recurrence['days'] );
		$results     = array();

		// Merge global + per-program blackout dates into a single lookup set.
		$global_blackouts  = \Shelter_Events_Admin::get_global_blackout_dates();
		$program_blackouts = $program['blackout_dates'] ?? array();
		$blackout_set      = array_flip( array_merge( $global_blackouts, $program_blackouts ) );

		foreach ( $period as $date ) {
			$day_name = strtolower( $date->format( 'l' ) );

			if ( ! in_array( $day_name, $target_days, true ) ) {
				continue;
			}

			$event_date = $date->format( 'Y-m-d' );

			// Skip blackout dates.
			if ( isset( $blackout_set[ $event_date ] ) ) {
				continue;
			}

			// The window starts today, so skip an occurrence that is already
			// over: a program saved at 8 pm gets no event for 9 am that day.
			// One still running is kept, as The Events Calendar lists it.
			$times = self::occurrence_times( $event_date, $recurrence );
			if ( $times && $times['end_utc'] <= $now_utc ) {
				continue;
			}

			$hash = self::make_hash( $program_id, $event_date );

			if ( self::event_exists( $hash_key, $hash ) ) {
				continue;
			}

			if ( $dry_run ) {
				$results[] = array(
					'date'  => $event_date,
					'hash'  => $hash,
					'title' => $program['title'] . ' — ' . Dates::title_date( $date ),
				);
				continue;
			}

			$event_id = self::create_event( $program, $date, $hash );

			if ( $event_id ) {
				$results[] = array(
					'event_id' => $event_id,
					'date'     => $event_date,
					'hash'     => $hash,
				);
			}
		}

		return $results;
	}

	/**
	 * Create a single TEC event via the ORM.
	 *
	 * @param array    $program Program definition array.
	 * @param DateTime $date    Date the event occurs on.
	 * @param string   $hash    Dedup hash to store on the created event.
	 * @return int|false New event post ID, or false on failure.
	 */
	private static function create_event( array $program, DateTime $date, string $hash ): int|false {
		$gen_config = Config::get_item( 'events', 'generation', array() );
		$hash_key   = $gen_config['duplicate_check_meta_key'] ?? '_shelter_generated_hash';
		$times      = self::occurrence_times( $date->format( 'Y-m-d' ), $program['recurrence'] );
		if ( ! $times ) {
			return false;
		}

		$venue_id     = self::resolve_venue( $program['venue'] ?? array() );
		$organizer_id = self::resolve_organizer( $program['organizer'] ?? array() );

		$args = array(
			'title'           => $program['title'] . ' — ' . Dates::title_date( $date ),
			'status'          => 'publish',
			'start_date'      => $times['start'],
			'end_date'        => $times['end'],
			'timezone'        => $times['timezone'],
			'description'     => $program['description'] ?? '',
			'cost'            => $program['cost'] ?? '',
			'currency_symbol' => $program['currency_symbol'] ?? '$',
			'featured'        => $program['featured'] ?? false,
		);

		// Map the program's website URL to TEC's native Event Website field (_EventURL).
		if ( ! empty( $program['website_url'] ) ) {
			$args['url'] = $program['website_url'];
		}

		if ( $venue_id ) {
			$args['venue'] = $venue_id;
		}
		if ( $organizer_id ) {
			$args['organizer'] = $organizer_id;
		}

		$event = tribe_events()->set_args( $args )->create();

		if ( ! $event instanceof \WP_Post ) {
			return false;
		}

		// Dedup hash.
		update_post_meta( $event->ID, $hash_key, $hash );

		// The program's slug, for display and as the "generated by this plugin"
		// marker. Not a link: a slug passes to a new program when the old one is
		// trashed. The syncer keeps it current.
		update_post_meta( $event->ID, '_shelter_program_slug', $program['slug'] );

		// Link back to the program CPT post. This, not the slug, is what ties an
		// event to its program: the dedup hash, the syncer, and the block and
		// REST program filters all go by it.
		update_post_meta( $event->ID, '_shelter_program_post_id', (int) $program['post_id'] );

		// Additional custom meta.
		if ( ! empty( $program['meta'] ) ) {
			foreach ( $program['meta'] as $key => $value ) {
				if ( '' !== $value ) {
					update_post_meta( $event->ID, $key, $value );
				}
			}
		}

		// Store Facebook URL as separate meta (TEC only has one _EventURL field).
		if ( ! empty( $program['facebook_url'] ) ) {
			update_post_meta( $event->ID, '_shelter_facebook_url', $program['facebook_url'] );
		}

		// Tags and categories. Not passed to create(): see assign_terms().
		self::assign_terms( $event->ID, $program );

		do_action( 'shelter_events_event_created', $event->ID, $program['slug'], $program, $date->format( 'Y-m-d' ) );

		return $event->ID;
	}

	// ── Venue / Organizer resolution ──────────────────────────────────────────

	/**
	 * Find or create a TEC Venue for a program.
	 *
	 * @param array $venue_data Venue fields from the program config.
	 * @return int|null Venue post ID or null.
	 */
	private static function resolve_venue( array $venue_data ): ?int {
		return self::resolve_venue_public( $venue_data );
	}

	/**
	 * Find or create a TEC Organizer for a program.
	 *
	 * @param array $org_data Organizer fields from the program config.
	 * @return int|null Organizer post ID or null.
	 */
	private static function resolve_organizer( array $org_data ): ?int {
		return self::resolve_organizer_public( $org_data );
	}

	/**
	 * Give an event its program's tags and categories.
	 *
	 * Set here rather than passed to TEC's create(). TEC hands taxonomy
	 * arguments to wp_insert_post() as tax_input, which WordPress applies
	 * only when the current user may assign terms, so the daily cron (no
	 * user) dropped them all. For a hierarchical taxonomy such as
	 * tribe_events_cat it also takes term IDs only, so category names never
	 * worked. wp_set_object_terms() has neither restriction.
	 *
	 * The program's tags and categories replace the event's, so a program
	 * with none clears them when syncing (#18). Public so Event_Syncer can
	 * reuse it.
	 *
	 * @param int   $event_id Event post ID.
	 * @param array $program  Program data: 'tags' (names) and 'categories'
	 *                        (from Program_CPT::get_category_terms()).
	 */
	public static function assign_terms( int $event_id, array $program ): void {
		$tags = array_values( array_filter( array_map( 'strval', (array) ( $program['tags'] ?? array() ) ) ) );
		wp_set_object_terms( $event_id, $tags, 'post_tag' );

		$categories = (array) ( $program['categories'] ?? array() );
		if ( taxonomy_exists( 'shelter_program_cat' ) ) {
			wp_set_object_terms( $event_id, array_map( 'intval', array_column( $categories, 'term_id' ) ), 'shelter_program_cat' );
		}

		// Categories that could not be matched or created leave the event's
		// alone rather than clearing them.
		$event_cat_ids = $categories ? self::resolve_event_categories( $categories ) : array();
		if ( ( $event_cat_ids || ! $categories ) && taxonomy_exists( 'tribe_events_cat' ) ) {
			wp_set_object_terms( $event_id, $event_cat_ids, 'tribe_events_cat' );
		}
	}

	/**
	 * Find or create the Events Calendar category for each program category.
	 *
	 * Matches by slug, then by name, so a category staff already made in the
	 * Events Calendar is reused. One that is missing is created with the
	 * program category's name and slug.
	 *
	 * @param array $categories From Program_CPT::get_category_terms().
	 * @return int[] tribe_events_cat term IDs; empty if TEC is not loaded.
	 */
	private static function resolve_event_categories( array $categories ): array {
		if ( ! taxonomy_exists( 'tribe_events_cat' ) ) {
			return array();
		}

		$ids = array();
		foreach ( $categories as $category ) {
			$name = (string) ( $category['name'] ?? '' );
			$slug = (string) ( $category['slug'] ?? '' );
			if ( '' === $name ) {
				continue;
			}

			$term = '' !== $slug ? get_term_by( 'slug', $slug, 'tribe_events_cat' ) : false;
			if ( ! $term ) {
				$term = get_term_by( 'name', $name, 'tribe_events_cat' );
			}
			if ( $term ) {
				$ids[] = (int) $term->term_id;
				continue;
			}

			$created = wp_insert_term( $name, 'tribe_events_cat', '' !== $slug ? array( 'slug' => $slug ) : array() );
			if ( ! is_wp_error( $created ) ) {
				$ids[] = (int) $created['term_id'];
			} elseif ( 'term_exists' === $created->get_error_code() ) {
				$ids[] = (int) $created->get_error_data();
			}
		}

		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Find or create a TEC Venue. Public so Event_Syncer can reuse it.
	 *
	 * Uses a direct DB query for the title match because get_posts()
	 * does not support 'title' as a query parameter — it silently
	 * ignores it, causing duplicate venues on every save.
	 *
	 * @param array $venue_data Venue fields from the program config.
	 * @return int|null Venue post ID or null.
	 */
	public static function resolve_venue_public( array $venue_data ): ?int {
		if ( empty( $venue_data['venue'] ) || ! function_exists( 'tribe_venues' ) ) {
			return null;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- get_posts() cannot match by exact title; infrequent generation-time lookup.
		$existing_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts}
				 WHERE post_type = 'tribe_venue'
				   AND post_title = %s
				   AND post_status IN ('publish', 'draft')
				 LIMIT 1",
				$venue_data['venue']
			)
		);

		if ( $existing_id ) {
			// Ensure the existing venue is published.
			if ( get_post_status( $existing_id ) === 'draft' ) {
				wp_update_post(
					array(
						'ID'          => (int) $existing_id,
						'post_status' => 'publish',
					)
				);
			}
			return (int) $existing_id;
		}

		$venue_data['status'] = 'publish';
		$venue                = tribe_venues()->set_args( $venue_data )->create();
		return $venue instanceof \WP_Post ? $venue->ID : null;
	}

	/**
	 * Find or create a TEC Organizer. Public so Event_Syncer can reuse it.
	 *
	 * @param array $org_data Organizer fields from the program config.
	 * @return int|null Organizer post ID or null.
	 */
	public static function resolve_organizer_public( array $org_data ): ?int {
		if ( empty( $org_data['organizer'] ) || ! function_exists( 'tribe_organizers' ) ) {
			return null;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- get_posts() cannot match by exact title; infrequent generation-time lookup.
		$existing_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts}
				 WHERE post_type = 'tribe_organizer'
				   AND post_title = %s
				   AND post_status IN ('publish', 'draft')
				 LIMIT 1",
				$org_data['organizer']
			)
		);

		if ( $existing_id ) {
			// Ensure the existing organizer is published.
			if ( get_post_status( $existing_id ) === 'draft' ) {
				wp_update_post(
					array(
						'ID'          => (int) $existing_id,
						'post_status' => 'publish',
					)
				);
			}
			return (int) $existing_id;
		}

		$org_data['status'] = 'publish';
		$organizer          = tribe_organizers()->set_args( $org_data )->create();
		return $organizer instanceof \WP_Post ? $organizer->ID : null;
	}

	// ── Helpers ───────────────────────────────────────────────────────────────

	/**
	 * One occurrence's start and end, as local time and as UTC.
	 *
	 * Built in the program's own time zone, so the UTC times agree with it
	 * even when it isn't the site's. An end time that isn't after the start
	 * time means the program runs past midnight: the event ends the next day.
	 *
	 * @param string $ymd Date the occurrence starts on, Y-m-d.
	 * @param array  $rec Recurrence: start_time and end_time (H:i), timezone.
	 * @return array{start: string, end: string, start_utc: string, end_utc: string, timezone: string, duration: int}|null
	 *         Datetimes as Y-m-d H:i:s, duration in seconds; null when a date
	 *         or time is invalid.
	 */
	public static function occurrence_times( string $ymd, array $rec ): ?array {
		$tz    = self::timezone_for( (string) ( $rec['timezone'] ?? '' ) );
		$start = self::local_datetime( $ymd, (string) ( $rec['start_time'] ?? '' ), $tz );
		$end   = self::local_datetime( $ymd, (string) ( $rec['end_time'] ?? '' ), $tz );
		if ( ! $start || ! $end ) {
			return null;
		}
		if ( $end <= $start ) {
			$end = $end->modify( '+1 day' );
		}

		$utc = new DateTimeZone( 'UTC' );
		return array(
			'start'     => $start->format( 'Y-m-d H:i:s' ),
			'end'       => $end->format( 'Y-m-d H:i:s' ),
			'start_utc' => $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			'end_utc'   => $end->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			'timezone'  => $tz->getName(),
			'duration'  => $end->getTimestamp() - $start->getTimestamp(),
		);
	}

	/**
	 * A program's or event's time zone; empty or unknown means the site's.
	 *
	 * @param string $name Time zone identifier, or ''.
	 * @return DateTimeZone
	 */
	public static function timezone_for( string $name ): DateTimeZone {
		if ( '' !== $name ) {
			try {
				return new DateTimeZone( $name );
			} catch ( \Exception $e ) {
				// Fall through to the site's time zone.
				unset( $e );
			}
		}
		return wp_timezone();
	}

	/**
	 * A wall-clock time on a date, in a time zone.
	 *
	 * @param string       $ymd Y-m-d.
	 * @param string       $hm  H:i, optionally with :s (which is ignored).
	 * @param DateTimeZone $tz  Time zone.
	 * @return \DateTimeImmutable|null Null when either part is invalid.
	 */
	private static function local_datetime( string $ymd, string $hm, DateTimeZone $tz ): ?\DateTimeImmutable {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd ) || ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $hm ) ) {
			return null;
		}
		$datetime = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $ymd . ' ' . substr( $hm, 0, 5 ), $tz );
		return $datetime ? $datetime : null;
	}

	/**
	 * Read an event's start datetime from TEC meta.
	 *
	 * Returns null when the meta is missing or malformed, so callers can
	 * skip the event instead of fataling on a bad DateTime construction.
	 * The result is in the event's time zone (`_EventTimezone`).
	 * All TEC datetime-meta reads should go through these two helpers.
	 *
	 * @param int $event_id Event post ID.
	 * @return DateTime|null
	 */
	public static function get_event_start( int $event_id ): ?DateTime {
		return self::meta_to_datetime( $event_id, '_EventStartDate' );
	}

	/**
	 * Read an event's end datetime from TEC meta.
	 *
	 * @param int $event_id Event post ID.
	 * @return DateTime|null
	 */
	public static function get_event_end( int $event_id ): ?DateTime {
		return self::meta_to_datetime( $event_id, '_EventEndDate' );
	}

	/**
	 * Convert a TEC datetime meta value into a DateTime, or null when invalid.
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $meta_key Meta key holding the datetime string.
	 * @return DateTime|null
	 */
	private static function meta_to_datetime( int $event_id, string $meta_key ): ?DateTime {
		$value = get_post_meta( $event_id, $meta_key, true );

		if ( ! is_string( $value ) || '' === $value ) {
			return null;
		}

		// In the event's own time zone: formatting shows the stored wall-clock
		// time, and comparing with the current time is right (#17).
		$tz = self::timezone_for( (string) get_post_meta( $event_id, '_EventTimezone', true ) );
		try {
			return new DateTime( $value, $tz );
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/**
	 * Build the dedup hash for a program occurrence on a given date.
	 *
	 * Keyed to the program's post ID. A slug is not stable: when a program is
	 * trashed and a new one created with the same title, the new one inherits
	 * the slug, and slug-keyed hashes made it find the old program's events
	 * and generate nothing (#8).
	 *
	 * The literal "program:" segment keeps these from ever equalling a legacy
	 * hash: a legacy input would need a slug containing a colon, and
	 * sanitize_title() strips colons from post_name.
	 *
	 * @param int    $program_id Program post ID.
	 * @param string $date       Event date in Y-m-d format.
	 * @return string SHA-256 hash.
	 */
	public static function make_hash( int $program_id, string $date ): string {
		return hash( 'sha256', "shelter-event:program:{$program_id}:{$date}" );
	}

	/**
	 * The dedup hash as it was built before 2.3.0, from the program's slug.
	 *
	 * Only Hash_Migration uses it, to recognise existing events and recover the
	 * date each one was generated for.
	 *
	 * @param string $slug Program slug at the time the event was generated.
	 * @param string $date Event date in Y-m-d format.
	 * @return string SHA-256 hash.
	 */
	public static function make_legacy_hash( string $slug, string $date ): string {
		return hash( 'sha256', "shelter-event:{$slug}:{$date}" );
	}

	/**
	 * Check whether an event with the given dedup hash already exists.
	 *
	 * @param string $meta_key Meta key the hash is stored under.
	 * @param string $hash     Dedup hash to look for.
	 * @return bool True when a matching event exists.
	 */
	private static function event_exists( string $meta_key, string $hash ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- hot dedup path run per candidate date; a COUNT on postmeta is cheaper than a WP_Query.
		$exists = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s",
				$meta_key,
				$hash
			)
		);

		return (int) $exists > 0;
	}
}
