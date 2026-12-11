<?php
/**
 * Bootstrap for the WordPress integration suite.
 *
 * Loads the WordPress PHPUnit test library (installed by
 * bin/install-wp-tests.sh), then loads this plugin on `muplugins_loaded` so its
 * real post type, taxonomy, meta, abilities and REST routes are registered
 * against a genuine WordPress and database.
 *
 * The Events Calendar is NOT installed in the test environment, and the plugin
 * refuses to boot without it -- shelter_events_init() bails early when
 * Tribe__Events__Main is missing. A minimal stub satisfies that guard so the
 * plugin's own surface can be tested.
 *
 * The stub is deliberately empty. It makes the guard pass and nothing more, so
 * any test that strays into a code path genuinely calling The Events Calendar
 * (tribe_events(), tribe_venues(), tribe_organizers(), tribe_get_venue(),
 * tribe_get_cost()) fails loudly with an undefined-function error rather than
 * quietly asserting against a fake. Those paths are exercised with dry runs,
 * which stop before any TEC call.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

$_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $_tests_dir ) {
	$_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- WordPress is not loaded yet; STDERR is the only way to report this.
	fwrite(
		STDERR,
		"WordPress test library not found at {$_tests_dir}.\n" .
		"Run: bin/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] <wp-version>\n" .
		"Note the version must be explicit (e.g. 7.1) — 'latest' is not a tag in\n" .
		"the wordpress-develop repository the library is fetched from.\n" .
		"Or set WP_TESTS_DIR to an existing installation.\n"
	);
	exit( 1 );
}

// Composer autoload first so the polyfills the WP suite requires exist, then
// point the suite at them explicitly.
require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';
if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills' );
}

require_once $_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	function (): void {
		// See the file docblock: presence-only stub for the dependency guard.
		if ( ! class_exists( 'Tribe__Events__Main' ) ) {
			// phpcs:ignore Generic.Classes.DuplicateClassName.Found -- test double for an absent dependency.
			eval( 'class Tribe__Events__Main {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
		}

		require dirname( __DIR__, 2 ) . '/shelterkit-events.php';
	}
);

require $_tests_dir . '/includes/bootstrap.php';

// The shared base class, loaded after the WP suite so WP_UnitTestCase exists.
// PHPUnit loads test files alphabetically and does not autoload them, so a case
// extending this would otherwise fail before the file is ever reached.
require_once __DIR__ . '/EventsTestCase.php';
