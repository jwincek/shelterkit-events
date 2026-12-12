<?php
/**
 * What activation does, and more importantly what it does not do.
 *
 * Up to 2.2.0 activating the plugin created two programs in the user's
 * calendar without asking. That is the behaviour this pins: activation
 * schedules the cron and registers things, and creates no content whatsoever.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use Shelter_Events\Core\Program_CPT;
use Shelter_Events\Core\Program_Importer;
use Shelter_Events\Core\Taxonomy_Registry;

final class ActivationTest extends EventsTestCase {

	private function count_programs(): int {
		return count(
			get_posts(
				array(
					'post_type'   => Program_CPT::POST_TYPE,
					'post_status' => 'any',
					'numberposts' => -1,
					'fields'      => 'ids',
				)
			)
		);
	}

	/**
	 * Runs the registered activation hook the way WordPress does, rather than
	 * calling the importer directly -- the point is that the activation path
	 * no longer reaches the importer at all.
	 */
	private function activate(): void {
		do_action( 'activate_' . plugin_basename( SHELTER_EVENTS_FILE ) );
	}

	public function test_activation_creates_no_programs(): void {
		Program_Importer::reset();

		$this->assertSame( 0, $this->count_programs() );

		$this->activate();

		$this->assertSame(
			0,
			$this->count_programs(),
			'Activation created content the user did not ask for.'
		);
	}

	public function test_activation_does_not_mark_samples_as_imported(): void {
		Program_Importer::reset();

		$this->activate();

		$this->assertFalse(
			get_option( 'shelter_events_programs_imported' ),
			'Activation set the imported flag without importing anything, which would '
				. 'mislead the Generate Events screen.'
		);
	}

	public function test_activation_schedules_the_daily_generation_cron(): void {
		wp_clear_scheduled_hook( 'shelter_events_generate_recurring' );

		$this->activate();

		$this->assertNotFalse(
			wp_next_scheduled( 'shelter_events_generate_recurring' ),
			'Nothing would ever be generated without the cron event.'
		);
	}

	public function test_activating_twice_does_not_double_schedule_the_cron(): void {
		wp_clear_scheduled_hook( 'shelter_events_generate_recurring' );

		$this->activate();
		$first = wp_next_scheduled( 'shelter_events_generate_recurring' );

		$this->activate();

		$this->assertSame( $first, wp_next_scheduled( 'shelter_events_generate_recurring' ) );
	}

	public function test_deactivation_clears_the_cron(): void {
		$this->activate();
		$this->assertNotFalse( wp_next_scheduled( 'shelter_events_generate_recurring' ) );

		do_action( 'deactivate_' . plugin_basename( SHELTER_EVENTS_FILE ) );

		$this->assertFalse(
			wp_next_scheduled( 'shelter_events_generate_recurring' ),
			'A deactivated plugin must not leave a cron event behind.'
		);
	}

	/**
	 * Runs the taxonomy registry's init work on its own, the way every request
	 * does. Through 2.3.0 that created five default categories, and re-created
	 * any that had been deleted (#43). The suite's own bootstrap request is no
	 * evidence either way: the test library deletes every term after each
	 * test class.
	 */
	public function test_the_registrys_init_work_creates_no_program_categories(): void {
		global $wp_filter;
		$saved             = $wp_filter['init'] ?? null;
		$wp_filter['init'] = new \WP_Hook(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- isolate the registry's init callbacks; restored below.

		try {
			Taxonomy_Registry::init();
			do_action( 'init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- re-running core's init for the registry's callbacks only.
		} finally {
			if ( null === $saved ) {
				unset( $wp_filter['init'] );
			} else {
				$wp_filter['init'] = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restoring the hook saved above.
			}
		}

		$terms = get_terms(
			array(
				'taxonomy'   => 'shelter_program_cat',
				'hide_empty' => false,
				'fields'     => 'slugs',
			)
		);
		$this->assertSame( array(), $terms );
	}

	public function test_activation_creates_no_program_categories(): void {
		$this->activate();

		$this->assertSame(
			0,
			(int) wp_count_terms(
				array(
					'taxonomy' => 'shelter_program_cat',
					'hide_empty' => false,
				)
			)
		);
	}

	public function test_the_program_post_type_and_taxonomy_are_registered(): void {
		$this->assertTrue( post_type_exists( Program_CPT::POST_TYPE ) );
		$this->assertTrue( taxonomy_exists( 'shelter_program_cat' ) );
	}

	/**
	 * The CPT is admin-only by design: programs are the staff-facing
	 * definition, and the generated events are what visitors see.
	 */
	public function test_the_program_post_type_is_not_publicly_queryable(): void {
		$type = get_post_type_object( Program_CPT::POST_TYPE );

		$this->assertNotNull( $type );
		$this->assertFalse( $type->public, 'Programs are a staff-facing definition, not public content.' );
		$this->assertTrue( $type->show_ui, 'Staff still need to manage them in the admin.' );
	}
}
