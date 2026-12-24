<?php
/**
 * The event list prints each event's title at the level the block is set
 * to, h2 by default (#67).
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Tec;

final class EventListHeadingTest extends TecTestCase {

	public function set_up(): void {
		parent::set_up();
		$year = (string) ( (int) gmdate( 'Y' ) + 1 );
		foreach ( array( '03', '17' ) as $day ) {
			$event = tribe_events()->set_args(
				array(
					'title'      => "Clinic $day",
					'status'     => 'publish',
					'start_date' => "$year-02-$day 09:00:00",
					'end_date'   => "$year-02-$day 12:00:00",
					'timezone'   => 'America/New_York',
				)
			)->create();
			$this->assertInstanceOf( \WP_Post::class, $event );
		}
		$this->commit_tec();
	}

	/**
	 * Each event title's opening and closing tag names.
	 *
	 * @param string $html Rendered list.
	 * @return array<int, array{0: string, 1: string}>
	 */
	private function titles( string $html ): array {
		preg_match_all( '#<(h[1-6]) class="shelter-event-item__title">.*?</(h[1-6])>#s', $html, $m, PREG_SET_ORDER );
		return array_map( static fn( $t ) => array( $t[1], $t[2] ), $m );
	}

	/**
	 * The list, rendered with these attributes as saved JSON.
	 *
	 * @param string $json The block's attributes.
	 */
	private function render( string $json ): string {
		return do_blocks( '<!-- wp:shelter-events/event-list ' . $json . ' /-->' );
	}

	public function test_titles_are_h2_without_a_setting(): void {
		$this->assertSame( array( array( 'h2', 'h2' ), array( 'h2', 'h2' ) ), $this->titles( $this->render( '{}' ) ) );
	}

	public function test_titles_take_the_level_set_in_every_layout(): void {
		foreach ( array( 'list', 'card', 'compact' ) as $layout ) {
			foreach ( array( 2, 3, 4, 5, 6 ) as $level ) {
				$tag = "h$level";
				$this->assertSame(
					array( array( $tag, $tag ), array( $tag, $tag ) ),
					$this->titles(
						$this->render(
							wp_json_encode(
								array(
									'layout'       => $layout,
									'headingLevel' => $level,
								)
							)
						)
					),
					"$layout, level $level"
				);
			}
		}
	}

	public function test_the_bingo_style_takes_the_level_too(): void {
		$titles = $this->titles( $this->render( '{"layout":"card","headingLevel":4,"className":"is-style-bingo"}' ) );
		$this->assertSame( array( array( 'h4', 'h4' ), array( 'h4', 'h4' ) ), $titles );
	}

	public function test_a_level_wordpress_rejects_prints_h2(): void {
		foreach ( array( '1', '7', '0', '"h3"', '"three"' ) as $level ) {
			$this->assertSame( array( 'h2', 'h2' ), $this->titles( $this->render( '{"headingLevel":' . $level . '}' ) )[0] ?? null, "headingLevel $level" );
		}
	}

	/**
	 * Called directly, without WordPress's checks against block.json, the
	 * callback still prints only h2 to h6, and h2 for anything else.
	 */
	public function test_the_render_callback_called_directly_keeps_to_levels_2_to_6(): void {
		$callback = \WP_Block_Type_Registry::get_instance()->get_registered( 'shelter-events/event-list' )->render_callback;

		$this->assertSame( array( 'h2', 'h2' ), $this->titles( call_user_func( $callback, array() ) )[0] ?? null, 'no setting' );
		foreach ( array( 1, 7, 0, -3, 'h3', null ) as $level ) {
			$this->assertSame( array( 'h2', 'h2' ), $this->titles( call_user_func( $callback, array( 'headingLevel' => $level ) ) )[0] ?? null, (string) wp_json_encode( $level ) );
		}
		foreach ( array( 2, 3, 4, 5, 6, '5' ) as $level ) {
			$this->assertSame( array( "h$level", "h$level" ), $this->titles( call_user_func( $callback, array( 'headingLevel' => $level ) ) )[0] ?? null, (string) wp_json_encode( $level ) );
		}
	}

	/** The editor previews the list through WordPress's block renderer, which sends the level as text. */
	public function test_the_editor_preview_shows_the_level_chosen(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$request = new \WP_REST_Request( 'GET', '/wp/v2/block-renderer/shelter-events/event-list' );
		$request->set_param( 'context', 'edit' );

		$request->set_param( 'attributes', array( 'headingLevel' => '4' ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'h4', 'h4' ), $this->titles( $response->get_data()['rendered'] )[0] ?? null );

		$request->set_param( 'attributes', array( 'headingLevel' => '7' ) );
		$this->assertSame( 400, rest_do_request( $request )->get_status(), 'a level outside 2 to 6 is refused' );
	}

	public function test_a_level_saved_as_a_decimal_keeps_its_level(): void {
		$this->assertSame( array( 'h4', 'h4' ), $this->titles( $this->render( '{"headingLevel":4.0}' ) )[0] ?? null );
	}
}
