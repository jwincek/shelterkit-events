<?php
/**
 * Replacing a generated event with a special one (#4, #22).
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Tec;

use Shelter_Events\Abilities\Provider;
use Shelter_Events\Core\Cancellation;
use Shelter_Events\Core\Replacements;

final class ReplaceTest extends TecTestCase {

	public function test_replace_creates_a_draft_copy_and_cancels_the_original(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$original = $this->events_of( $program )[0];
		$title    = get_the_title( $original );

		$result = Provider::handle_shelter_replace_event( array( 'event_id' => $original ) );

		$this->assertTrue( $result['success'] );
		$replacement = (int) $result['replacement_event_id'];
		$this->assertSame( 'draft', get_post_status( $replacement ) );
		foreach ( array( '_EventStartDate', '_EventEndDate', '_EventTimezone', '_EventVenueID', '_EventOrganizerID', '_EventCost' ) as $key ) {
			$this->assertSame( get_post_meta( $original, $key, true ), get_post_meta( $replacement, $key, true ), $key );
		}
		$this->assertTrue( Cancellation::is_cancelled( $original ) );
		$this->assertSame( 'Replaced by a special event.', Cancellation::reason( $original ) );
		$this->assertSame( $title, get_the_title( $original ), 'the title carries no prefix' );
		$this->assertSame( (string) $replacement, get_post_meta( $original, Replacements::REPLACED_BY, true ) );
		$this->assertSame( (string) $original, get_post_meta( $replacement, Replacements::REPLACES, true ) );
	}

	public function test_a_failed_replace_leaves_the_original_alone_and_can_be_retried(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$original = $this->events_of( $program )[0];
		$title    = get_the_title( $original );

		add_filter( 'tribe_repository_events_update_postarr', '__return_empty_array' );
		$failed = Provider::handle_shelter_replace_event( array( 'event_id' => $original ) );
		remove_filter( 'tribe_repository_events_update_postarr', '__return_empty_array' );

		$this->assertFalse( $failed['success'] );
		$this->assertFalse( Cancellation::is_cancelled( $original ) );
		$this->assertSame( $title, get_the_title( $original ) );

		$this->assertTrue( Provider::handle_shelter_replace_event( array( 'event_id' => $original ) )['success'] );
	}

	public function test_program_lists_show_the_original_until_the_replacement_is_published(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$original    = $this->events_of( $program )[0];
		$replacement = (int) Provider::handle_shelter_replace_event( array( 'event_id' => $original ) )['replacement_event_id'];
		wp_update_post(
			array(
				'ID'         => $replacement,
				'post_title' => 'Special Adoption Day',
			)
		);

		$html = $this->render_list( $program );
		$this->assertStringContainsString( 'shelter-event-item--cancelled', $html );
		$this->assertStringNotContainsString( 'Special Adoption Day', $html );

		wp_publish_post( $replacement );

		$html = $this->render_list( $program );
		$this->assertStringContainsString( 'Special Adoption Day', $html );
		$this->assertStringNotContainsString( 'shelter-event-item--cancelled', $html );
	}

	/**
	 * The event-list block, filtered to one program.
	 *
	 * @param int $program Program post ID.
	 * @return string
	 */
	private function render_list( int $program ): string {
		$slug = get_post_field( 'post_name', $program );
		return do_blocks( '<!-- wp:shelter-events/event-list {"program":"' . $slug . '","count":20} /-->' );
	}
}
