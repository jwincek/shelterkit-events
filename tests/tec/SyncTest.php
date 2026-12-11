<?php
/**
 * Saving a program updates its events, in TEC's tables too (#4).
 *
 * Sync writes TEC's meta directly. TEC copies it to its own tables, which
 * its queries read, only when the dates agree with each other.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Tec;

final class SyncTest extends TecTestCase {

	public function test_a_new_time_reaches_tecs_tables(): void {
		$program = $this->make_full_program();
		$this->generate( $program );

		$this->save_program(
			$program,
			array(
				'start_time' => '17:00',
				'end_time'   => '20:00',
			)
		);
		$this->commit_tec();

		foreach ( $this->events_of( $program ) as $event ) {
			$this->assertStringEndsWith( ' 17:00:00', get_post_meta( $event, '_EventStartDate', true ) );
			$this->assertTecAgrees( $event );
		}
	}

	public function test_a_new_title_and_venue_reach_the_events(): void {
		$program = $this->make_full_program();
		$this->generate( $program );

		wp_update_post(
			array(
				'ID'         => $program,
				'post_title' => 'Renamed Program',
			)
		);
		$this->save_program( $program, array( 'venue_name' => 'New Hall' ) );

		$event = $this->events_of( $program )[0];
		$this->assertStringStartsWith( 'Renamed Program — ', get_the_title( $event ) );
		$this->assertSame( 'New Hall', tribe_get_venue( $event ) );
	}
}
