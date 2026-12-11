<?php
/**
 * Events belong to a program by post ID, not by slug (#8).
 *
 * A slug passes to a new program when the old one is trashed and a program
 * with the same title is created. While the dedup hash and the program filters
 * went by slug, the new program found the old one's events, generated nothing,
 * and could not sync the events it was shown.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use Shelter_Events\Core\Event_Generator;
use Shelter_Events\Core\Hash_Migration;
use Shelter_Events\Core\Program_CPT;

final class ProgramLinkTest extends EventsTestCase {

	private const HASH_KEY = '_shelter_generated_hash';

	public function set_up(): void {
		parent::set_up();
		delete_option( Hash_Migration::OPTION );
	}

	// ── The #8 scenario ──────────────────────────────────────────────────────

	public function test_a_recreated_program_gets_its_own_events(): void {
		$old     = $this->make_program(
			array(),
			array(
				'post_title' => 'BINGO!',
				'post_name' => 'bingo',
			)
		);
		$planned = $this->planned( $old );
		$this->assertNotEmpty( $planned );

		foreach ( $planned as $date ) {
			$this->make_event( $old, 'bingo', $date, Event_Generator::make_hash( $old, $date ) );
		}
		$this->assertSame( array(), $this->planned( $old ), 'Fixture: the old program is fully generated.' );

		// Staff trash the program and add a new one with the same title, the way
		// the editor does it: no slug given, so WordPress derives one.
		wp_trash_post( $old );
		$new = $this->make_program(
			array(),
			array(
				'post_title' => 'BINGO!',
				'post_name' => '',
			)
		);
		$this->assertSame( 'bingo', get_post_field( 'post_name', $new ), 'Precondition: the new program inherits the slug.' );

		$this->assertSame( $planned, $this->planned( $new ) );
	}

	public function test_finding_a_program_by_slug_skips_the_trash(): void {
		$this->assertSame( 0, Program_CPT::find_id_by_slug( 'bingo' ) );
		$this->assertSame( 0, Program_CPT::find_id_by_slug( '' ) );

		$old = $this->make_program( array(), array( 'post_name' => 'bingo' ) );
		$this->assertSame( $old, Program_CPT::find_id_by_slug( 'bingo' ) );

		wp_trash_post( $old );
		$this->assertSame( 0, Program_CPT::find_id_by_slug( 'bingo' ) );

		$new = $this->make_program(
			array(),
			array(
				'post_title' => 'Bingo',
				'post_name' => '',
			)
		);
		$this->assertSame( $new, Program_CPT::find_id_by_slug( 'bingo' ) );
	}

	public function test_a_draft_program_is_found_by_slug(): void {
		$draft = $this->make_program(
			array(),
			array(
				'post_name' => 'clinic',
				'post_status' => 'draft',
			)
		);

		$this->assertSame( $draft, Program_CPT::find_id_by_slug( 'clinic' ) );
	}

	// ── Migrating existing hashes ─────────────────────────────────────────────

	/**
	 * The property the upgrade depends on: once the stored hashes are
	 * rewritten, generation sees every existing occurrence and creates
	 * nothing. Without the rewrite it would duplicate all of them.
	 */
	public function test_legacy_hashes_are_rewritten_so_nothing_is_regenerated(): void {
		$program = $this->make_program();
		$planned = $this->planned( $program );
		$events  = array();

		foreach ( $planned as $date ) {
			$events[ $date ] = $this->make_event( $program, 'test-program', $date, Event_Generator::make_legacy_hash( 'test-program', $date ) );
		}
		$this->assertSame( $planned, $this->planned( $program ), 'Before migrating, legacy hashes match nothing.' );

		$counts = Hash_Migration::run();

		$this->assertSame( count( $planned ), $counts['migrated'] );
		$this->assertSame( array(), $this->planned( $program ) );
		foreach ( $events as $date => $event ) {
			$this->assertSame( Event_Generator::make_hash( $program, $date ), get_post_meta( $event, self::HASH_KEY, true ) );
		}
	}

	public function test_a_moved_event_keeps_the_date_it_was_generated_for(): void {
		$program = $this->make_program();
		$planned = $this->planned( $program );
		$date    = $planned[0];
		$moved   = gmdate( 'Y-m-d', strtotime( $date . ' +2 days' ) );

		// Generated for $date, then moved two days later in the calendar.
		$event = $this->make_event( $program, 'test-program', $date, Event_Generator::make_legacy_hash( 'test-program', $date ), $moved );

		Hash_Migration::run();

		$this->assertSame( Event_Generator::make_hash( $program, $date ), get_post_meta( $event, self::HASH_KEY, true ) );
		$this->assertNotContains( $date, $this->planned( $program ), 'The original date must stay taken.' );
	}

	public function test_a_second_run_changes_nothing(): void {
		$program = $this->make_program();
		$date    = $this->planned( $program )[0];
		$event   = $this->make_event( $program, 'test-program', $date, Event_Generator::make_legacy_hash( 'test-program', $date ) );

		Hash_Migration::run();
		$after_first = get_post_meta( $event, self::HASH_KEY, true );
		$counts      = Hash_Migration::run();

		$this->assertSame( $after_first, get_post_meta( $event, self::HASH_KEY, true ) );
		$this->assertSame( 1, $counts['current'] );
		$this->assertSame( 0, $counts['migrated'] );
		$this->assertSame( 0, $counts['guessed'] );
	}

	public function test_an_event_without_a_program_link_is_linked_by_its_slug(): void {
		$program = $this->make_program();
		$date    = $this->planned( $program )[0];
		$event   = $this->make_event( 0, 'test-program', $date, Event_Generator::make_legacy_hash( 'test-program', $date ) );

		$counts = Hash_Migration::run();

		$this->assertSame( 1, $counts['linked'] );
		$this->assertSame( $program, (int) get_post_meta( $event, '_shelter_program_post_id', true ) );
		$this->assertSame( Event_Generator::make_hash( $program, $date ), get_post_meta( $event, self::HASH_KEY, true ) );
	}

	public function test_an_event_whose_program_is_gone_is_left_alone(): void {
		$legacy = Event_Generator::make_legacy_hash( 'retired-program', '2026-12-15' );
		$event  = $this->make_event( 0, 'retired-program', '2026-12-15', $legacy );

		$counts = Hash_Migration::run();

		$this->assertSame( 1, $counts['unlinked'] );
		$this->assertSame( $legacy, get_post_meta( $event, self::HASH_KEY, true ) );
	}

	public function test_an_unrecognisable_hash_is_rewritten_from_the_start_date(): void {
		$program = $this->make_program();
		$event   = $this->make_event( $program, 'test-program', '2026-12-15', str_repeat( 'a', 64 ) );

		$counts = Hash_Migration::run();

		$this->assertSame( 1, $counts['guessed'] );
		$this->assertSame( Event_Generator::make_hash( $program, '2026-12-15' ), get_post_meta( $event, self::HASH_KEY, true ) );
	}

	public function test_the_unused_program_meta_is_removed(): void {
		$program = $this->make_program();
		$event   = $this->make_event( $program, 'test-program', '2026-12-15', Event_Generator::make_legacy_hash( 'test-program', '2026-12-15' ) );
		update_post_meta( $event, '_shelter_program', 'test-program' );

		Hash_Migration::run();

		$this->assertFalse( metadata_exists( 'post', $event, '_shelter_program' ) );
	}

	public function test_maybe_run_runs_once_and_records_the_version(): void {
		$program = $this->make_program();
		$first   = $this->make_event( $program, 'test-program', '2026-12-15', Event_Generator::make_legacy_hash( 'test-program', '2026-12-15' ) );

		Hash_Migration::maybe_run();

		$this->assertSame( Hash_Migration::VERSION, (int) get_option( Hash_Migration::OPTION ) );
		$this->assertSame( Event_Generator::make_hash( $program, '2026-12-15' ), get_post_meta( $first, self::HASH_KEY, true ) );

		// Once recorded, later requests skip the scan entirely.
		$legacy = Event_Generator::make_legacy_hash( 'test-program', '2026-12-22' );
		$second = $this->make_event( $program, 'test-program', '2026-12-22', $legacy );
		Hash_Migration::maybe_run();

		$this->assertSame( $legacy, get_post_meta( $second, self::HASH_KEY, true ) );
	}

	// ── Helpers ───────────────────────────────────────────────────────────────

	/**
	 * Dates a dry run would generate for a program, four weeks ahead.
	 *
	 * @param int $program_id Program post ID.
	 * @return string[]
	 */
	private function planned( int $program_id ): array {
		return array_column( Event_Generator::generate_for_program( $this->program_config( $program_id ), 4, true ), 'date' );
	}

	/**
	 * A stand-in for a generated event, carrying the meta generation writes.
	 *
	 * The Events Calendar is not installed here, so this is an ordinary post.
	 * Generation and the migration find events by meta alone.
	 *
	 * @param int         $program_id Program post ID, or 0 for no link.
	 * @param string      $slug       Program slug at generation time.
	 * @param string      $date       Date the event was generated for.
	 * @param string      $hash       Stored dedup hash.
	 * @param string|null $start      Start date, when it differs from $date.
	 * @return int Event post ID.
	 */
	private function make_event( int $program_id, string $slug, string $date, string $hash, ?string $start = null ): int {
		$event = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		update_post_meta( $event, self::HASH_KEY, $hash );
		update_post_meta( $event, '_shelter_program_slug', $slug );
		update_post_meta( $event, '_EventStartDate', ( $start ?? $date ) . ' 18:00:00' );
		if ( $program_id > 0 ) {
			update_post_meta( $event, '_shelter_program_post_id', $program_id );
		}

		return $event;
	}
}
