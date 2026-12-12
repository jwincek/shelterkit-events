<?php
/**
 * Program categories are admin-only (#42).
 *
 * They tag programs and are copied onto events, and visitors browse events by
 * The Events Calendar's own categories. As a public taxonomy they had archives
 * at /shelter-program/<slug>/ that search engines and sitemaps picked up and
 * that repeated the calendar's category pages.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use Shelter_Events\Core\Program_CPT;
use Shelter_Events\Core\Taxonomy_Registry;
use WP_REST_Request;
use WP_REST_Server;

final class ProgramCategoryVisibilityTest extends EventsTestCase {

	private const TAXONOMY = 'shelter_program_cat';

	/**
	 * A rule as 2.3.0 and earlier registered it.
	 */
	private const STALE_RULE = 'shelter-program/(.+?)/?$';

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		$this->set_permalink_structure( '' );
		parent::tear_down();
	}

	public function test_program_categories_have_no_public_side(): void {
		$taxonomy = get_taxonomy( self::TAXONOMY );

		$this->assertNotFalse( $taxonomy );
		$this->assertFalse( $taxonomy->public );
		$this->assertFalse( $taxonomy->publicly_queryable );
		$this->assertFalse( $taxonomy->query_var );
		$this->assertFalse( $taxonomy->rewrite );
		$this->assertFalse( $taxonomy->show_in_nav_menus );
		$this->assertFalse( $taxonomy->show_tagcloud );
		$this->assertFalse( is_taxonomy_viewable( self::TAXONOMY ) );
	}

	public function test_staff_still_manage_them_in_the_admin_and_the_editor(): void {
		$taxonomy = get_taxonomy( self::TAXONOMY );

		$this->assertNotFalse( $taxonomy );
		$this->assertTrue( $taxonomy->show_ui, 'Events → Program Categories needs show_ui.' );
		$this->assertTrue( (bool) $taxonomy->show_in_menu );
		$this->assertTrue( $taxonomy->show_in_rest, "The editor's category panel goes through the REST API." );
		$this->assertTrue( $taxonomy->show_admin_column );
		$this->assertContains( 'tribe_events', $taxonomy->object_type );
		$this->assertContains( Program_CPT::POST_TYPE, $taxonomy->object_type );
	}

	public function test_the_rest_terms_route_still_answers_the_editor(): void {
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
		wp_insert_term( 'Visibility Check', self::TAXONOMY );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$request = new WP_REST_Request( 'GET', '/wp/v2/' . self::TAXONOMY );
		$request->set_param( 'context', 'edit' );
		$request->set_param( 'hide_empty', false );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertContains( 'Visibility Check', wp_list_pluck( $response->get_data(), 'name' ) );
	}

	public function test_a_request_for_a_category_archive_is_not_an_archive(): void {
		$term = wp_insert_term( 'Archive Check', self::TAXONOMY );
		$this->assertIsArray( $term );

		$this->go_to( home_url( '/?' . self::TAXONOMY . '=archive-check' ) );

		$this->assertFalse( is_tax( self::TAXONOMY ) );
		$this->assertFalse( is_archive() );
	}

	public function test_core_sitemaps_leave_them_out(): void {
		$provider = wp_sitemaps_get_server()->registry->get_provider( 'taxonomies' );
		$this->assertNotFalse( $provider );

		$subtypes = $provider->get_object_subtypes();

		$this->assertArrayHasKey( 'category', $subtypes, 'The provider should list public taxonomies.' );
		$this->assertArrayNotHasKey( self::TAXONOMY, $subtypes );
	}

	public function test_pretty_permalinks_get_no_program_category_rules(): void {
		global $wp_rewrite;
		$this->set_permalink_structure( '/%postname%/' );
		// Taxonomies add their rules only when registered with pretty
		// permalinks on, and the suite registers everything before that.
		create_initial_taxonomies();
		unregister_taxonomy( self::TAXONOMY );
		Taxonomy_Registry::register_taxonomies();
		$wp_rewrite->flush_rules();

		$rules = get_option( 'rewrite_rules' );

		$this->assertIsArray( $rules );
		$this->assertNotEmpty( preg_grep( '#^category/#', array_keys( $rules ) ), 'Rules should have been generated.' );
		$this->assertSame( array(), preg_grep( '#^shelter-program/#', array_keys( $rules ) ) );
		$this->assertSame( array(), preg_grep( '#[?&]' . self::TAXONOMY . '=#', array_values( $rules ) ) );
	}

	/**
	 * An update does not run activation, which is where the plugin flushes, so
	 * a site that updates keeps the old rules until this rebuilds them.
	 */
	public function test_an_update_rebuilds_stale_rules_once(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$stale = array( self::STALE_RULE => 'index.php?' . self::TAXONOMY . '=$matches[1]' ) + get_option( 'rewrite_rules' );
		update_option( 'rewrite_rules', $stale );
		delete_option( Taxonomy_Registry::REWRITE_OPTION );

		Taxonomy_Registry::maybe_flush_rewrite_rules();

		$this->assertSame( Taxonomy_Registry::REWRITE_VERSION, (int) get_option( Taxonomy_Registry::REWRITE_OPTION ) );
		$this->assertArrayNotHasKey( self::STALE_RULE, get_option( 'rewrite_rules' ) );

		// Once recorded, later requests leave the stored rules alone.
		update_option( 'rewrite_rules', $stale );
		Taxonomy_Registry::maybe_flush_rewrite_rules();

		$this->assertArrayHasKey( self::STALE_RULE, get_option( 'rewrite_rules' ) );
	}

	public function test_the_rebuild_is_hooked_after_the_taxonomy_is_registered(): void {
		$register = has_action( 'init', array( Taxonomy_Registry::class, 'register_taxonomies' ) );
		$rebuild  = has_action( 'init', array( Taxonomy_Registry::class, 'maybe_flush_rewrite_rules' ) );

		$this->assertIsInt( $register );
		$this->assertIsInt( $rebuild );
		$this->assertGreaterThan( $register, $rebuild );
	}
}
