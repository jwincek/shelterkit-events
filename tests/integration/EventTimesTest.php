<?php
/**
 * Event times in the program's own time zone, past midnight too (#17).
 *
 * Sync converted local times to UTC with the site's time zone while storing
 * the program's, so a program in another zone got UTC times that disagreed
 * with its local ones. The Events Calendar quietly ignores such dates, so its
 * own tables, which its lists read, kept the old times. A program ending
 * after midnight got events that ended before they started. The Replace link
 * read a local start time as UTC and vanished hours early.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use Shelter_Events\Core\Event_Generator;
use Shelter_Events\Core\Event_Syncer;
use Shelter_Events\Core\Program_CPT;
use Shelter_Events\Core\Program_Importer;

final class EventTimesTest extends EventsTestCase {

	public function set_up(): void {
		parent::set_up();
		// The bugs only show on a site that isn't on UTC.
		update_option( 'timezone_string', 'America/New_York' );
	}

	// ── Occurrence times ─────────────────────────────────────────────────────

	public function test_utc_comes_from_the_programs_time_zone(): void {
		$same = Event_Generator::occurrence_times( '2027-01-05', $this->rec( '18:00', '21:00', 'America/New_York' ) );
		$this->assertSame( '2027-01-05 18:00:00', $same['start'] );
		$this->assertSame( '2027-01-05 23:00:00', $same['start_utc'] );

		$pacific = Event_Generator::occurrence_times( '2027-01-05', $this->rec( '09:00', '11:00', 'America/Los_Angeles' ) );
		$this->assertSame( '2027-01-05 09:00:00', $pacific['start'] );
		$this->assertSame( '2027-01-05 17:00:00', $pacific['start_utc'], 'converted with the site zone, not the program zone' );
		$this->assertSame( 'America/Los_Angeles', $pacific['timezone'] );
	}

	public function test_a_program_past_midnight_ends_the_next_day(): void {
		$times = Event_Generator::occurrence_times( '2027-01-05', $this->rec( '22:00', '01:00' ) );

		$this->assertSame( '2027-01-05 22:00:00', $times['start'] );
		$this->assertSame( '2027-01-06 01:00:00', $times['end'] );
		$this->assertSame( '2027-01-06 06:00:00', $times['end_utc'] );
		$this->assertSame( 3 * HOUR_IN_SECONDS, $times['duration'] );
	}

	public function test_an_end_equal_to_the_start_is_the_next_day(): void {
		$times = Event_Generator::occurrence_times( '2027-01-05', $this->rec( '18:00', '18:00' ) );
		$this->assertSame( '2027-01-06 18:00:00', $times['end'] );
	}

	public function test_daylight_saving_is_applied_per_date(): void {
		$before = Event_Generator::occurrence_times( '2027-03-13', $this->rec( '18:00', '21:00' ) );
		$after  = Event_Generator::occurrence_times( '2027-03-14', $this->rec( '18:00', '21:00' ) );

		$this->assertSame( '2027-03-13 23:00:00', $before['start_utc'] );
		$this->assertSame( '2027-03-14 22:00:00', $after['start_utc'] );
	}

	public function test_an_empty_or_unknown_time_zone_is_the_sites(): void {
		foreach ( array( '', 'Mars/Olympus_Mons' ) as $zone ) {
			$times = Event_Generator::occurrence_times( '2027-01-05', $this->rec( '18:00', '21:00', $zone ) );
			$this->assertSame( 'America/New_York', $times['timezone'], "zone '$zone'" );
			$this->assertSame( '2027-01-05 23:00:00', $times['start_utc'], "zone '$zone'" );
		}
	}

	public function test_invalid_times_give_no_occurrence(): void {
		$this->assertNull( Event_Generator::occurrence_times( '2027-01-05', $this->rec( '', '21:00' ) ) );
		$this->assertNull( Event_Generator::occurrence_times( '2027-01-05', $this->rec( '18:00', '25:00' ) ) );
		$this->assertNull( Event_Generator::occurrence_times( 'not-a-date', $this->rec( '18:00', '21:00' ) ) );
		$this->assertSame(
			'2027-01-05 18:00:00',
			Event_Generator::occurrence_times( '2027-01-05', $this->rec( '18:00:00', '21:00' ) )['start'],
			'seconds from a time input are accepted'
		);
	}

	// ── Sync ─────────────────────────────────────────────────────────────────

	public function test_sync_writes_utc_from_the_programs_time_zone(): void {
		$date    = $this->future_date();
		$program = $this->make_program(
			array(
				'start_time' => '09:00',
				'end_time'   => '11:00',
				'timezone'   => 'America/Los_Angeles',
			)
		);
		$event   = $this->make_event( $program, $date . ' 08:00:00', 'America/New_York' );

		Event_Syncer::sync_events( $program, $this->program_config( $program ) );

		$expected = Event_Generator::occurrence_times( $date, $this->rec( '09:00', '11:00', 'America/Los_Angeles' ) );
		$this->assertSame( $date . ' 09:00:00', get_post_meta( $event, '_EventStartDate', true ) );
		$this->assertSame( 'America/Los_Angeles', get_post_meta( $event, '_EventTimezone', true ) );
		$this->assertSame( $expected['start_utc'], get_post_meta( $event, '_EventStartDateUTC', true ) );
		$this->assertSame( $expected['end_utc'], get_post_meta( $event, '_EventEndDateUTC', true ) );
		$this->assertSame( (string) ( 2 * HOUR_IN_SECONDS ), get_post_meta( $event, '_EventDuration', true ), 'TEC keeps its old times without the new duration' );
		$this->assertNotSame( get_gmt_from_date( $date . ' 09:00:00' ), $expected['start_utc'], 'test needs zones that differ' );
	}

	public function test_sync_ends_an_overnight_program_the_next_day(): void {
		$date    = $this->future_date();
		$program = $this->make_program(
			array(
				'start_time' => '22:00',
				'end_time'   => '01:00',
			)
		);
		$event   = $this->make_event( $program, $date . ' 18:00:00', 'America/New_York' );

		Event_Syncer::sync_events( $program, $this->program_config( $program ) );

		$next = gmdate( 'Y-m-d', strtotime( $date . ' +1 day' ) );
		$this->assertSame( $next . ' 01:00:00', get_post_meta( $event, '_EventEndDate', true ) );
		$this->assertSame( (string) ( 3 * HOUR_IN_SECONDS ), get_post_meta( $event, '_EventDuration', true ) );
	}

	// ── The Replace row action ───────────────────────────────────────────────

	public function test_replace_is_offered_until_the_event_starts_in_its_own_zone(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$now     = new \DateTimeImmutable( 'now', new \DateTimeZone( 'America/New_York' ) );
		$program = $this->make_program();

		$soon = $this->make_event( $program, $now->modify( '+2 hours' )->format( 'Y-m-d H:i:s' ), 'America/New_York' );
		$this->assertArrayHasKey( 'shelter_replace', $this->row_actions( $soon ), 'hidden 2 hours before the event' );

		$started = $this->make_event( $program, $now->modify( '-1 hour' )->format( 'Y-m-d H:i:s' ), 'America/New_York' );
		$this->assertArrayNotHasKey( 'shelter_replace', $this->row_actions( $started ), 'offered after the event started' );
	}

	// ── The program's time zone field ────────────────────────────────────────

	public function test_the_time_zone_field_accepts_only_real_zones(): void {
		$this->assertSame( 'America/Chicago', Program_CPT::sanitize_field( 'timezone', 'America/Chicago' ) );
		$this->assertSame( '', Program_CPT::sanitize_field( 'timezone', '' ) );
		$this->assertSame( '', Program_CPT::sanitize_field( 'timezone', 'Mars/Olympus_Mons' ) );
		$this->assertSame( '', Program_CPT::sanitize_field( 'timezone', array( 'America/Chicago' ) ) );
	}

	public function test_new_and_sample_programs_follow_the_site_time_zone(): void {
		$program = $this->make_program();
		delete_post_meta( $program, self::META_PREFIX . 'timezone' );
		$this->assertSame( '', Program_CPT::get_all_meta( $program )['timezone'] );

		Program_Importer::import_from_config();
		$imported = get_posts(
			array(
				'post_type'   => Program_CPT::POST_TYPE,
				'post_status' => 'any',
				'numberposts' => -1,
				'exclude'     => array( $program ),
			)
		);
		$this->assertNotEmpty( $imported );
		foreach ( $imported as $sample ) {
			$this->assertSame( '', get_post_meta( $sample->ID, self::META_PREFIX . 'timezone', true ), $sample->post_title );
		}
	}

	// ── Helpers ──────────────────────────────────────────────────────────────

	/**
	 * A recurrence array.
	 *
	 * @param string $start Start time.
	 * @param string $end   End time.
	 * @param string $zone  Time zone.
	 * @return array<string, mixed>
	 */
	private function rec( string $start, string $end, string $zone = 'America/New_York' ): array {
		return array(
			'start_time' => $start,
			'end_time'   => $end,
			'timezone'   => $zone,
		);
	}

	/**
	 * A date a week ahead, so sync treats the event as upcoming.
	 *
	 * @return string Y-m-d.
	 */
	private function future_date(): string {
		return ( new \DateTimeImmutable( '+7 days', new \DateTimeZone( 'America/New_York' ) ) )->format( 'Y-m-d' );
	}

	/**
	 * A generated event linked to a program.
	 *
	 * @param int    $program Program post ID.
	 * @param string $start   Local start, Y-m-d H:i:s.
	 * @param string $zone    Event time zone.
	 * @return int Event post ID.
	 */
	private function make_event( int $program, string $start, string $zone ): int {
		$event = self::factory()->post->create(
			array(
				'post_type'   => 'tribe_events',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $event, '_shelter_program_post_id', $program );
		update_post_meta( $event, '_shelter_program_slug', 'test-program' );
		update_post_meta( $event, '_EventStartDate', $start );
		update_post_meta( $event, '_EventEndDate', $start );
		update_post_meta( $event, '_EventTimezone', $zone );
		return $event;
	}

	/**
	 * The row actions the events list would show for an event.
	 *
	 * @param int $event Event post ID.
	 * @return array<string, string>
	 */
	private function row_actions( int $event ): array {
		return ( new \Shelter_Events_Admin() )->add_replace_row_action( array(), get_post( $event ) );
	}
}
