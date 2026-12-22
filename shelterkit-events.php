<?php
/**
 * Plugin Name: ShelterKit Events
 * Plugin URI: https://github.com/jwincek/shelterkit-events
 * Description: Manages recurring shelter events (BINGO, clinics, etc.) as a custom post type with a staff-friendly UI, generating The Events Calendar events automatically via WP-Cron.
 * Version: 2.3.1
 * Requires at least: 6.9
 * Requires PHP: 8.1
 * Requires Plugins: the-events-calendar
 * Author: Jerome Wincek
 * Author URI: https://github.com/jwincek
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: shelterkit-events
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ── Plugin constants ──────────────────────────────────────────────────────────
define( 'SHELTER_EVENTS_VERSION', '2.3.1' );
define( 'SHELTER_EVENTS_FILE', __FILE__ );
define( 'SHELTER_EVENTS_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHELTER_EVENTS_URL', plugin_dir_url( __FILE__ ) );

// ── Autoloader ────────────────────────────────────────────────────────────────
spl_autoload_register(
	function ( string $class_name ): void {
		// Namespaced: Shelter_Events\Core\Config → includes/core/class-config.php.
		if ( str_starts_with( $class_name, 'Shelter_Events\\' ) ) {
				$relative = substr( $class_name, strlen( 'Shelter_Events\\' ) );
				$parts    = explode( '\\', $relative );
				$name     = array_pop( $parts );
				$dir      = strtolower( implode( '/', $parts ) );
				$file     = SHELTER_EVENTS_DIR . 'includes/' . $dir . '/class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';
			if ( file_exists( $file ) ) {
				require_once $file;
				return;
			}
		}

		// Legacy flat classes: Shelter_Events_Admin → includes/class-shelter-events-admin.php.
		if ( str_starts_with( $class_name, 'Shelter_Events_' ) ) {
			$file = SHELTER_EVENTS_DIR . 'includes/class-' . strtolower( str_replace( '_', '-', $class_name ) ) . '.php';
			if ( file_exists( $file ) ) {
				require_once $file;
			}
		}
	}
);

// ── Activation ────────────────────────────────────────────────────────────────
register_activation_hook(
	__FILE__,
	function (): void {
		// Load config for schema defaults and generation settings.
		\Shelter_Events\Core\Config::init( SHELTER_EVENTS_DIR . 'config/' );

		// Register the CPT early so rewrite rules flush correctly.
		\Shelter_Events\Core\Program_CPT::register_post_type();
		\Shelter_Events\Core\Taxonomy_Registry::register_taxonomies();

		// Schedule generation only when The Events Calendar is active. The
		// `Requires Plugins` header enforces this on WP 6.5+; this guard covers
		// manual installs.
		//
		// Activation deliberately creates no content. The sample programs in
		// config/events.json are imported only when an administrator asks for
		// them, from Events → Generate Events.
		if ( class_exists( 'Tribe__Events__Main' ) ) {
			if ( ! wp_next_scheduled( 'shelter_events_generate_recurring' ) ) {
				wp_schedule_event( time(), 'daily', 'shelter_events_generate_recurring' );
			}
		}

		flush_rewrite_rules();
	}
);

// ── Deactivation ──────────────────────────────────────────────────────────────
register_deactivation_hook(
	__FILE__,
	function (): void {
		wp_clear_scheduled_hook( 'shelter_events_generate_recurring' );
		flush_rewrite_rules();
	}
);

// ── Initialization ────────────────────────────────────────────────────────────

/**
 * Bootstrap the plugin on plugins_loaded.
 *
 * Wires up the CPT, taxonomies, syncer, abilities, cron handler, admin
 * pages, blocks, REST routes, and front-end assets. Bails with an admin
 * notice when The Events Calendar is not active.
 */
