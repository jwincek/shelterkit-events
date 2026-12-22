<?php
/**
 * Programs link their venue and organizer by ID (#47).
 *
 * Before, a program named them, and every generation and save looked for a
 * record with that name: details typed on a program reached the calendar
 * only when the record was new, and a rename made a second record.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Tec;

use Shelter_Events\Core\Event_Generator;
use Shelter_Events\Core\Linked_Records;
use Shelter_Events\Core\Program_CPT;
use Shelter_Events\Core\Program_Importer;

final class LinkedRecordsTest extends TecTestCase {

	private function venue( string $name, array $args = array() ): int {
		return tribe_venues()->set_args(
			array_merge(
				array(
					'venue'   => $name,
					'address' => '9 Elsewhere Rd',
					'city'    => 'Othertown',
					'status'  => 'publish',
				),
				$args
			)
		)->create()->ID;
	}

	private function count_of( string $post_type, string $title ): int {
		return count(
			get_posts(
				array(
					'post_type'   => $post_type,
					'post_status' => 'any',
					'title'       => $title,
					'numberposts' => -1,
					'fields'      => 'ids',
				)
			)
		);
	}

	private function link_of( int $program, string $kind ): int {
		return (int) get_post_meta( $program, '_shelter_prog_' . $kind . '_id', true );
	}

	private function screen( int $program ): string {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		ob_start();
		Program_CPT::render_metabox( get_post( $program ) );
		return (string) ob_get_clean();
	}

	public function test_generating_an_unlinked_program_links_it(): void {
		$program = $this->make_full_program();
		$this->assertSame( 0, $this->link_of( $program, 'venue' ) );

		$this->generate( $program );
		$event = $this->events_of( $program )[0];

		$this->assertSame( (int) get_post_meta( $event, '_EventVenueID', true ), $this->link_of( $program, 'venue' ) );
		$this->assertSame( (int) get_post_meta( $event, '_EventOrganizerID', true ), $this->link_of( $program, 'organizer' ) );
		$this->assertGreaterThan( 0, $this->link_of( $program, 'venue' ) );
	}

	public function test_editing_a_shared_venue_and_organizer_reaches_every_programs_events(): void {
		$first  = $this->make_full_program();
		$second = $this->make_full_program( array(), array( 'post_name' => 'second-program' ) );
		$this->generate( $first );
		$this->generate( $second );

		$venue     = $this->link_of( $first, 'venue' );
		$organizer = $this->link_of( $first, 'organizer' );
		$this->assertSame( $venue, $this->link_of( $second, 'venue' ) );
		tribe_venues()->where( 'id', $venue )->set( 'address', '2 Second St' )->save();
		tribe_organizers()->where( 'id', $organizer )->set( 'phone', '555-0199' )->save();

		foreach ( array( $first, $second ) as $program ) {
			$event = $this->events_of( $program )[0];
			$this->assertSame( '2 Second St', tribe_get_address( $event ) );
			$this->assertSame( '555-0199', tribe_get_organizer_phone( $event ) );
		}
	}

	public function test_a_renamed_venue_stays_one_record_when_the_program_is_saved(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$venue = $this->link_of( $program, 'venue' );

		wp_update_post(
			array(
				'ID'         => $venue,
				'post_title' => 'Test Hall, Room 2',
			)
		);
		$this->save_program( $program, array() );
		$this->generate( $program, 4 );

		$this->assertSame( 0, $this->count_of( 'tribe_venue', 'Test Hall' ), 'the old name was not made again' );
		$this->assertSame( 1, $this->count_of( 'tribe_venue', 'Test Hall, Room 2' ) );
		$this->assertSame( 'Test Hall, Room 2', get_post_meta( $program, '_shelter_prog_venue_name', true ), 'the program keeps a copy of the new name' );
		foreach ( $this->events_of( $program ) as $event ) {
			$this->assertSame( $venue, (int) get_post_meta( $event, '_EventVenueID', true ) );
		}

		wp_update_post(
			array(
				'ID'         => $venue,
				'post_title' => 'Test Hall, Room 3',
			)
		);
		$this->assertSame( 'Test Hall, Room 3', Program_CPT::get_active_programs()[ $program ]['venue']['venue'], 'the Generate page shows the new name before the program is saved' );
	}

	/**
	 * When The Events Calendar cannot make a new venue, the typed details
	 * stay on the program unlinked, generation tries again, and the events
	 * keep the venue they had (#18).
	 */
	public function test_a_new_venue_that_cannot_be_made_leaves_the_events_alone(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$hall  = $this->link_of( $program, 'venue' );
		$block = static fn( $maybe_empty, $postarr ) => 'tribe_venue' === ( $postarr['post_type'] ?? '' ) ? true : $maybe_empty;
		add_filter( 'wp_insert_post_empty_content', $block, 10, 2 );

		$this->save_program(
			$program,
			array(
				'venue_id'   => 'new',
				'venue_name' => 'Barn',
			)
		);
		remove_filter( 'wp_insert_post_empty_content', $block, 10 );

		$this->assertSame( 0, $this->link_of( $program, 'venue' ) );
		$this->assertSame( 'Barn', get_post_meta( $program, '_shelter_prog_venue_name', true ) );
		foreach ( $this->events_of( $program ) as $event ) {
			$this->assertSame( $hall, (int) get_post_meta( $event, '_EventVenueID', true ) );
		}

		$this->generate( $program, 4 );
		$this->assertSame( 'Barn', get_the_title( $this->link_of( $program, 'venue' ) ), 'the next generation makes and links it' );
	}

	public function test_choosing_another_venue_moves_the_events_and_copies_its_details(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$annex = $this->venue( 'Annex', array( 'state' => 'OH' ) );

		$this->save_program( $program, array( 'venue_id' => (string) $annex ) );

		$this->assertSame( $annex, $this->link_of( $program, 'venue' ) );
		$this->assertSame( 'Annex', get_post_meta( $program, '_shelter_prog_venue_name', true ) );
		$this->assertSame( '9 Elsewhere Rd', get_post_meta( $program, '_shelter_prog_venue_address', true ) );
		$this->assertSame( 'OH', get_post_meta( $program, '_shelter_prog_venue_state', true ) );
		foreach ( $this->events_of( $program ) as $event ) {
			$this->assertSame( 'Annex', tribe_get_venue( $event ) );
		}
	}

	public function test_adding_a_new_venue_makes_one_record_and_links_it(): void {
		$program = $this->make_full_program();
		$this->generate( $program );

		$this->save_program(
			$program,
			array(
				'venue_id'      => 'new',
				'venue_name'    => 'Barn',
				'venue_address' => '3 Farm Ln',
				'venue_state'   => 'NY',
			)
		);

		$this->assertSame( 1, $this->count_of( 'tribe_venue', 'Barn' ) );
		$barn = $this->link_of( $program, 'venue' );
		$this->assertSame( 'Barn', get_the_title( $barn ) );
		$this->assertSame( '3 Farm Ln', tribe_get_address( $barn ) );
		$this->assertSame( 'NY', tribe_get_region( $barn ) );
		foreach ( $this->events_of( $program ) as $event ) {
			$this->assertSame( $barn, (int) get_post_meta( $event, '_EventVenueID', true ) );
		}
	}

	public function test_adding_a_venue_whose_name_exists_uses_it_unchanged_and_says_so(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$hall = $this->link_of( $program, 'venue' );
		$this->save_program( $program, array( 'venue_id' => '0' ) );

		$this->save_program(
			$program,
			array(
				'venue_id'      => 'new',
				'venue_name'    => 'Test Hall',
				'venue_address' => '7 Typed St',
			)
		);

		$this->assertSame( $hall, $this->link_of( $program, 'venue' ) );
		$this->assertSame( 1, $this->count_of( 'tribe_venue', 'Test Hall' ) );
		$this->assertSame( '1 Main St', tribe_get_address( $hall ), 'the record keeps its details' );
		$this->assertStringContainsString( 'A venue named “Test Hall” already exists', $this->screen( $program ) );
		$this->assertStringNotContainsString( 'already exists', $this->screen( $program ), 'said once' );

		$this->save_program(
			$program,
			array(
				'venue_id'   => 'new',
				'venue_name' => 'Test Hall',
			)
		);
		$this->assertStringNotContainsString( 'already exists', $this->screen( $program ), 'not when it is the venue already linked' );
	}

	/**
	 * The block editor saves meta boxes in the background and follows the
	 * redirect to the edit screen, which renders the metabox unseen. That
	 * render must leave the one-time notices for the screen staff see.
	 */
	public function test_the_block_editors_background_save_leaves_the_notices(): void {
		$program = $this->make_full_program();
		$page    = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$url     = 'http://example.org/wp-admin/post.php?post=' . $program . '&action=edit&message=1';

		$this->assertSame( $url, Program_CPT::mark_meta_box_save( $url, $program ), 'not a background save' );
		$_GET['meta-box-loader'] = '1';
		try {
			$marked = Program_CPT::mark_meta_box_save( $url, $program );
			$this->assertSame( $url, Program_CPT::mark_meta_box_save( $url, $page ), 'only programs' );
		} finally {
			unset( $_GET['meta-box-loader'] );
		}
		$this->assertSame( $url . '&shelter-meta-box-save=1', $marked );

		set_transient( 'shelter_events_link_reused_' . $program, array( 'venue' => 'Test Hall' ), 60 );
		set_transient( 'shelter_events_sync_result_' . $program, array( 'updated' => 3 ), 60 );
		$_GET['shelter-meta-box-save'] = '1';
		try {
			$unseen = $this->screen( $program );
		} finally {
			unset( $_GET['shelter-meta-box-save'] );
		}
		$this->assertStringNotContainsString( 'already exists', $unseen );
		$this->assertStringNotContainsString( 'were updated', $unseen );

		$seen = $this->screen( $program );
		$this->assertStringContainsString( 'A venue named “Test Hall” already exists', $seen );
		$this->assertStringContainsString( '3 existing events were updated', $seen );
	}

	public function test_choosing_no_venue_or_organizer_unlinks_and_clears_the_copy(): void {
		$program = $this->make_full_program();
		$this->generate( $program );

		$this->save_program(
			$program,
			array(
				'venue_id'     => '0',
				'organizer_id' => '0',
			)
		);

		foreach ( array( 'venue', 'organizer' ) as $kind ) {
			$this->assertSame( 0, $this->link_of( $program, $kind ) );
			foreach ( Linked_Records::detail_fields( $kind ) as $field ) {
				$this->assertSame( '', get_post_meta( $program, '_shelter_prog_' . $field, true ), $field );
			}
		}
		$this->generate( $program, 4 );
		foreach ( $this->events_of( $program ) as $event ) {
			$this->assertSame( '', get_post_meta( $event, '_EventVenueID', true ) );
			$this->assertSame( '', get_post_meta( $event, '_EventOrganizerID', true ) );
		}
	}

	/**
	 * TEC takes a trashed venue off its events itself. The program stays
	 * linked, so restoring the venue and saving the program puts it back.
	 */
	public function test_a_trashed_linked_venue_is_not_made_again_and_restoring_it_is_enough(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$venue = $this->link_of( $program, 'venue' );
		wp_trash_post( $venue );

		$this->generate( $program, 4 );
		$this->save_program( $program, array() );

		$this->assertSame( 0, $this->count_of( 'tribe_venue', 'Test Hall' ), 'not made again outside the trash' );
		$this->assertSame( $venue, $this->link_of( $program, 'venue' ) );
		foreach ( $this->events_of( $program ) as $event ) {
			$this->assertSame( '', get_post_meta( $event, '_EventVenueID', true ) );
		}
		$this->assertStringContainsString( 'The venue this program used is in the trash or was deleted', $this->screen( $program ) );

		wp_untrash_post( $venue );
		$this->save_program( $program, array() );

		foreach ( $this->events_of( $program ) as $event ) {
			$this->assertSame( $venue, (int) get_post_meta( $event, '_EventVenueID', true ) );
		}
		$this->assertSame( 'publish', get_post_status( $venue ), 'restored as a draft, published on use as before' );
	}

	public function test_the_program_screen_offers_the_records_and_links_to_the_chosen_one(): void {
		$program = $this->make_full_program();
		$this->generate( $program );
		$this->venue( 'Annex' );
		$draft = $this->venue( 'Old Barn', array( 'status' => 'draft' ) );
		$hall  = $this->link_of( $program, 'venue' );

		$html = $this->screen( $program );

		$this->assertMatchesRegularExpression( '/<option value="' . $hall . '"\s+selected=\'selected\'>\s*Test Hall\s*<\/option>/', $html );
		$this->assertMatchesRegularExpression( '/<option value="\d+"\s*>\s*Annex\s*<\/option>/', $html );
		$this->assertMatchesRegularExpression( '/<option value="' . $draft . '"\s*>\s*Old Barn \(draft\)\s*<\/option>/', $html );
		$this->assertStringContainsString( '1 Main St, Exampleville, PA 16000', $html );
		$this->assertStringContainsString( 'post.php?post=' . $hall . '&#038;action=edit', $html );
		$this->assertStringContainsString( 'Edit this venue', $html );
		$this->assertMatchesRegularExpression( '/name="shelter_prog_venue_name"\s+value=""/', $html, 'the copy is not offered for editing' );
	}

	public function test_an_unlinked_program_with_a_new_name_offers_it_as_a_new_venue(): void {
		$program = $this->make_full_program( array( 'venue_name' => 'Not Made Yet' ) );

		$html = $this->screen( $program );

		$this->assertMatchesRegularExpression( '/<option value="new"\s+selected=\'selected\'>/', $html );
		$this->assertMatchesRegularExpression( '/name="shelter_prog_venue_name"\s+value="Not Made Yet"/', $html );
	}

	public function test_the_upgrade_links_saved_programs_to_existing_records_only(): void {
		$hall      = $this->venue( 'Test Hall', array( 'status' => 'draft' ) );
		$organizer = tribe_organizers()->set_args(
			array(
				'organizer' => 'Example Shelter',
				'status'    => 'publish',
			)
		)->create()->ID;
		$named     = $this->make_full_program();
		$unknown   = $this->make_full_program( array( 'venue_name' => 'Nowhere Hall' ), array( 'post_name' => 'unknown' ) );
		$none      = $this->make_full_program(
			array(
				'venue_name'     => '',
				'organizer_name' => '',
			),
			array( 'post_name' => 'none' )
		);
		$trashed   = $this->make_full_program( array(), array( 'post_name' => 'trashed' ) );
		wp_trash_post( $trashed );
		delete_option( Linked_Records::OPTION );

		Linked_Records::maybe_migrate();

		$this->assertSame( $hall, $this->link_of( $named, 'venue' ) );
		$this->assertSame( $organizer, $this->link_of( $named, 'organizer' ) );
		$this->assertSame( $hall, $this->link_of( $trashed, 'venue' ), 'a trashed program too, for when it is restored' );
		$this->assertSame( 0, $this->link_of( $unknown, 'venue' ), 'no record is made' );
		$this->assertSame( 0, $this->count_of( 'tribe_venue', 'Nowhere Hall' ) );
		$this->assertSame( $organizer, $this->link_of( $unknown, 'organizer' ) );
		$this->assertSame( 0, $this->link_of( $none, 'venue' ) );
		$this->assertSame( 0, $this->link_of( $none, 'organizer' ) );
		$this->assertSame( 'draft', get_post_status( $hall ), 'nothing is published' );
		$this->assertSame( '1 Main St', get_post_meta( $named, '_shelter_prog_venue_address', true ), 'the fields stay' );
		$this->assertSame( Linked_Records::VERSION, (int) get_option( Linked_Records::OPTION ) );
		$this->assertSame( 0, Linked_Records::migrate(), 'safe to repeat' );
	}

	public function test_imported_samples_are_linked_and_share_records(): void {
		Program_Importer::import_from_config();

		$programs = get_posts(
			array(
				'post_type'   => Program_CPT::POST_TYPE,
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		$this->assertCount( 2, $programs );
		$organizers = array_unique( array_map( fn( $p ) => $this->link_of( $p, 'organizer' ), $programs ) );
		$this->assertCount( 1, $organizers, 'both samples share one organizer' );
		$this->assertSame( 'Example Animal Shelter', get_the_title( $organizers[0] ) );
		$this->assertSame( 1, $this->count_of( 'tribe_organizer', 'Example Animal Shelter' ) );
		foreach ( $programs as $program ) {
			$this->assertSame( get_post_meta( $program, '_shelter_prog_venue_name', true ), get_the_title( $this->link_of( $program, 'venue' ) ) );
		}
	}

	public function test_the_old_resolvers_still_work_and_are_deprecated(): void {
		$this->setExpectedDeprecated( 'Shelter_Events\Core\Event_Generator::resolve_venue_public' );
		$this->setExpectedDeprecated( 'Shelter_Events\Core\Event_Generator::resolve_organizer_public' );
		$hall = $this->venue( 'Test Hall' );

		$this->assertSame( $hall, Event_Generator::resolve_venue_public( array( 'venue' => 'Test Hall' ) ) );
		$this->assertGreaterThan( 0, Event_Generator::resolve_organizer_public( array( 'organizer' => 'New Org' ) ) );
		$this->assertSame( 1, $this->count_of( 'tribe_organizer', 'New Org' ) );
	}
}
