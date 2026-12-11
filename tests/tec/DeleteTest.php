<?php
/**
 * A permanently deleted generated event stays deleted, with real events (#20).
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Tec;

use Shelter_Events\Core\Program_CPT;

final class DeleteTest extends TecTestCase {

	public function test_a_deleted_event_is_not_generated_again_until_its_date_is_removed(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$event = $this->upcoming( $program )[0];
		$date  = substr( (string) get_post_meta( $event, '_EventStartDate', true ), 0, 10 );

		wp_delete_post( $event, true );

		$this->assertSame( array(), $this->generate( $program ), 'the next run does not recreate it' );
		$this->assertSame( array( $date ), Program_CPT::parse_blackout_dates( Program_CPT::get_all_meta( $program )['blackout_dates'] ) );

		// Saving the program keeps the date; removing it brings the event back.
		$this->save_program( $program, array() );
		$this->assertSame( array(), $this->generate( $program ) );
		$this->save_program( $program, array( 'blackout_dates' => '' ) );
		$this->assertSame( array( $date ), wp_list_pluck( $this->generate( $program ), 'date' ) );
	}

	public function test_events_the_trash_empties_after_a_day_change_leave_no_blackout(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$this->save_program( $program, array( 'recurrence_days' => array( 'thursday' ) ) );
		$trashed = get_posts(
			array(
				'post_type'   => 'tribe_events',
				'post_status' => 'trash',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		$this->assertNotEmpty( $trashed );

		foreach ( $trashed as $event ) {
			wp_delete_post( (int) $event, true );
		}

		$this->assertSame( '', Program_CPT::get_all_meta( $program )['blackout_dates'] );
	}

	/**
	 * A program's events that haven't started, in date order.
	 *
	 * @param int $program Program post ID.
	 * @return int[]
	 */
	private function upcoming( int $program ): array {
		return array_values(
			array_filter(
				$this->events_of( $program ),
				fn( int $event ): bool => \Shelter_Events\Core\Event_Generator::get_event_start( $event )->getTimestamp() > time()
			)
		);
	}
}
