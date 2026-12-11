<?php
/**
 * A permanently deleted generated event stays deleted (#20).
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
use Shelter_Events\Core\Program_CPT;

final class DeletedEventTest extends EventsTestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'America/New_York' );
	}

	public function test_deleting_an_event_blacks_out_its_date_so_it_is_not_generated_again(): void {
		$program = $this->make_program();
		$date    = $this->day( 'monday next week' );
		$event   = $this->make_event( $program, $date );

		wp_delete_post( $event, true );

		$this->assertSame( array( $date ), $this->blackouts( $program ) );
		$planned = wp_list_pluck( Event_Generator::generate_for_program( $this->program_config( $program ), 3, true ), 'date' );
		$this->assertNotContains( $date, $planned );
	}

	public function test_emptying_the_trash_of_an_event_staff_trashed_does_the_same(): void {
		$program = $this->make_program();
		$date    = $this->day( 'monday next week' );
		$event   = $this->make_event( $program, $date );
		wp_trash_post( $event );

		wp_delete_post( $event, true );

		$this->assertSame( array( $date ), $this->blackouts( $program ) );
	}

	public function test_a_moved_event_blacks_out_the_date_it_was_generated_for(): void {
		$program = $this->make_program();
		$date    = $this->day( 'monday next week' );
		$event   = $this->make_event( $program, $date );
		update_post_meta( $event, '_EventStartDate', $this->day( 'wednesday next week' ) . ' 18:00:00' );

		wp_delete_post( $event, true );

		$this->assertSame( array( $date ), $this->blackouts( $program ) );
	}

	public function test_dates_are_added_in_order_and_once(): void {
		$program = $this->make_program( array( 'blackout_dates' => $this->day( 'monday +3 weeks' ) ) );
		$second  = $this->day( 'monday +2 weeks' );
		$first   = $this->day( 'monday next week' );

		wp_delete_post( $this->make_event( $program, $second ), true );
		wp_delete_post( $this->make_event( $program, $first ), true );
		wp_delete_post( $this->make_event( $program, $first ), true );

		$this->assertSame( array( $first, $second, $this->day( 'monday +3 weeks' ) ), $this->blackouts( $program ) );
	}

	/**
	 * @dataProvider provide_nothing_is_added
	 *
	 * @param string $scenario Which event to delete.
	 */
	public function test_nothing_is_added_for( string $scenario ): void {
		$program = $this->make_program();
		$event   = $this->make_event( $program, $this->day( 'monday next week' ) );

		switch ( $scenario ) {
			case 'a past event':
				$past = $this->day( 'monday last week' );
				update_post_meta( $event, '_EventStartDate', $past . ' 18:00:00' );
				update_post_meta( $event, '_shelter_generated_hash', Event_Generator::make_hash( $program, $past ) );
				break;
			case 'a day the program no longer runs':
				update_post_meta( $program, '_shelter_prog_recurrence_days', array( 'thursday' ) );
				break;
			case 'an event the plugin trashed for its schedule':
				update_post_meta( $event, Event_Trash::TRASHED_BY, Event_Trash::BY_SCHEDULE );
				break;
			case 'an event the plugin trashed with its program':
				update_post_meta( $event, Event_Trash::TRASHED_BY, Event_Trash::BY_PROGRAM );
				break;
			case 'a program in the trash':
				wp_trash_post( $program );
				break;
			case 'a global blackout date':
				update_option( \Shelter_Events_Admin::BLACKOUT_OPTION, array( $this->day( 'monday next week' ) ) );
				break;
			case 'an event that was not generated':
				delete_post_meta( $event, '_shelter_generated_hash' );
				break;
		}

		wp_delete_post( $event, true );

		$this->assertSame( array(), $this->blackouts( $program ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provide_nothing_is_added(): array {
		$scenarios = array(
			'a past event',
			'a day the program no longer runs',
			'an event the plugin trashed for its schedule',
			'an event the plugin trashed with its program',
			'a program in the trash',
			'a global blackout date',
			'an event that was not generated',
		);
		return array_combine( $scenarios, array_map( fn( $c ) => array( $c ), $scenarios ) );
	}

	public function test_the_person_who_deleted_it_is_told_once(): void {
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $editor );
		$program = $this->make_program( array(), array( 'post_title' => 'Feline Clinic' ) );
		$date    = $this->day( 'monday next week' );

		wp_delete_post( $this->make_event( $program, $date ), true );

		$first = $this->notices();
		$this->assertStringContainsString( wp_date( get_option( 'date_format' ), strtotime( $date . ' 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) ), $first );
		$this->assertStringContainsString( 'blackout dates of “Feline Clinic”', $first );
		$this->assertStringContainsString( esc_url( get_edit_post_link( $program ) ), $first );
		$this->assertStringNotContainsString( 'Feline Clinic', $this->notices(), 'shown once' );
	}

	public function test_no_one_is_told_when_the_trash_empties_by_itself(): void {
		wp_set_current_user( 0 );
		$program = $this->make_program();
		wp_delete_post( $this->make_event( $program, $this->day( 'monday next week' ) ), true );

		$this->assertCount( 1, $this->blackouts( $program ) );
		$this->assertSame( '', $this->notices() );
	}

	/**
	 * The program's blackout dates.
	 *
	 * @param int $program Program post ID.
	 * @return string[]
	 */
	private function blackouts( int $program ): array {
		return Program_CPT::parse_blackout_dates( Program_CPT::get_all_meta( $program )['blackout_dates'] );
	}

	/**
	 * What admin_notices prints for the current user.
	 *
	 * @return string
	 */
	private function notices(): string {
		ob_start();
		Event_Trash::print_blackout_notice();
		return (string) ob_get_clean();
	}

	/**
	 * A generated event for a program, on its generated date.
	 *
	 * @param int    $program Program post ID.
	 * @param string $ymd     Date.
	 * @return int
	 */
	private function make_event( int $program, string $ymd ): int {
		$event = self::factory()->post->create(
			array(
				'post_type'   => 'tribe_events',
				'post_status' => 'publish',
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
