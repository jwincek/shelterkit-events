<?php
/**
 * Events get their program's tags and categories, with or without a user (#19).
 *
 * Generation used to pass tags and categories to TEC's create(), which hands
 * them to wp_insert_post() as tax_input. WordPress applies tax_input only for
 * a user who may assign terms, so events made by the daily cron got none, and
 * for the hierarchical tribe_events_cat only by ID, so the category names it
 * was given never worked for anyone.
 *
 * TEC is not loaded in this suite, so create() itself can't run here. These
 * tests cover the helper both generation and sync now call, and the sync path
 * end to end. The test registers tribe_events_cat itself, as TEC would.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use Shelter_Events\Core\Event_Generator;

final class EventTermsTest extends EventsTestCase {

	private const TEC_CAT = 'tribe_events_cat';

	public function set_up(): void {
		parent::set_up();
		if ( ! taxonomy_exists( self::TEC_CAT ) ) {
			register_taxonomy( self::TEC_CAT, 'tribe_events', array( 'hierarchical' => true ) );
		}
	}

	public function tear_down(): void {
		// Registered by this test, not the plugin: don't leak it into others.
		unregister_taxonomy( self::TEC_CAT );
		$_POST = array();
		parent::tear_down();
	}

	public function test_an_event_made_with_no_user_gets_tags_and_categories(): void {
		wp_set_current_user( 0 );
		$program = $this->make_program( array( 'tags' => 'bingo, fundraiser' ) );
		$this->give_category( $program, 'Fundraiser', 'fundraiser' );
		$event = $this->make_event( $program );

		Event_Generator::assign_terms( $event, $this->program_config( $program ) );

		$this->assertEqualsCanonicalizing( array( 'bingo', 'fundraiser' ), $this->names( $event, 'post_tag' ) );
		$this->assertSame( array( 'Fundraiser' ), $this->names( $event, 'shelter_program_cat' ) );

		$tec = wp_get_object_terms( $event, self::TEC_CAT );
		$this->assertCount( 1, $tec, 'no Events Calendar category was set' );
		$this->assertSame( 'Fundraiser', $tec[0]->name, 'a missing category is created with the program category name' );
		$this->assertSame( 'fundraiser', $tec[0]->slug );
	}

	public function test_an_events_calendar_category_with_the_same_slug_is_reused(): void {
		$existing = self::factory()->term->create(
			array(
				'taxonomy' => self::TEC_CAT,
				'name'     => 'Fundraising Nights',
				'slug'     => 'fundraiser',
			)
		);
		$program  = $this->make_program();
		$this->give_category( $program, 'Fundraiser', 'fundraiser' );
		$event = $this->make_event( $program );

		Event_Generator::assign_terms( $event, $this->program_config( $program ) );

		$this->assertSame( array( $existing ), $this->ids( $event, self::TEC_CAT ) );
		$this->assertSame( 1, (int) wp_count_terms( array( 'taxonomy' => self::TEC_CAT ) ), 'a duplicate category was created' );
	}

	public function test_an_events_calendar_category_with_the_same_name_is_reused(): void {
		$existing = self::factory()->term->create(
			array(
				'taxonomy' => self::TEC_CAT,
				'name'     => 'Clinic',
				'slug'     => 'vet-clinic',
			)
		);
		$program  = $this->make_program();
		$this->give_category( $program, 'Clinic', 'clinic' );
		$event = $this->make_event( $program );

		Event_Generator::assign_terms( $event, $this->program_config( $program ) );

		$this->assertSame( array( $existing ), $this->ids( $event, self::TEC_CAT ) );
		$this->assertSame( 1, (int) wp_count_terms( array( 'taxonomy' => self::TEC_CAT ) ), 'a duplicate category was created' );
	}

	public function test_every_program_category_is_copied(): void {
		$program = $this->make_program();
		$this->give_category( $program, 'Clinic', 'clinic' );
		$this->give_category( $program, 'Education', 'education' );
		$event = $this->make_event( $program );

		Event_Generator::assign_terms( $event, $this->program_config( $program ) );

		$this->assertEqualsCanonicalizing( array( 'Clinic', 'Education' ), $this->names( $event, 'shelter_program_cat' ) );
		$this->assertEqualsCanonicalizing( array( 'Clinic', 'Education' ), $this->names( $event, self::TEC_CAT ) );
	}

	public function test_without_the_events_calendar_category_the_rest_is_still_set(): void {
		unregister_taxonomy( self::TEC_CAT );
		$program = $this->make_program( array( 'tags' => 'cats' ) );
		$this->give_category( $program, 'Clinic', 'clinic' );
		$event = $this->make_event( $program );

		Event_Generator::assign_terms( $event, $this->program_config( $program ) );

		$this->assertSame( array( 'cats' ), $this->names( $event, 'post_tag' ) );
		$this->assertSame( array( 'Clinic' ), $this->names( $event, 'shelter_program_cat' ) );
	}

	/**
	 * Sync builds its own copy of the program data. It must carry the
	 * categories too, or saving a program never sets the Events Calendar one.
	 */
	public function test_saving_a_program_gives_its_events_the_category(): void {
		$program = $this->make_program();
		$this->give_category( $program, 'Clinic', 'clinic' );
		$event = $this->make_event( $program );
		$this->assertSame( array(), $this->names( $event, self::TEC_CAT ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_POST = wp_slash(
			array(
				'shelter_program_nonce'        => wp_create_nonce( 'shelter_program_save' ),
				'shelter_prog_active'          => 'yes',
				'shelter_prog_recurrence_days' => array( 'monday' ),
				'shelter_prog_start_time'      => '18:00',
				'shelter_prog_end_time'        => '21:00',
				'shelter_prog_timezone'        => 'America/New_York',
				'shelter_prog_tags'            => 'spay-neuter, cats',
			)
		);
		wp_update_post(
			array(
				'ID'         => $program,
				'post_title' => 'Clinic',
			)
		);

		$this->assertSame( array( 'Clinic' ), $this->names( $event, self::TEC_CAT ) );
		$this->assertEqualsCanonicalizing( array( 'spay-neuter', 'cats' ), $this->names( $event, 'post_tag' ) );
	}

	// ── Helpers ──────────────────────────────────────────────────────────────

	/**
	 * Add a Program Category to a program, creating the term if needed.
	 *
	 * @param int    $program Program post ID.
	 * @param string $name    Term name.
	 * @param string $slug    Term slug.
	 */
	private function give_category( int $program, string $name, string $slug ): void {
		$term = get_term_by( 'slug', $slug, 'shelter_program_cat' );
		$id   = $term ? (int) $term->term_id : self::factory()->term->create(
			array(
				'taxonomy' => 'shelter_program_cat',
				'name'     => $name,
				'slug'     => $slug,
			)
		);
		if ( $term && $term->name !== $name ) {
			wp_update_term( $id, 'shelter_program_cat', array( 'name' => $name ) );
		}
		wp_set_object_terms( $program, $id, 'shelter_program_cat', true );
	}

	/**
	 * A future event linked to a program, the way generation links one.
	 *
	 * @param int $program Program post ID.
	 * @return int Event post ID.
	 */
	private function make_event( int $program ): int {
		$event = self::factory()->post->create(
			array(
				'post_type'   => 'tribe_events',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $event, '_shelter_program_post_id', $program );
		update_post_meta( $event, '_EventStartDate', gmdate( 'Y-m-d', strtotime( '+7 days' ) ) . ' 18:00:00' );
		return $event;
	}

	/**
	 * Term names on an object.
	 *
	 * @param int    $object_id Post ID.
	 * @param string $taxonomy  Taxonomy.
	 * @return string[]
	 */
	private function names( int $object_id, string $taxonomy ): array {
		return wp_get_object_terms( $object_id, $taxonomy, array( 'fields' => 'names' ) );
	}

	/**
	 * Term IDs on an object.
	 *
	 * @param int    $object_id Post ID.
	 * @param string $taxonomy  Taxonomy.
	 * @return int[]
	 */
	private function ids( int $object_id, string $taxonomy ): array {
		return array_map( 'intval', wp_get_object_terms( $object_id, $taxonomy, array( 'fields' => 'ids' ) ) );
	}
}
