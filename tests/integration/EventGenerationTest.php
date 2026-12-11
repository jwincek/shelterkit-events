<?php
/**
 * Which dates generation picks, and which it skips.
 *
 * Every assertion here uses a dry run. That is not only for speed: creating a
 * real event calls into The Events Calendar, which is deliberately not
 * installed in the test environment, so a dry run is the whole of the
 * decision-making logic with none of the third-party dependency.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use Shelter_Events\Core\Event_Generator;
use Shelter_Events_Admin;

final class EventGenerationTest extends EventsTestCase {

	/**
	 * @param array<int, array<string, mixed>> $results
	 * @return string[]
	 */
	private function dates( array $results ): array {
		return array_column( $results, 'date' );
	}

	public function test_generates_only_the_programs_recurring_days(): void {
		$id      = $this->make_program( array( 'recurrence_days' => array( 'tuesday' ) ) );
		$results = Event_Generator::generate_for_program( $this->program_config( $id ), 4, true );

		$this->assertNotEmpty( $results, 'A weekly program over four weeks should yield dates.' );

		foreach ( $this->dates( $results ) as $date ) {
			$this->assertSame(
				'Tuesday',
				( new \DateTime( $date ) )->format( 'l' ),
				sprintf( '%s is not a Tuesday.', $date )
			);
		}
	}

	public function test_generates_every_listed_day(): void {
		$id      = $this->make_program( array( 'recurrence_days' => array( 'tuesday', 'saturday' ) ) );
		$results = Event_Generator::generate_for_program( $this->program_config( $id ), 4, true );

		$days = array_unique(
			array_map(
				static fn( string $d ): string => ( new \DateTime( $d ) )->format( 'l' ),
				$this->dates( $results )
			)
		);
		sort( $days );

		$this->assertSame( array( 'Saturday', 'Tuesday' ), $days );
	}

	public function test_the_window_is_bounded_by_the_weeks_argument(): void {
		$id = $this->make_program( array( 'recurrence_days' => array( 'monday' ) ) );

		$two   = Event_Generator::generate_for_program( $this->program_config( $id ), 2, true );
		$eight = Event_Generator::generate_for_program( $this->program_config( $id ), 8, true );

		$this->assertLessThan( count( $eight ), count( $two ) );

		$horizon = ( new \DateTime( 'today' ) )->add( new \DateInterval( 'P2W' ) );
		foreach ( $this->dates( $two ) as $date ) {
			$this->assertLessThanOrEqual( $horizon, new \DateTime( $date ) );
		}
	}

	public function test_no_dates_fall_in_the_past(): void {
		$id      = $this->make_program( array( 'recurrence_days' => array( 'monday', 'friday' ) ) );
		$results = Event_Generator::generate_for_program( $this->program_config( $id ), 4, true );

		$today = new \DateTime( 'today' );
		foreach ( $this->dates( $results ) as $date ) {
			$this->assertGreaterThanOrEqual( $today, new \DateTime( $date ) );
		}
	}

	public function test_the_window_is_capped_at_52_weeks(): void {
		$id     = $this->make_program( array( 'recurrence_days' => array( 'monday' ) ) );
		$config = $this->program_config( $id );

		$capped = $this->dates( Event_Generator::generate_for_program( $config, Event_Generator::MAX_WEEKS, true ) );
		$this->assertGreaterThan( 26, count( $capped ) );
		$this->assertSame( $capped, $this->dates( Event_Generator::generate_for_program( $config, 520, true ) ) );
		$this->assertSame(
			$this->dates( Event_Generator::generate_for_program( $config, 1, true ) ),
			$this->dates( Event_Generator::generate_for_program( $config, -5, true ) ),
			'Fewer than one week means one week.'
		);
	}

	/**
	 * A fixed-offset zone where it is now between noon and 1 pm, so today's
	 * 1 am occurrence is over and its 10 pm one is not, whenever this runs.
	 */
	private function zone_near_noon(): string {
		$offset = 12 - (int) gmdate( 'G' );
		if ( 0 === $offset ) {
			return 'UTC';
		}
		// Etc/GMT signs are inverted: Etc/GMT-5 is UTC+5.
		return $offset > 0 ? 'Etc/GMT-' . $offset : 'Etc/GMT+' . abs( $offset );
	}

	/**
	 * Today's dates generated for a program that runs today, at these times,
	 * in a zone where it is about noon.
	 *
	 * @return string[]
	 */
	private function today_generated( string $start, string $end ): array {
		$zone  = $this->zone_near_noon();
		$today = new \DateTimeImmutable( 'now', new \DateTimeZone( $zone ) );
		$id    = $this->make_program(
			array(
				'recurrence_days' => array( strtolower( $today->format( 'l' ) ) ),
				'start_time'      => $start,
				'end_time'        => $end,
			)
		);

		$config                           = $this->program_config( $id );
		$config['recurrence']['timezone'] = $zone;

		return array_values( array_intersect( $this->dates( Event_Generator::generate_for_program( $config, 1, true ) ), array( $today->format( 'Y-m-d' ) ) ) );
	}

	public function test_an_occurrence_already_over_today_is_skipped(): void {
		$this->assertSame( array(), $this->today_generated( '01:00', '02:00' ) );
	}

	public function test_an_occurrence_later_today_is_generated(): void {
		$this->assertCount( 1, $this->today_generated( '22:00', '23:00' ) );
	}

	public function test_an_occurrence_still_running_is_generated(): void {
		$this->assertCount( 1, $this->today_generated( '06:00', '18:00' ) );
	}

	public function test_global_blackout_dates_are_skipped(): void {
		$id = $this->make_program( array( 'recurrence_days' => array( 'monday' ) ) );

		$before = $this->dates( Event_Generator::generate_for_program( $this->program_config( $id ), 6, true ) );
		$this->assertNotEmpty( $before );

		$victim = $before[0];
		update_option( Shelter_Events_Admin::BLACKOUT_OPTION, array( $victim ) );

		$after = $this->dates( Event_Generator::generate_for_program( $this->program_config( $id ), 6, true ) );

		$this->assertNotContains( $victim, $after );
		$this->assertSame( count( $before ) - 1, count( $after ) );
	}

	public function test_per_program_blackout_dates_are_skipped(): void {
		$id = $this->make_program( array( 'recurrence_days' => array( 'monday' ) ) );

		$before = $this->dates( Event_Generator::generate_for_program( $this->program_config( $id ), 6, true ) );
		$victim = $before[0];

		// Stored the way a real save stores it: a newline-joined string.
		// ProgramMetaTest covers the array shape, which the registered
		// sanitizer joins into this one.
		update_post_meta( $id, self::META_PREFIX . 'blackout_dates', $victim );

		$after = $this->dates( Event_Generator::generate_for_program( $this->program_config( $id ), 6, true ) );

		$this->assertNotContains( $victim, $after );
	}

	/**
	 * The dedup check is what makes re-running generation safe. An occurrence
	 * whose hash is already on a post must not be offered again.
	 */
	public function test_an_occurrence_that_already_exists_is_not_regenerated(): void {
		$id     = $this->make_program( array( 'recurrence_days' => array( 'monday' ) ) );
		$before = $this->dates( Event_Generator::generate_for_program( $this->program_config( $id ), 6, true ) );
		$this->assertNotEmpty( $before );

		$taken = $before[0];
		$event = self::factory()->post->create(
			array(
				'post_type' => 'post',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $event, '_shelter_generated_hash', Event_Generator::make_hash( $id, $taken ) );

		$after = $this->dates( Event_Generator::generate_for_program( $this->program_config( $id ), 6, true ) );

		$this->assertNotContains( $taken, $after );
		$this->assertSame( count( $before ) - 1, count( $after ) );
	}

	public function test_a_dry_run_creates_nothing(): void {
		$id     = $this->make_program( array( 'recurrence_days' => array( 'monday' ) ) );
		$before = wp_count_posts( 'post' )->publish;

		Event_Generator::generate_for_program( $this->program_config( $id ), 6, true );

		$this->assertSame( $before, wp_count_posts( 'post' )->publish );
	}

	public function test_dry_run_rows_carry_a_date_hash_and_title(): void {
		$id      = $this->make_program( array( 'recurrence_days' => array( 'monday' ) ), array( 'post_title' => 'BINGO Night' ) );
		$results = Event_Generator::generate_for_program( $this->program_config( $id ), 2, true );

		$this->assertNotEmpty( $results );
		$row = $results[0];

		$this->assertArrayHasKey( 'date', $row );
		$this->assertArrayHasKey( 'hash', $row );
		$this->assertArrayHasKey( 'title', $row );
		$this->assertStringStartsWith( 'BINGO Night — ', $row['title'] );
		$this->assertSame( Event_Generator::make_hash( $id, $row['date'] ), $row['hash'] );
	}

	/**
	 * An inactive program is not "generate nothing" -- it is excluded from the
	 * active list entirely, so it never reaches the generator.
	 */
	public function test_an_inactive_program_is_not_returned_as_active(): void {
		$id = $this->make_program( array( 'active' => 'no' ) );

		$this->assertArrayNotHasKey( $id, \Shelter_Events\Core\Program_CPT::get_active_programs() );
	}

	public function test_a_program_with_no_recurring_days_is_not_returned_as_active(): void {
		$id = $this->make_program( array( 'recurrence_days' => array() ) );

		$this->assertArrayNotHasKey( $id, \Shelter_Events\Core\Program_CPT::get_active_programs() );
	}

	public function test_a_draft_program_is_not_returned_as_active(): void {
		$id = $this->make_program( array(), array( 'post_status' => 'draft' ) );

		$this->assertArrayNotHasKey( $id, \Shelter_Events\Core\Program_CPT::get_active_programs() );
	}
}
