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
			Event_Generator::make_hash( 42, '2026-12-25' ),
			Event_Generator::make_hash( 42, '2026-12-25' )
		);
	}

	public function test_differs_by_date(): void {
		$this->assertNotSame(
			Event_Generator::make_hash( 42, '2026-12-25' ),
			Event_Generator::make_hash( 42, '2026-12-26' )
		);
	}

	public function test_differs_by_program(): void {
		$this->assertNotSame(
			Event_Generator::make_hash( 42, '2026-12-25' ),
			Event_Generator::make_hash( 43, '2026-12-25' )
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
	 * It changed once, in 2.3.0, from the program's slug to its post ID (#8),
	 * and Hash_Migration rewrites the stored hashes before generation can run.
	 * Any further change needs the same.
	 */
	public function test_digest_for_a_known_input_never_changes(): void {
		$this->assertSame(
			'c2f0d36b73ad1a57b12c9b0e81b24c10db16e04a388a6d88cf6312b8e9f69231',
			Event_Generator::make_hash( 42, '2026-12-25' ),
			'The dedup hash changed. Every already-generated event will stop matching '
				. 'and the next generation run will duplicate the whole calendar.'
		);
	}

	/**
	 * The legacy digest is pinned too: the migration recognises existing events
	 * by recomputing it, so if it drifted the migration would find nothing to
	 * rewrite and fall back to guessing every date.
	 */
	public function test_legacy_digest_for_a_known_input_never_changes(): void {
		$this->assertSame(
			'd9fdd32fa6f5a7ebf76812f3b8d3cc15f1c9d154b0bc3552a588f6bfd1faae3f',
			Event_Generator::make_legacy_hash( 'bingo-night', '2026-12-25' )
		);
	}

	/**
	 * A new hash can never equal a legacy one. The new input has a literal
	 * "program:" segment, so a legacy input could only match with a slug that
	 * contains a colon, and post_name never does. The closest real slug shows
	 * the separator doing its job.
	 */
	public function test_never_equals_a_legacy_hash(): void {
		$this->assertNotSame(
			Event_Generator::make_hash( 16437, '2026-12-25' ),
			Event_Generator::make_legacy_hash( 'program-16437', '2026-12-25' )
		);
	}

	public function test_is_a_sha256_hex_digest(): void {
		$this->assertMatchesRegularExpression(
			'/^[0-9a-f]{64}$/',
			Event_Generator::make_hash( 42, '2026-12-25' )
		);
	}
}
