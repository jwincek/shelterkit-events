<?php
/**
 * Appointment, age restriction, capacity and contact email reach visitors:
 * the event-list block, the single event page, both REST endpoints and the
 * list-programs ability.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use Shelter_Events\Abilities\Provider;
use Shelter_Events\Core\Program_CPT;
use Shelter_Events_Details;
use WP_Block_Type_Registry;
use WP_REST_Request;
use WP_REST_Server;

final class ProgramDetailsTest extends EventsTestCase {

	private const ALL_SET = array(
		'_shelter_requires_appointment' => 'yes',
		'_shelter_age_restriction'      => '18+',
		'_shelter_capacity'             => '25',
		'_shelter_contact_email'        => 'clinic@example.org',
		'_shelter_facebook_url'         => 'https://www.facebook.com/ExampleClinic',
	);

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		if ( post_type_exists( 'tribe_events' ) ) {
			unregister_post_type( 'tribe_events' );
		}
		parent::tear_down();
	}

	// ── Reading ──────────────────────────────────────────────────────────────

	public function test_all_five_are_read_from_meta(): void {
		$this->assertSame(
			array(
				'requires_appointment' => true,
				'age_restriction'      => '18+',
				'capacity'             => '25',
				'contact_email'        => 'clinic@example.org',
				'facebook_url'         => 'https://www.facebook.com/ExampleClinic',
			),
			Shelter_Events_Details::from_meta( self::ALL_SET )
		);
	}

	/**
	 * Sync writes '' when staff clear a field, where generation writes no row
	 * at all. Both mean "not set", and so does an appointment flag of 'no'.
	 */
	public function test_empty_missing_and_no_all_mean_not_set(): void {
		$expected = array(
			'requires_appointment' => false,
			'age_restriction'      => '',
			'capacity'             => '',
			'contact_email'        => '',
			'facebook_url'         => '',
		);

		$this->assertSame( $expected, Shelter_Events_Details::from_meta( array() ) );
		$this->assertSame(
			$expected,
			Shelter_Events_Details::from_meta(
				array(
					'_shelter_requires_appointment' => 'no',
					'_shelter_age_restriction'      => '   ',
					'_shelter_capacity'             => '',
					'_shelter_contact_email'        => '',
					'_shelter_facebook_url'         => '',
				)
			)
		);
	}

	public function test_an_invalid_email_is_not_set_rather_than_linked(): void {
		$details = Shelter_Events_Details::from_meta( array( '_shelter_contact_email' => 'call the front desk' ) );

		$this->assertSame( '', $details['contact_email'] );
	}

	public function test_a_facebook_url_that_is_not_a_web_address_is_not_set(): void {
		foreach ( array( 'javascript:alert(1)', 'mailto:clinic@example.org', 'ftp://example.org/page', 'https://' ) as $value ) {
			$details = Shelter_Events_Details::from_meta( array( '_shelter_facebook_url' => $value ) );
			$this->assertSame( '', $details['facebook_url'], $value );
		}
	}

	public function test_a_value_of_the_wrong_type_is_not_set(): void {
		$details = Shelter_Events_Details::from_meta( array( '_shelter_capacity' => array( '25' ) ) );

		$this->assertSame( '', $details['capacity'] );
	}

	public function test_for_event_reads_the_events_own_meta(): void {
		$event_id = self::factory()->post->create();
		foreach ( self::ALL_SET as $key => $value ) {
			update_post_meta( $event_id, $key, $value );
		}

		$this->assertSame( Shelter_Events_Details::from_meta( self::ALL_SET ), Shelter_Events_Details::for_event( $event_id ) );
	}

	// ── Rendering ────────────────────────────────────────────────────────────

	public function test_nothing_is_rendered_when_nothing_is_set(): void {
		$this->assertSame( '', Shelter_Events_Details::render( Shelter_Events_Details::from_meta( array() ) ) );
	}

	public function test_all_five_render_as_a_list_with_email_and_facebook_links(): void {
		$html = Shelter_Events_Details::render( Shelter_Events_Details::from_meta( self::ALL_SET ) );

		$this->assertStringStartsWith( '<ul class="shelter-event-details">', $html );
		$this->assertSame( 5, substr_count( $html, '<li ' ) );
		$this->assertStringContainsString( '<li class="shelter-event-details__facebook"><a href="https://www.facebook.com/ExampleClinic">Facebook page</a></li>', $html );
		$this->assertStringContainsString( '>Appointment required</li>', $html );
		$this->assertStringContainsString( '>Age restriction: 18+</li>', $html );
		$this->assertStringContainsString( '>Capacity: 25</li>', $html );
		$this->assertStringContainsString( 'Contact: <a href="mailto:clinic@example.org">clinic@example.org</a>', $html );
	}

	public function test_only_what_is_set_is_rendered(): void {
		$html = Shelter_Events_Details::render(
			Shelter_Events_Details::from_meta( array( '_shelter_requires_appointment' => 'yes' ) )
		);

		$this->assertSame( '<ul class="shelter-event-details"><li class="shelter-event-details__appointment">Appointment required</li></ul>', $html );
	}

	public function test_staff_text_is_escaped(): void {
		$html = Shelter_Events_Details::render(
			Shelter_Events_Details::from_meta(
				array(
					'_shelter_age_restriction' => 'Kids & adults <script>alert(1)</script>',
					'_shelter_capacity'        => '"25"',
				)
			)
		);

		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringContainsString( 'Kids &amp; adults', $html );
		$this->assertStringContainsString( 'Capacity: &quot;25&quot;', $html );
	}

	public function test_a_modifier_adds_a_class(): void {
		$html = Shelter_Events_Details::render( Shelter_Events_Details::from_meta( self::ALL_SET ), 'single' );

		$this->assertStringStartsWith( '<ul class="shelter-event-details shelter-event-details--single">', $html );
	}

	public function test_the_rendered_markup_survives_the_output_allowlist(): void {
		$html = Shelter_Events_Details::render( Shelter_Events_Details::from_meta( self::ALL_SET ), 'single' );

		$this->assertSame( $html, wp_kses( $html, Shelter_Events_Details::allowed_html() ) );
	}

	// ── Single event page ────────────────────────────────────────────────────

	/**
	 * TEC is not installed in the test environment, so the event post type is
	 * registered here just far enough for is_singular() to recognise its pages.
	 */
	private function make_event( array $meta ): int {
		register_post_type( 'tribe_events', array( 'public' => true ) );
		$event_id = self::factory()->post->create( array( 'post_type' => 'tribe_events' ) );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $event_id, $key, $value );
		}
		return $event_id;
	}

	/**
	 * @return array<string, string> Output of each single-event hook, by hook.
	 */
	private function single_event_output(): array {
		$output = array();
		foreach ( array( 'tribe_events_single_event_after_the_content', 'tribe_template_after_include:events/single-event/content' ) as $hook ) {
			ob_start();
			do_action( $hook );
			$output[ $hook ] = (string) ob_get_clean();
		}
		return $output;
	}

	public function test_the_single_event_page_shows_the_details_in_both_templates(): void {
		$event_id = $this->make_event( self::ALL_SET );
		$this->go_to( get_permalink( $event_id ) );
		$this->assertTrue( is_singular( 'tribe_events' ), 'fixture: on the event page' );
		setup_postdata( get_post( $event_id ) );

		foreach ( $this->single_event_output() as $hook => $html ) {
			$this->assertStringContainsString( 'shelter-event-details--single', $html, $hook );
			$this->assertStringContainsString( 'mailto:clinic@example.org', $html, $hook );
			$this->assertStringContainsString( 'href="https://www.facebook.com/ExampleClinic"', $html, $hook );
		}
	}

	public function test_an_event_with_no_details_prints_nothing(): void {
		$event_id = $this->make_event( array( '_shelter_requires_appointment' => 'no' ) );
		$this->go_to( get_permalink( $event_id ) );
		setup_postdata( get_post( $event_id ) );

		$this->assertSame( array( '', '' ), array_values( $this->single_event_output() ) );
	}

	/**
	 * The hooks can fire for an event shown inside another page, an embed or
	 * a related-events list. Only the page's own event gets the panel.
	 */
	public function test_nothing_is_printed_for_an_event_that_is_not_the_page(): void {
		$page_event  = $this->make_event( array() );
		$other_event = $this->make_event( self::ALL_SET );
		$this->go_to( get_permalink( $page_event ) );

		// The current post becomes the other event, as inside a secondary loop.
		// go_to() set $post to the page's event; setup_postdata() alone does not
		// change it, and get_the_ID() reads it.
		$GLOBALS['post'] = get_post( $other_event ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- simulating a secondary loop.
		setup_postdata( $GLOBALS['post'] );
		$this->assertSame( $other_event, get_the_ID(), 'fixture: the other event is current' );

		$this->assertSame( array( '', '' ), array_values( $this->single_event_output() ) );
	}

	// ── Block ────────────────────────────────────────────────────────────────

	public function test_the_block_shows_details_by_default_with_a_toggle(): void {
		$block = WP_Block_Type_Registry::get_instance()->get_registered( 'shelter-events/event-list' );

		$this->assertNotNull( $block );
		$this->assertSame( 'boolean', $block->attributes['showDetails']['type'] );
		$this->assertTrue( $block->attributes['showDetails']['default'] );

		$json = wp_json_file_decode( SHELTER_EVENTS_DIR . 'blocks/shelter-event-list/block.json', array( 'associative' => true ) );
		$this->assertSame( $block->attributes['showDetails'], $json['attributes']['showDetails'], 'block.json and the PHP registration agree' );
	}

	// ── REST and abilities ───────────────────────────────────────────────────

	private function clinic(): int {
		return $this->make_program(
			array(
				'requires_appointment' => 'yes',
				'age_restriction'      => '18+',
				'capacity'             => '25',
				'contact_email'        => 'clinic@example.org',
				'facebook_url'         => 'https://www.facebook.com/ExampleClinic',
			),
			array(
				'post_title' => 'Clinic',
				'post_name'  => 'clinic',
			)
		);
	}

	private const EXPECTED = array(
		'requires_appointment' => true,
		'age_restriction'      => '18+',
		'capacity'             => '25',
		'contact_email'        => 'clinic@example.org',
		'facebook_url'         => 'https://www.facebook.com/ExampleClinic',
	);

	public function test_rest_programs_includes_the_details(): void {
		$this->clinic();
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );

		$response = $wp_rest_server->dispatch( new WP_REST_Request( 'GET', '/shelter-events/v1/programs' ) );
		$this->assertSame( 200, $response->get_status() );

		$clinic = wp_list_filter( $response->get_data(), array( 'slug' => 'clinic' ) );
		$this->assertCount( 1, $clinic );
		$this->assertSame( self::EXPECTED, array_intersect_key( reset( $clinic ), self::EXPECTED ) );
	}

	public function test_the_list_programs_ability_includes_the_details(): void {
		$this->clinic();

		$result = Provider::handle_shelter_list_programs( array() );

		$clinic = wp_list_filter( $result['programs'], array( 'slug' => 'clinic' ) );
		$this->assertCount( 1, $clinic );
		$this->assertSame( self::EXPECTED, array_intersect_key( reset( $clinic ), self::EXPECTED ) );
	}

	/**
	 * get_active_programs() is where the values are copied from the program
	 * fields into the config the details are read from.
	 */
	public function test_the_program_config_carries_the_keys_events_are_read_by(): void {
		$id = $this->clinic();

		$config = Program_CPT::get_active_programs()[ $id ];

		$this->assertSame( self::EXPECTED, Shelter_Events_Details::for_program( $config ) );
	}
}
