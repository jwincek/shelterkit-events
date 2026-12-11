<?php
/**
 * Dates and times in the site's language and formats (#23).
 *
 * Every date went through DateTime::format(), which always writes English
 * names and ignores Settings → General: titles, the block's badge and times,
 * and the admin screens. Titles are stored, so they are also built in the
 * site's language rather than the language of whoever saves the program.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use Shelter_Events\Core\Dates;
use Shelter_Events\Core\Event_Generator;
use Shelter_Events\Core\Program_CPT;
use WP_Locale;

final class DatesTest extends EventsTestCase {

	/**
	 * Monday, January 4, 2027, 18:30 in New York.
	 */
	private function monday(): DateTimeImmutable {
		return new DateTimeImmutable( '2027-01-04 18:30', new DateTimeZone( 'America/New_York' ) );
	}

	/**
	 * Filters this test added, as hook => callbacks.
	 *
	 * @var array<string, array<int, callable>>
	 */
	private array $added = array();

	public function tear_down(): void {
		foreach ( $this->added as $hook => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				remove_filter( $hook, $callback );
			}
		}
		$this->added          = array();
		$GLOBALS['wp_locale'] = new WP_Locale(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- rebuilt from the filtered strings, as switch_to_locale() does.
		parent::tear_down();
	}

	private function filter( string $hook, callable $callback, int $args = 1 ): void {
		add_filter( $hook, $callback, 10, $args );
		$this->added[ $hook ][] = $callback;
	}

	/**
	 * Fake a German translation of WordPress's day and month names, then
	 * rebuild $wp_locale from it.
	 *
	 * @param callable|null $when Translate only while this returns true.
	 */
	private function german( ?callable $when = null ): void {
		$words = array(
			'Monday'   => 'Montag',
			'Thursday' => 'Donnerstag',
			'Mon'      => 'Mo',
			'Thu'      => 'Do',
			'January'  => 'Januar',
		);
		$this->filter(
			'gettext',
			static function ( $translation, $text, $domain ) use ( $words, $when ) {
				if ( 'default' !== $domain || ! isset( $words[ $text ] ) || ( $when && ! $when() ) ) {
					return $translation;
				}
				return $words[ $text ];
			},
			3
		);
		$GLOBALS['wp_locale'] = new WP_Locale(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- rebuilt from the filtered strings, as switch_to_locale() does.
	}

	public function test_english_titles_are_unchanged(): void {
		$this->assertSame( 'Monday, January 4, 2027', Dates::title_date( $this->monday() ) );
	}

	public function test_a_dry_run_title_uses_the_title_date(): void {
		$id      = $this->make_program( array( 'recurrence_days' => array( 'monday' ) ), array( 'post_title' => 'BINGO Night' ) );
		$results = Event_Generator::generate_for_program( $this->program_config( $id ), 2, true );

		$this->assertNotEmpty( $results );
		$date = new DateTimeImmutable( $results[0]['date'], new DateTimeZone( 'America/New_York' ) );
		$this->assertSame( 'BINGO Night — ' . Dates::title_date( $date ), $results[0]['title'] );
	}

	public function test_the_title_format_is_translatable(): void {
		$this->filter(
			'gettext_with_context',
			static function ( $translation, $text, $context, $domain ) {
				return 'shelterkit-events' === $domain && 'l, F j, Y' === $text && 'date with weekday' === $context ? 'l j F Y' : $translation;
			},
			4
		);

		$this->assertSame( 'Monday 4 January 2027', Dates::title_date( $this->monday() ) );
	}

	public function test_day_and_month_names_follow_the_language(): void {
		$this->german();

		$this->assertSame( 'Montag, Januar 4, 2027', Dates::long( $this->monday() ) );
		$this->assertSame( 'Mo', Dates::format( 'D', $this->monday() ) );
	}

	/**
	 * A German-speaking admin on an English site: screens are German, but
	 * a stored title must not be.
	 */
	public function test_titles_are_built_in_the_site_language(): void {
		$this->filter( 'determine_locale', static fn() => 'de_DE' );
		$this->german( static fn() => ! is_locale_switched() );
		$this->assertSame( 'Montag, Januar 4, 2027', Dates::long( $this->monday() ), 'The admin screens should be German.' );

		$this->assertSame( 'Monday, January 4, 2027', Dates::title_date( $this->monday() ) );

		$this->assertFalse( is_locale_switched() );
		$this->assertSame( 'Montag, Januar 4, 2027', Dates::long( $this->monday() ), 'The admin language should be restored.' );
	}

	public function test_times_follow_the_site_time_format(): void {
		update_option( 'time_format', 'H:i' );
		$this->assertSame( '18:30', Dates::time( $this->monday() ) );

		update_option( 'time_format', 'g:i a' );
		$this->assertSame( '6:30 pm', Dates::time( $this->monday() ) );
	}

	public function test_a_time_is_shown_in_its_own_time_zone(): void {
		update_option( 'timezone_string', 'America/New_York' );
		update_option( 'time_format', 'g:i a' );

		$la = new DateTimeImmutable( '2027-01-04 18:00', new DateTimeZone( 'America/Los_Angeles' ) );
		$this->assertSame( '6:00 pm', Dates::time( $la ) );
	}

	public function test_a_date_and_time_use_the_site_formats(): void {
		update_option( 'date_format', 'Y-m-d' );
		update_option( 'time_format', 'H:i' );

		$this->assertSame( '2027-01-04 at 18:30', Dates::date_time( $this->monday() ) );
	}

	public function test_program_clock_times_use_the_site_time_format(): void {
		update_option( 'time_format', 'g:i a' );

		$this->assertSame( '6:00 pm – 9:30 pm', Dates::clock_range( '18:00', '21:30' ) );
		$this->assertSame( 'soon', Dates::clock( 'soon' ), 'A value that is not H:i is shown as it is.' );
	}

	public function test_weekdays_use_the_language_and_skip_unknown_days(): void {
		$this->assertSame( 'Mon, Thu', Dates::weekdays( array( 'monday', 'funday', ' Thursday ', array( 'x' ) ) ) );

		$this->german();
		$this->assertSame( 'Mo, Do', Dates::weekdays( array( 'monday', 'thursday' ) ) );
	}

	public function test_the_program_list_columns_use_the_language_and_time_format(): void {
		update_option( 'time_format', 'H:i' );
		$this->german();
		$id = $this->make_program(
			array(
				'recurrence_days' => array( 'monday', 'thursday' ),
				'start_time'      => '18:00',
				'end_time'        => '21:00',
			)
		);

		ob_start();
		Program_CPT::admin_column_content( 'shelter_days', $id );
		$this->assertSame( 'Mo, Do', ob_get_clean() );

		update_option( 'time_format', 'g:i a' );
		ob_start();
		Program_CPT::admin_column_content( 'shelter_time', $id );
		$this->assertSame( '6:00 pm – 9:00 pm', ob_get_clean() );
	}
}
