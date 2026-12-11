<?php
/**
 * Trashing a program's future events, and restoring them (#11, #18).
 *
 * The Events Calendar is not loaded in this suite. These events are plain
 * posts carrying the meta the plugin reads; tests/tec/ covers real ones.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use Shelter_Events\Core\Event_Generator;
use Shelter_Events\Core\Event_Trash;
use Shelter_Events\Core\Replacements;

final class EventTrashTest extends EventsTestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'America/New_York' );
	}

	// ── #18: days the program no longer runs ─────────────────────────────────

	public function test_future_events_on_a_dropped_day_are_trashed(): void {
		$program  = $this->make_program();
		$monday   = $this->make_event( $program, $this->day( 'monday next week' ) );
		$thursday = $this->make_event( $program, $this->day( 'thursday next week' ) );

		$this->assertSame( 1, Event_Trash::trash_off_schedule( $program, array( 'thursday' ) ) );

		$this->assertSame( 'trash', get_post_status( $monday ) );
		$this->assertSame( Event_Trash::BY_SCHEDULE, get_post_meta( $monday, Event_Trash::TRASHED_BY, true ) );
		$this->assertSame( 'publish', get_post_status( $thursday ) );
	}

	public function test_past_moved_and_replaced_events_are_left_alone(): void {
		$program  = $this->make_program();
		$past     = $this->make_event( $program, $this->day( 'monday last week' ) );
		$moved    = $this->make_event( $program, $this->day( 'monday next week' ) );
		$replaced = $this->make_event( $program, $this->day( 'monday +2 weeks' ) );
		// Staff moved this one to the Tuesday; its hash still names the Monday.
		$tuesday = $this->day( 'tuesday next week' );
		update_post_meta( $moved, '_EventStartDate', $tuesday . ' 18:00:00' );
		update_post_meta( $replaced, Replacements::REPLACED_BY, 123 );

		$this->assertSame( 0, Event_Trash::trash_off_schedule( $program, array( 'thursday' ) ) );

		foreach ( array( $past, $moved, $replaced ) as $event ) {
			$this->assertSame( 'publish', get_post_status( $event ) );
		}
	}

	public function test_a_day_put_back_restores_its_events_as_they_were(): void {
		$program = $this->make_program();
		$publish = $this->make_event( $program, $this->day( 'monday next week' ) );
		$draft   = $this->make_event( $program, $this->day( 'monday +2 weeks' ), 'draft' );
		Event_Trash::trash_off_schedule( $program, array( 'thursday' ) );

		$this->assertSame( 2, Event_Trash::restore_rescheduled( $program, array( 'monday', 'thursday' ) ) );

		$this->assertSame( 'publish', get_post_status( $publish ) );
		$this->assertSame( 'draft', get_post_status( $draft ) );
		$this->assertFalse( metadata_exists( 'post', $publish, Event_Trash::TRASHED_BY ) );
	}

	public function test_events_staff_trashed_stay_in_the_trash(): void {
		$program = $this->make_program();
		$event   = $this->make_event( $program, $this->day( 'monday next week' ) );
		wp_trash_post( $event );

		$this->assertSame( 0, Event_Trash::restore_rescheduled( $program, array( 'monday' ) ) );
		$this->assertSame( 'trash', get_post_status( $event ) );
	}

	public function test_a_day_still_dropped_stays_in_the_trash(): void {
		$program = $this->make_program();
		$event   = $this->make_event( $program, $this->day( 'monday next week' ) );
		Event_Trash::trash_off_schedule( $program, array( 'thursday' ) );

		$this->assertSame( 0, Event_Trash::restore_rescheduled( $program, array( 'thursday', 'friday' ) ) );
		$this->assertSame( 'trash', get_post_status( $event ) );
	}

	// ── #11: the program is trashed, restored or deleted ─────────────────────

	public function test_trashing_a_program_trashes_its_future_events_only(): void {
		$program = $this->make_program();
		$future  = $this->make_event( $program, $this->day( 'monday next week' ) );
		$past    = $this->make_event( $program, $this->day( 'monday last week' ) );
		$other   = $this->make_event( $this->make_program( array(), array( 'post_name' => 'other' ) ), $this->day( 'monday next week' ) );

		wp_trash_post( $program );

		$this->assertSame( 'trash', get_post_status( $future ) );
		$this->assertSame( Event_Trash::BY_PROGRAM, get_post_meta( $future, Event_Trash::TRASHED_BY, true ) );
		$this->assertSame( 'publish', get_post_status( $past ) );
		$this->assertSame( 'publish', get_post_status( $other ) );
	}

	public function test_restoring_a_program_restores_its_events_as_they_were(): void {
		$program = $this->make_program();
		$publish = $this->make_event( $program, $this->day( 'monday next week' ) );
		$draft   = $this->make_event( $program, $this->day( 'monday +2 weeks' ), 'draft' );
		$staff   = $this->make_event( $program, $this->day( 'monday +3 weeks' ) );
		wp_trash_post( $staff );
		wp_trash_post( $program );

		wp_untrash_post( $program );

		$this->assertSame( 'publish', get_post_status( $publish ) );
		$this->assertSame( 'draft', get_post_status( $draft ) );
		$this->assertSame( 'trash', get_post_status( $staff ), 'trashed by staff before the program was' );
		$this->assertFalse( metadata_exists( 'post', $publish, Event_Trash::TRASHED_BY ) );
	}

	public function test_restoring_keeps_a_sites_own_previous_status_filter(): void {
		add_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10, 3 );
		$program = $this->make_program();
		$this->make_event( $program, $this->day( 'monday next week' ) );
		wp_trash_post( $program );

		wp_untrash_post( $program );

		$this->assertSame( 10, has_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status' ) );
		remove_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10 );
	}

	public function test_deleting_a_program_outright_trashes_its_future_events(): void {
		$program = $this->make_program();
		$future  = $this->make_event( $program, $this->day( 'monday next week' ) );
		$past    = $this->make_event( $program, $this->day( 'monday last week' ) );

		wp_delete_post( $program, true );

		$this->assertSame( 'trash', get_post_status( $future ) );
		$this->assertSame( 'publish', get_post_status( $past ) );
	}

	public function test_deleting_a_program_from_the_trash_leaves_its_events_trashed(): void {
		$program = $this->make_program();
		$event   = $this->make_event( $program, $this->day( 'monday next week' ) );
		wp_trash_post( $program );

		wp_delete_post( $program, true );

		$this->assertSame( 'trash', get_post_status( $event ) );
	}

	// ── The save notice ──────────────────────────────────────────────────────

	public function test_the_notice_reports_each_count(): void {
		$program = $this->make_program();
		set_transient(
			'shelter_events_sync_result_' . $program,
			array(
				'updated'  => 3,
				'trashed'  => 2,
				'restored' => 1,
			),
			60
		);

		ob_start();
		\Shelter_Events\Core\Program_CPT::render_metabox( get_post( $program ) );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '3 existing events were updated to match this program.', $html );
		$this->assertStringContainsString( '2 upcoming events on days this program no longer runs were moved to the trash.', $html );
		$this->assertStringContainsString( '1 upcoming event on a day this program runs again was restored from the trash.', $html );
		$this->assertFalse( get_transient( 'shelter_events_sync_result_' . $program ) );
	}

	/**
	 * A generated event for a program, on its generated date.
	 *
	 * @param int    $program Program post ID.
	 * @param string $ymd     Date.
	 * @param string $status  Post status.
	 * @return int
	 */
	private function make_event( int $program, string $ymd, string $status = 'publish' ): int {
		$event = self::factory()->post->create(
			array(
				'post_type'   => 'tribe_events',
				'post_status' => $status,
				'post_title'  => 'Event ' . $ymd,
			)
		);
		update_post_meta( $event, '_EventStartDate', $ymd . ' 18:00:00' );
		update_post_meta( $event, '_EventEndDate', $ymd . ' 21:00:00' );
		update_post_meta( $event, '_EventTimezone', 'America/New_York' );
		update_post_meta( $event, '_shelter_program_post_id', $program );
		update_post_meta( $event, '_shelter_generated_hash', Event_Generator::make_hash( $program, $ymd ) );
		return $event;
	}

	/**
	 * A date relative to today, in the site's zone.
	 *
	 * @param string $relative strtotime() phrase.
	 * @return string Y-m-d.
	 */
	private function day( string $relative ): string {
		return ( new \DateTimeImmutable( $relative, new \DateTimeZone( 'America/New_York' ) ) )->format( 'Y-m-d' );
	}
}
