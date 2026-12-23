<?php
/**
 * The event list prints the Bingo style's header and calls, and passes on the
 * block's own settings: alignment, spacing, style and extra class.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Tec;

final class BingoListTest extends TecTestCase {

	/**
	 * Events on the 6th, 22nd and 31st of next January: B, I and N.
	 *
	 * @return string The year.
	 */
	private function january_events(): string {
		$year = (string) ( (int) gmdate( 'Y' ) + 1 );
		foreach ( array( '06', '22', '31' ) as $day ) {
			$event = tribe_events()->set_args(
				array(
					'title'      => "Bingo $day",
					'status'     => 'publish',
					'start_date' => "$year-01-$day 17:00:00",
					'end_date'   => "$year-01-$day 21:00:00",
					'timezone'   => 'America/New_York',
				)
			)->create();
			$this->assertInstanceOf( \WP_Post::class, $event );
		}
		$this->commit_tec();
		return $year;
	}

	/**
	 * Each event's call, as "letter number".
	 *
	 * @param string $html Rendered list.
	 * @return string[]
	 */
	private function calls( string $html ): array {
		preg_match_all(
			'#<span class="shelter-event-item__call" aria-hidden="true" hidden>\s*<span class="shelter-event-item__call-letter">([^<]+)</span>\s*<span class="shelter-event-item__call-number">(\d+)</span>#',
			$html,
			$m,
			PREG_SET_ORDER
		);
		return array_map( static fn( $c ) => $c[1] . ' ' . $c[2], $m );
	}

	/**
	 * The classes on the list's outer element.
	 *
	 * @param string $html Rendered list.
	 * @return string[]
	 */
	private function wrapper_classes( string $html ): array {
		$this->assertMatchesRegularExpression( '/^\s*<(?:div|p) [^>]*class="([^"]+)"/', $html );
		preg_match( '/^\s*<(?:div|p) [^>]*class="([^"]+)"/', $html, $m );
		return explode( ' ', $m[1] );
	}

	public function test_the_bingo_style_shows_each_dates_call_under_the_header(): void {
		$this->january_events();

		$html = do_blocks( '<!-- wp:shelter-events/event-list {"count":10,"layout":"card","className":"is-style-bingo","align":"wide","style":{"spacing":{"margin":{"top":"2rem"}}}} /-->' );

		foreach ( array( 'wp-block-shelter-events-event-list', 'is-style-bingo', 'alignwide', 'shelter-event-list', 'shelter-event-list--card' ) as $class ) {
			$this->assertContains( $class, $this->wrapper_classes( $html ) );
		}
		$this->assertMatchesRegularExpression( '/^\s*<div [^>]*style="[^"]*margin-top:2rem/', $html, 'the block\'s spacing is lost' );

		$this->assertMatchesRegularExpression( '#<div class="shelter-event-list__bingo" aria-hidden="true" hidden>\s*<span>B</span>\s*<span>I</span>\s*<span>N</span>\s*<span>G</span>\s*<span>O</span>\s*</div>#', $html );
		$this->assertSame( array( 'B 6', 'I 22', 'N 31' ), $this->calls( $html ) );

		// Screen readers still hear the date itself.
		foreach ( array( 'Jan 6', 'Jan 22', 'Jan 31' ) as $date ) {
			$this->assertMatchesRegularExpression( '#<span class="shelter-event-item__month-day">\s*' . $date . '\s*</span>#', $html );
		}
	}

	/** The editor's preview can't pass the style, so every list prints them, hidden. */
	public function test_every_list_prints_the_bingo_parts_hidden(): void {
		$this->january_events();

		$html = do_blocks( '<!-- wp:shelter-events/event-list {"count":10} /-->' );

		$this->assertNotContains( 'is-style-bingo', $this->wrapper_classes( $html ) );
		$this->assertSame( array( 'B 6', 'I 22', 'N 31' ), $this->calls( $html ) );
		$this->assertSame( 1, substr_count( $html, 'class="shelter-event-list__bingo" aria-hidden="true" hidden' ) );
		$this->assertSame( 0, preg_match( '/class="shelter-event-(?:list__bingo|item__call)"(?! aria-hidden="true" hidden)/', $html ) );
	}

	public function test_the_empty_list_keeps_the_blocks_settings(): void {
		$html = do_blocks( '<!-- wp:shelter-events/event-list {"program":"no-such-program","className":"my-events","align":"wide"} /-->' );

		$classes = $this->wrapper_classes( $html );
		$this->assertStringStartsWith( '<p ', ltrim( $html ) );
		foreach ( array( 'shelter-events-empty', 'my-events', 'alignwide' ) as $class ) {
			$this->assertContains( $class, $classes );
		}
	}

	/** The header and the calls use the same translated letters. */
	public function test_a_translation_of_the_letters_reaches_the_header_and_calls(): void {
		$this->january_events();
		add_filter(
			'gettext_with_context',
			static function ( $translation, $text, $context ) {
				return ( 'BINGO' === $text && 'bingo card columns' === $context ) ? 'ÀBCDÉ' : $translation;
			},
			10,
			3
		);

		$html = do_blocks( '<!-- wp:shelter-events/event-list {"count":10,"className":"is-style-bingo"} /-->' );
		remove_all_filters( 'gettext_with_context' );

		$this->assertMatchesRegularExpression( '#<div class="shelter-event-list__bingo" aria-hidden="true" hidden>\s*<span>À</span>\s*<span>B</span>\s*<span>C</span>\s*<span>D</span>\s*<span>É</span>\s*</div>#u', $html );
		$this->assertSame( array( 'À 6', 'B 22', 'C 31' ), $this->calls( $html ) );
	}
}
