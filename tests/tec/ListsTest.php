<?php
/**
 * The event-list block and GET /upcoming read real events (#4).
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Tec;

final class ListsTest extends TecTestCase {

	public function test_the_block_lists_a_programs_upcoming_events_with_details(): void {
		$program = $this->make_full_program(
			array(
				'requires_appointment' => 'yes',
				'facebook_url'         => 'https://www.facebook.com/ExampleClinic',
			)
		);
		$this->generate( $program );
		$other = $this->make_full_program(
			array(),
			array(
				'post_name' => 'other-program',
				'post_title' => 'Other Program',
			)
		);
		$this->generate( $other );

		$html = do_blocks( '<!-- wp:shelter-events/event-list {"program":"test-program","count":20} /-->' );

		$this->assertNotEmpty( $this->upcoming( $program ) );
		$this->assertSame( count( $this->upcoming( $program ) ), substr_count( $html, '<article class="shelter-event-item' ) );
		$this->assertStringNotContainsString( 'Other Program', $html );
		$this->assertStringContainsString( 'Test Hall', $html );
		$this->assertStringContainsString( 'Appointment required', $html );
		$this->assertStringContainsString( 'mailto:clinic@example.org', $html );
		$this->assertStringContainsString( '<a href="https://www.facebook.com/ExampleClinic">Facebook page</a>', $html );
	}

	public function test_upcoming_returns_a_programs_events_with_venue_and_cost(): void {
		$program = $this->make_full_program( array( 'facebook_url' => 'https://www.facebook.com/ExampleClinic' ) );
		$this->generate( $program );

		$request = new \WP_REST_Request( 'GET', '/shelter-events/v1/upcoming' );
		$request->set_param( 'program', 'test-program' );
		$request->set_param( 'per_page', 20 );
		$data = rest_do_request( $request )->get_data();

		$this->assertNotEmpty( $data );
		$this->assertSame( $this->upcoming( $program ), wp_list_pluck( $data, 'id' ) );
		$this->assertSame( 'Test Hall', $data[0]['venue'] );
		$this->assertStringContainsString( '5', (string) $data[0]['cost'] );
		$this->assertSame( 'clinic@example.org', $data[0]['contact_email'] );
		$this->assertSame( 'https://www.facebook.com/ExampleClinic', $data[0]['facebook_url'] );
	}

	/**
	 * A program's events that haven't started, in date order.
	 *
	 * @param int $program Program post ID.
	 * @return int[]
	 */
	private function upcoming( int $program ): array {
		$now = new \DateTimeImmutable( 'now', new \DateTimeZone( 'America/New_York' ) );
		return array_values(
			array_filter(
				$this->events_of( $program ),
				fn( $event ) => get_post_meta( $event, '_EventStartDate', true ) > $now->format( 'Y-m-d H:i:s' )
			)
		);
	}
}
