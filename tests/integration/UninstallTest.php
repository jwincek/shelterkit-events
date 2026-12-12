<?php
/**
 * Deleting the plugin, run for real (#26).
 *
 * uninstall.php runs with the plugin not loaded, so the program-category
 * taxonomy isn't registered while it works. The suite keeps it registered for
 * the whole run, so run_uninstall() takes it away for the duration.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use Shelter_Events\Core\Taxonomy_Registry;
use Shelter_Events_Admin;

final class UninstallTest extends EventsTestCase {

	private const TAXONOMY = 'shelter_program_cat';

	/**
	 * Run uninstall.php as WordPress does, then restore the registration.
	 */
	private function run_uninstall(): void {
		defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', 'shelterkit-events/shelterkit-events.php' );
		unregister_taxonomy( self::TAXONOMY );

		try {
			// The file declares the function and calls it; it loads only once.
			if ( function_exists( 'shelter_events_uninstall_site' ) ) {
				shelter_events_uninstall_site();
			} else {
				require SHELTER_EVENTS_DIR . 'uninstall.php';
			}
		} finally {
			// Uninstall leaves a flat stub registered; put the real one back.
			unregister_taxonomy( self::TAXONOMY );
			Taxonomy_Registry::register_taxonomies();
			// A real uninstall ends the request; drop what this one cached.
			wp_cache_flush();
		}
	}

	public function test_opting_in_removes_every_plugin_option(): void {
		global $wpdb;
		update_option( Shelter_Events_Admin::DELETE_DATA_OPTION, true );
		update_option( Taxonomy_Registry::REWRITE_OPTION, Taxonomy_Registry::REWRITE_VERSION );

		$this->run_uninstall();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- asserting on raw option rows.
		$left = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'shelter_events_' ) . '%' ) );
		$this->assertSame( array(), $left );
	}

	public function test_opting_in_removes_the_category_hierarchy_cache(): void {
		update_option( Shelter_Events_Admin::DELETE_DATA_OPTION, true );
		$parent = wp_insert_term( 'Uninstall Parent', self::TAXONOMY );
		wp_insert_term( 'Uninstall Child', self::TAXONOMY, array( 'parent' => $parent['term_id'] ) );
		_get_term_hierarchy( self::TAXONOMY );
		$this->assertNotFalse( get_option( self::TAXONOMY . '_children' ), 'WordPress should have cached the hierarchy.' );

		$this->run_uninstall();

		$this->assertFalse( get_option( self::TAXONOMY . '_children' ) );
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		$this->assertSame( array(), $terms );
		$this->assertTrue( is_taxonomy_hierarchical( self::TAXONOMY ), 'The real registration should be back.' );
	}

	public function test_every_users_generation_result_is_removed(): void {
		$first  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$second = self::factory()->user->create( array( 'role' => 'administrator' ) );
		set_transient( Shelter_Events_Admin::LAST_GENERATION . $first, array( 'programs' => array() ), 300 );
		set_transient( Shelter_Events_Admin::LAST_GENERATION . $second, array( 'programs' => array() ), 300 );

		$this->run_uninstall();

		$this->assertFalse( get_transient( Shelter_Events_Admin::LAST_GENERATION . $first ) );
		$this->assertFalse( get_transient( Shelter_Events_Admin::LAST_GENERATION . $second ) );
	}
}
