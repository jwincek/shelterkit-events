<?php
/**
 * The event list's text sizes don't scale with the theme's body text.
 *
 * Every line in an event card is sized in rem. The cancellation reason was
 * sized 0.875em, so on Twenty Twenty-Five, whose body text is about 22px, it
 * came out at 19px next to 13.6px meta lines.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class FrontCssTest extends TestCase {

	/**
	 * Every font-size declared for the plugin's front-end classes, keyed by
	 * "selector: value".
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	private function font_sizes(): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a file that ships with the plugin, in a unit test; WordPress isn't loaded.
		$css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/front.css' );
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );

		$found = array();
		preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER );
		foreach ( $rules as $rule ) {
			$selector = trim( preg_replace( '/\s+/', ' ', $rule[1] ) );
			if ( ! str_contains( $selector, '.shelter-event' ) ) {
				continue;
			}
			preg_match_all( '/font-size\s*:\s*([^;]+);/', $rule[2], $sizes );
			foreach ( $sizes[1] as $size ) {
				$found[] = array( $selector, trim( $size ) );
			}
		}
		return $found;
	}

	public function test_the_stylesheet_declares_font_sizes(): void {
		$this->assertGreaterThan( 5, count( $this->font_sizes() ) );
	}

	public function test_every_font_size_is_in_rem(): void {
		foreach ( $this->font_sizes() as list( $selector, $size ) ) {
			$this->assertMatchesRegularExpression( '/^[0-9.]+rem$/', $size, "$selector uses $size" );
		}
	}

	public function test_the_cancellation_reason_matches_the_lines_around_it(): void {
		$sizes = array();
		foreach ( $this->font_sizes() as list( $selector, $size ) ) {
			foreach ( explode( ',', $selector ) as $one ) {
				$sizes[ trim( $one ) ][] = $size;
			}
		}

		$this->assertSame( $sizes['.shelter-event-item__meta'], $sizes['.shelter-event-item__cancel-reason'] );
		$this->assertSame(
			$sizes['.shelter-event-list--compact .shelter-event-item__meta'],
			$sizes['.shelter-event-list--compact .shelter-event-item__cancel-reason']
		);
	}
}
