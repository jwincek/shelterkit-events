<?php
/**
 * Who can reach the REST routes.
 *
 * The namespace deliberately mixes audiences: /programs and /upcoming are
 * public reads that the front-end block relies on, while /generate, /cancel and
 * /replace change state and must not be reachable by a visitor or a
 * subscriber. A permission_callback that regresses to __return_true on one of
 * the writers would not fail any other test in this suite.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use WP_REST_Request;
use WP_REST_Server;

final class RestPermissionsTest extends EventsTestCase {

	private WP_REST_Server $server;

	public function set_up(): void {
		parent::set_up();

		global $wp_rest_server;
		$this->server   = new WP_REST_Server();
		$wp_rest_server = $this->server;
		do_action( 'rest_api_init', $this->server );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Dispatch and return the status.
	 *
	 * Required params must be supplied even when the test only cares about
	 * authorisation: WordPress validates parameters BEFORE running the
	 * permission_callback, so a paramless POST to /cancel comes back 400
	 * (rest_missing_callback_param) without the gate ever being consulted. A
	 * test that asserted merely "not 200" would pass against that and prove
	 * nothing at all.
	 *
	 * @param array<string, mixed> $params Request parameters.
	 */
	private function dispatch( string $method, string $route, array $params = array() ): int {
		$request = new WP_REST_Request( $method, $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return $this->server->dispatch( $request )->get_status();
	}

	public function test_all_five_routes_are_registered(): void {
		$routes = $this->server->get_routes( 'shelter-events/v1' );

		foreach ( array( '/programs', '/upcoming', '/generate', '/cancel', '/replace' ) as $path ) {
			$this->assertArrayHasKey(
				'/shelter-events/v1' . $path,
				$routes,
				sprintf( 'Route %s is not registered.', $path )
			);
		}
	}

	/**
	 * /programs is dispatched for real because its handler touches only this
	 * plugin's own post type.
	 *
	 * /upcoming is not: its handler calls tribe_events(), which does not exist
	 * without The Events Calendar, so dispatching it here would test the
	 * absence of a dependency rather than the gate. Its public-ness is covered
	 * by test_only_the_two_read_routes_are_public, which reads the
	 * registration instead of invoking the callback.
	 */
	public function test_programs_is_readable_anonymously(): void {
		wp_set_current_user( 0 );

		$this->assertSame(
			200,
			$this->dispatch( 'GET', '/shelter-events/v1/programs' ),
			'/programs is a public read the front-end block depends on.'
		);
	}

	public function test_programs_returns_the_published_active_programs(): void {
		wp_set_current_user( 0 );
		$this->make_program(
			array(),
			array(
				'post_title' => 'Public Program',
				'post_name' => 'public-program',
			)
		);

		$response = $this->server->dispatch( new WP_REST_Request( 'GET', '/shelter-events/v1/programs' ) );

		$this->assertSame( 200, $response->get_status() );
		$slugs = array_column( (array) $response->get_data(), 'slug' );
		$this->assertContains( 'public-program', $slugs );
	}

	/**
	 * @dataProvider provide_state_changing_routes
	 */
	public function test_state_changing_routes_reject_anonymous_callers( string $route ): void {
		wp_set_current_user( 0 );

		$this->assertContains(
			$this->dispatch( 'POST', $route, self::required_params( $route ) ),
			array( 401, 403 ),
			sprintf( '%s accepted an unauthenticated POST.', $route )
		);
	}

	/**
	 * @dataProvider provide_state_changing_routes
	 */
	public function test_state_changing_routes_reject_subscribers( string $route ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->assertContains(
			$this->dispatch( 'POST', $route, self::required_params( $route ) ),
			array( 401, 403 ),
			sprintf( '%s accepted a POST from a subscriber.', $route )
		);
	}

	/**
	 * The minimum params each writer needs to get past validation and reach
	 * its permission_callback.
	 *
	 * @return array<string, mixed>
	 */
	private static function required_params( string $route ): array {
		return str_ends_with( $route, '/generate' ) ? array() : array( 'event_id' => 999999 );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provide_state_changing_routes(): array {
		return array(
			'generate' => array( '/shelter-events/v1/generate' ),
			'cancel'   => array( '/shelter-events/v1/cancel' ),
			'replace'  => array( '/shelter-events/v1/replace' ),
		);
	}

	/**
	 * Generation is the most privileged of the three: it is the only one gated
	 * on manage_options rather than edit_others_posts, so an editor -- who can
	 * cancel and replace -- must still not be able to trigger a full run.
	 */
	public function test_generate_is_refused_to_an_editor(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertContains(
			$this->dispatch( 'POST', '/shelter-events/v1/generate' ),
			array( 401, 403 ),
			'/generate is gated on manage_options and an editor does not have it.'
		);
	}

	public function test_an_editor_passes_the_permission_check_on_cancel(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		// Not 401/403: the request gets past permissions. It still fails on a
		// missing event_id, which is a 400 -- that is the point, the gate is
		// what is under test, not the handler.
		$this->assertNotContains(
			$this->dispatch( 'POST', '/shelter-events/v1/cancel', array( 'event_id' => 999999 ) ),
			array( 401, 403 ),
			'An editor has edit_others_posts and should clear the cancel gate.'
		);
	}

	/**
	 * A public route is a deliberate decision, so pin it: if one of these ever
	 * stops being __return_true, that should be a conscious change.
	 */
	public function test_only_the_two_read_routes_are_public(): void {
		$routes = $this->server->get_routes( 'shelter-events/v1' );
		$public = array();

		foreach ( $routes as $path => $handlers ) {
			foreach ( $handlers as $handler ) {
				if ( '__return_true' === ( $handler['permission_callback'] ?? null ) ) {
					$public[] = $path;
				}
			}
		}

		sort( $public );

		$this->assertSame(
			array( '/shelter-events/v1/programs', '/shelter-events/v1/upcoming' ),
			array_values( array_unique( $public ) )
		);
	}
}
