<?php
/**
 * Stored titles and the block follow the site's language and formats (#23).
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Tests\Tec;

use DateTimeImmutable;
use DateTimeZone;

final class DatesTest extends TecTestCase {

	/**
	 * The title-format filter this test added, if any.
	 *
	 * @var callable|null
	 */
	private $title_format = null;

	public function tear_down(): void {
		if ( $this->title_format ) {
			remove_filter( 'gettext_with_context', $this->title_format );
			$this->title_format = null;
		}
		parent::tear_down();
	}

	/**
	 * Translate the title date format to day-month-year.
	 */
	private function translate_title_format(): void {
		$this->title_format = static function ( $translation, $text, $context, $domain ) {
			return 'shelterkit-events' === $domain && 'l, F j, Y' === $text && 'date with weekday' === $context ? 'l j F Y' : $translation;
		};
		add_filter( 'gettext_with_context', $this->title_format, 10, 4 );
	}

	/**
	 * The event's local start, from its stored date.
	 */
	private function start_of( int $event ): DateTimeImmutable {
		return new DateTimeImmutable( (string) get_post_meta( $event, '_EventStartDate', true ), new DateTimeZone( 'America/New_York' ) );
	}

	public function test_english_titles_keep_their_wording(): void {
		$program = $this->make_full_program();
		$this->generate( $program );

		$events = $this->events_of( $program );
		$this->assertNotEmpty( $events );
		foreach ( $events as $event ) {
			$this->assertSame( 'Test Program — ' . $this->start_of( $event )->format( 'l, F j, Y' ), get_the_title( $event ) );
		}
	}

	public function test_generated_titles_use_the_translated_format(): void {
		$this->translate_title_format();
		$program = $this->make_full_program();
		$this->generate( $program );

		$events = $this->events_of( $program );
		$this->assertNotEmpty( $events );
		foreach ( $events as $event ) {
			$this->assertSame( 'Test Program — ' . $this->start_of( $event )->format( 'l j F Y' ), get_the_title( $event ) );
		}
	}

	public function test_saving_a_program_rewrites_existing_titles_in_the_new_format(): void {
		$program = $this->make_full_program();
		$this->generate( $program );

		$this->translate_title_format();
		$this->save_program( $program, array() );

		$events = $this->events_of( $program );
		$this->assertNotEmpty( $events );
		foreach ( $events as $event ) {
			$this->assertSame( 'Test Program — ' . $this->start_of( $event )->format( 'l j F Y' ), get_the_title( $event ) );
		}
	}

	public function test_the_block_shows_times_in_the_site_time_format(): void {
		$program = $this->make_full_program();
		$this->generate( $program );

		update_option( 'time_format', 'H:i' );
		$html = do_blocks( '<!-- wp:shelter-events/event-list {"program":"test-program","count":20} /-->' );
		$this->assertGreaterThan( 0, substr_count( $html, '<article class="shelter-event-item' ) );
		$this->assertSame( substr_count( $html, '<article class="shelter-event-item' ), substr_count( $html, '18:00 – 21:00' ) );
		$this->assertStringNotContainsString( 'PM', $html );

		update_option( 'time_format', 'g:i a' );
		$html = do_blocks( '<!-- wp:shelter-events/event-list {"program":"test-program","count":20} /-->' );
		$this->assertStringContainsString( '6:00 pm – 9:00 pm', $html );
	}
}
