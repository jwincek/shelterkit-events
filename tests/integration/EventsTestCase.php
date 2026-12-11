<?php
/**
 * Shared base for ShelterKit Events integration tests.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use Shelter_Events\Core\Config;
use Shelter_Events\Core\Program_CPT;
use Shelter_Events\Core\Taxonomy_Registry;
use WP_UnitTestCase;

/**
 * Base case that keeps the plugin's registrations alive across tests.
 */
abstract class EventsTestCase extends WP_UnitTestCase {

	protected const META_PREFIX = '_shelter_prog_';

	public function set_up(): void {
		parent::set_up();

		// WP_UnitTestCase::set_up() calls reset_post_types(), which
		// _unregister_post_type()s every non-core type, and taxonomies with
		// them. `init` does not fire again, so without re-registering here the
		// shelter_program type vanishes after the first test and every
		// get_posts() for it silently returns nothing -- which reads as "the
		// generator found no programs" rather than as a broken fixture.
		Config::init( SHELTER_EVENTS_DIR . 'config/' );
		Program_CPT::register_post_type();
		Taxonomy_Registry::register_taxonomies();

		// Blackout dates are a site option the generator consults on every
		// run. Start every test from none rather than inheriting one.
		delete_option( \Shelter_Events_Admin::BLACKOUT_OPTION );
	}

	/**
	 * Create a published, active program with sensible defaults.
	 *
	 * Only the meta the generator actually reads is set; get_all_meta() fills
	 * the rest from the field defaults, which is what a real save does too.
	 *
	 * @param array<string, mixed> $meta Meta overrides, without the prefix.
	 * @param array<string, mixed> $args Overrides for wp_insert_post.
	 * @return int Program post ID.
	 */
	protected function make_program( array $meta = array(), array $args = array() ): int {
		$post_id = self::factory()->post->create(
			array_merge(
				array(
					'post_type'   => Program_CPT::POST_TYPE,
					'post_status' => 'publish',
					'post_title'  => 'Test Program',
					'post_name'   => 'test-program',
				),
				$args
			)
		);

		$meta = array_merge(
			array(
				'active'          => 'yes',
				'recurrence_days' => array( 'monday' ),
				'start_time'      => '18:00',
				'end_time'        => '21:00',
				'timezone'        => 'America/New_York',
			),
			$meta
		);

		foreach ( $meta as $key => $value ) {
			update_post_meta( $post_id, self::META_PREFIX . $key, $value );
		}

		return $post_id;
	}

	/**
	 * The program array the generator consumes, for a single program post.
	 *
	 * @param int $post_id Program post ID.
	 * @return array<string, mixed>
	 */
	protected function program_config( int $post_id ): array {
		$programs = Program_CPT::get_active_programs();
		$this->assertArrayHasKey( $post_id, $programs, 'Program was not returned as active.' );
		return $programs[ $post_id ];
	}
}
