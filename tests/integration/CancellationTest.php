<?php
/**
 * Cancelling an event through The Events Calendar's event status (#21).
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use Shelter_Events\Abilities\Provider;
use Shelter_Events\Core\Cancellation;

final class CancellationTest extends EventsTestCase {

	public function test_cancel_sets_tecs_status_and_reason(): void {
		$event = $this->make_event();

		$this->assertTrue( Cancellation::cancel( $event, 'Snowed in' ) );

		$this->assertSame( 'canceled', get_post_meta( $event, '_tribe_events_status', true ) );
		$this->assertSame( 'Snowed in', get_post_meta( $event, '_tribe_events_status_reason', true ) );
		$this->assertTrue( Cancellation::is_cancelled( $event ) );
		$this->assertSame( 'Snowed in', Cancellation::reason( $event ) );
	}

	public function test_cancelling_twice_keeps_the_first_reason(): void {
		$event = $this->make_event();
		Cancellation::cancel( $event, 'Snowed in' );

		$this->assertFalse( Cancellation::cancel( $event, 'Something else' ) );
		$this->assertSame( 'Snowed in', Cancellation::reason( $event ) );
	}

	public function test_a_reason_keeps_its_backslashes(): void {
		$event = $this->make_event();

		Cancellation::cancel( $event, 'Closed 12\24, see C:\notes' );

		$this->assertSame( 'Closed 12\24, see C:\notes', Cancellation::reason( $event ) );
	}

	public function test_rest_cancel_keeps_a_reasons_backslashes(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$event   = $this->make_event( 'BINGO — Tuesday, January 5, 2027' );
		$request = new \WP_REST_Request( 'POST', '/shelter-events/v1/cancel' );
		$request->set_param( 'event_id', $event );
		$request->set_param( 'reason', 'Rain\snow' );

		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertSame( 'Rain\snow', Cancellation::reason( $event ) );
	}

	public function test_no_reason_stores_none(): void {
		$event = $this->make_event();

		Cancellation::cancel( $event, '  ' );

		$this->assertTrue( Cancellation::is_cancelled( $event ) );
		$this->assertFalse( metadata_exists( 'post', $event, '_tribe_events_status_reason' ) );
	}

	public function test_other_tec_statuses_are_not_cancelled(): void {
		$event = $this->make_event();
		update_post_meta( $event, '_tribe_events_status', 'postponed' );
		update_post_meta( $event, '_tribe_events_status_reason', 'Rescheduling' );

		$this->assertFalse( Cancellation::is_cancelled( $event ) );
		$this->assertSame( '', Cancellation::reason( $event ) );
	}

	public function test_the_ability_leaves_the_title_alone_and_does_nothing_twice(): void {
		$event = $this->make_event( 'BINGO — Tuesday, January 5, 2027' );

		$first  = Provider::handle_shelter_cancel_event(
			array(
				'event_id' => $event,
				'reason'   => 'Snowed in',
			)
		);
		$second = Provider::handle_shelter_cancel_event(
			array(
				'event_id' => $event,
				'reason'   => 'Another reason',
			)
		);

		$this->assertTrue( $first['success'] );
		$this->assertTrue( $second['success'] );
		$this->assertSame( 'Event was already cancelled.', $second['message'] );
		$this->assertSame( 'BINGO — Tuesday, January 5, 2027', get_post_field( 'post_title', $event ) );
		$this->assertSame( 'Snowed in', Cancellation::reason( $event ) );
	}

	public function test_rest_cancel_twice_returns_200_and_changes_nothing_more(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$event = $this->make_event( 'BINGO — Tuesday, January 5, 2027' );

		foreach ( array( 'Snowed in', 'Another reason' ) as $reason ) {
			$request = new \WP_REST_Request( 'POST', '/shelter-events/v1/cancel' );
			$request->set_param( 'event_id', $event );
			$request->set_param( 'reason', $reason );
			$this->assertSame( 200, rest_do_request( $request )->get_status() );
		}

		$this->assertSame( 'BINGO — Tuesday, January 5, 2027', get_post_field( 'post_title', $event ) );
		$this->assertSame( 'Snowed in', Cancellation::reason( $event ) );
	}

	public function test_replace_refuses_a_cancelled_event(): void {
		$event = $this->make_event();
		Cancellation::cancel( $event, '' );

		$result = Provider::handle_shelter_replace_event( array( 'event_id' => $event ) );

		$this->assertFalse( $result['success'] );
		$this->assertSame( 'Event is already cancelled.', $result['error'] );
	}

	// ── Events cancelled before 2.3.0 ────────────────────────────────────────

	public function test_migrate_converts_an_old_cancellation(): void {
		$event = $this->make_legacy( '[CANCELLED] [CANCELLED] BINGO — Tuesday, January 5, 2027', 'Snowed in' );

		$this->assertSame( 1, Cancellation::migrate() );

		$this->assertTrue( Cancellation::is_cancelled( $event ) );
		$this->assertSame( 'Snowed in', Cancellation::reason( $event ) );
		$this->assertSame( 'BINGO — Tuesday, January 5, 2027', get_post_field( 'post_title', $event ) );
		$this->assertFalse( metadata_exists( 'post', $event, '_shelter_cancelled' ) );
		$this->assertFalse( metadata_exists( 'post', $event, '_shelter_cancel_reason' ) );
	}

	public function test_migrate_keeps_a_reasons_backslashes(): void {
		$event = $this->make_legacy( '[CANCELLED] BINGO — Tuesday, January 5, 2027', 'placeholder' );
		update_post_meta( $event, '_shelter_cancel_reason', wp_slash( 'Rain\snow' ) );

		Cancellation::migrate();

		$this->assertSame( 'Rain\snow', Cancellation::reason( $event ) );
	}

	public function test_migrate_keeps_a_title_with_quotes_and_backslashes(): void {
		$event = $this->make_legacy( '[CANCELLED] Kids\' "Paws" \\ Reading Hour', '' );

		Cancellation::migrate();

		$this->assertSame( 'Kids\' "Paws" \\ Reading Hour', get_post_field( 'post_title', $event ) );
		$this->assertFalse( metadata_exists( 'post', $event, '_tribe_events_status_reason' ) );
	}

	public function test_migrate_reaches_trashed_and_draft_events(): void {
		$trashed = $this->make_legacy( '[CANCELLED] Trashed', '' );
		wp_trash_post( $trashed );
		$draft = $this->make_legacy( '[CANCELLED] Draft', '' );
		wp_update_post(
			array(
				'ID'          => $draft,
				'post_status' => 'draft',
			)
		);

		$this->assertSame( 2, Cancellation::migrate() );

		$this->assertTrue( Cancellation::is_cancelled( $trashed ) );
		$this->assertTrue( Cancellation::is_cancelled( $draft ) );
	}

	public function test_migrate_keeps_a_status_set_in_tec_since(): void {
		$event = $this->make_legacy( '[CANCELLED] BINGO', 'Old reason' );
		update_post_meta( $event, '_tribe_events_status', 'canceled' );
		update_post_meta( $event, '_tribe_events_status_reason', 'Newer reason' );

		Cancellation::migrate();

		$this->assertSame( 'Newer reason', Cancellation::reason( $event ) );
	}

	public function test_migrate_runs_once_and_touches_nothing_else(): void {
		$legacy = $this->make_legacy( '[CANCELLED] BINGO', '' );
		$plain  = $this->make_event( 'Clinic' );
		delete_option( Cancellation::OPTION );

		Cancellation::maybe_migrate();
		$this->assertSame( Cancellation::VERSION, (int) get_option( Cancellation::OPTION ) );
		$this->assertTrue( Cancellation::is_cancelled( $legacy ) );
		$this->assertFalse( Cancellation::is_cancelled( $plain ) );
		$this->assertSame( 'Clinic', get_post_field( 'post_title', $plain ) );

		// Later requests skip the scan.
		$later = $this->make_legacy( '[CANCELLED] Added later', '' );
		Cancellation::maybe_migrate();
		$this->assertTrue( metadata_exists( 'post', $later, '_shelter_cancelled' ), 'maybe_migrate() ran a second time' );
	}

	// ── TEC's iCal feed ──────────────────────────────────────────────────────

	public function test_ical_marks_a_cancelled_generated_event(): void {
		$event = $this->make_event();
		update_post_meta( $event, '_shelter_generated_hash', 'abc' );
		Cancellation::cancel( $event, '' );

		$item = Cancellation::filter_ical_item( array( 'SUMMARY' => 'SUMMARY:BINGO' ), get_post( $event ) );

		$this->assertSame( 'STATUS:CANCELLED', $item['STATUS'] );
	}

	public function test_ical_leaves_other_events_alone(): void {
		$scheduled = $this->make_event();
		update_post_meta( $scheduled, '_shelter_generated_hash', 'abc' );
		$not_ours = $this->make_event();
		update_post_meta( $not_ours, '_tribe_events_status', 'canceled' );

		foreach ( array( $scheduled, $not_ours ) as $event ) {
			$item = Cancellation::filter_ical_item( array( 'SUMMARY' => 'SUMMARY:x' ), get_post( $event ) );
			$this->assertArrayNotHasKey( 'STATUS', $item );
		}
	}

	/**
	 * A TEC event post (TEC itself is not loaded in this suite).
	 *
	 * @param string $title Title.
	 * @return int
	 */
	private function make_event( string $title = 'An event' ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => 'tribe_events',
				'post_status' => 'publish',
				'post_title'  => $title,
			)
		);
	}

	/**
	 * An event cancelled the pre-2.3.0 way.
	 *
	 * @param string $title  Title, prefix included.
	 * @param string $reason Stored reason.
	 * @return int
	 */
	private function make_legacy( string $title, string $reason ): int {
		$event = $this->make_event( 'placeholder' );
		// Set the title directly: wp_update_post would unslash it.
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_title' => $title ), array( 'ID' => $event ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- test fixture.
		clean_post_cache( $event );
		update_post_meta( $event, '_shelter_cancelled', '1' );
		update_post_meta( $event, '_shelter_cancel_reason', $reason );
		return $event;
	}
}
