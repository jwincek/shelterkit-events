<?php
/**
 * Config-driven taxonomy registration.
 *
 * Reads taxonomies.json and registers custom taxonomies against both
 * the TEC events post type and the shelter_program CPT.
 *
 * @package Shelter_Events\Core
 */

declare( strict_types=1 );

namespace Shelter_Events\Core;

/**
 * Registers config-defined taxonomies and seeds their default terms.
 */
final class Taxonomy_Registry {

	/**
	 * Option recording which rewrite layout this site's stored rules match.
	 */
	public const REWRITE_OPTION = 'shelter_events_rewrite_version';

	/**
	 * Bump when a change to the taxonomies' or post type's URLs needs the
	 * stored rewrite rules rebuilt.
	 *
	 * 1: program categories lost their public archives at /shelter-program/
	 *    (#42).
	 */
	public const REWRITE_VERSION = 1;

	/**
	 * Hook taxonomy registration, term seeding and the rewrite rebuild into init.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_taxonomies' ), 11 );
		add_action( 'init', array( __CLASS__, 'seed_default_terms' ), 12 );
		add_action( 'init', array( __CLASS__, 'maybe_flush_rewrite_rules' ), 13 );
	}

	/**
	 * Rebuild the stored rewrite rules once after an update that changes them.
	 *
	 * Activation flushes, but an update does not run activation, so a site
	 * that updates keeps matching URLs this version no longer registers until
	 * something else flushes. Called during init, flush_rewrite_rules() waits
	 * for wp_loaded, so every plugin's rules are registered first.
	 */
	public static function maybe_flush_rewrite_rules(): void {
		if ( (int) get_option( self::REWRITE_OPTION, 0 ) >= self::REWRITE_VERSION ) {
			return;
		}

		update_option( self::REWRITE_OPTION, self::REWRITE_VERSION, true );
		flush_rewrite_rules( false );
	}

	/**
	 * Register each taxonomy defined in taxonomies.json.
	 *
	 * Program categories are admin-only: they tag programs and are copied
	 * onto events, and visitors browse events by The Events Calendar's own
	 * categories. Public archives would duplicate those pages (#42).
	 *
	 * If a taxonomy already exists (e.g. registered by another plugin), it
	 * is only attached to the configured post types instead of re-registered.
	 */
	public static function register_taxonomies(): void {
		$taxonomies = Config::get_item( 'taxonomies', 'taxonomies', array() );

		foreach ( $taxonomies as $slug => $definition ) {
			if ( taxonomy_exists( $slug ) ) {
				foreach ( $definition['post_types'] as $pt ) {
					register_taxonomy_for_object_type( $slug, $pt );
				}
				continue;
			}

			register_taxonomy(
				$slug,
				$definition['post_types'],
				$definition['args']
			);
		}
	}

	/**
	 * Insert the default terms declared in taxonomies.json, skipping existing ones.
	 */
	public static function seed_default_terms(): void {
		$taxonomies = Config::get_item( 'taxonomies', 'taxonomies', array() );

		foreach ( $taxonomies as $slug => $definition ) {
			if ( empty( $definition['default_terms'] ) ) {
				continue;
			}

			foreach ( $definition['default_terms'] as $term_def ) {
				if ( term_exists( $term_def['slug'], $slug ) ) {
					continue;
				}

				wp_insert_term(
					$term_def['name'],
					$slug,
					array(
						'slug'        => $term_def['slug'],
						'description' => $term_def['description'] ?? '',
					)
				);
			}
		}
	}
}
