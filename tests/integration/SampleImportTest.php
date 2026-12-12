<?php
/**
 * The sample-program import.
 *
 * Until 2.3.0 this ran automatically on activation and created two programs in
 * every install from data that named a real shelter. It is now opt-in, and it
 * is a button an administrator can press repeatedly, so being idempotent
 * matters more than it did when it ran once.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use Shelter_Events\Core\Config;
use Shelter_Events\Core\Program_CPT;
use Shelter_Events\Core\Program_Importer;

final class SampleImportTest extends EventsTestCase {

	private const TAXONOMY = 'shelter_program_cat';

	public function set_up(): void {
		parent::set_up();
		// The class's own reset hook, which exists for exactly this.
		Program_Importer::reset();
	}

	private function sample_count(): int {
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

	public function test_import_creates_the_sample_programs(): void {
		$created = Program_Importer::import_from_config();

		$this->assertGreaterThan( 0, $created );
		$this->assertSame( $created, $this->sample_count() );
	}

	public function test_import_returns_the_number_created(): void {
		$this->assertSame( $this->sample_count() + Program_Importer::import_from_config(), $this->sample_count() );
	}

	public function test_running_it_twice_creates_nothing_the_second_time(): void {
		$first  = Program_Importer::import_from_config();
		$after  = $this->sample_count();
		$second = Program_Importer::import_from_config();

		$this->assertGreaterThan( 0, $first );
		$this->assertSame( 0, $second, 'Re-importing duplicated the samples.' );
		$this->assertSame( $after, $this->sample_count() );
	}

	/**
	 * The regression this guards: the duplicate check used get_posts()'s
	 * default post_status of 'publish', so a sample the user had drafted was
	 * invisible to it and the next import added a second copy alongside.
	 */
	public function test_a_drafted_sample_is_not_re_created(): void {
		Program_Importer::import_from_config();
		$after_first = $this->sample_count();

		$ids = get_posts(
			array(
				'post_type'   => Program_CPT::POST_TYPE,
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		$this->assertNotEmpty( $ids );
		wp_update_post(
			array(
				'ID' => $ids[0],
				'post_status' => 'draft',
			)
		);

		$this->assertSame( 0, Program_Importer::import_from_config() );
		$this->assertSame( $after_first, $this->sample_count() );
	}

	public function test_import_records_that_it_has_run(): void {
		$this->assertFalse( Program_Importer::has_imported() );

		Program_Importer::import_from_config();

		$this->assertTrue( Program_Importer::has_imported() );
	}

	/**
	 * The flag records history; it must not gate the button. An administrator
	 * who deleted the samples and wants them back has to be able to get them.
	 */
	public function test_the_flag_does_not_block_a_later_import(): void {
		update_option( 'shelter_events_programs_imported', true );

		$this->assertGreaterThan( 0, Program_Importer::import_from_config() );
	}

	public function test_imported_programs_are_active_and_generatable(): void {
		Program_Importer::import_from_config();

		$active = Program_CPT::get_active_programs();
		$this->assertNotEmpty( $active, 'Imported samples should be usable immediately.' );

		foreach ( $active as $program ) {
			$this->assertNotEmpty( $program['recurrence']['days'] );
			$this->assertNotEmpty( $program['slug'] );
		}
	}

	// ── Categories (#43) ─────────────────────────────────────────────────────

	public function test_import_creates_the_categories_its_samples_use(): void {
		Program_Importer::import_from_config();

		foreach ( $this->sample_programs() as $slug => $program ) {
			$definition = $this->sample_categories()[ $program['category'] ];
			$term       = get_term_by( 'slug', $program['category'], self::TAXONOMY );

			$this->assertInstanceOf( \WP_Term::class, $term, "No category for {$slug}." );
			$this->assertSame( $definition['name'], $term->name );
			$this->assertSame( $definition['description'], $term->description );
			$this->assertSame( array( $term->term_id ), wp_get_object_terms( $this->program_id( $slug ), self::TAXONOMY, array( 'fields' => 'ids' ) ) );
		}
	}

	public function test_import_creates_no_other_categories(): void {
		Program_Importer::import_from_config();

		$used = array_unique( array_column( $this->sample_programs(), 'category' ) );
		$this->assertEqualsCanonicalizing( $used, $this->category_slugs() );
	}

	public function test_an_existing_category_is_reused_as_it_stands(): void {
		$existing = self::factory()->term->create(
			array(
				'taxonomy' => self::TAXONOMY,
				'name'     => 'Fund Drives',
				'slug'     => 'fundraiser',
			)
		);

		Program_Importer::import_from_config();

		$this->assertSame( 'Fund Drives', get_term( $existing )->name, 'The import renamed a category staff named.' );
		$this->assertSame( 1, count( array_keys( $this->category_slugs(), 'fundraiser', true ) ) );
		$this->assertSame( array( $existing ), wp_get_object_terms( $this->program_id( 'bingo-night' ), self::TAXONOMY, array( 'fields' => 'ids' ) ) );
	}

	public function test_a_category_with_the_same_name_is_reused(): void {
		$existing = self::factory()->term->create(
			array(
				'taxonomy' => self::TAXONOMY,
				'name'     => 'Clinic',
				'slug'     => 'vet-clinic',
			)
		);

		Program_Importer::import_from_config();

		$this->assertNotContains( 'clinic', $this->category_slugs(), 'The import added a second "Clinic".' );
		$this->assertSame( array( $existing ), wp_get_object_terms( $this->program_id( 'feline-spay-neuter' ), self::TAXONOMY, array( 'fields' => 'ids' ) ) );
	}

	public function test_importing_again_reuses_the_categories(): void {
		Program_Importer::import_from_config();
		$before = $this->category_slugs();
		foreach ( array_keys( $this->sample_programs() ) as $slug ) {
			wp_trash_post( $this->program_id( $slug ) );
		}

		$this->assertGreaterThan( 0, Program_Importer::import_from_config() );

		$this->assertEqualsCanonicalizing( $before, $this->category_slugs() );
	}

	// ── Helpers ──────────────────────────────────────────────────────────────

	/**
	 * The sample programs, keyed by slug.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function sample_programs(): array {
		return Config::get_item( 'events', 'programs', array() );
	}

	/**
	 * The sample categories, keyed by slug.
	 *
	 * @return array<string, array<string, string>>
	 */
	private function sample_categories(): array {
		return Config::get_item( 'events', 'categories', array() );
	}

	/**
	 * The ID of the newest program with a slug, in any status but trash.
	 *
	 * @param string $slug Program slug.
	 */
	private function program_id( string $slug ): int {
		$ids = get_posts(
			array(
				'post_type'   => Program_CPT::POST_TYPE,
				'name'        => $slug,
				'post_status' => 'any',
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
		$this->assertNotEmpty( $ids, "No program {$slug}." );
		return (int) $ids[0];
	}

	/**
	 * Slugs of every program category, used or not.
	 *
	 * @return string[]
	 */
	private function category_slugs(): array {
		return get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
				'fields'     => 'slugs',
			)
		);
	}
}
