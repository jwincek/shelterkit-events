<?php
/**
 * The event list in a Stack group is measured at the width it lays out at.
 *
 * WordPress lets a vertical Stack wrap, and a wrapping flex container
 * measures its children at their narrowest, where the card grid is one
 * column. A Stack holding the list came out as tall as that: on a 1280px
 * page, a five-card list's rows were 455px instead of 300px, and a Stack
 * around that Stack kept 460px of empty space below the list.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class StackLayoutCssTest extends TestCase {

	/**
	 * The declarations of the rule with exactly this selector.
	 *
	 * @param string $selector Selector.
	 * @return string
	 */
	private function body( string $selector ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a file that ships with the plugin, in a unit test; WordPress isn't loaded.
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/front.css' ) );
		preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER );
		foreach ( $rules as $rule ) {
			if ( trim( (string) preg_replace( '/\s+/', ' ', $rule[1] ) ) === $selector ) {
				return $rule[2];
			}
		}
		$this->fail( "No rule for $selector" );
	}

	public function test_a_vertical_stack_holding_the_list_does_not_wrap(): void {
		$this->assertMatchesRegularExpression(
			'/flex-wrap\s*:\s*nowrap/',
			$this->body( '.is-layout-flex.is-vertical:has(.wp-block-shelter-events-event-list)' )
		);
	}

	public function test_in_a_flex_layout_the_list_takes_the_full_width(): void {
		$body = $this->body( '.is-layout-flex > .wp-block-shelter-events-event-list' );

		$this->assertMatchesRegularExpression( '/(?:^|;)\s*width\s*:\s*100%/', $body );
		$this->assertMatchesRegularExpression( '/box-sizing\s*:\s*border-box/', $body );
	}
}
