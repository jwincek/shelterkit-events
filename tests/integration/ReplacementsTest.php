<?php
/**
 * A replaced date stays visible until its replacement is published (#22).
 *
 * Replace creates the replacement as a draft. The event-list block and
 * GET /upcoming used to hide the original as soon as it had a replacement, so
 * the date vanished from public lists while the replacement was unpublished,
 * and a list filtered to one program never showed the replacement at all.
 *
 * The replace handler itself needs TEC's ORM and is checked on a real site;
 * these tests cover how lists and the editor read a replacement pair.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use Shelter_Events\Core\Replacements;

final class ReplacementsTest extends EventsTestCase {

	public function tear_down(): void {
		unset( $GLOBALS['post'], $GLOBALS['current_screen'] );
		parent::tear_down();
	}

	// ── Which replacements count ─────────────────────────────────────────────

	public function test_only_a_published_replacement_counts(): void {
		$original    = $this->make_event( '2027-01-05' );
		$replacement = $this->make_event( '2027-01-05', 'draft' );
		$this->pair( $original, $replacement );

		$this->assertNull( Replacements::published_replacement( $original ), 'a draft replacement counted' );

		wp_publish_post( $replacement );
		$this->assertSame( $replacement, Replacements::published_replacement( $original )->ID );

		wp_trash_post( $replacement );
		$this->assertNull( Replacements::published_replacement( $original ), 'a trashed replacement counted' );
	}

	public function test_a_replacement_that_no_longer_exists_does_not_count(): void {
		$original = $this->make_event( '2027-01-05' );
		update_post_meta( $original, Replacements::REPLACED_BY, 999999 );

		$this->assertNull( Replacements::published_replacement( $original ) );
	}

	// ── Event lists ──────────────────────────────────────────────────────────

	public function test_an_original_stays_listed_while_its_replacement_is_a_draft(): void {
		$original    = $this->make_event( '2027-01-05' );
		$replacement = $this->make_event( '2027-01-05', 'draft' );
		$this->pair( $original, $replacement );
		$other = $this->make_event( '2027-01-07' );

		$this->assertSame( array( $original, $other ), $this->list_ids( array( $original, $other ) ) );
	}

	/**
	 * A list filtered to one program only finds the program's own events.
	 */
	public function test_a_published_replacement_takes_its_originals_place(): void {
		$original    = $this->make_event( '2027-01-05' );
		$replacement = $this->make_event( '2027-01-05' );
		$this->pair( $original, $replacement );
		$other = $this->make_event( '2027-01-07' );

		$this->assertSame( array( $replacement, $other ), $this->list_ids( array( $original, $other ) ) );
	}

	/**
	 * An unfiltered list finds the published replacement on its own.
	 */
	public function test_a_replacement_already_listed_appears_once(): void {
		$original    = $this->make_event( '2027-01-05' );
		$replacement = $this->make_event( '2027-01-05' );
		$this->pair( $original, $replacement );

		$this->assertSame( array( $replacement ), $this->list_ids( array( $original, $replacement ) ) );
	}

	public function test_a_replacement_on_another_day_is_listed_in_date_order(): void {
		$original    = $this->make_event( '2027-01-05' );
		$replacement = $this->make_event( '2027-01-09' );
		$this->pair( $original, $replacement );
		$other = $this->make_event( '2027-01-07' );

		$this->assertSame( array( $other, $replacement ), $this->list_ids( array( $original, $other ) ) );
	}

	// ── The notice on the replacement's edit screen ──────────────────────────

	public function test_the_notice_names_the_original_without_its_prefix(): void {
		$original    = $this->make_event( '2027-01-05', 'publish', '[CANCELLED] BINGO — Tuesday, January 5, 2027' );
		$replacement = $this->make_event( '2027-01-05', 'draft' );
		$this->pair( $original, $replacement );

		$text = Replacements::editor_notice( get_post( $replacement ) );
		$this->assertStringContainsString( '“BINGO — Tuesday, January 5, 2027”', $text );
		$this->assertStringNotContainsString( '[CANCELLED]', $text );
	}

	public function test_there_is_no_notice_once_published_or_for_other_events(): void {
		$original    = $this->make_event( '2027-01-05' );
		$replacement = $this->make_event( '2027-01-05' );
		$this->pair( $original, $replacement );

		$this->assertSame( '', Replacements::editor_notice( get_post( $replacement ) ), 'a published replacement got a notice' );
		$this->assertSame( '', Replacements::editor_notice( get_post( $this->make_event( '2027-01-06', 'draft' ) ) ), 'an ordinary draft got a notice' );
	}

	public function test_the_classic_editor_prints_the_notice(): void {
		$replacement       = $this->draft_replacement();
		$GLOBALS['post']   = get_post( $replacement ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the editor screen's global post.
		$screen            = \WP_Screen::get( 'post' );
		$screen->post_type = 'tribe_events';
		$screen->is_block_editor( false );
		$screen->set_current_screen();

		ob_start();
		( new \Shelter_Events_Admin() )->print_replacement_notice();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'notice-warning', $html );
		$this->assertStringContainsString( 'until you publish this one', $html );
	}

	public function test_the_block_editor_gets_the_notice_as_an_editor_notice(): void {
		$replacement     = $this->draft_replacement();
		$GLOBALS['post'] = get_post( $replacement ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the editor screen's global post.

		( new \Shelter_Events_Admin() )->enqueue_replacement_notice();

		$after = implode( "\n", (array) wp_scripts()->get_data( 'wp-notices', 'after' ) );
		$this->assertStringContainsString( 'createNotice', $after );
		$this->assertStringContainsString( 'until you publish this one', $after );
	}

	// ── Helpers ──────────────────────────────────────────────────────────────

	/**
	 * An event post with TEC's start and end meta.
	 *
	 * @param string $date   Y-m-d.
	 * @param string $status Post status.
	 * @param string $title  Post title.
	 * @return int Post ID.
	 */
	private function make_event( string $date, string $status = 'publish', string $title = 'An event' ): int {
		$event = self::factory()->post->create(
			array(
				'post_type'   => 'tribe_events',
				'post_status' => $status,
				'post_title'  => $title,
			)
		);
		update_post_meta( $event, '_EventStartDate', $date . ' 18:00:00' );
		update_post_meta( $event, '_EventEndDate', $date . ' 21:00:00' );
		return $event;
	}

	/**
	 * Link an original and its replacement the way Replace does.
	 *
	 * @param int $original    Original event ID.
	 * @param int $replacement Replacement event ID.
	 */
	private function pair( int $original, int $replacement ): void {
		update_post_meta( $original, '_shelter_cancelled', '1' );
		update_post_meta( $original, Replacements::REPLACED_BY, $replacement );
		update_post_meta( $replacement, Replacements::REPLACES, $original );
	}

	/**
	 * A draft replacement for a fresh original.
	 *
	 * @return int Replacement event ID.
	 */
	private function draft_replacement(): int {
		$original    = $this->make_event( '2027-01-05' );
		$replacement = $this->make_event( '2027-01-05', 'draft' );
		$this->pair( $original, $replacement );
		return $replacement;
	}

	/**
	 * IDs of the list Replacements::apply_to_list() makes from these events.
	 *
	 * @param int[] $ids Event IDs in query order.
	 * @return int[]
	 */
	private function list_ids( array $ids ): array {
		return wp_list_pluck( Replacements::apply_to_list( array_map( 'get_post', $ids ) ), 'ID' );
	}
}
