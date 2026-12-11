<?php
/**
 * Generate Now keeps each admin's result to that admin (#26).
 *
 * The result was one transient for every user, so another admin opening the
 * page within five minutes saw someone else's run.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use RuntimeException;
use Shelter_Events_Admin;

final class GeneratePageTest extends EventsTestCase {

	public function tear_down(): void {
		unset( $_POST['shelter_generate_nonce'], $_POST['program'], $_POST['weeks'], $_POST['dry_run'] );
		parent::tear_down();
	}

	private function admin(): int {
		return self::factory()->user->create( array( 'role' => 'administrator' ) );
	}

	/**
	 * Submit Generate Now as the current user, stopping at the redirect.
	 *
	 * @param array<string, string> $fields Form fields besides the nonce.
	 */
	private function submit( array $fields ): void {
		foreach ( $fields as $name => $value ) {
			$_POST[ $name ] = $value;
		}
		$_POST['shelter_generate_nonce'] = wp_create_nonce( 'shelter_generate_events' );
		add_filter(
			'wp_redirect',
			static function () {
				throw new RuntimeException( 'redirected' );
			}
		);

		try {
			( new Shelter_Events_Admin() )->handle_generate_action();
			$this->fail( 'Generate Now did not redirect.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'redirected', $e->getMessage() );
		}
	}

	private function render_page( int $user ): string {
		wp_set_current_user( $user );
		ob_start();
		( new Shelter_Events_Admin() )->render_page();
		return (string) ob_get_clean();
	}

	public function test_the_result_is_kept_for_the_admin_who_ran_it(): void {
		$this->make_program( array(), array( 'post_name' => 'result-marker-program' ) );
		$runner = $this->admin();
		$other  = $this->admin();

		wp_set_current_user( $runner );
		$this->submit(
			array(
				'weeks'   => '2',
				'dry_run' => '1',
			)
		);

		$this->assertIsArray( get_transient( Shelter_Events_Admin::LAST_GENERATION . $runner ) );
		$this->assertFalse( get_transient( Shelter_Events_Admin::LAST_GENERATION . $other ) );

		$this->assertStringContainsString( 'Last Generation Results', $this->render_page( $runner ) );
		$this->assertStringNotContainsString( 'Last Generation Results', $this->render_page( $other ) );
	}

	public function test_a_huge_or_negative_weeks_value_is_capped(): void {
		$this->make_program( array( 'recurrence_days' => array( 'monday' ) ), array( 'post_name' => 'capped-program' ) );
		$runner = $this->admin();
		wp_set_current_user( $runner );

		$this->submit(
			array(
				'weeks'   => '520',
				'dry_run' => '1',
			)
		);
		$huge = get_transient( Shelter_Events_Admin::LAST_GENERATION . $runner );
		$this->assertLessThanOrEqual( 52, count( $huge['programs']['capped-program'] ) );
		$this->assertGreaterThan( 26, count( $huge['programs']['capped-program'] ) );

		$this->submit(
			array(
				'weeks'   => '-5',
				'dry_run' => '1',
			)
		);
		$negative = get_transient( Shelter_Events_Admin::LAST_GENERATION . $runner );
		$this->assertLessThanOrEqual( 1, count( $negative['programs']['capped-program'] ), '-5 weeks is one week, not five.' );
	}
}
