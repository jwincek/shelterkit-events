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

		$events = $this->events_of( $program );
		$this->assertNotEmpty( $events );
		foreach ( $events as $event ) {
			$this->assertStringEndsWith( ' 17:00:00', get_post_meta( $event, '_EventStartDate', true ) );
			$this->assertTecAgrees( $event );
		}
	}

	/**
	 * Sync once wrote UTC from the site's zone and left out the duration, so
	 * TEC kept the old times in its tables (#17).
	 */
	public function test_moving_a_program_to_another_zone_moves_its_events(): void {
		$program = $this->make_full_program();
		$this->generate( $program );

		$this->save_program( $program, array( 'timezone' => 'America/Chicago' ) );
		$this->commit_tec();

		$events = $this->events_of( $program );
		$this->assertNotEmpty( $events );
		foreach ( $events as $event ) {
			$this->assertStringEndsWith( ' 18:00:00', get_post_meta( $event, '_EventStartDate', true ) );
			$this->assertUtcFromZone( $event, 'America/Chicago' );
			$this->assertTecAgrees( $event );
		}
	}

	/**
	 * A different length too, so TEC sees a new duration as well as new dates.
	 */
	public function test_a_change_to_past_midnight_ends_the_next_day(): void {
		$program = $this->make_full_program();
		$this->generate( $program );

		$this->save_program(
			$program,
			array(
				'start_time' => '22:00',
				'end_time'   => '00:30',
			)
		);
		$this->commit_tec();

		$events = $this->events_of( $program );
		$this->assertNotEmpty( $events );
		foreach ( $events as $event ) {
			$start = substr( (string) get_post_meta( $event, '_EventStartDate', true ), 0, 10 );
			$next  = gmdate( 'Y-m-d', strtotime( $start . ' +1 day' ) );
			$this->assertSame( $next . ' 00:30:00', get_post_meta( $event, '_EventEndDate', true ) );
			$this->assertTecAgrees( $event );
		}
	}

	public function test_a_new_time_across_the_clock_change_reaches_tecs_tables(): void {
		$program = $this->make_full_program( array( 'recurrence_days' => array( 'monday' ) ) );
		$this->generate( $program, $this->weeks_across_clock_change( 'America/New_York' ) );

		$this->save_program(
			$program,
			array(
				'start_time' => '19:00',
				'end_time'   => '20:30',
			)
		);
		$this->commit_tec();

		$events = $this->events_of( $program );
		$this->assertNotEmpty( $events );
		$this->assertNotEquals( $this->utc_offset_hours( $events[0] ), $this->utc_offset_hours( end( $events ) ), 'the window crosses a clock change' );
		foreach ( $events as $event ) {
			$this->assertStringEndsWith( ' 19:00:00', get_post_meta( $event, '_EventStartDate', true ) );
			$this->assertUtcFromZone( $event, 'America/New_York' );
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
		$this->save_program(
			$program,
			array(
				'venue_id'   => 'new',
				'venue_name' => 'New Hall',
			)
		);

		$event = $this->events_of( $program )[0];
		$this->assertStringStartsWith( 'Renamed Program — ', get_the_title( $event ) );
		$this->assertSame( 'New Hall', tribe_get_venue( $event ) );
	}
}
