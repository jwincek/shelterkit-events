<?php
/**
 * The event list's heading level setting, and the levels the plugin's own
 * template and pattern ask for (#67).
 *
 * Event titles were always level 3, so the events archive, where the list
 * sits straight under the page's level 1 title, skipped a level.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

final class EventListHeadingTest extends EventsTestCase {

	public function test_the_list_offers_levels_2_to_6_and_defaults_to_2(): void {
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( 'shelter-events/event-list' );

		$this->assertSame(
			array(
				'type'    => 'integer',
				'default' => 2,
				'enum'    => array( 2, 3, 4, 5, 6 ),
			),
			array_intersect_key( $type->attributes['headingLevel'] ?? array(), array_flip( array( 'type', 'default', 'enum' ) ) )
		);
	}

	/** The server and the editor read one list, block.json's, so they can't drift apart. */
	public function test_the_server_registers_the_attributes_block_json_declares(): void {
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( 'shelter-events/event-list' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a file that ships with the plugin, in a test; WP_Filesystem is not initialised here.
		$json = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/blocks/shelter-event-list/block.json' ), true );

		foreach ( $json['attributes'] as $name => $schema ) {
			$this->assertSame( $schema, array_intersect_key( $type->attributes[ $name ] ?? array(), $schema ), $name );
		}
	}

	public function test_the_editor_offers_the_same_levels_and_saves_a_number(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a file that ships with the plugin, in a test; WP_Filesystem is not initialised here.
		$editor = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/js/editor.js' );

		$this->assertSame( 1, preg_match( "/label: __\\(\\s*'Event title heading level',\\s*'shelterkit-events'\\s*\\),.*?value: headingLevel,\\s*options: \\[(.*?)\\],/s", $editor, $m ), 'the list has a heading level select' );
		preg_match_all( "/\\{ label: 'H(\\d)', value: '(\\d)' \\}/", $m[1], $options, PREG_SET_ORDER );
		$this->assertSame( array( '2', '3', '4', '5', '6' ), array_column( $options, 2 ) );
		$this->assertSame( array_column( $options, 1 ), array_column( $options, 2 ), 'each label names its level' );
		$this->assertMatchesRegularExpression( '/setAttributes\( \{ headingLevel: parseInt\( val, 10 \) \} \)/', $editor );
	}

	public function test_the_events_archive_lists_titles_one_level_below_its_page_title(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a file that ships with the plugin, in a test; WP_Filesystem is not initialised here.
		$blocks = parse_blocks( (string) file_get_contents( dirname( __DIR__, 2 ) . '/templates/archive-shelter-events.html' ) );
		$main   = $this->find_block( $blocks, 'core/group' );

		$this->assertNotNull( $main );
		$headings = array_values( array_filter( $main['innerBlocks'], static fn( $b ) => 'core/heading' === $b['blockName'] ) );
		$this->assertSame( 1, $headings[0]['attrs']['level'] ?? 2, 'the archive is titled at level 1' );
		$this->assertSame( 2, $this->find_block( $blocks, 'shelter-events/event-list' )['attrs']['headingLevel'] ?? null );
	}

	public function test_the_bingo_night_pattern_lists_titles_below_its_heading(): void {
		$pattern = \WP_Block_Patterns_Registry::get_instance()->get_registered( 'shelterkit-events/bingo-night' );
		$blocks  = parse_blocks( $pattern['content'] );

		$this->assertSame( 2, $this->find_block( $blocks, 'core/heading' )['attrs']['level'] ?? 2, 'the pattern is titled at level 2' );
		$this->assertSame( 3, $this->find_block( $blocks, 'shelter-events/event-list' )['attrs']['headingLevel'] ?? null );
	}

	/**
	 * The first block of this name, searching inner blocks too.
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
