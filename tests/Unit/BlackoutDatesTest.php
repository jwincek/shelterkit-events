<?php
/**
 * Blackout-date parsing.
 *
 * The parser is the only thing standing between a free-text textarea and the
 * set the generator checks every candidate date against. A value that slips
 * through in the wrong shape does not error -- it simply never matches a
 * generated date, so the blackout silently does nothing.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Shelter_Events\Core\Program_CPT;

final class BlackoutDatesTest extends TestCase {

	public function test_empty_input_yields_no_dates(): void {
		$this->assertSame( array(), Program_CPT::parse_blackout_dates( '' ) );
		$this->assertSame( array(), Program_CPT::parse_blackout_dates( "  \n\n  " ) );
	}

	public function test_parses_one_date_per_line(): void {
		$this->assertSame(
			array( '2026-12-25', '2026-11-26' ),
			array_values( Program_CPT::parse_blackout_dates( "2026-12-25\n2026-11-26" ) )
		);
	}

	/**
	 * The admin field asks for one date per line, but commas and Windows line
	 * endings are what people actually paste in.
	 */
	public function test_accepts_commas_and_crlf_as_separators(): void {
		$this->assertSame(
			array( '2026-12-25', '2026-11-26', '2026-01-01' ),
			array_values( Program_CPT::parse_blackout_dates( "2026-12-25,2026-11-26\r\n2026-01-01" ) )
		);
	}

	public function test_trims_surrounding_whitespace(): void {
		$this->assertSame(
			array( '2026-12-25' ),
			array_values( Program_CPT::parse_blackout_dates( "   2026-12-25   \n" ) )
		);
	}

	/**
	 * @dataProvider provide_rejected_values
	 */
	public function test_rejects_anything_that_is_not_iso_ymd( string $raw ): void {
		$this->assertSame(
			array(),
			Program_CPT::parse_blackout_dates( $raw ),
			sprintf( '"%s" should not have parsed as a date.', $raw )
		);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provide_rejected_values(): array {
		return array(
			'US order'          => array( '12/25/2026' ),
			'dotted'            => array( '2026.12.25' ),
			'single digits'     => array( '2026-1-1' ),
			'two-digit year'    => array( '26-12-25' ),
			'words'             => array( 'Christmas Day' ),
			'time appended'     => array( '2026-12-25 00:00' ),
			// A real trap: the format matches, so a naive regex-only check
			// would accept it, and DateTime would roll it forward to March 2nd.
			'impossible day'    => array( '2026-02-30' ),
			'impossible month'  => array( '2026-13-01' ),
		);
	}

	public function test_keeps_valid_dates_and_drops_invalid_ones_from_the_same_input(): void {
		$this->assertSame(
			array( '2026-12-25', '2026-01-01' ),
			array_values( Program_CPT::parse_blackout_dates( "2026-12-25\nnot-a-date\n2026-02-30\n2026-01-01" ) )
		);
	}

	public function test_duplicate_dates_are_collapsed(): void {
		$this->assertSame(
			array( '2026-12-25' ),
			array_values( Program_CPT::parse_blackout_dates( "2026-12-25\n2026-12-25" ) )
		);
	}

	public function test_leap_day_is_accepted_in_a_leap_year_and_rejected_otherwise(): void {
		$this->assertSame( array( '2028-02-29' ), array_values( Program_CPT::parse_blackout_dates( '2028-02-29' ) ) );
		$this->assertSame( array(), Program_CPT::parse_blackout_dates( '2026-02-29' ) );
	}
}
