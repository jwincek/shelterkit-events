<?php
/**
 * Cancelled events, as The Events Calendar and visitors see them (#21).
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Tec;

use Shelter_Events\Core\Cancellation;

final class CancelTest extends TecTestCase {

	public function test_tec_sees_the_status_and_reason(): void {
		$event = $this->cancelled_event( 'Snowed in' );

		$post = tribe_get_event( $event );
		$this->assertSame( 'canceled', $post->event_status );
		$this->assertSame( 'Snowed in', $post->event_status_reason );
	}

	public function test_search_engines_are_told_it_is_cancelled(): void {
		$event = $this->cancelled_event( 'Snowed in' );

		$data = \Tribe__Events__JSON_LD__Event::instance()->get_data( get_post( $event ) );

		$this->assertSame( 'https://schema.org/EventCancelled', $data[ $event ]->eventStatus ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- schema.org property.
	}

	public function test_the_ical_feed_marks_it_cancelled(): void {
		$event = $this->cancelled_event( '' );

		$item = tribe( 'tec.iCal' )->get_ical_output_for_an_event( get_post( $event ), \Tribe__Events__Main::instance() );

		$this->assertSame( 'STATUS:CANCELLED', $item['STATUS'] );
	}

	public function test_the_title_is_left_alone(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$event = $this->events_of( $program )[0];
		$title = get_the_title( $event );

		$this->cancel( $event, 'Snowed in' );
		$this->cancel( $event, 'Again' );

		$this->assertSame( $title, get_the_title( $event ) );
	}

	public function test_lists_show_the_reason(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$event = $this->events_of( $program )[0];
		$this->cancel( $event, 'Snowed in' );

		$html = do_blocks( '<!-- wp:shelter-events/event-list {"program":"test-program","count":20} /-->' );
		$this->assertSame( 1, substr_count( $html, 'shelter-event-item--cancelled' ) );
		$this->assertStringContainsString( '<p class="shelter-event-item__cancel-reason">Snowed in</p>', $html );

		$request = new \WP_REST_Request( 'GET', '/shelter-events/v1/upcoming' );
		$request->set_param( 'program', 'test-program' );
		$request->set_param( 'per_page', 20 );
		$rows = array_column( rest_do_request( $request )->get_data(), null, 'id' );
		$this->assertTrue( $rows[ $event ]['cancelled'] );
		$this->assertSame( 'Snowed in', $rows[ $event ]['cancel_reason'] );
	}

	public function test_saving_the_program_keeps_the_status_and_drops_an_old_prefix(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$event = $this->events_of( $program )[0];
		$this->cancel( $event, 'Snowed in' );
		wp_update_post(
			array(
				'ID'         => $event,
				'post_title' => '[CANCELLED] ' . get_the_title( $event ),
			)
		);

		$this->save_program( $program, array( 'cost' => '6' ) );

		$this->assertTrue( Cancellation::is_cancelled( $event ) );
		$this->assertSame( 'Snowed in', Cancellation::reason( $event ) );
		$this->assertStringStartsWith( 'Test Program — ', get_the_title( $event ) );
	}

	/**
	 * The next generation run leaves a cancelled date alone (#2): it neither
	 * recreates the event nor clears its status. The cancelled event keeps
	 * the date's place, so this follows from the duplicate check; the test
	 * makes it a stated rule.
	 */
	public function test_the_next_generation_leaves_a_cancelled_date_alone(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$before = $this->events_of( $program );
		$this->cancel( $before[0], 'Snowed in' );

		$this->generate( $program );

		$this->assertSame( $before, $this->events_of( $program ) );
		$this->assertTrue( Cancellation::is_cancelled( $before[0] ) );
		$this->assertSame( 'Snowed in', Cancellation::reason( $before[0] ) );
		$this->assertFalse( Cancellation::is_cancelled( $before[1] ) );
	}

	public function test_an_old_cancellation_is_converted_for_tec(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$event = $this->events_of( $program )[0];
		$title = get_the_title( $event );
		wp_update_post(
			array(
				'ID'         => $event,
				'post_title' => '[CANCELLED] ' . $title,
			)
		);
		update_post_meta( $event, '_shelter_cancelled', '1' );
		update_post_meta( $event, '_shelter_cancel_reason', 'Snowed in' );

		Cancellation::migrate();

		$this->assertSame( $title, get_the_title( $event ) );
		$post = tribe_get_event( $event );
		$this->assertSame( 'canceled', $post->event_status );
		$this->assertSame( 'Snowed in', $post->event_status_reason );
	}

	/**
	 * A generated event, cancelled through the REST API as an editor.
	 *
	 * @param string $reason Reason.
	 * @return int Event ID.
	 */
	private function cancelled_event( string $reason ): int {
		$program = $this->make_full_program();
		$this->generate( $program );
		$event = $this->events_of( $program )[0];
		$this->cancel( $event, $reason );
		return $event;
	}

	/**
	 * Cancel an event through POST /cancel, as an editor.
	 *
	 * @param int    $event  Event ID.
	 * @param string $reason Reason.
	 */
	private function cancel( int $event, string $reason ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$request = new \WP_REST_Request( 'POST', '/shelter-events/v1/cancel' );
		$request->set_param( 'event_id', $event );
		$request->set_param( 'reason', $reason );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
	}
}
