<?php
/**
 * A program's venue and organizer, linked by ID (#47).
 *
 * Programs used to name their venue and organizer, and every generation
 * and save looked for a record with that exact name in The Events
 * Calendar, making one when there was none. The details typed on a program
 * reached the calendar only when its record was new, a second program's
 * different details were dropped, and a rename made a second record.
 *
 * A program now stores the record's ID, chosen on the program screen. The
 * record's details are edited on The Events Calendar's own Venue or
 * Organizer screen, so a change there reaches every program and event that
 * uses it, and renaming one renames it everywhere.
 *
 * The name and detail fields stay on the program. They hold what staff
 * type for "Add a new venue", and otherwise a copy of the linked record's
 * details, written on save, so the Generate page and an earlier version of
 * the plugin still have them.
 *
 * @package Shelter_Events\Core
 * @since 2.4.0
 */

declare( strict_types=1 );

namespace Shelter_Events\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Finds, creates, copies and migrates the venue and organizer records programs link to.
 */
final class Linked_Records {

	/**
	 * Option recording that saved programs have been linked by ID.
	 *
	 * @var string
	 */
	public const OPTION = 'shelter_events_links_version';

	/**
	 * Current version of the migration.
	 *
	 * @var int
	 */
	public const VERSION = 1;

	/**
	 * Each kind's post type, the program field with its name, and its other
	 * fields: program field => array( the key TEC's create API takes, the
	 * record's meta keys to read it from, first non-empty wins ).
	 *
	 * @var array<string, array{post_type: string, name: string, fields: array<string, array{0: string, 1: string[]}>}>
	 */
	private const KINDS = array(
		'venue'     => array(
			'post_type' => 'tribe_venue',
			'name'      => 'venue_name',
			'fields'    => array(
				'venue_address' => array( 'address', array( '_VenueAddress' ) ),
				'venue_city'    => array( 'city', array( '_VenueCity' ) ),
				// The order tribe_get_region() reads them in.
				'venue_state'   => array( 'state', array( '_VenueStateProvince', '_VenueState', '_VenueProvince' ) ),
				'venue_zip'     => array( 'zip', array( '_VenueZip' ) ),
			),
		),
		'organizer' => array(
			'post_type' => 'tribe_organizer',
			'name'      => 'organizer_name',
			'fields'    => array(
				'organizer_phone'   => array( 'phone', array( '_OrganizerPhone' ) ),
				'organizer_email'   => array( 'email', array( '_OrganizerEmail' ) ),
				'organizer_website' => array( 'website', array( '_OrganizerWebsite' ) ),
			),
		),
	);

	/**
	 * The kinds of record a program links to.
	 *
	 * @return string[] 'venue' and 'organizer'.
	 */
	public static function kinds(): array {
		return array_keys( self::KINDS );
	}

	/**
	 * The program fields that hold one kind's name and details.
	 *
	 * @param string $kind 'venue' or 'organizer'.
	 * @return string[] The name field first.
	 */
	public static function detail_fields( string $kind ): array {
		return array_merge( array( self::KINDS[ $kind ]['name'] ), array_keys( self::KINDS[ $kind ]['fields'] ) );
	}

