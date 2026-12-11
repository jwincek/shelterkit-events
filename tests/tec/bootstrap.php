<?php
/**
 * Bootstrap for the suite that runs against The Events Calendar (#4).
 *
 * The integration suite stubs The Events Calendar out, so every path that
 * creates, queries or updates an event goes untested there. This suite loads
 * a real copy instead: TEC_DIR must point at an unpacked the-events-calendar
 * plugin. CI downloads the version pinned in .github/workflows/ci.yml; locally,
 * any site's copy will do:
 *
 *   TEC_DIR=/path/to/wp-content/plugins/the-events-calendar composer test:tec
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

$_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $_tests_dir ) {
	$_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

$_tec_dir = realpath( (string) getenv( 'TEC_DIR' ) );
if ( ! $_tec_dir || ! file_exists( $_tec_dir . '/the-events-calendar.php' ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- WordPress is not loaded yet; STDERR is the only way to report this.
	fwrite(
		STDERR,
		"The Events Calendar not found. Set TEC_DIR to an unpacked the-events-calendar\n" .
		"plugin directory, e.g. TEC_DIR=/path/to/wp-content/plugins/the-events-calendar.\n"
	);
	exit( 1 );
}

if ( ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- WordPress is not loaded yet; STDERR is the only way to report this.
	fwrite( STDERR, "WordPress test library not found at {$_tests_dir}. See tests/integration/bootstrap.php.\n" );
	exit( 1 );
}

// TEC's bundled libraries raise "implicitly nullable" deprecations on PHP 8.4
// as their files load. They are TEC's to fix; hide only those, so a
// deprecation from anywhere else still shows.
set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- scoped to TEC's own files.
	static function ( int $errno, string $errstr, string $errfile ) use ( $_tec_dir ): bool {
		unset( $errstr );
		return E_DEPRECATED === $errno && str_starts_with( $errfile, $_tec_dir . '/' );
	},
	E_DEPRECATED
);

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';
if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills' );
}
require_once $_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	function () use ( $_tec_dir ): void {
		require $_tec_dir . '/the-events-calendar.php';
		require dirname( __DIR__, 2 ) . '/shelterkit-events.php';
	}
);

// TEC keeps events in its own tables as well as post meta, and its queries
// read the tables. Build them here, before any test starts: inside a test,
// WP_UnitTestCase turns CREATE TABLE into CREATE TEMPORARY TABLE.
tests_add_filter(
	'init',
	static function (): void {
		\TEC\Events\Custom_Tables\V1\Activation::activate();
	},
	1000
);

require $_tests_dir . '/includes/bootstrap.php';

require_once dirname( __DIR__ ) . '/integration/EventsTestCase.php';
require_once __DIR__ . '/TecTestCase.php';
