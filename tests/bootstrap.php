<?php
/**
 * Bootstrap for the unit suite.
 *
 * These tests run without WordPress and without a database, so they cover only
 * the logic that genuinely has no WordPress in it: date parsing and the dedup
 * hash. Everything else -- generation, the importer, abilities, REST -- needs a
 * real WordPress and lives in tests/integration.
 *
 * The plugin's own classes are loaded directly rather than through its
 * autoloader, which is registered by the main plugin file and would pull in
 * WordPress.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

// Every class file starts with a `defined( 'ABSPATH' ) || exit;` guard, so
// without this the first require below would end the run, with exit code 0 and
// no tests. WordPress defines ABSPATH itself in the integration and tec suites.
defined( 'ABSPATH' ) || define( 'ABSPATH', dirname( __DIR__ ) . '/' );

// SHELTER_EVENTS_DIR is normally defined by the main plugin file. Some class
// files reference it inside methods the unit suite does not call, but defining
// it keeps a stray reference from fatalling.
if ( ! defined( 'SHELTER_EVENTS_DIR' ) ) {
	define( 'SHELTER_EVENTS_DIR', dirname( __DIR__ ) . '/' );
}

require_once dirname( __DIR__ ) . '/includes/core/class-program-cpt.php';
require_once dirname( __DIR__ ) . '/includes/core/class-event-generator.php';
require_once dirname( __DIR__ ) . '/includes/core/class-hash-migration.php';