	/**
	 * A linked record, if it can still be used.
	 *
	 * @param string $kind 'venue' or 'organizer'.
	 * @param int    $id   Record post ID.
	 * @return \WP_Post|null The record, or null when it is missing, in the
	 *                       trash or not of this kind.
	 */
	public static function get( string $kind, int $id ): ?\WP_Post {
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post instanceof \WP_Post || self::KINDS[ $kind ]['post_type'] !== $post->post_type ) {
			return null;
		}
		return in_array( $post->post_status, array( 'publish', 'draft', 'private', 'pending', 'future' ), true ) ? $post : null;
	}

	/**
	 * The records staff can choose from on the program screen.
	 *
	 * @param string $kind 'venue' or 'organizer'.
	 * @return \WP_Post[] Published and draft records, by name.
	 */
	public static function choices( string $kind ): array {
		if ( ! post_type_exists( self::KINDS[ $kind ]['post_type'] ) ) {
			return array();
		}

		return get_posts(
			array(
				'post_type'        => self::KINDS[ $kind ]['post_type'],
				'post_status'      => array( 'publish', 'draft' ),
				'numberposts'      => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_numberposts -- a shelter has a handful; the cap only bounds a runaway list.
				'orderby'          => 'title',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);
	}

	/**
	 * A program's venue or organizer, in the shape the generator reads.
	 *
	 * The name and details are the linked record's own when it can be used,
	 * so the Generate page shows a renamed venue's new name, and otherwise
	 * the program's fields.
	 *
	 * @param string               $kind 'venue' or 'organizer'.
	 * @param array<string, mixed> $meta The program's fields, from Program_CPT::get_all_meta().
	 * @return array<string, mixed> 'id', the name under the kind's own key,
	 *                              and the details under TEC's keys.
	 */
	public static function config( string $kind, array $meta ): array {
		$id      = (int) ( $meta[ $kind . '_id' ] ?? 0 );
		$record  = $id ? self::get( $kind, $id ) : null;
		$details = $record ? self::details( $kind, $record ) : $meta;

		$config = array(
			'id'  => $id,
			$kind => (string) ( $details[ self::KINDS[ $kind ]['name'] ] ?? '' ),
		);
		foreach ( self::KINDS[ $kind ]['fields'] as $field => $def ) {
			$config[ $def[0] ] = (string) ( $details[ $field ] ?? '' );
		}
		return $config;
	}

	/**
	 * A record's name and details, keyed by program field.
	 *
	 * @param string   $kind   'venue' or 'organizer'.
	 * @param \WP_Post $record The record.
	 * @return array<string, string>
	 */
	public static function details( string $kind, \WP_Post $record ): array {
		$details = array( self::KINDS[ $kind ]['name'] => $record->post_title );
		foreach ( self::KINDS[ $kind ]['fields'] as $field => $def ) {
			$details[ $field ] = '';
			foreach ( $def[1] as $meta_key ) {
				$value = get_post_meta( $record->ID, $meta_key, true );
				if ( is_scalar( $value ) && '' !== (string) $value ) {
					$details[ $field ] = (string) $value;
					break;
				}
			}
		}
		return $details;
	}

	/**
	 * Copy a linked record's name and details onto a program's fields.
	 *
	 * @param int      $program_id Program post ID.
	 * @param string   $kind       'venue' or 'organizer'.
	 * @param \WP_Post $record     The linked record.
	 */
	public static function copy_to_program( int $program_id, string $kind, \WP_Post $record ): void {
		foreach ( self::details( $kind, $record ) as $field => $value ) {
			update_post_meta( $program_id, '_shelter_prog_' . $field, wp_slash( $value ) );
		}
	}

	/**
	 * The ID of the record with exactly this name, published or draft.
	 *
	 * Uses a direct query because get_posts() cannot match an exact title.
	 *
	 * @param string $kind 'venue' or 'organizer'.
	 * @param string $name Record name.
	 * @return int Record post ID, or 0.
	 */
	public static function find_by_name( string $kind, string $name ): int {
		if ( '' === $name ) {
			return 0;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- get_posts() cannot match by exact title; used on save, on generation of an unlinked program and once on upgrade.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts}
				 WHERE post_type = %s
				   AND post_title = %s
				   AND post_status IN ('publish', 'draft')
				 ORDER BY ID
				 LIMIT 1",
				self::KINDS[ $kind ]['post_type'],
				$name
			)
		);
	}

	/**
	 * The record with this name, or a new one with these details.
	 *
	 * @param string                $kind    'venue' or 'organizer'.
	 * @param array<string, string> $details Name and details, keyed by program field.
	 * @return array{id: int, created: bool} ID 0 when there is no name or the record could not be made.
	 */
	public static function find_or_create( string $kind, array $details ): array {
		$name     = trim( (string) ( $details[ self::KINDS[ $kind ]['name'] ] ?? '' ) );
		$existing = self::find_by_name( $kind, $name );
		if ( $existing || '' === $name ) {
			return array(
				'id'      => $existing,
				'created' => false,
			);
		}

		$repository = 'venue' === $kind ? 'tribe_venues' : 'tribe_organizers';
		if ( ! function_exists( $repository ) ) {
			return array(
				'id'      => 0,
				'created' => false,
			);
		}

		$args = array(
			$kind    => $name,
			'status' => 'publish',
		);
		foreach ( self::KINDS[ $kind ]['fields'] as $field => $def ) {
			$value = (string) ( $details[ $field ] ?? '' );
			if ( '' !== $value ) {
				$args[ $def[0] ] = $value;
			}
		}
		if ( isset( $args['state'] ) ) {
			// TEC shows a venue's region from _VenueStateProvince.
			$args['stateprovince'] = $args['state'];
		}

		$record = $repository()->set_args( $args )->create();

		return array(
			'id'      => $record instanceof \WP_Post ? $record->ID : 0,
			'created' => $record instanceof \WP_Post,
		);
	}

	/**
	 * The record a program's events should have.
	 *
	 * - Linked: the linked record, published if it was a draft. A linked
	 *   record that is missing or in the trash gives null; it is not made
	 *   again from the copy on the program.
	 * - Not linked yet, with a name: the record with that name, made from
	 *   the program's details when there is none, as before 2.4.0. The ID is
	 *   then stored on the program, so from now on it is linked.
	 * - Neither: null.
	 *
	 * @param string $kind    'venue' or 'organizer'.
	 * @param array  $program Program config, as Program_CPT::get_active_programs() builds it.
	 * @return int|null Record post ID, or null.
	 */
	public static function resolve( string $kind, array $program ): ?int {
		$data = (array) ( $program[ $kind ] ?? array() );
		$id   = (int) ( $data['id'] ?? 0 );

		if ( $id > 0 ) {
			$record = self::get( $kind, $id );
			if ( ! $record ) {
				return null;
			}
			if ( 'draft' === $record->post_status ) {
				wp_update_post(
					array(
						'ID'          => $record->ID,
						'post_status' => 'publish',
					)
				);
			}
			return $record->ID;
		}

		$details = array( self::KINDS[ $kind ]['name'] => (string) ( $data[ $kind ] ?? '' ) );
		foreach ( self::KINDS[ $kind ]['fields'] as $field => $def ) {
			$details[ $field ] = (string) ( $data[ $def[0] ] ?? '' );
		}

		$found = self::find_or_create( $kind, $details );
		if ( ! $found['id'] ) {
			return null;
		}

		if ( ! empty( $program['post_id'] ) ) {
			update_post_meta( (int) $program['post_id'], '_shelter_prog_' . $kind . '_id', $found['id'] );
		}

		return self::resolve(
			$kind,
			array( $kind => array( 'id' => $found['id'] ) )
		);
	}

	/**
	 * Whether a program means to have no record of this kind.
	 *
	 * @param string $kind    'venue' or 'organizer'.
	 * @param array  $program Program config.
	 * @return bool True when it is neither linked nor named.
	 */
	public static function is_none( string $kind, array $program ): bool {
		$data = (array) ( $program[ $kind ] ?? array() );
		return (int) ( $data['id'] ?? 0 ) <= 0 && '' === (string) ( $data[ $kind ] ?? '' );
	}

	/**
	 * Link saved programs by ID once, on the first load after upgrading.
	 *
	 * Runs on init after The Events Calendar registers its post types.
	 */
	public static function maybe_migrate(): void {
		if ( (int) get_option( self::OPTION, 0 ) >= self::VERSION ) {
			return;
		}

		self::migrate();
		update_option( self::OPTION, self::VERSION, true );
	}

	/**
	 * Give every program, in any status, the IDs of the records it names.
	 *
	 * Only existing records are linked. A name with no record yet is left
	 * for the program's next generation or save, which makes the record as
	 * before. Nothing is published, and the name and detail fields stay.
	 *
	 * Safe to repeat: a program already linked is left alone.
	 *
	 * @return int Links made.
	 */
	public static function migrate(): int {
		$programs = get_posts(
			array(
				'post_type'        => Program_CPT::POST_TYPE,
				'post_status'      => 'any',
				'numberposts'      => -1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);
		$trashed  = get_posts(
			array(
				'post_type'        => Program_CPT::POST_TYPE,
				'post_status'      => 'trash',
				'numberposts'      => -1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);

		$linked = 0;
		foreach ( array_map( 'intval', array_merge( $programs, $trashed ) ) as $program_id ) {
			foreach ( self::kinds() as $kind ) {
				if ( (int) get_post_meta( $program_id, '_shelter_prog_' . $kind . '_id', true ) > 0 ) {
					continue;
				}
				$id = self::find_by_name( $kind, (string) get_post_meta( $program_id, '_shelter_prog_' . self::KINDS[ $kind ]['name'], true ) );
				if ( $id ) {
					update_post_meta( $program_id, '_shelter_prog_' . $kind . '_id', $id );
					++$linked;
				}
			}
		}

		return $linked;
	}
}
