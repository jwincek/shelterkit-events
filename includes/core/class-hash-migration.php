<?php
/**
 * One-time rewrite of generated events' dedup hashes to the post-ID form.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Rewrites slug-keyed dedup hashes as program-ID-keyed ones (#8).
 *
 * Before 2.3.0 each generated event carried a hash of the program's slug and
 * the occurrence date. Generation now hashes the program's post ID instead, so
 * existing hashes must be rewritten before the next run, or none would match
 * and that run would duplicate every event in the lookahead window.
 *
 * The date in a legacy hash is the date the event was generated for. It is
 * usually the event's start date, but not always: staff can move an event to
 * another day in the calendar. Rewriting from the start date would then free
 * the original date, and generation would recreate it. So the date is
 * recovered by searching outward from the start date for the one that
 * reproduces the stored hash.
 *
 * The run is idempotent and safe to repeat. A hash already in the new form is
 * recognised and left alone, so two requests running it at once write the
 * same values.
 */
final class Hash_Migration {

	/**
	 * Option recording the hash format the stored events use.
	 */
	public const OPTION = 'shelter_events_hash_version';

	/**
	 * The current hash format: 2 is keyed to the program's post ID.
	 */
	public const VERSION = 2;

	/**
	 * How far from an event's start date to look for the date it was
	 * generated for, in days, each way.
	 */
	public const SEARCH_DAYS = 366;

	/**
	 * Events processed per batch, so meta is primed in bulk without holding
	 * every event's meta in memory at once.
	 */
	private const BATCH = 200;

	/**
	 * Run the migration unless the stored events are already in the current
	 * format.
	 */
	public static function maybe_run(): void {
		if ( (int) get_option( self::OPTION, 0 ) >= self::VERSION ) {
			return;
		}

		self::run();
		update_option( self::OPTION, self::VERSION, true );
	}

	/**
	 * Rewrite every generated event's hash, and drop the unused
	 * `_shelter_program` meta.
	 *
	 * @return array{migrated: int, current: int, guessed: int, linked: int, unlinked: int}
	 *         How many hashes were rewritten from a recovered date, were already
	 *         current, were rewritten from the start date because no date could
	 *         be recovered, had their program link backfilled (counted as well
	 *         as one of the others), or could not be linked to any program.
	 */
	public static function run(): array {
		global $wpdb;

		$gen_config = Config::get_item( 'events', 'generation', array() );
		$hash_key   = $gen_config['duplicate_check_meta_key'] ?? '_shelter_generated_hash';

		$counts = array(
			'migrated' => 0,
			'current'  => 0,
			'guessed'  => 0,
			'linked'   => 0,
			'unlinked' => 0,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration; generated events are identifiable only by this meta key, across every post status.
		$event_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY post_id",
				$hash_key
			)
		);

		foreach ( array_chunk( array_map( 'intval', $event_ids ), self::BATCH ) as $batch ) {
			update_meta_cache( 'post', $batch );

			foreach ( $batch as $event_id ) {
				$linked = false;
				++$counts[ self::migrate_event( $event_id, $hash_key, $linked ) ];
				if ( $linked ) {
					++$counts['linked'];
				}
			}
		}

		// Written by every release before 2.3.0 and read by none.
		delete_post_meta_by_key( '_shelter_program' );

		return $counts;
	}

	/**
	 * Rewrite one event's hash.
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $hash_key Meta key the hash is stored under.
	 * @param bool   $linked   Set to true when the event's program link had to
	 *                         be backfilled.
	 * @return string 'migrated', 'current', 'guessed' or 'unlinked'.
	 */
	private static function migrate_event( int $event_id, string $hash_key, bool &$linked ): string {
		$stored     = (string) get_post_meta( $event_id, $hash_key, true );
		$slug       = (string) get_post_meta( $event_id, '_shelter_program_slug', true );
		$program_id = (int) get_post_meta( $event_id, '_shelter_program_post_id', true );
		$start      = substr( (string) get_post_meta( $event_id, '_EventStartDate', true ), 0, 10 );

		// Events from before the program post type carry only a slug. Link them
		// to the program that has that slug now, which is the program the old
		// code would have matched them to.
		if ( $program_id <= 0 ) {
			$program_id = '' === $slug ? 0 : Program_CPT::find_id_by_slug( $slug );
			if ( $program_id <= 0 ) {
				return 'unlinked';
			}
			update_post_meta( $event_id, '_shelter_program_post_id', $program_id );
			$linked = true;
		}

		list( $form, $date ) = self::recover_date( $stored, $slug, $program_id, $start );

		if ( 'current' === $form ) {
			return 'current';
		}

		if ( null === $date ) {
			// The stored hash matches neither form on any nearby date, so the
			// generated date cannot be recovered. The start date is the best
			// available guess; without a rewrite, generation would recreate the
			// occurrence for certain.
			if ( ! self::is_ymd( $start ) ) {
				return 'unlinked';
			}
			update_post_meta( $event_id, $hash_key, Event_Generator::make_hash( $program_id, $start ) );
			return 'guessed';
		}

		update_post_meta( $event_id, $hash_key, Event_Generator::make_hash( $program_id, $date ) );
		return 'migrated';
	}

	/**
	 * Find the date a stored hash was generated for.
	 *
	 * Tries the start date first, then the days either side of it, outward,
	 * up to SEARCH_DAYS away. For each date it checks the current form first,
	 * so a rerun recognises events it already rewrote.
	 *
	 * @param string $stored     The stored hash.
	 * @param string $slug       The event's `_shelter_program_slug`.
	 * @param int    $program_id The event's program post ID.
	 * @param string $start      The event's start date, Y-m-d.
	 * @param int    $max_days   How far to search each way.
	 * @return array{0: string|null, 1: string|null} The form found ('current'
	 *         or 'legacy') and the date, or two nulls when nothing matches.
	 */
	public static function recover_date( string $stored, string $slug, int $program_id, string $start, int $max_days = self::SEARCH_DAYS ): array {
		if ( '' === $stored || ! self::is_ymd( $start ) ) {
			return array( null, null );
		}

		$origin = new \DateTimeImmutable( $start . ' 00:00:00', new \DateTimeZone( 'UTC' ) );

		for ( $offset = 0; $offset <= $max_days; $offset++ ) {
			foreach ( 0 === $offset ? array( 0 ) : array( -$offset, $offset ) as $delta ) {
				$date = $origin->modify( sprintf( '%+d days', $delta ) )->format( 'Y-m-d' );

				if ( hash_equals( Event_Generator::make_hash( $program_id, $date ), $stored ) ) {
					return array( 'current', $date );
				}
				if ( '' !== $slug && hash_equals( Event_Generator::make_legacy_hash( $slug, $date ), $stored ) ) {
					return array( 'legacy', $date );
				}
			}
		}

		return array( null, null );
	}

	/**
	 * Whether a string is a real Y-m-d calendar date.
	 *
	 * @param string $value Candidate date.
	 * @return bool
	 */
	private static function is_ymd( string $value ): bool {
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, new \DateTimeZone( 'UTC' ) );
		return false !== $date && $date->format( 'Y-m-d' ) === $value;
	}
}
