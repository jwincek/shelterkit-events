<?php
/**
 * Program changes that take events off the calendar, with real events (#11, #18).
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Tec;

use Shelter_Events\Core\Cancellation;
use Shelter_Events\Core\Event_Generator;
use Shelter_Events\Core\Event_Trash;

final class ScheduleTest extends TecTestCase {

	public function test_dropping_a_day_trashes_its_upcoming_events_and_says_so(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$mondays = $this->upcoming_on( $program, 'monday' );
		$this->assertNotEmpty( $mondays );

		$this->save_program( $program, array( 'recurrence_days' => array( 'thursday' ) ) );

		foreach ( $this->events_of( $program ) as $event ) {
			$expected = in_array( $event, $mondays, true ) ? 'trash' : 'publish';
			$this->assertSame( $expected, get_post_status( $event ) );
		}
		$this->assertSame( count( $mondays ), get_transient( 'shelter_events_sync_result_' . $program )['trashed'] );
		$this->assertSame( array(), $this->generate( $program ), 'generation does not refill the dropped day' );
	}

	public function test_putting_a_day_back_restores_and_updates_its_events(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$mondays = $this->upcoming_on( $program, 'monday' );
		$this->save_program( $program, array( 'recurrence_days' => array( 'thursday' ) ) );

		$this->save_program(
			$program,
			array(
				'recurrence_days' => array( 'monday', 'thursday' ),
				'start_time'      => '17:00',
				'end_time'        => '19:30',
			)
		);
		$this->commit_tec();

		foreach ( $mondays as $event ) {
			$this->assertSame( 'publish', get_post_status( $event ) );
			$this->assertStringEndsWith( ' 17:00:00', get_post_meta( $event, '_EventStartDate', true ) );
			$this->assertTecAgrees( $event );
		}
		$this->assertSame( count( $mondays ), get_transient( 'shelter_events_sync_result_' . $program )['restored'] );
		$this->assertSame( array(), $this->generate( $program ), 'no duplicates of the restored events' );
	}

	public function test_clearing_venue_organizer_tags_and_category_clears_them_on_events(): void {
		$program = $this->make_full_program( array( 'tags' => 'bingo' ) );
		$term    = self::factory()->term->create(
			array(
				'taxonomy' => 'shelter_program_cat',
				'name'     => 'Fundraiser',
			)
		);
		wp_set_object_terms( $program, $term, 'shelter_program_cat' );
		$this->generate( $program );

		wp_set_object_terms( $program, array(), 'shelter_program_cat' );
		$this->save_program(
			$program,
			array(
				'venue_name'     => '',
				'organizer_name' => '',
				'tags'           => '',
			)
		);

		$events = $this->events_of( $program );
		$this->assertNotEmpty( $events );
		foreach ( $events as $event ) {
			$this->assertSame( '', get_post_meta( $event, '_EventVenueID', true ) );
			$this->assertSame( '', get_post_meta( $event, '_EventOrganizerID', true ) );
			$this->assertSame( array(), wp_get_post_terms( $event, 'post_tag', array( 'fields' => 'ids' ) ) );
			$this->assertSame( array(), wp_get_post_terms( $event, 'tribe_events_cat', array( 'fields' => 'ids' ) ) );
			$this->assertSame( array(), wp_get_post_terms( $event, 'shelter_program_cat', array( 'fields' => 'ids' ) ) );
		}
	}

	public function test_trashing_and_restoring_a_program_takes_its_events_with_it(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$events = $this->events_of( $program );
		$this->assertGreaterThanOrEqual( 3, count( $events ) );
		wp_update_post(
			array(
				'ID'          => $events[1],
				'post_status' => 'draft',
			)
		);
		Cancellation::cancel( $events[2], 'Snowed in' );

		$future = array_map( fn( int $event ): bool => Event_Generator::get_event_start( $event )->getTimestamp() > time(), $events );
		$before = array_map( 'get_post_status', $events );

		wp_trash_post( $program );

		foreach ( $events as $i => $event ) {
			$this->assertSame( $future[ $i ] ? 'trash' : $before[ $i ], get_post_status( $event ), 'future events go, one earlier today stays' );
		}
		$this->assertContains( 'trash', array_map( 'get_post_status', $events ) );
		$html = do_blocks( '<!-- wp:shelter-events/event-list {"count":20} /-->' );
		$this->assertStringNotContainsString( 'Test Program', $html );

		wp_untrash_post( $program );

		$this->assertSame( 'publish', get_post_status( $events[0] ) );
		$this->assertSame( 'draft', get_post_status( $events[1] ) );
		$this->assertSame( 'publish', get_post_status( $events[2] ) );
		$this->assertSame( 'Snowed in', Cancellation::reason( $events[2] ) );
		foreach ( $events as $event ) {
			$this->assertFalse( metadata_exists( 'post', $event, Event_Trash::TRASHED_BY ) );
		}
	}

	/**
	 * A program's events on a weekday that haven't started.
	 *
	 * @param int    $program Program post ID.
	 * @param string $day     Lowercase weekday.
	 * @return int[]
	 */
	private function upcoming_on( int $program, string $day ): array {
		return array_values(
			array_filter(
				$this->events_of( $program ),
				function ( int $event ) use ( $day ): bool {
					$start = Event_Generator::get_event_start( $event );
					return $start && $start->getTimestamp() > time() && strtolower( $start->format( 'l' ) ) === $day;
				}
			)
		);
	}
}
