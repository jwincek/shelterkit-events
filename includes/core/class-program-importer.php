<?php
/**
 * Program Importer — creates CPT posts from the sample programs in
 * config/events.json, on explicit administrator request.
 *
 * This never runs on activation: a plugin should not create content a user did
 * not ask for. An administrator triggers it from Events → Generate Events, and
 * the sample programs are ordinary posts they can edit or delete afterwards.
 * Once programs exist the CPT is the source of truth; the JSON is only example
 * data illustrating the shape of a program definition.
 *
 * @package Shelter_Events\Core
 */

declare( strict_types=1 );

namespace Shelter_Events\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Importer that converts the sample config/events.json programs into CPT posts.
 */
final class Program_Importer {

	/**
	 * Option key recording that a sample import has been run at least once.
	 *
	 * Kept for installs upgraded from 2.2.0 and earlier, where the import ran
	 * automatically on activation. It no longer gates the import — the gate is
	 * now the administrator's click — but it still drives the "already
	 * imported" hint on the Generate Events screen.
	 *
	 * @var string
	 */
	private const IMPORTED_FLAG = 'shelter_events_programs_imported';

	/**
	 * Whether a sample import has been run on this site.
	 */
	public static function has_imported(): bool {
		return (bool) get_option( self::IMPORTED_FLAG );
	}

	/**
	 * Create CPT posts for the sample programs in config/events.json.
	 *
	 * Programs whose slug already exists are skipped, so running this twice
	 * never duplicates a program.
	 *
	 * @return int Number of programs created.
	 */
	public static function import_from_config(): int {
		$config   = Config::get( 'events' );
		$programs = $config['programs'] ?? array();
		$venues   = $config['venues'] ?? array();
		$orgs     = $config['organizers'] ?? array();
		$cats     = $config['categories'] ?? array();
		$created  = 0;

		if ( empty( $programs ) ) {
			update_option( self::IMPORTED_FLAG, true );
			return 0;
		}

		foreach ( $programs as $slug => $program ) {
			// Match in any queryable status, not just the 'publish' default:
			// a sample the user has drafted or made private is invisible to the
			// default query, so re-importing would add a duplicate beside it.
			// That was harmless while this ran once on activation; now that an
			// administrator can press the button repeatedly, it is not.
			// 'any' deliberately excludes trashed posts — a sample the user
			// threw away should come back if they ask for it again.
			$existing = get_posts(
				array(
					'post_type'   => Program_CPT::POST_TYPE,
					'name'        => $slug,
					'post_status' => 'any',
					'numberposts' => 1,
					'fields'      => 'ids',
				)
			);

			if ( ! empty( $existing ) ) {
				continue;
			}

			// Create the CPT post.
			$post_id = wp_insert_post(
				array(
					'post_type'    => Program_CPT::POST_TYPE,
					'post_title'   => $program['title'],
					'post_content' => $program['description'] ?? '',
					'post_status'  => 'publish',
					'post_name'    => $slug,
				)
			);

			if ( is_wp_error( $post_id ) || ! $post_id ) {
				continue;
			}

			// Map JSON structure to CPT meta fields.
			$rec      = $program['recurrence'] ?? array();
			$meta_map = array(
				'recurrence_days' => $rec['days'] ?? array(),
				'start_time'      => $rec['start_time'] ?? '18:00',
				'end_time'        => $rec['end_time'] ?? '21:00',
				'timezone'        => $rec['timezone'] ?? '', // Empty: the site's time zone.
				'cost'            => $program['cost'] ?? '0',
				'currency_symbol' => $program['currency_symbol'] ?? '$',
				'featured'        => ! empty( $program['featured'] ) ? 'yes' : 'no',
				'tags'            => implode( ', ', $program['tags'] ?? array() ),
				'active'          => 'yes',
				'website_url'     => $program['website_url'] ?? '',
				'facebook_url'    => $program['facebook_url'] ?? '',
			);

			// Resolve venue from JSON venue slug.
			$venue_slug = $program['venue_slug'] ?? '';
			if ( $venue_slug && isset( $venues[ $venue_slug ] ) ) {
				$v                         = $venues[ $venue_slug ];
				$meta_map['venue_name']    = $v['venue'] ?? '';
				$meta_map['venue_address'] = $v['address'] ?? '';
				$meta_map['venue_city']    = $v['city'] ?? '';
				$meta_map['venue_state']   = $v['state'] ?? '';
				$meta_map['venue_zip']     = $v['zip'] ?? '';
			}

			// Resolve organizer from JSON organizer slug.
			$org_slug = $program['organizer_slug'] ?? '';
			if ( $org_slug && isset( $orgs[ $org_slug ] ) ) {
				$o                             = $orgs[ $org_slug ];
				$meta_map['organizer_name']    = $o['organizer'] ?? '';
				$meta_map['organizer_phone']   = $o['phone'] ?? '';
				$meta_map['organizer_email']   = $o['email'] ?? '';
				$meta_map['organizer_website'] = $o['website'] ?? '';
			}

			// Pull extra meta from the program definition.
			$program_meta                     = $program['meta'] ?? array();
			$meta_map['capacity']             = $program_meta['_shelter_capacity'] ?? '';
			$meta_map['contact_email']        = $program_meta['_shelter_contact_email'] ?? '';
			$meta_map['requires_appointment'] = ( $program_meta['_shelter_requires_appointment'] ?? '' ) === 'yes' ? 'yes' : 'no';
			$meta_map['age_restriction']      = $program_meta['_shelter_age_restriction'] ?? '';

			// Store all meta.
			foreach ( $meta_map as $field => $value ) {
				update_post_meta( $post_id, '_shelter_prog_' . $field, $value );
			}

			// Link the venue and organizer by ID (#47): the record with that
			// name, or a new one from the sample's details. Without The Events
			// Calendar the names stay, and the first generation links them.
			$meta = Program_CPT::get_all_meta( $post_id );
			foreach ( Linked_Records::kinds() as $kind ) {
				if ( ! Linked_Records::is_none( $kind, array( $kind => Linked_Records::config( $kind, $meta ) ) ) ) {
					Linked_Records::resolve(
						$kind,
						array(
							'post_id' => $post_id,
							$kind     => Linked_Records::config( $kind, $meta ),
						)
					);
				}
			}

			if ( ! empty( $program['category'] ) ) {
				self::assign_category( $post_id, (string) $program['category'], $cats );
			}

			/**
			 * Fires after a program is imported from JSON config.
			 *
			 * @param int    $post_id  The new CPT post ID.
			 * @param string $slug     The program slug from JSON.
			 * @param array  $program  The raw JSON program definition.
			 */
			do_action( 'shelter_events_program_imported', $post_id, $slug, $program );

			++$created;
		}

		update_option( self::IMPORTED_FLAG, true );

		return $created;
	}

