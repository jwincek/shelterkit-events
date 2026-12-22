<?php
/**
 * The Generate Events overview flags events on a program's own blackout
 * dates, not only the site-wide ones (#26).
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Tec;

use Shelter_Events\Core\Program_CPT;
use Shelter_Events_Admin;

final class GeneratePageTest extends TecTestCase {

	private function overview(): string {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		( new Shelter_Events_Admin() )->render_page();
		return (string) ob_get_clean();
	}

	/**
	 * The date of a program's second event, which is always upcoming.
	 */
	private function second_event_date( int $program ): string {
		$events = $this->events_of( $program );
		$this->assertGreaterThan( 1, count( $events ) );
		return substr( (string) get_post_meta( $events[1], '_EventStartDate', true ), 0, 10 );
	}

	/**
	 * Each upcoming event offers Cancel beside Replace, opening the
	 * confirmation on this page; a cancelled one offers neither (#2).
	 */
	public function test_upcoming_events_offer_cancel_until_cancelled(): void {
		$program = $this->make_full_program();
		$this->generate( $program, 3 );
		$events = $this->events_of( $program );

		$html = $this->overview();
		foreach ( $events as $event ) {
			$this->assertMatchesRegularExpression( '#<a href="[^"]*shelter_cancel=' . $event . '" class="shelter-cancel-action">#', $html );
		}

		\Shelter_Events\Core\Cancellation::cancel( $events[0], '' );
		$html = $this->overview();
		$this->assertStringNotContainsString( 'shelter_cancel=' . $events[0] . '"', $html );
		$this->assertStringContainsString( 'shelter_cancel=' . $events[1] . '"', $html );
		// Still editable, so its Event Status box can undo the cancellation.
		$this->assertStringContainsString( 'post.php?post=' . $events[0] . '&#038;action=edit', $html );
	}

	public function test_an_event_on_its_programs_blackout_date_is_flagged(): void {
		$program = $this->make_full_program();
		$this->generate( $program, 3 );
		$this->assertSame( 0, substr_count( $this->overview(), 'shelter-status--blackout' ) );

		Program_CPT::add_blackout_date( $program, $this->second_event_date( $program ) );

		$this->assertSame( 1, substr_count( $this->overview(), 'shelter-status--blackout' ) );
	}

	public function test_another_programs_blackout_date_is_not_flagged(): void {
		$program = $this->make_full_program();
		$this->generate( $program, 3 );
		$other = $this->make_full_program(
			array(),
			array(
				'post_name'  => 'other-program',
				'post_title' => 'Other Program',
			)
		);

		Program_CPT::add_blackout_date( $other, $this->second_event_date( $program ) );

		$this->assertSame( 0, substr_count( $this->overview(), 'shelter-status--blackout' ) );
	}

	public function test_a_site_wide_blackout_date_is_still_flagged(): void {
		$program = $this->make_full_program();
		$this->generate( $program, 3 );

		update_option( Shelter_Events_Admin::BLACKOUT_OPTION, array( $this->second_event_date( $program ) ) );

		$this->assertSame( 1, substr_count( $this->overview(), 'shelter-status--blackout' ) );
	}
}
