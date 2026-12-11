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

			// Assign taxonomy term if category is defined.
			if ( ! empty( $program['category'] ) && taxonomy_exists( 'shelter_program_cat' ) ) {
				wp_set_object_terms( $post_id, $program['category'], 'shelter_program_cat' );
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
	 * Reset the import flag (for testing or re-import).
	 */
	public static function reset(): void {
		delete_option( self::IMPORTED_FLAG );
	}
}