	/**
	 * Give an imported program its category, creating the category if needed.
	 *
	 * This is the only place the plugin creates a program category (#43). A
	 * fresh install has none until an administrator imports the samples, and
	 * a category staff delete or rename stays that way. An existing category
	 * is reused as it stands, matched by slug and then by name.
	 *
	 * @param int                                 $post_id     Program post ID.
	 * @param string                              $slug        Category slug from the sample program.
	 * @param array<string, array<string, mixed>> $definitions Sample categories from config/events.json, keyed by slug.
	 */
	private static function assign_category( int $post_id, string $slug, array $definitions ): void {
		$slug = sanitize_title( $slug );
		if ( '' === $slug || ! taxonomy_exists( 'shelter_program_cat' ) ) {
			return;
		}

		$definition = $definitions[ $slug ] ?? array();
		$name       = (string) ( $definition['name'] ?? $slug );

		// By slug, then by name: WordPress lets a second category take an
		// existing name as long as its slug is new, so check the name here.
		$term = get_term_by( 'slug', $slug, 'shelter_program_cat' );
		if ( ! $term instanceof \WP_Term ) {
			$term = get_term_by( 'name', $name, 'shelter_program_cat' );
		}

		if ( $term instanceof \WP_Term ) {
			$term_id = (int) $term->term_id;
		} else {
			$created = wp_insert_term(
				$name,
				'shelter_program_cat',
				array(
					'slug'        => $slug,
					'description' => (string) ( $definition['description'] ?? '' ),
				)
			);
			if ( is_wp_error( $created ) ) {
				return;
			}
			$term_id = (int) $created['term_id'];
		}

		wp_set_object_terms( $post_id, array( $term_id ), 'shelter_program_cat' );
	}

	/**
	 * Reset the import flag (for testing or re-import).
	 */
	public static function reset(): void {
		delete_option( self::IMPORTED_FLAG );
	}
}
