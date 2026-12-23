<?php
/**
 * The event list's colors follow the theme (#59).
 *
 * The cards were fixed colors: grey details at 3.3-3.5:1 on every theme, an
 * orange weekday and hover at 4.0-4.2:1, a white badge on light red at
 * 3.8:1, and a cancelled card faded to 75% opacity, which took its details to
 * 2.2:1. On a dark style the cards stayed white, and a cancellation reason in
 * the theme's light text read 1.4:1 on them.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class FrontColorsTest extends TestCase {

	/** The stylesheet without comments. */
	private function css(): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a file that ships with the plugin, in a unit test; WordPress isn't loaded.
		$css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/front.css' );
		return (string) preg_replace( '#/\*.*?\*/#s', '', $css );
	}

	/**
	 * Every rule as selector => declarations.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	private function rules(): array {
		preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $this->css(), $m, PREG_SET_ORDER );
		return array_map( static fn( $r ) => array( trim( (string) preg_replace( '/\s+/', ' ', $r[1] ) ), $r[2] ), $m );
	}

	/**
	 * The custom properties a selector declares.
	 *
	 * @param string $selector Exact selector list.
	 * @return array<string, string>
	 */
	private function props( string $selector ): array {
		foreach ( $this->rules() as list( $sel, $body ) ) {
			if ( $sel === $selector ) {
				preg_match_all( '/(--[a-z-]+)\s*:\s*([^;]+);/', $body, $m );
				return array_combine( $m[1], array_map( 'trim', $m[2] ) );
			}
		}
		$this->fail( "No rule for $selector" );
	}

	/**
	 * The declarations of the rule with exactly this selector.
	 *
	 * @param string $selector Exact selector list.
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

	/**
	 * WCAG contrast of two #rrggbb colors.
	 *
	 * @param string $a Color.
	 * @param string $b Color.
	 * @return float
	 */
	private function contrast( string $a, string $b ): float {
		$lum = static function ( string $hex ): float {
			$hex = ltrim( $hex, '#' );
			if ( 3 === strlen( $hex ) ) {
				$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
			}
			$c = array_map(
				static function ( string $pair ): float {
					$v = hexdec( $pair ) / 255;
					return $v <= 0.04045 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4;
				},
				str_split( $hex, 2 )
			);
			return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
		};
		$x   = $lum( $a );
		$y   = $lum( $b );
		return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
	}

	public function test_text_and_surfaces_are_shares_of_the_theme_text(): void {
		$root = $this->props( ':root' );

		$this->assertSame( 'currentcolor', $root['--shelter-text'] );
		$this->assertStringContainsString( 'currentcolor', $root['--shelter-text-muted'] );
		foreach ( array( '--shelter-bg', '--shelter-bg-alt', '--shelter-border', '--shelter-cancelled-bg' ) as $name ) {
			$this->assertMatchesRegularExpression( '/^(?:transparent|color-mix\(in srgb, (?:currentcolor|#[0-9a-f]{6}) \d+%, transparent\))$/', $root[ $name ], "$name is a fixed color" );
		}
	}

	public function test_the_accent_is_the_shared_one_with_a_fallback(): void {
		$this->assertMatchesRegularExpression( '/^var\(--shelterkit-accent, #[0-9a-f]{6}\)$/', $this->props( ':root' )['--shelter-accent'] );
	}

	/**
	 * The accent is never text on the page, in any style (#64). Sites often
	 * color a section with it, as the default themes' dark sections are
	 * colored like the accent Shelter Details picks for them, and there the
	 * weekday and a hovered title, mixed from the accent, read 1.9-3.8:1.
	 */
	public function test_the_accent_is_never_text(): void {
		$checked = 0;
		foreach ( $this->rules() as list( $selector, $body ) ) {
			if ( ! preg_match( '/(?:^|;)\s*color\s*:\s*([^;]+);/', $body, $color ) ) {
				continue;
			}
			++$checked;
			$this->assertDoesNotMatchRegularExpression( '/--shelter(?:kit)?-accent/', $color[1], "$selector colors text with the accent" );
		}
		$this->assertGreaterThan( 5, $checked );
		$this->assertStringNotContainsString( '--shelter-accent-text', $this->css() );
	}

	/** The weekday and a hovered title are the theme's text; a hovered title is underlined, so hovering still shows. */
	public function test_the_weekday_and_a_hovered_title_are_the_text(): void {
		$this->assertMatchesRegularExpression( '/(?:^|;)\s*color\s*:\s*var\(--shelter-text\)\s*;/', $this->body( '.shelter-event-item__day' ) );

		$hover = $this->body( '.shelter-event-item__title a:hover' );
		$this->assertMatchesRegularExpression( '/(?:^|;)\s*color\s*:\s*var\(--shelter-text\)\s*;/', $hover );
		$this->assertMatchesRegularExpression( '/(?:^|;)\s*text-decoration\s*:\s*underline\s*;/', $hover );
	}

	/**
	 * A line drawn with the accent mixes in the text color, so it still shows
	 * in a section colored like the accent, where the accent alone vanishes.
	 */
	public function test_accent_lines_include_the_text_color(): void {
		$checked = 0;
		foreach ( $this->rules() as list( $selector, $body ) ) {
			preg_match_all( '/(?:^|;)\s*(border(?:-[a-z]+)*|outline(?:-color)?|box-shadow)\s*:\s*([^;]+);/', $body, $lines, PREG_SET_ORDER );
			foreach ( $lines as list( , $property, $value ) ) {
				if ( ! preg_match( '/--shelter(?:kit)?-accent/', $value ) ) {
					continue;
				}
				++$checked;
				$this->assertMatchesRegularExpression( '/color-mix\(in srgb, currentcolor \d+%/', $value, "$selector: $property is the accent alone" );
				preg_match( '/currentcolor (\d+)%/', $value, $share );
				$this->assertGreaterThanOrEqual( 25, (int) $share[1], "$selector: too little of the text color in $property" );
			}
		}
		$this->assertGreaterThanOrEqual( 2, $checked );
	}

	/**
	 * Text is the theme's own, a share of it, or a fixed color on its own
	 * fixed background that reaches 4.5:1.
	 */
	public function test_text_colors_follow_the_theme(): void {
		$root    = $this->props( ':root' );
		$checked = 0;
		foreach ( $this->rules() as list( $selector, $body ) ) {
			if ( ':root' === $selector || ! preg_match( '/(?:^|;)\s*color\s*:\s*([^;]+);/', $body, $color ) ) {
				continue;
			}
			++$checked;
			$value = trim( $color[1] );
			if ( 'var(--shelter-on-accent)' === $value ) {
				$this->assertMatchesRegularExpression( '/(?:^|;)\s*background\s*:\s*var\(--shelter-accent\)\s*;/', $body, "$selector sets the text for the accent without the accent behind it" );
				continue;
			}
			if ( ! preg_match( '/^#[0-9a-f]{3,6}$/i', $value ) ) {
				$this->assertMatchesRegularExpression( '/^(?:inherit|currentcolor|var\(--shelter-(?:text|text-muted)\))$/', $value, $selector );
				continue;
			}
			$this->assertMatchesRegularExpression( '/(?:^|;)\s*background\s*:\s*([^;]+);/', $body, "$selector sets a fixed text color without its own background" );
			preg_match( '/(?:^|;)\s*background\s*:\s*([^;]+);/', $body, $bg );
			$background = trim( $bg[1] );
			if ( preg_match( '/^var\((--[a-z-]+)\)$/', $background, $var ) ) {
				$background = $root[ $var[1] ];
			}
			$this->assertMatchesRegularExpression( '/^#[0-9a-f]{6}$/i', $background, "$selector: the background is not a fixed color" );
			$this->assertGreaterThanOrEqual( 4.5, $this->contrast( $value, $background ), "$selector: $value on $background" );
		}
		$this->assertGreaterThan( 5, $checked );
	}

	/**
	 * Text on the accent is the color Shelter Details picks with it, else one
	 * that reads on this plugin's orange.
	 */
	public function test_text_on_the_accent_is_picked_with_it(): void {
		$root = $this->props( ':root' );

		$this->assertMatchesRegularExpression( '/^var\(--shelterkit-on-accent, #[0-9a-f]{3,6}\)$/', $root['--shelter-on-accent'] );
		preg_match( '/#[0-9a-f]{3,6}/', $root['--shelter-on-accent'], $on );
		preg_match( '/#[0-9a-f]{6}/', $root['--shelter-accent'], $accent );
		$this->assertGreaterThanOrEqual( 4.5, $this->contrast( $on[0], $accent[0] ) );
	}

	/** Fading a card fades its text: a cancelled card's details read 2.2:1. */
	public function test_nothing_is_faded(): void {
		$this->assertDoesNotMatchRegularExpression( '/(?:^|[;{\s])opacity\s*:\s*0?\.\d/', $this->css() );
	}
}
