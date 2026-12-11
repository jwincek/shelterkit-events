<?php
/**
 * Visitor-facing program details: appointment, age restriction, capacity,
 * contact email and Facebook page.
 *
 * Staff set these on the program. Generation and sync copy them onto every
 * event as `_shelter_*` meta, and this class is the one place that reads them
 * back for output: the event-list block, the single event page, both REST
 * endpoints and the list-programs ability.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Reads, normalises and renders the five program details.
 */
final class Shelter_Events_Details {

	/**
	 * Detail name => the meta key it is stored under, on events and in the
	 * `meta` array of a program config.
	 *
	 * @var array<string, string>
	 */
	public const META_KEYS = array(
		'requires_appointment' => '_shelter_requires_appointment',
		'age_restriction'      => '_shelter_age_restriction',
		'capacity'             => '_shelter_capacity',
		'contact_email'        => '_shelter_contact_email',
		'facebook_url'         => '_shelter_facebook_url',
	);

	/**
	 * Hook the details onto The Events Calendar's single event page.
	 *
	 * TEC renders an event with blocks in its content through a different
	 * template from one without, so both need a hook. Generated events have
	 * no blocks; a replacement saved in the block editor does.
	 *
	 * Priority 5 puts the details straight after the description, ahead of
	 * the "Add to calendar" links TEC prints on the same hook at 10.
	 */
	public static function init(): void {
		add_action( 'tribe_events_single_event_after_the_content', array( __CLASS__, 'print_for_current_event' ), 5 );
		add_action( 'tribe_template_after_include:events/single-event/content', array( __CLASS__, 'print_for_current_event' ) );
	}

	/**
	 * The details stored on an event.
	 *
	 * @param int $event_id Event post ID.
	 * @return array{requires_appointment: bool, age_restriction: string, capacity: string, contact_email: string, facebook_url: string}
	 */
	public static function for_event( int $event_id ): array {
		$meta = array();
		foreach ( self::META_KEYS as $key ) {
			$meta[ $key ] = get_post_meta( $event_id, $key, true );
		}
		return self::from_meta( $meta );
	}

	/**
	 * The details of a program, from a config built by
	 * Program_CPT::get_active_programs().
	 *
	 * The config keeps the Facebook URL at the top level, where generation
	 * and the sample import read it, rather than in `meta`.
	 *
	 * @param array $program Program config.
	 * @return array{requires_appointment: bool, age_restriction: string, capacity: string, contact_email: string, facebook_url: string}
	 */
	public static function for_program( array $program ): array {
		return self::from_meta(
			array( self::META_KEYS['facebook_url'] => $program['facebook_url'] ?? '' ) + (array) ( $program['meta'] ?? array() )
		);
	}

	/**
	 * Normalise raw values keyed by meta key.
	 *
	 * Sync writes an empty string when staff clear a field, where generation
	 * writes nothing, so '' and a missing key both mean "not set". An address
	 * that is not a valid email, or a Facebook URL that is not an http(s)
	 * address, is treated as not set rather than linked.
	 *
	 * @param array $meta Raw values keyed by meta key.
	 * @return array{requires_appointment: bool, age_restriction: string, capacity: string, contact_email: string, facebook_url: string}
	 */
	public static function from_meta( array $meta ): array {
		$text = static function ( $value ): string {
			return is_scalar( $value ) ? trim( sanitize_text_field( (string) $value ) ) : '';
		};

		$email = sanitize_email( $text( $meta[ self::META_KEYS['contact_email'] ] ?? '' ) );
		$url   = $text( $meta[ self::META_KEYS['facebook_url'] ] ?? '' );
		$url   = '' !== $url ? esc_url_raw( $url, array( 'http', 'https' ) ) : '';

		return array(
			'requires_appointment' => 'yes' === ( $meta[ self::META_KEYS['requires_appointment'] ] ?? '' ),
			'age_restriction'      => $text( $meta[ self::META_KEYS['age_restriction'] ] ?? '' ),
			'capacity'             => $text( $meta[ self::META_KEYS['capacity'] ] ?? '' ),
			'contact_email'        => is_email( $email ) ? $email : '',
			'facebook_url'         => '' !== $url && wp_parse_url( $url, PHP_URL_HOST ) ? $url : '',
		);
	}

	/**
	 * The details as an HTML list, or '' when none is set.
	 *
	 * @param array  $details   Output of for_event(), for_program() or from_meta().
	 * @param string $modifier  Optional BEM modifier for the list, e.g. 'single'.
	 * @return string
	 */
	public static function render( array $details, string $modifier = '' ): string {
		$items = array();

		if ( ! empty( $details['requires_appointment'] ) ) {
			$items['appointment'] = esc_html__( 'Appointment required', 'shelterkit-events' );
		}

		if ( '' !== ( $details['age_restriction'] ?? '' ) ) {
			$items['age'] = esc_html(
				sprintf(
					/* translators: %s: the program's age restriction as staff entered it, e.g. "18+". */
					__( 'Age restriction: %s', 'shelterkit-events' ),
					$details['age_restriction']
				)
			);
		}

		if ( '' !== ( $details['capacity'] ?? '' ) ) {
			$items['capacity'] = esc_html(
				sprintf(
					/* translators: %s: the program's capacity as staff entered it, e.g. "120". */
					__( 'Capacity: %s', 'shelterkit-events' ),
					$details['capacity']
				)
			);
		}

		if ( '' !== ( $details['contact_email'] ?? '' ) ) {
			$items['contact'] = sprintf(
				/* translators: %s: an email link. */
				esc_html__( 'Contact: %s', 'shelterkit-events' ),
				sprintf(
					'<a href="%1$s">%2$s</a>',
					esc_url( 'mailto:' . $details['contact_email'] ),
					esc_html( $details['contact_email'] )
				)
			);
		}

		if ( '' !== ( $details['facebook_url'] ?? '' ) ) {
			$items['facebook'] = sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( $details['facebook_url'] ),
				esc_html__( 'Facebook page', 'shelterkit-events' )
			);
		}

		if ( empty( $items ) ) {
			return '';
		}

		$class = 'shelter-event-details' . ( '' !== $modifier ? ' shelter-event-details--' . sanitize_html_class( $modifier ) : '' );

		$html = '<ul class="' . esc_attr( $class ) . '">';
		foreach ( $items as $name => $item ) {
			$html .= '<li class="' . esc_attr( 'shelter-event-details__' . $name ) . '">' . $item . '</li>';
		}
		return $html . '</ul>';
	}

	/**
	 * Print the current event's details on its single page.
	 */
	public static function print_for_current_event(): void {
		$event_id = (int) get_the_ID();

		if ( ! $event_id || ! is_singular( 'tribe_events' ) || get_queried_object_id() !== $event_id ) {
			return;
		}

		echo wp_kses( self::render( self::for_event( $event_id ), 'single' ), self::allowed_html() );
	}

	/**
	 * The markup render() produces, for wp_kses() at the point of output.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_html(): array {
		return array(
			'ul' => array( 'class' => true ),
			'li' => array( 'class' => true ),
			'a'  => array( 'href' => true ),
		);
	}
}
