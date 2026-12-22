<?php
/**
 * Program fields are registered meta: typed, sanitised on every write, and
 * visible over REST only to users who can edit the program.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use Shelter_Events\Core\Program_CPT;
use WP_REST_Request;
use WP_REST_Server;

final class ProgramMetaTest extends EventsTestCase {

	private WP_REST_Server $server;

	public function set_up(): void {
		parent::set_up();
		global $wp_rest_server;
		$this->server   = new WP_REST_Server();
		$wp_rest_server = $this->server;
		do_action( 'rest_api_init', $this->server );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		$_POST          = array();
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function meta( int $id, string $field ) {
		return get_post_meta( $id, self::META_PREFIX . $field, true );
	}

	private function set( int $id, string $field, $value ): void {
		update_post_meta( $id, self::META_PREFIX . $field, $value );
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function request( string $method, string $route, array $params = array() ): \WP_REST_Response {
		$request = new WP_REST_Request( $method, $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_ensure_response( $this->server->dispatch( $request ) );
	}

	/**
	 * @return string[] The program meta keys a response carries.
	 */
	private function program_keys_in( array $data ): array {
		return array_values(
			array_filter(
				array_keys( (array) ( $data['meta'] ?? array() ) ),
				static fn( $key ) => str_starts_with( (string) $key, self::META_PREFIX )
			)
		);
	}

	// ── Registration ─────────────────────────────────────────────────────────

	public function test_every_program_field_is_registered(): void {
		$registered = array_keys( get_registered_meta_keys( 'post', Program_CPT::POST_TYPE ) );
		$fields     = array_keys( Program_CPT::get_all_meta( $this->make_program() ) );

		$this->assertCount( 28, $fields );
		foreach ( $fields as $field ) {
			$this->assertContains( self::META_PREFIX . $field, $registered, $field );
		}
	}

	public function test_a_field_with_no_value_reads_as_its_default(): void {
		$id = self::factory()->post->create( array( 'post_type' => Program_CPT::POST_TYPE ) );

		$this->assertSame( 'yes', $this->meta( $id, 'active' ) );
		$this->assertSame( '18:00', $this->meta( $id, 'start_time' ) );
		$this->assertSame( array(), $this->meta( $id, 'recurrence_days' ) );
	}

	// ── Sanitising on write ──────────────────────────────────────────────────

	/**
	 * A program links its venue and organizer by post ID (#47). Whether the
	 * ID names a usable record is checked where it is used.
	 */
	public function test_the_venue_and_organizer_ids_are_stored_as_whole_numbers(): void {
		$id = $this->make_program();
		$this->assertSame( 0, $this->meta( $id, 'venue_id' ), 'none by default' );

		foreach ( array(
			array( '12', 12 ),
			array( 7, 7 ),
			array( '-12', 0 ),
			array( 'abc', 0 ),
			array( array( 3 ), 0 ),
		) as $case ) {
			$this->set( $id, 'organizer_id', $case[0] );
			$this->assertSame( (string) $case[1], (string) $this->meta( $id, 'organizer_id' ), (string) wp_json_encode( $case[0] ) );
		}
	}

	public function test_a_negative_id_is_refused_over_rest(): void {
		$id = $this->make_program();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$response = $this->request( 'POST', '/wp/v2/shelter_program/' . $id, array( 'meta' => array( self::META_PREFIX . 'venue_id' => -4 ) ) );
		$this->assertSame( 400, $response->get_status() );

		$response = $this->request( 'POST', '/wp/v2/shelter_program/' . $id, array( 'meta' => array( self::META_PREFIX . 'venue_id' => 4 ) ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '4', (string) $this->meta( $id, 'venue_id' ) );
	}

	/**
	 * The case #3 was filed for: an array written to blackout dates reached
	 * parse_blackout_dates(), which takes a string, and the daily generation
	 * run died with a TypeError.
	 */
	public function test_blackout_dates_written_as_an_array_are_stored_as_lines(): void {
		$id = $this->make_program();
		$this->set( $id, 'blackout_dates', array( '2026-12-25', 'not-a-date', '2026-12-26', 7 ) );

		$this->assertSame( "2026-12-25\n2026-12-26", $this->meta( $id, 'blackout_dates' ) );

		$programs = Program_CPT::get_active_programs();
		$this->assertSame( array( '2026-12-25', '2026-12-26' ), array_values( $programs[ $id ]['blackout_dates'] ) );
	}

	public function test_blackout_dates_drop_invalid_lines(): void {
		$id = $this->make_program();
		$this->set( $id, 'blackout_dates', "2026-12-25\r\n2026-02-30\n<b>2026-01-01</b>" );

		$this->assertSame( "2026-12-25\n2026-01-01", $this->meta( $id, 'blackout_dates' ) );
	}

	/**
	 * A value stored before the field was registered, or by a direct database
	 * write, never meets the sanitizer. Reading it must still not fatal.
	 */
	public function test_an_array_already_in_the_database_does_not_break_generation(): void {
		global $wpdb;

		$id = $this->make_program();

		// The row goes in past update_post_meta(), because that would sanitize it.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery
		$wpdb->insert(
			$wpdb->postmeta,
			array(
				'post_id'    => $id,
				'meta_key'   => self::META_PREFIX . 'blackout_dates',
				'meta_value' => maybe_serialize( array( '2026-12-25' ) ),
			)
		);
		// phpcs:enable
		wp_cache_delete( $id, 'post_meta' );
		$this->assertSame( array( '2026-12-25' ), $this->meta( $id, 'blackout_dates' ), 'fixture: the array is stored as it was' );

		$programs = Program_CPT::get_active_programs();

		$this->assertSame( array( '2026-12-25' ), array_values( $programs[ $id ]['blackout_dates'] ) );
		$this->assertSame( '2026-12-25', Program_CPT::get_all_meta( $id )['blackout_dates'] );
	}

	public function test_recurrence_days_keep_only_weekdays_once_each(): void {
		$id = $this->make_program();

		$this->set( $id, 'recurrence_days', array( 'Monday', 'funday', 'monday', ' friday ', array( 'tuesday' ) ) );
		$this->assertSame( array( 'monday', 'friday' ), $this->meta( $id, 'recurrence_days' ) );

		$this->set( $id, 'recurrence_days', 'tuesday, saturday' );
		$this->assertSame( array( 'tuesday', 'saturday' ), $this->meta( $id, 'recurrence_days' ) );
	}

	/**
	 * save_meta() stored the result of array_intersect(), which keeps the
	 * checkbox positions as keys. The stored list is now always 0-indexed.
	 */
	public function test_recurrence_days_are_stored_as_a_list(): void {
		$id = $this->make_program();
		$this->set(
			$id,
			'recurrence_days',
			array(
				2 => 'wednesday',
				5 => 'saturday',
			)
		);

		$this->assertSame( array( 'wednesday', 'saturday' ), $this->meta( $id, 'recurrence_days' ) );
	}

	/**
	 * @dataProvider provide_yes_no_values
	 */
	public function test_yes_no_fields_store_only_yes_or_no( $value, string $expected ): void {
		$id = $this->make_program();

		foreach ( array( 'active', 'requires_appointment', 'featured', 'variable_pricing' ) as $field ) {
			$this->set( $id, $field, $value );
			$this->assertSame( $expected, $this->meta( $id, $field ), $field );
		}
	}

	public static function provide_yes_no_values(): array {
		return array(
			'yes'          => array( 'yes', 'yes' ),
			'upper case'   => array( 'YES', 'yes' ),
			'checkbox on'  => array( 'on', 'yes' ),
			'true'         => array( true, 'yes' ),
			'one'          => array( 1, 'yes' ),
			'no'           => array( 'no', 'no' ),
			'anything else' => array( 'maybe', 'no' ),
			'array'        => array( array( 'yes' ), 'no' ),
		);
	}

	public function test_text_fields_are_plain_single_line_text(): void {
		$id = $this->make_program();

		$this->set( $id, 'venue_name', "<script>x</script>Main  Hall\nRoom 2" );
		$this->assertSame( 'Main Hall Room 2', $this->meta( $id, 'venue_name' ) );

		$this->set( $id, 'contact_email', array( 'a@example.org' ) );
		$this->assertSame( '', $this->meta( $id, 'contact_email' ) );
	}

	/**
	 * The program form sanitises each field itself, then the registered
	 * sanitizer runs on the same write. The two must agree on every field.
	 */
	public function test_the_program_form_saves_through_both_sanitizers(): void {
		$id = $this->make_program( array( 'featured' => 'yes' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$_POST = wp_slash(
			array(
				'shelter_program_nonce'        => wp_create_nonce( 'shelter_program_save' ),
				'shelter_prog_recurrence_days' => array( 'monday', 'friday', 'funday' ),
				'shelter_prog_active'          => 'yes',
				'shelter_prog_start_time'      => '09:30',
				'shelter_prog_venue_name'      => "O'Brien Hall",
				'shelter_prog_cost'            => '5',
				'shelter_prog_blackout_dates'  => "2026-12-25\r\nbad\n2026-12-26",
			)
		);
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Saved from the form',
			)
		);

		$this->assertSame( array( 'monday', 'friday' ), $this->meta( $id, 'recurrence_days' ) );
		$this->assertSame( 'yes', $this->meta( $id, 'active' ) );
		$this->assertSame( 'no', $this->meta( $id, 'featured' ), 'an unticked checkbox saves no' );
		$this->assertSame( '09:30', $this->meta( $id, 'start_time' ) );
		$this->assertSame( "O'Brien Hall", $this->meta( $id, 'venue_name' ) );
		$this->assertSame( '5', $this->meta( $id, 'cost' ) );
		$this->assertSame( "2026-12-25\n2026-12-26", $this->meta( $id, 'blackout_dates' ) );

		$config = Program_CPT::get_active_programs()[ $id ];
		$this->assertSame( array( 'monday', 'friday' ), $config['recurrence']['days'] );
		$this->assertSame( array( '2026-12-25', '2026-12-26' ), array_values( $config['blackout_dates'] ) );
	}

	// ── REST visibility ──────────────────────────────────────────────────────

	/**
	 * Published programs are readable anonymously. Their fields include
	 * contact details and capacity, which SECURITY.md does not list as public.
	 */
	public function test_an_anonymous_reader_sees_no_program_fields(): void {
		$id = $this->make_program( array( 'contact_email' => 'clinic@example.org' ) );

		$single = $this->request( 'GET', '/wp/v2/shelter_program/' . $id );
		$this->assertSame( 200, $single->get_status(), 'published programs are readable anonymously' );
		$this->assertSame( array(), $this->program_keys_in( $single->get_data() ) );

		$list = $this->request( 'GET', '/wp/v2/shelter_program' );
		$this->assertSame( 200, $list->get_status() );
		$this->assertNotEmpty( $list->get_data() );
		foreach ( $list->get_data() as $item ) {
			$this->assertSame( array(), $this->program_keys_in( $item ) );
		}

		$this->assertStringNotContainsString( 'clinic@example.org', wp_json_encode( $list->get_data() ) );
	}

	public function test_an_anonymous_reader_cannot_ask_for_the_edit_context(): void {
		$id = $this->make_program();

		$response = $this->request( 'GET', '/wp/v2/shelter_program/' . $id, array( 'context' => 'edit' ) );

		$this->assertSame( 401, $response->get_status() );
	}

	public function test_an_editor_sees_the_fields_in_the_edit_context(): void {
		$id = $this->make_program(
			array(
				'contact_email'  => 'clinic@example.org',
				'blackout_dates' => '2026-12-25',
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$response = $this->request( 'GET', '/wp/v2/shelter_program/' . $id, array( 'context' => 'edit' ) );
		$this->assertSame( 200, $response->get_status() );

		$meta = $response->get_data()['meta'];
		$this->assertCount( 28, $this->program_keys_in( $response->get_data() ) );
		$this->assertSame( 'clinic@example.org', $meta['_shelter_prog_contact_email'] );
		$this->assertSame( array( 'monday' ), $meta['_shelter_prog_recurrence_days'] );
		$this->assertSame( '2026-12-25', $meta['_shelter_prog_blackout_dates'] );

		$view = $this->request( 'GET', '/wp/v2/shelter_program/' . $id );
		$this->assertSame( array(), $this->program_keys_in( $view->get_data() ), 'the view context hides the fields from editors too' );
	}

	public function test_an_editor_can_write_fields_over_rest(): void {
		$id = $this->make_program();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$response = $this->request(
			'POST',
			'/wp/v2/shelter_program/' . $id,
			array(
				'meta' => array(
					'_shelter_prog_recurrence_days' => array( 'tuesday', 'thursday' ),
					'_shelter_prog_active'          => 'no',
					'_shelter_prog_blackout_dates'  => "2026-12-25\nnope",
				),
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'tuesday', 'thursday' ), $this->meta( $id, 'recurrence_days' ) );
		$this->assertSame( 'no', $this->meta( $id, 'active' ) );
		$this->assertSame( '2026-12-25', $this->meta( $id, 'blackout_dates' ) );
	}

	public function test_rest_rejects_values_outside_a_fields_choices(): void {
		$id = $this->make_program();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$days = $this->request(
			'POST',
			'/wp/v2/shelter_program/' . $id,
			array( 'meta' => array( '_shelter_prog_recurrence_days' => array( 'funday' ) ) )
		);
		$this->assertSame( 400, $days->get_status() );

		$flag = $this->request(
			'POST',
			'/wp/v2/shelter_program/' . $id,
			array( 'meta' => array( '_shelter_prog_featured' => 'maybe' ) )
		);
		$this->assertSame( 400, $flag->get_status() );

		$this->assertSame( array( 'monday' ), $this->meta( $id, 'recurrence_days' ) );
		$this->assertSame( 'no', $this->meta( $id, 'featured' ) );
	}

	/**
	 * The keys start with an underscore, which makes them protected: without
	 * an auth callback every REST write is refused, and with a permissive one
	 * anyone able to reach the route could write them.
	 */
	public function test_only_users_who_can_edit_the_program_may_edit_its_fields(): void {
		$id  = $this->make_program();
		$key = self::META_PREFIX . 'cost';

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertTrue( current_user_can( 'edit_post_meta', $id, $key ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertFalse( current_user_can( 'edit_post_meta', $id, $key ), 'an author cannot edit another user\'s program' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertFalse( current_user_can( 'edit_post_meta', $id, $key ) );
	}
}
