<?php
/**
 * The generation dedup hash.
 *
 * Re-running generation is safe only because each candidate occurrence hashes
 * to a stable value that is looked up before anything is created. If the hash
 * ever stopped being stable across requests, every run would duplicate the
 * whole calendar instead of erroring.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Shelter_Events\Core\Event_Generator;

final class DedupHashTest extends TestCase {

	public function test_is_stable_for_the_same_program_and_date(): void {
		$this->assertSame(
			Event_Generator::make_hash( 'bingo-night', '2026-12-25' ),
			Event_Generator::make_hash( 'bingo-night', '2026-12-25' )
		);
	}

	public function test_differs_by_date(): void {
		$this->assertNotSame(
			Event_Generator::make_hash( 'bingo-night', '2026-12-25' ),
			Event_Generator::make_hash( 'bingo-night', '2026-12-26' )
		);
	}

	public function test_differs_by_program(): void {
		$this->assertNotSame(
			Event_Generator::make_hash( 'bingo-night', '2026-12-25' ),
			Event_Generator::make_hash( 'vaccine-clinic', '2026-12-25' )
		);
	}

	/**
	 * The digest is pinned deliberately.
	 *
	 * These hashes are written to postmeta on every generated event and are the
	 * only thing that makes re-running generation idempotent. Changing how the
	 * hash is built would not fail anywhere: every existing occurrence would
	 * simply stop matching, event_exists() would return false for all of them,
	 * and the next run would duplicate the entire calendar on every install
	 * that already had one. Treat this value as stored data, not as an
	 * implementation detail.
	 *
	 * (The input string joins fields with ":" and neither field is escaped, so
	 * a slug containing a colon could in principle shift the field boundary and
	 * collide with another pair. It is unreachable in practice -- slugs come
	 * from post_name, which sanitize_title() strips colons from, and dates are
	 * always DateTime::format('Y-m-d'). It is called out here so the next reader
	 * does not have to re-derive it, and so nobody "fixes" it without realising
	 * the fix rehashes every event in the wild.)
	 */
	public function test_digest_for_a_known_input_never_changes(): void {
		$this->assertSame(
			'd9fdd32fa6f5a7ebf76812f3b8d3cc15f1c9d154b0bc3552a588f6bfd1faae3f',
			Event_Generator::make_hash( 'bingo-night', '2026-12-25' ),
			'The dedup hash changed. Every already-generated event will stop matching '
				. 'and the next generation run will duplicate the whole calendar.'
		);
	}

	public function test_is_a_sha256_hex_digest(): void {
		$this->assertMatchesRegularExpression(
			'/^[0-9a-f]{64}$/',
			Event_Generator::make_hash( 'bingo-night', '2026-12-25' )
		);
	}
}
