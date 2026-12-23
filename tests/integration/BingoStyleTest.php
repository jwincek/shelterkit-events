<?php
/**
 * The event list's Bingo style and the "Bingo night" pattern.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use Shelter_Events_Blocks;

final class BingoStyleTest extends EventsTestCase {

	public function tear_down(): void {
		remove_all_filters( 'gettext_with_context' );
		parent::tear_down();
	}

	public function test_the_list_offers_a_bingo_style(): void {
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( 'shelter-events/event-list' );

		$this->assertSame(
			array(
				'default' => 'Default',
				'bingo'   => 'Bingo',
			),
			wp_list_pluck( $type->styles, 'label', 'name' )
		);
	}

	public function test_a_date_takes_the_letter_of_its_column(): void {
		$calls = array();
		foreach ( array( 1, 15, 16, 30, 31 ) as $day ) {
			$call    = Shelter_Events_Blocks::bingo_call( $day );
			$calls[] = $call['letter'] . ' ' . $call['number'];
		}

		$this->assertSame( array( 'B 1', 'B 15', 'I 16', 'I 30', 'N 31' ), $calls );
		$this->assertSame(
			array(
				'letter' => 'B',
				'number' => 1,
			),
			Shelter_Events_Blocks::bingo_call( 0 )
		);
		$this->assertSame(
			array(
				'letter' => 'N',
				'number' => 31,
			),
			Shelter_Events_Blocks::bingo_call( 40 )
		);
	}

	public function test_the_letters_follow_a_translation_of_five(): void {
		$this->translate_letters( 'ÀBCDÉ' );
		$this->assertSame( array( 'À', 'B', 'C', 'D', 'É' ), Shelter_Events_Blocks::bingo_letters() );
		$this->assertSame( 'C', Shelter_Events_Blocks::bingo_call( 31 )['letter'] );

		remove_all_filters( 'gettext_with_context' );
		$this->translate_letters( 'LOTO' );
		$this->assertSame( array( 'B', 'I', 'N', 'G', 'O' ), Shelter_Events_Blocks::bingo_letters(), 'calls need five columns' );
	}

	public function test_the_bingo_night_pattern_places_the_list_in_the_style(): void {
		$pattern = \WP_Block_Patterns_Registry::get_instance()->get_registered( 'shelterkit-events/bingo-night' );

		$this->assertIsArray( $pattern );
		$this->assertSame( array( 'shelterkit-events' ), $pattern['categories'] );
		$this->assertTrue( \WP_Block_Pattern_Categories_Registry::get_instance()->is_registered( 'shelterkit-events' ) );

		$list = $this->find_block( parse_blocks( $pattern['content'] ), 'shelter-events/event-list' );
		$this->assertNotNull( $list, 'the pattern has no event list' );
		$this->assertSame( 'is-style-bingo', $list['attrs']['className'] ?? '' );
		$this->assertSame( 'card', $list['attrs']['layout'] ?? '' );
		$this->assertArrayNotHasKey( 'program', $list['attrs'], 'a pattern cannot know a site\'s program' );
	}

	/** The preview is what shows the editor a layout or style choice. */
	public function test_the_editor_previews_the_list_from_the_server(): void {
		$type   = \WP_Block_Type_Registry::get_instance()->get_registered( 'shelter-events/event-list' );
		$handle = $type->editor_script_handles[0] ?? '';
		$script = wp_scripts()->registered[ $handle ] ?? null;

		$this->assertNotNull( $script, "editor script $handle is not registered" );
		$this->assertContains( 'wp-server-side-render', $script->deps );
	}

	/**
	 * Translate the bingo letters.
	 *
	 * @param string $letters Translation.
	 */
	private function translate_letters( string $letters ): void {
		add_filter(
			'gettext_with_context',
			static function ( $translation, $text, $context, $domain ) use ( $letters ) {
				return ( 'BINGO' === $text && 'bingo card columns' === $context && 'shelterkit-events' === $domain ) ? $letters : $translation;
			},
			10,
			4
		);
	}

	/**
	 * The first block of a name, at any depth.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @param string                           $name   Block name.
	 * @return array<string, mixed>|null
	 */
	private function find_block( array $blocks, string $name ): ?array {
		foreach ( $blocks as $block ) {
			if ( $name === $block['blockName'] ) {
				return $block;
			}
			$inner = $this->find_block( $block['innerBlocks'], $name );
			if ( null !== $inner ) {
				return $inner;
			}
		}
		return null;
	}
}
