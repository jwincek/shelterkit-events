<?php
/**
 * Recovering the date a stored hash was generated for (#8).
 *
 * The migration rewrites each legacy hash with the date that hash encodes, not
 * the event's start date, because staff can move an event to another day. If
 * it used the start date, the original date would look free and the next
 * generation run would create the occurrence a second time.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Shelter_Events\Core\Event_Generator;
use Shelter_Events\Core\Hash_Migration;

final class HashRecoveryTest extends TestCase {

	public function test_a_legacy_hash_on_the_start_date_is_recovered(): void {
		$stored = Event_Generator::make_legacy_hash( 'bingo', '2026-12-15' );

		$this->assertSame(
			array( 'legacy', '2026-12-15' ),
			Hash_Migration::recover_date( $stored, 'bingo', 16437, '2026-12-15' )
		);
	}

	public function test_a_moved_event_keeps_the_date_it_was_generated_for(): void {
		// Generated for the 15th, then moved to the 18th in the calendar.
		$stored = Event_Generator::make_legacy_hash( 'bingo', '2026-12-15' );

		$this->assertSame(
			array( 'legacy', '2026-12-15' ),
			Hash_Migration::recover_date( $stored, 'bingo', 16437, '2026-12-18' )
		);
	}

	public function test_a_move_across_a_month_boundary_is_recovered(): void {
		$stored = Event_Generator::make_legacy_hash( 'bingo', '2026-11-30' );

		$this->assertSame(
			array( 'legacy', '2026-11-30' ),
			Hash_Migration::recover_date( $stored, 'bingo', 16437, '2026-12-02' )
		);
	}

	/**
	 * A rerun must recognise what it already rewrote, or it would treat the
	 * new hash as unrecognisable and overwrite it with a guess.
	 */
	public function test_a_hash_already_in_the_new_form_is_recognised(): void {
		$stored = Event_Generator::make_hash( 16437, '2026-12-15' );

		$this->assertSame(
			array( 'current', '2026-12-15' ),
			Hash_Migration::recover_date( $stored, 'bingo', 16437, '2026-12-18' )
		);
	}

	public function test_a_hash_from_another_program_is_not_recovered(): void {
		$stored = Event_Generator::make_legacy_hash( 'vaccine-clinic', '2026-12-15' );

		$this->assertSame(
			array( null, null ),
			Hash_Migration::recover_date( $stored, 'bingo', 16437, '2026-12-15', 30 )
		);
	}

	public function test_the_search_stops_at_the_limit(): void {
		$stored = Event_Generator::make_legacy_hash( 'bingo', '2026-12-01' );

		$this->assertSame(
			array( null, null ),
			Hash_Migration::recover_date( $stored, 'bingo', 16437, '2026-12-15', 13 )
		);
		$this->assertSame(
			array( 'legacy', '2026-12-01' ),
			Hash_Migration::recover_date( $stored, 'bingo', 16437, '2026-12-15', 14 )
		);
	}

	public function test_without_a_slug_only_the_new_form_is_checked(): void {
		$legacy = Event_Generator::make_legacy_hash( '', '2026-12-15' );

		$this->assertSame(
			array( null, null ),
			Hash_Migration::recover_date( $legacy, '', 16437, '2026-12-15', 3 )
		);
	}

	public function test_an_unusable_start_date_recovers_nothing(): void {
		$stored = Event_Generator::make_legacy_hash( 'bingo', '2026-12-15' );

		$this->assertSame( array( null, null ), Hash_Migration::recover_date( $stored, 'bingo', 16437, '' ) );
		$this->assertSame( array( null, null ), Hash_Migration::recover_date( $stored, 'bingo', 16437, '2026-02-30' ) );
		$this->assertSame( array( null, null ), Hash_Migration::recover_date( '', 'bingo', 16437, '2026-12-15' ) );
	}
}
