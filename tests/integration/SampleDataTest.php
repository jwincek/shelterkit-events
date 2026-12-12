<?php
/**
 * The bundled sample data stays fictional.
 *
 * Releases up to 2.2.0 shipped a real shelter's street addresses, two working
 * phone numbers, a contact email and a live booking URL in config/events.json,
 * and created them in every install on activation. This is the regression
 * guard: sample data is example data, and it must look like it.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use Shelter_Events\Core\Config;

final class SampleDataTest extends EventsTestCase {

	private function raw_config(): string {
		$path = SHELTER_EVENTS_DIR . 'config/events.json';
		$this->assertFileExists( $path );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a file that ships with the plugin, in a test; WP_Filesystem is not initialised here.
		return (string) file_get_contents( $path );
	}

	/**
	 * Reserved example domains (RFC 2606) and the 555-01xx reserved phone
	 * range are the only ones safe to publish.
	 */
	public function test_every_email_uses_a_reserved_example_domain(): void {
		preg_match_all( '/[A-Za-z0-9._%+-]+@([A-Za-z0-9.-]+\.[A-Za-z]{2,})/', $this->raw_config(), $m );

		foreach ( array_unique( $m[1] ) as $domain ) {
			$this->assertMatchesRegularExpression(
				'/(^|\.)(example\.(com|net|org)|invalid|test|localhost)$/i',
				$domain,
				sprintf( 'Sample data contains a real-looking email domain: %s', $domain )
			);
		}
	}

	public function test_every_url_points_at_a_reserved_example_domain(): void {
		preg_match_all( '#https?://([A-Za-z0-9.-]+)#', $this->raw_config(), $m );

		foreach ( array_unique( $m[1] ) as $host ) {
			// The JSON Schema declaration is a real URL and is not sample data.
			if ( 'json-schema.org' === $host ) {
				continue;
			}
			$this->assertMatchesRegularExpression(
				'/(^|\.)(example\.(com|net|org)|invalid|test|localhost)$/i',
				$host,
				sprintf( 'Sample data links to a real host: %s', $host )
			);
		}
	}

	/**
	 * 555-0100 through 555-0199 is the block reserved for fiction.
	 */
	public function test_every_phone_number_is_in_the_reserved_range(): void {
		preg_match_all( '/\(?\d{3}\)?[ .-]?\d{3}[ .-]?\d{4}/', $this->raw_config(), $m );

		foreach ( array_unique( $m[0] ) as $phone ) {
			$digits = preg_replace( '/\D/', '', $phone );
			$this->assertMatchesRegularExpression(
				'/^\d{3}55501\d{2}$/',
				(string) $digits,
				sprintf( 'Sample data contains a real-looking phone number: %s', $phone )
			);
		}
	}

	/**
	 * Named for the organisation whose details actually shipped, so the test
	 * says plainly what it is preventing.
	 */
	public function test_no_identifiable_organisation_is_named(): void {
		$raw = strtolower( $this->raw_config() );

		foreach ( array( 'vcpa', 'vchs', 'venango', 'humane society', 'supersaas', 'bessler' ) as $needle ) {
			$this->assertStringNotContainsString(
				$needle,
				$raw,
				sprintf( 'Sample data still names a real organisation ("%s").', $needle )
			);
		}
	}

	public function test_the_sample_programs_are_structurally_complete(): void {
		Config::init( SHELTER_EVENTS_DIR . 'config/' );
		$programs = Config::get_item( 'events', 'programs', array() );

		$this->assertNotEmpty( $programs );

		foreach ( $programs as $slug => $program ) {
			$this->assertIsString( $slug );
			$this->assertArrayHasKey( 'title', $program );
			$this->assertArrayHasKey( 'recurrence', $program );
			$this->assertNotEmpty( $program['recurrence']['days'], sprintf( '"%s" has no recurring days.', $slug ) );

			foreach ( $program['recurrence']['days'] as $day ) {
				$this->assertContains(
					strtolower( $day ),
					array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ),
					sprintf( '"%s" lists an unusable day: %s', $slug, $day )
				);
			}

			$this->assertMatchesRegularExpression( '/^\d{2}:\d{2}$/', $program['recurrence']['start_time'] );
			$this->assertMatchesRegularExpression( '/^\d{2}:\d{2}$/', $program['recurrence']['end_time'] );
		}
	}

	/**
	 * Every venue and organizer a program points at has to exist, or the
	 * importer drops those fields silently and the sample imports half-formed.
	 */
	public function test_sample_programs_reference_venues_and_organizers_that_exist(): void {
		Config::init( SHELTER_EVENTS_DIR . 'config/' );
		$programs   = Config::get_item( 'events', 'programs', array() );
		$venues     = Config::get_item( 'events', 'venues', array() );
		$organizers = Config::get_item( 'events', 'organizers', array() );

		foreach ( $programs as $slug => $program ) {
			if ( ! empty( $program['venue_slug'] ) ) {
				$this->assertArrayHasKey(
					$program['venue_slug'],
					$venues,
					sprintf( '"%s" points at an undefined venue "%s".', $slug, $program['venue_slug'] )
				);
			}
			if ( ! empty( $program['organizer_slug'] ) ) {
				$this->assertArrayHasKey(
					$program['organizer_slug'],
					$organizers,
					sprintf( '"%s" points at an undefined organizer "%s".', $slug, $program['organizer_slug'] )
				);
			}
		}
	}

	/**
	 * The importer names a category from its definition here; without one it
	 * falls back to the bare slug, which is how sites got a lowercase
	 * "fundraiser" before the definitions moved here (#43).
	 */
	public function test_sample_programs_reference_categories_that_exist(): void {
		Config::init( SHELTER_EVENTS_DIR . 'config/' );
		$programs   = Config::get_item( 'events', 'programs', array() );
		$categories = Config::get_item( 'events', 'categories', array() );

		foreach ( $programs as $slug => $program ) {
			$this->assertNotEmpty( $program['category'] ?? '', sprintf( '"%s" has no category.', $slug ) );
			$this->assertArrayHasKey( $program['category'], $categories, sprintf( '"%s" points at an undefined category "%s".', $slug, $program['category'] ) );
			$this->assertNotEmpty( $categories[ $program['category'] ]['name'] ?? '' );
		}
	}
}
