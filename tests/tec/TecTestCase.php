<?php
/**
 * Shared base for the suite that runs against The Events Calendar.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Tec;

use Shelter_Events\Core\Event_Generator;
use Shelter_Events\Tests\Integration\EventsTestCase;

/**
 * Programs, generation and TEC's own tables, for tests that need real events.
 */
abstract class TecTestCase extends EventsTestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'America/New_York' );
	}

	/**
	 * A program with a venue, organizer, cost and contact address.
	 *
	 * @param array<string, mixed> $meta Meta overrides, without the prefix.
	 * @param array<string, mixed> $args Overrides for wp_insert_post.
	 * @return int Program post ID.
	 */
	protected function make_full_program( array $meta = array(), array $args = array() ): int {
		return $this->make_program(
			array_merge(
				array(
					'recurrence_days' => array( 'monday', 'thursday' ),
					'venue_name'      => 'Test Hall',
					'venue_address'   => '1 Main St',
					'venue_city'      => 'Exampleville',
					'venue_state'     => 'PA',
					'venue_zip'       => '16000',
					'organizer_name'  => 'Example Shelter',
					'organizer_email' => 'events@example.org',
					'cost'            => '5',
					'contact_email'   => 'clinic@example.org',
				),
				$meta
			),
			$args
		);
	}

	/**
	 * Generate a program's events for real.
	 *
	 * @param int $program Program post ID.
	 * @param int $weeks   Weeks ahead.
	 * @return array<int, array<string, mixed>> Generation results.
	 */
	protected function generate( int $program, int $weeks = 2 ): array {
		return Event_Generator::generate_for_program( $this->program_config( $program ), $weeks );
	}

	/**
	 * The program's events, oldest start first.
	 *
	 * @param int $program Program post ID.
	 * @return int[]
	 */
	protected function events_of( int $program ): array {
		$ids = get_posts(
			array(
				'post_type'        => 'tribe_events',
				'post_status'      => 'any',
				'numberposts'      => -1,
				'fields'           => 'ids',
				'meta_key'         => '_shelter_program_post_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- test lookup.
				'meta_value'       => $program, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- test lookup.
				'suppress_filters' => true,
			)
		);
		usort( $ids, fn( $a, $b ) => strcmp( (string) get_post_meta( $a, '_EventStartDate', true ), (string) get_post_meta( $b, '_EventStartDate', true ) ) );
		return array_map( 'intval', $ids );
	}

	/**
	 * Dates a program's days fall on, from today in its zone, for some weeks.
	 *
	 * @param string[] $days  Weekday names.
	 * @param int      $weeks Weeks ahead.
	 * @param string   $zone  Time zone.
	 * @return string[] Y-m-d.
	 */
	protected function expected_dates( array $days, int $weeks = 2, string $zone = 'America/New_York' ): array {
		$dates = array();
		$day   = new \DateTimeImmutable( 'today', new \DateTimeZone( $zone ) );
		for ( $i = 0; $i < 7 * $weeks; $i++ ) {
			if ( in_array( strtolower( $day->format( 'l' ) ), $days, true ) ) {
				$dates[] = $day->format( 'Y-m-d' );
			}
			$day = $day->modify( '+1 day' );
		}
		return $dates;
	}

	/**
	 * Write TEC's pending updates to its tables, as it does at shutdown.
	 *
	 * Direct meta writes, such as sync's, reach TEC's tables only then.
	 */
	protected function commit_tec(): void {
		tribe( \TEC\Events\Custom_Tables\V1\Updates\Controller::class )->commit_updates();
	}

	/**
	 * An event's row in TEC's occurrences table.
	 *
	 * @param int $event Event post ID.
	 * @return array<string, string>|null
	 */
	protected function occurrence( int $event ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reading TEC's table is the point.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT start_date, end_date, start_date_utc, end_date_utc FROM {$wpdb->prefix}tec_occurrences WHERE post_id = %d", $event ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Assert TEC's table holds the same times as the event's meta.
	 *
	 * TEC ignores meta whose dates disagree with each other, leaving its
	 * table, which its queries read, on the old times.
	 *
	 * @param int $event Event post ID.
	 */
	protected function assertTecAgrees( int $event ): void {
		$this->assertSame(
			array(
				'start_date'     => get_post_meta( $event, '_EventStartDate', true ),
				'end_date'       => get_post_meta( $event, '_EventEndDate', true ),
				'start_date_utc' => get_post_meta( $event, '_EventStartDateUTC', true ),
				'end_date_utc'   => get_post_meta( $event, '_EventEndDateUTC', true ),
			),
			$this->occurrence( $event ),
			"TEC's table disagrees with event $event's meta"
		);
	}

	/**
	 * Assert an event's UTC times are its local times read in a zone.
	 *
	 * @param int    $event Event post ID.
	 * @param string $zone  Time zone the local times are in.
	 */
	protected function assertUtcFromZone( int $event, string $zone ): void {
		$this->assertSame( $zone, get_post_meta( $event, '_EventTimezone', true ) );
		foreach ( array( 'Start', 'End' ) as $edge ) {
			$local = new \DateTimeImmutable( (string) get_post_meta( $event, "_Event{$edge}Date", true ), new \DateTimeZone( $zone ) );
			$this->assertSame(
				$local->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
				get_post_meta( $event, "_Event{$edge}DateUTC", true ),
				"event $event's _Event{$edge}DateUTC"
			);
		}
	}

	/**
	 * Weeks of Mondays that reach past a zone's next clock change.
	 *
	 * Skips a change less than eight days away, so the first Monday always
	 * falls before the change and the last one after it.
	 *
	 * @param string $zone Time zone.
	 * @return int Weeks ahead.
	 */
	protected function weeks_across_clock_change( string $zone ): int {
		$today = new \DateTimeImmutable( 'today', new \DateTimeZone( $zone ) );
		foreach ( ( new \DateTimeZone( $zone ) )->getTransitions( $today->getTimestamp(), $today->getTimestamp() + 400 * DAY_IN_SECONDS ) as $i => $change ) {
			$days = ( $change['ts'] - $today->getTimestamp() ) / DAY_IN_SECONDS;
			if ( $i > 0 && $days >= 8 ) {
				return (int) ceil( $days / 7 ) + 1;
			}
		}
		$this->fail( "$zone has no clock change in the next 400 days" );
	}

	/**
	 * Hours between an event's local and UTC start.
	 *
	 * @param int $event Event post ID.
	 * @return float
	 */
	protected function utc_offset_hours( int $event ): float {
		$local = strtotime( get_post_meta( $event, '_EventStartDate', true ) . ' UTC' );
		$utc   = strtotime( get_post_meta( $event, '_EventStartDateUTC', true ) . ' UTC' );
		return ( $local - $utc ) / HOUR_IN_SECONDS;
	}

	/**
	 * Save a program through its edit screen, as an editor.
	 *
	 * @param int                  $program Program post ID.
	 * @param array<string, mixed> $fields  Form fields, without the prefix.
	 */
	protected function save_program( int $program, array $fields ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$meta = \Shelter_Events\Core\Program_CPT::get_all_meta( $program );
		$post = array( 'shelter_program_nonce' => wp_create_nonce( 'shelter_program_save' ) );
		foreach ( array_merge( $meta, $fields ) as $key => $value ) {
			$post[ 'shelter_prog_' . $key ] = $value;
		}
		$_POST = wp_slash( $post );
		wp_update_post( array( 'ID' => $program ) );
		$_POST = array();
	}
}
