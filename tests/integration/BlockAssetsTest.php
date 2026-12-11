<?php
/**
 * The block's script and stylesheet URLs change with every release (#25).
 *
 * WordPress puts a version on each asset URL so browsers fetch the new file
 * after an update. For a block script it takes the version from the script's
 * .asset.php, ahead of block.json's. editor.asset.php held the literal 2.2.0
 * while editor.js changed, so browsers kept serving the old editor script.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

final class BlockAssetsTest extends EventsTestCase {

	private const BLOCK = 'shelter-events/event-list';

	public function test_the_editor_script_url_carries_the_plugin_version(): void {
		$handle = $this->block()->editor_script_handles[0] ?? '';
		$this->assertNotSame( '', $handle, 'the block registered no editor script' );

		$script = wp_scripts()->registered[ $handle ] ?? null;
		$this->assertNotNull( $script, "editor script $handle is not registered" );
		$this->assertSame( SHELTER_EVENTS_VERSION, $script->ver );
		$this->assertContains( 'wp-blocks', $script->deps, 'the asset file\'s dependencies were not applied' );
	}

	public function test_the_stylesheet_url_carries_the_plugin_version(): void {
		$handle = $this->block()->style_handles[0] ?? '';
		$this->assertNotSame( '', $handle, 'the block registered no stylesheet' );

		$style = wp_styles()->registered[ $handle ] ?? null;
		$this->assertNotNull( $style, "stylesheet $handle is not registered" );
		$this->assertSame( SHELTER_EVENTS_VERSION, $style->ver );
	}

	/**
	 * The registered block type.
	 *
	 * @return \WP_Block_Type
	 */
	private function block(): \WP_Block_Type {
		$block = \WP_Block_Type_Registry::get_instance()->get_registered( self::BLOCK );
		$this->assertInstanceOf( \WP_Block_Type::class, $block, self::BLOCK . ' is not registered' );
		return $block;
	}
}
