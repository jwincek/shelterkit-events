<?php
/**
 * Staff can cancel one generated event from the events list (#2).
 *
 * Cancelling existed only as an ability and a REST route; the only screen
 * route was Replace, leaving a stray draft. Cancel is a row action beside
 * Replace that asks first, takes the reason, and cancels through the
 * ability.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use RuntimeException;
use Shelter_Events\Core\Cancellation;
use Shelter_Events_Admin;
use WPDieException;

final class CancelActionTest extends EventsTestCase {

	/** Where the last redirect went. */
	private string $redirected_to = '';

	public function tear_down(): void {
		unset( $_GET['shelter_cancel'], $_GET['shelter_cancelled'], $_POST['event_id'], $_POST['reason'], $_POST['_wpnonce'], $_REQUEST['_wp_http_referer'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	private function editor(): int {
		$user = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $user );
		return $user;
	}

	/**
	 * A generated event starting in some days, in New York.
	 *
	 * @param string $when  Relative start, for strtotime().
	 * @param bool   $owned Whether the plugin generated it.
	 * @return int Event post ID.
	 */
	private function make_event( string $when = '+3 days', bool $owned = true ): int {
		$event = self::factory()->post->create(
			array(
				'post_type'   => 'tribe_events',
				'post_status' => 'publish',
				'post_title'  => 'BINGO — Tuesday',
			)
		);
		$start = ( new \DateTimeImmutable( $when, new \DateTimeZone( 'America/New_York' ) ) )->format( 'Y-m-d H:i:s' );
		update_post_meta( $event, '_EventStartDate', $start );
		update_post_meta( $event, '_EventEndDate', $start );
		update_post_meta( $event, '_EventTimezone', 'America/New_York' );
		if ( $owned ) {
			update_post_meta( $event, '_shelter_program_post_id', $this->make_program() );
			update_post_meta( $event, '_shelter_program_slug', 'test-program' );
		}
		return $event;
	}

	/**
	 * The row actions the events list would show for an event.
	 *
	 * @param int $event Event post ID.
	 * @return array<string, string>
	 */
	private function row_actions( int $event ): array {
		return ( new Shelter_Events_Admin() )->add_cancel_row_action( array(), get_post( $event ) );
	}

	/**
	 * What the cancel notice prints on a screen.
	 *
	 * @param string $screen Screen ID.
	 * @return string
	 */
	private function notice_on( string $screen ): string {
		set_current_screen( $screen );
		ob_start();
		( new Shelter_Events_Admin() )->print_cancel_notice();
		return (string) ob_get_clean();
	}

	/**
	 * Submit the cancel confirmation, stopping at the redirect.
	 *
	 * @param int    $event   Event post ID.
	 * @param string $reason  Reason, as the browser sends it.
	 * @param string $nonce   Nonce; a valid one when empty.
	 * @param string $referer The screen the form was on.
	 */
	private function submit( int $event, string $reason, string $nonce = '', string $referer = '' ): void {
		$_POST['event_id']            = (string) $event;
		$_POST['reason']              = wp_slash( $reason );
		$_POST['_wpnonce']            = '' !== $nonce ? $nonce : wp_create_nonce( 'shelter_cancel_event_' . $event );
		$_REQUEST['_wp_http_referer'] = '' !== $referer ? $referer : '/wp-admin/edit.php?post_type=tribe_events&paged=2&shelter_cancel=' . $event;
		$_SERVER['REQUEST_URI']       = '/wp-admin/admin-post.php';
		add_filter(
			'wp_redirect',
			function ( $location ) {
				$this->redirected_to = (string) $location;
				throw new RuntimeException( 'redirected' );
			}
		);

		try {
			( new Shelter_Events_Admin() )->handle_cancel_action();
			$this->fail( 'Cancel did not redirect.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'redirected', $e->getMessage() );
		}
	}

	public function test_an_upcoming_generated_event_gets_cancel_beside_replace(): void {
		$this->editor();
		$event = $this->make_event();

		$actions = $this->row_actions( $event );

		$this->assertArrayHasKey( 'shelter_cancel', $actions );
		$this->assertStringContainsString( 'shelter_cancel=' . $event, $actions['shelter_cancel'] );
		$this->assertStringContainsString( 'aria-label="Cancel “BINGO — Tuesday”"', $actions['shelter_cancel'] );
		$this->assertArrayHasKey( 'shelter_replace', ( new Shelter_Events_Admin() )->add_replace_row_action( array(), get_post( $event ) ) );
	}

	public function test_no_cancel_where_there_is_nothing_to_cancel(): void {
		$this->editor();

		$this->assertSame( array(), $this->row_actions( $this->make_event( '+3 days', false ) ), 'a hand-made event' );
		$this->assertSame( array(), $this->row_actions( $this->make_event( '-1 hour' ) ), 'an event under way' );

		$cancelled = $this->make_event();
		Cancellation::cancel( $cancelled, '' );
		$this->assertSame( array(), $this->row_actions( $cancelled ), 'a cancelled event' );

		$replaced = $this->make_event();
		update_post_meta( $replaced, '_shelter_replaced_by', $this->make_event() );
		$this->assertSame( array(), $this->row_actions( $replaced ), 'a replaced event' );
	}

	public function test_an_author_gets_no_cancel(): void {
		$event = $this->make_event();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		$this->assertSame( array(), $this->row_actions( $event ) );
	}

	public function test_cancel_asks_first_with_a_field_for_the_reason(): void {
		$this->editor();
		$event                  = $this->make_event();
		$_GET['shelter_cancel'] = (string) $event;
		$_SERVER['REQUEST_URI'] = '/wp-admin/edit.php?post_type=tribe_events&paged=2&shelter_cancel=' . $event;

		$html = $this->notice_on( 'edit-tribe_events' );

		$this->assertStringContainsString( 'Cancel “BINGO — Tuesday”?', $html );
		$this->assertStringContainsString( 'name="action" value="shelter_cancel_event"', $html );
		$this->assertStringContainsString( 'name="event_id" value="' . $event . '"', $html );
		$this->assertStringContainsString( 'name="_wpnonce"', $html );
		$this->assertStringContainsString( '<label for="shelter-cancel-reason">', $html );
		$this->assertStringContainsString( 'id="shelter-cancel-reason" name="reason"', $html );
		$this->assertMatchesRegularExpression( '#<a class="button" href="[^"]*paged=2[^"]*">Keep event</a>#', $html );
		$this->assertStringNotContainsString( 'shelter_cancel=' . $event . '">Keep event', $html );
		$this->assertFalse( Cancellation::is_cancelled( $event ), 'opening the confirmation cancelled the event' );
	}

	public function test_the_generate_page_asks_too_and_other_screens_do_not(): void {
		$this->editor();
		$_GET['shelter_cancel'] = (string) $this->make_event();

		$this->assertStringContainsString( 'shelter-cancel-confirm', $this->notice_on( 'events_page_shelter-events-generate' ) );
		$this->assertSame( '', $this->notice_on( 'dashboard' ) );
		$this->assertSame( '', $this->notice_on( 'edit-post' ) );
	}

	public function test_an_event_with_nothing_to_cancel_gets_a_warning_not_the_form(): void {
		$this->editor();
		$event                  = $this->make_event( '-1 hour' );
		$_GET['shelter_cancel'] = (string) $event;

		$html = $this->notice_on( 'edit-tribe_events' );

		$this->assertStringContainsString( 'can’t be cancelled here', $html );
		$this->assertStringNotContainsString( '<form', $html );
	}

	public function test_confirming_cancels_with_the_reason_and_returns_to_the_list(): void {
		$this->editor();
		$event = $this->make_event();

		$this->submit( $event, 'Snowed in — Kim\'s "party" moved' );

		$this->assertTrue( Cancellation::is_cancelled( $event ) );
		$this->assertSame( 'Snowed in — Kim\'s "party" moved', Cancellation::reason( $event ) );
		$this->assertSame( 'BINGO — Tuesday', get_post( $event )->post_title, 'the title changed' );
		$this->assertStringContainsString( 'paged=2', $this->redirected_to );
		$this->assertStringContainsString( 'shelter_cancelled=' . $event, $this->redirected_to );
		$this->assertStringNotContainsString( 'shelter_cancel=', $this->redirected_to );
	}

	public function test_a_reason_keeps_its_backslashes_through_the_form(): void {
		$this->editor();
		$event = $this->make_event();

		$this->submit( $event, 'Rain\snow' );

		$this->assertSame( 'Rain\snow', Cancellation::reason( $event ) );
	}

	public function test_no_reason_cancels_without_one(): void {
		$this->editor();
		$event = $this->make_event();

		$this->submit( $event, '' );

		$this->assertTrue( Cancellation::is_cancelled( $event ) );
		$this->assertSame( '', Cancellation::reason( $event ) );
	}

	public function test_confirming_twice_keeps_the_first_reason(): void {
		$this->editor();
		$event = $this->make_event();

		$this->submit( $event, 'Snowed in' );
		$this->submit( $event, 'Something else' );

		$this->assertSame( 'Snowed in', Cancellation::reason( $event ) );
	}

	public function test_the_notice_after_cancelling_names_the_event(): void {
		$this->editor();
		$event = $this->make_event();
		Cancellation::cancel( $event, '' );
		$_GET['shelter_cancelled'] = (string) $event;

		$html = $this->notice_on( 'edit-tribe_events' );

		$this->assertStringContainsString( 'notice-success', $html );
		$this->assertStringContainsString( '“BINGO — Tuesday” is cancelled.', $html );
	}

	public function test_a_bad_nonce_changes_nothing(): void {
		$this->editor();
		$event = $this->make_event();

		$this->expectException( WPDieException::class );
		try {
			$this->submit( $event, 'Snowed in', 'not-a-nonce' );
		} finally {
			$this->assertFalse( Cancellation::is_cancelled( $event ) );
		}
	}

	public function test_another_events_nonce_changes_nothing(): void {
		$this->editor();
		$event = $this->make_event();
		$other = $this->make_event();

		$this->expectException( WPDieException::class );
		try {
			$this->submit( $event, 'Snowed in', wp_create_nonce( 'shelter_cancel_event_' . $other ) );
		} finally {
			$this->assertFalse( Cancellation::is_cancelled( $event ) );
		}
	}

	public function test_an_author_cannot_cancel(): void {
		$event = $this->make_event();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		$this->expectException( WPDieException::class );
		try {
			$this->submit( $event, 'Snowed in' );
		} finally {
			$this->assertFalse( Cancellation::is_cancelled( $event ) );
		}
	}

	public function test_a_hand_made_event_is_not_cancelled_here(): void {
		$this->editor();
		$event = $this->make_event( '+3 days', false );

		$this->expectException( WPDieException::class );
		try {
			$this->submit( $event, 'Snowed in' );
		} finally {
			$this->assertFalse( Cancellation::is_cancelled( $event ) );
		}
	}
}
