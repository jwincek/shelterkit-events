<?php
/**
 * The event list's Bingo style: a B-I-N-G-O header, and each date as a bingo
 * ball with its call.
 *
 * Every list prints the header and calls hidden, because the editor's preview
 * doesn't pass the block's style to the server. Only the style shows them.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class BingoCssTest extends TestCase {

	/** The stylesheet without comments. */
	private function css(): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a file that ships with the plugin, in a unit test; WordPress isn't loaded.
		$css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/front.css' );
		return (string) preg_replace( '#/\*.*?\*/#s', '', $css );
	}

	/**
	 * Every rule as selector => declarations, in source order.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	private function rules(): array {
		preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $this->css(), $m, PREG_SET_ORDER );
		return array_map( static fn( $r ) => array( trim( (string) preg_replace( '/\s+/', ' ', $r[1] ) ), $r[2] ), $m );
	}

	/**
	 * The declarations of the first rule with exactly this selector.
	 *
	 * @param string $selector Selector.
	 * @return string
	 */
	private function body( string $selector ): string {
		foreach ( $this->rules() as list( $sel, $body ) ) {
			if ( $sel === $selector ) {
				return $body;
			}
		}
		$this->fail( "No rule for $selector" );
	}

	public function test_the_header_and_calls_show_only_in_the_style(): void {
		$shown = array();
		foreach ( $this->rules() as list( $selector, $body ) ) {
			if ( ! preg_match( '/(?:^|;)\s*display\s*:\s*([a-z-]+)/', $body, $display ) ) {
				continue;
			}
			foreach ( array_map( 'trim', explode( ',', $selector ) ) as $one ) {
				if ( ! preg_match( '/\.(shelter-event-list__bingo|shelter-event-item__call)(?![\w-])/', $one, $part ) ) {
					continue;
				}
				$this->assertStringStartsWith( '.is-style-bingo ', $one, "$one shows a hidden part outside the style" );
				$shown[ $part[1] ] = $display[1];
			}
		}

		$this->assertSame(
			array(
				'shelter-event-list__bingo'  => 'grid',
				'shelter-event-item__call' => 'flex',
			),
			$shown
		);
	}

	public function test_the_header_is_five_columns_across_the_whole_list(): void {
		$body = $this->body( '.is-style-bingo .shelter-event-list__bingo' );

		$this->assertMatchesRegularExpression( '/grid-template-columns\s*:\s*repeat\(5, 1fr\)/', $body );
		$this->assertMatchesRegularExpression( '/grid-column\s*:\s*1 \/ -1/', $body, 'the header must span every column of the card grid' );
	}

	public function test_a_cancelled_event_keeps_its_red_edge(): void {
		$order = array_column( $this->rules(), 0 );
		$card  = array_search( '.is-style-bingo .shelter-event-item', $order, true );
		$edge  = array_search( '.is-style-bingo .shelter-event-item--cancelled', $order, true );

		$this->assertIsInt( $card );
		$this->assertIsInt( $edge );
		$this->assertGreaterThan( $card, $edge, 'the style would replace the red edge' );
		$this->assertMatchesRegularExpression( '/border-left\s*:\s*4px solid var\(--shelter-cancelled-border\)/', $this->body( '.is-style-bingo .shelter-event-item--cancelled' ) );
	}

	/** The ball's letters sit on the page, so they read as its text does. */
	public function test_a_ball_shows_the_page_through_its_middle(): void {
		$this->assertMatchesRegularExpression(
			'/background\s*:\s*radial-gradient\(circle closest-side, transparent \d+%, var\(--shelter-accent\) \d+%\)/',
			$this->body( '.is-style-bingo .shelter-event-item__call' )
		);
	}

	/**
	 * Nothing in the style is accent-colored text on the page: in a section
	 * colored like the accent, the accent-as-text mix read 1.7-3.7:1.
	 */
	public function test_no_text_in_the_style_is_the_accent(): void {
		$checked = 0;
		foreach ( $this->rules() as list( $selector, $body ) ) {
			if ( ! str_contains( $selector, '.is-style-bingo' ) || ! preg_match( '/(?:^|;)\s*color\s*:\s*([^;]+);/', $body, $color ) ) {
				continue;
			}
			++$checked;
			$this->assertMatchesRegularExpression( '/^(?:inherit|currentcolor|var\(--shelter-(?:text|text-muted|on-accent)\))$/', trim( $color[1] ), $selector );
		}
		$this->assertGreaterThanOrEqual( 5, $checked );

		// The weekday and a hovered title are the accent mix outside the style.
		$this->assertStringContainsString( 'var(--shelter-text)', $this->body( '.is-style-bingo .shelter-event-item__day' ) );
		$this->assertStringContainsString( 'var(--shelter-text)', $this->body( '.is-style-bingo .shelter-event-item__title a:hover' ) );
	}

	/** The style's lines include the text color, so they show where the accent doesn't. */
	public function test_the_lines_include_the_text_color(): void {
		$this->assertMatchesRegularExpression( '/border-color\s*:\s*color-mix\(in srgb, currentcolor \d+%, transparent\)/', $this->body( '.is-style-bingo .shelter-event-item' ) );
		$this->assertMatchesRegularExpression( '/border-color\s*:\s*color-mix\(in srgb, currentcolor \d+%, transparent\)/', $this->body( '.is-style-bingo .shelter-event-item:hover' ) );
		$this->assertMatchesRegularExpression( '/box-shadow\s*:\s*0 0 0 1px color-mix\(in srgb, currentcolor \d+%, transparent\)/', $this->body( '.is-style-bingo .shelter-event-item__call' ) );
		$this->assertMatchesRegularExpression( '/border\s*:\s*2px solid color-mix\(in srgb, currentcolor \d+%, var\(--shelter-accent\)\)/', $this->body( '.is-style-bingo .shelter-event-list__bingo span' ) );
	}

	public function test_forced_colors_draw_the_ball(): void {
		$this->assertMatchesRegularExpression(
			'/@media \(forced-colors: active\)\s*\{\s*\.is-style-bingo \.shelter-event-item__call\s*\{[^}]*border\s*:\s*2px solid canvastext/',
			$this->css()
		);
	}
}
