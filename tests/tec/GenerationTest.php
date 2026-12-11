<?php
/**
 * Generation creates real Events Calendar events (#4).
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Tec;

use Shelter_Events\Core\Event_Generator;

final class GenerationTest extends TecTestCase {

	public function test_events_are_created_on_the_programs_days(): void {
		$program = $this->make_full_program();

		$this->generate( $program );

		$expected = $this->expected_dates( array( 'monday', 'thursday' ) );
		$events   = $this->events_of( $program );
		$this->assertCount( count( $expected ), $events );

		foreach ( $events as $i => $event ) {
			$date = $expected[ $i ];
			$this->assertSame( 'publish', get_post_status( $event ) );
			$this->assertSame( $date . ' 18:00:00', get_post_meta( $event, '_EventStartDate', true ) );
			$this->assertSame( $date . ' 21:00:00', get_post_meta( $event, '_EventEndDate', true ) );
			$this->assertSame( 'America/New_York', get_post_meta( $event, '_EventTimezone', true ) );
			$this->assertSame( Event_Generator::make_hash( $program, $date ), get_post_meta( $event, '_shelter_generated_hash', true ) );
			$this->assertTecAgrees( $event );
		}
	}

	public function test_events_carry_the_venue_organizer_and_cost(): void {
		$program = $this->make_full_program();

		$this->generate( $program );
		$event = $this->events_of( $program )[0];

		$this->assertSame( 'Test Hall', tribe_get_venue( $event ) );
		$this->assertSame( 'Example Shelter', tribe_get_organizer( $event ) );
		$this->assertSame( '5', tribe_get_cost( $event ) );
		$this->assertSame( 'clinic@example.org', get_post_meta( $event, '_shelter_contact_email', true ) );
	}

	public function test_a_second_run_creates_nothing(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$before = $this->events_of( $program );

		$this->assertSame( array(), $this->generate( $program ) );
		$this->assertSame( $before, $this->events_of( $program ) );
	}

	public function test_programs_sharing_a_venue_share_one_venue_post(): void {
		$first  = $this->make_full_program();
		$second = $this->make_full_program( array(), array( 'post_name' => 'second-program' ) );

		$this->generate( $first );
		$this->generate( $second );

		$this->assertSame( 1, tribe_venues()->where( 'title', 'Test Hall' )->count() );
		$this->assertSame(
			(int) get_post_meta( $this->events_of( $first )[0], '_EventVenueID', true ),
			(int) get_post_meta( $this->events_of( $second )[0], '_EventVenueID', true )
		);
	}

	/**
	 * The daily run has no user; TEC's create API dropped terms without one (#19).
	 */
	public function test_events_made_with_no_user_get_tags_and_a_category(): void {
		wp_set_current_user( 0 );
		$program = $this->make_full_program( array( 'tags' => 'bingo, fundraiser' ) );
		$term    = self::factory()->term->create(
			array(
				'taxonomy' => 'shelter_program_cat',
				'name'     => 'Fundraiser Nights',
				'slug'     => 'fundraiser-nights',
			)
		);
		wp_set_object_terms( $program, $term, 'shelter_program_cat' );

		$this->generate( $program );

		$events = $this->events_of( $program );
		$this->assertCount( count( $this->expected_dates( array( 'monday', 'thursday' ) ) ), $events );
		foreach ( $events as $event ) {
			$this->assertEqualsCanonicalizing( array( 'bingo', 'fundraiser' ), wp_get_post_terms( $event, 'post_tag', array( 'fields' => 'names' ) ) );
			$this->assertSame( array( 'Fundraiser Nights' ), wp_get_post_terms( $event, 'tribe_events_cat', array( 'fields' => 'names' ) ) );
		}
	}

	public function test_events_use_the_programs_time_zone(): void {
		$program = $this->make_full_program( array( 'timezone' => 'America/Los_Angeles' ) );

		$this->generate( $program );

		$events = $this->events_of( $program );
		$this->assertCount( count( $this->expected_dates( array( 'monday', 'thursday' ), 2, 'America/Los_Angeles' ) ), $events );
		foreach ( $events as $event ) {
			$this->assertStringEndsWith( ' 18:00:00', get_post_meta( $event, '_EventStartDate', true ) );
			$this->assertUtcFromZone( $event, 'America/Los_Angeles' );
			$this->assertTecAgrees( $event );
		}
	}

	public function test_a_blank_time_zone_means_the_sites(): void {
		update_option( 'timezone_string', 'America/Chicago' );
		$program = $this->make_full_program( array( 'timezone' => '' ) );

		$this->generate( $program );

		$events = $this->events_of( $program );
		$this->assertCount( count( $this->expected_dates( array( 'monday', 'thursday' ), 2, 'America/Chicago' ) ), $events );
		foreach ( $events as $event ) {
			$this->assertUtcFromZone( $event, 'America/Chicago' );
			$this->assertTecAgrees( $event );
		}
	}

	public function test_a_program_past_midnight_ends_the_next_day(): void {
		$program = $this->make_full_program(
			array(
				'start_time' => '22:00',
				'end_time'   => '01:00',
			)
		);

		$this->generate( $program );

		$events = $this->events_of( $program );
		$this->assertCount( count( $this->expected_dates( array( 'monday', 'thursday' ) ) ), $events );
		foreach ( $events as $event ) {
			$start = substr( (string) get_post_meta( $event, '_EventStartDate', true ), 0, 10 );
			$next  = gmdate( 'Y-m-d', strtotime( $start . ' +1 day' ) );
			$this->assertSame( $next . ' 01:00:00', get_post_meta( $event, '_EventEndDate', true ) );
			$this->assertSame( '10800', (string) get_post_meta( $event, '_EventDuration', true ) );
			$this->assertTecAgrees( $event );
		}
	}

	public function test_times_follow_the_clock_change(): void {
		$program = $this->make_full_program( array( 'recurrence_days' => array( 'monday' ) ) );

		$weeks = $this->weeks_across_clock_change( 'America/New_York' );

		$this->generate( $program, $weeks );

		$events = $this->events_of( $program );
		$this->assertCount( count( $this->expected_dates( array( 'monday' ), $weeks ) ), $events );
		$this->assertNotEquals( $this->utc_offset_hours( $events[0] ), $this->utc_offset_hours( end( $events ) ), 'the window crosses a clock change' );
		foreach ( $events as $event ) {
			$this->assertStringEndsWith( ' 18:00:00', get_post_meta( $event, '_EventStartDate', true ) );
			$this->assertUtcFromZone( $event, 'America/New_York' );
			$this->assertTecAgrees( $event );
		}
	}

	public function test_variable_pricing_shows_as_varies(): void {
		$program = $this->make_full_program( array( 'variable_pricing' => 'yes' ) );

		$this->generate( $program );

		$this->assertSame( 'Varies', tribe_get_cost( $this->events_of( $program )[0] ) );
	}
}