function shelter_events_init(): void {
	// Bail early if The Events Calendar is not active.
	if ( ! class_exists( 'Tribe__Events__Main' ) ) {
		add_action(
			'admin_notices',
			function (): void {
				printf(
					'<div class="notice notice-error"><p>%s</p></div>',
					esc_html__( 'ShelterKit Events requires The Events Calendar plugin to be installed and activated.', 'shelterkit-events' )
				);
			}
		);
		return;
	}

	// 1. Load JSON config (schema defaults, generation settings, sample programs).
	\Shelter_Events\Core\Config::init( SHELTER_EVENTS_DIR . 'config/' );

	// 1a. Rewrite stored dedup hashes to the current format before anything can
	// generate. The cron, the Generate page and the REST and ability routes all
	// run after init, so an early init priority is ahead of every one.
	add_action( 'init', array( \Shelter_Events\Core\Hash_Migration::class, 'maybe_run' ), 5 );

	// 1b. Cancellation goes through The Events Calendar's event status (#21).
	// Convert events cancelled the pre-2.3.0 way once, after TEC registers its
	// post type, and mark cancelled events in TEC's iCal feed.
	add_action( 'init', array( \Shelter_Events\Core\Cancellation::class, 'maybe_migrate' ), 20 );

	// 1c. Programs link their venue and organizer by ID (#47). Link the ones
	// saved before 2.4.0 once, by name, before anything generates from them.
	add_action( 'init', array( \Shelter_Events\Core\Linked_Records::class, 'maybe_migrate' ), 20 );
	add_filter( 'tribe_ical_feed_item', array( \Shelter_Events\Core\Cancellation::class, 'filter_ical_item' ), 10, 2 );

	// 2. Register the shelter_program CPT and its metabox.
	\Shelter_Events\Core\Program_CPT::init();

	// 3. Register custom taxonomy for program categories.
	\Shelter_Events\Core\Taxonomy_Registry::init();

	// 3a. Event Syncer — propagates program changes to existing TEC events on save.
	\Shelter_Events\Core\Event_Syncer::init();

	// 3b. A trashed or deleted program takes its future events with it, and
	// restoring it brings them back (#11).
	\Shelter_Events\Core\Event_Trash::init();

	// 4. Register Abilities (WP 6.9+).
	if ( function_exists( 'wp_register_ability_category' ) ) {
		add_action(
			'wp_abilities_api_categories_init',
			function (): void {
				wp_register_ability_category(
					'shelter-events',
					array(
						'label'       => __( 'ShelterKit Events', 'shelterkit-events' ),
						'description' => __( 'Animal shelter event management operations.', 'shelterkit-events' ),
					)
				);
			}
		);
		add_action( 'wp_abilities_api_init', array( \Shelter_Events\Abilities\Provider::class, 'register' ) );
	}

	// 5. WP-Cron handler — generate upcoming recurring event instances.
	add_action( 'shelter_events_generate_recurring', array( \Shelter_Events\Core\Event_Generator::class, 'run' ) );

	// 6. Admin settings / generate page and help page.
	if ( is_admin() ) {
		new Shelter_Events_Admin();
		new Shelter_Events_Help();
	}

	// 7. Register blocks.
	new Shelter_Events_Blocks();

	// 7a. Appointment, age, capacity and contact on the single event page.
	Shelter_Events_Details::init();

	// 8. REST routes.
	add_action( 'rest_api_init', array( 'Shelter_Events_REST', 'register_routes' ) );

	// 9. Override TEC cost display for variable-pricing events.
	add_filter(
		'tribe_get_cost',
		function ( string $cost, ?int $post_id ) {
			if ( ! $post_id ) {
				return $cost;
			}
			$variable = get_post_meta( $post_id, '_shelter_variable_pricing', true );
			return ( 'yes' === $variable ) ? __( 'Varies', 'shelterkit-events' ) : $cost;
		},
		10,
		2
	);

	// 10. Front-end assets.
	add_action(
		'wp_enqueue_scripts',
		function (): void {
			if ( is_post_type_archive( 'tribe_events' ) || is_singular( 'tribe_events' ) ) {
				wp_enqueue_style(
					'shelter-events-front',
					SHELTER_EVENTS_URL . 'assets/css/front.css',
					array(),
					SHELTER_EVENTS_VERSION
				);
			}
		}
	);
}
add_action( 'plugins_loaded', 'shelter_events_init' );
