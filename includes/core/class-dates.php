<?php
/**
 * Dates and times as people read them: in the site's language and formats.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

namespace Shelter_Events\Core;

defined( 'ABSPATH' ) || exit;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Formats dates for display and for stored event titles (#23).
 *
 * DateTime::format() always writes English day and month names and ignores
 * Settings → General. Everything here goes through wp_date(), in the time
 * zone of the date it is given, so an event shows its own local time.
 *
 * Event titles are stored, so they are built in the site's language even
 * when the person saving uses another one for the admin: otherwise a
 * program's titles would change language with whoever saved it last.
 */
final class Dates {

	/**
	 * Stored day names, in WP_Locale's order (0 = Sunday).
	 */
	private const DAYS = array( 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday' );

	/**
	 * Format a date with wp_date(), in the date's own time zone.
	 *
	 * @param string            $format PHP date format.
	 * @param DateTimeInterface $date   Date.
	 * @return string
	 */
	public static function format( string $format, DateTimeInterface $date ): string {
		return (string) wp_date( $format, $date->getTimestamp(), $date->getTimezone() );
	}

	/**
	 * A date with its weekday, e.g. "Monday, January 5, 2027", in the
	 * current language.
	 *
	 * @param DateTimeInterface $date Date.
	 * @return string
	 */
	public static function long( DateTimeInterface $date ): string {
		/* translators: PHP date format for a date with its weekday, used in generated event titles, e.g. "Monday, January 5, 2027". See https://www.php.net/manual/datetime.format.php */
		return self::format( _x( 'l, F j, Y', 'date with weekday', 'shelterkit-events' ), $date );
	}

	/**
	 * The date part of a generated event's title, in the site's language.
	 *
	 * @param DateTimeInterface $date The event's date.
	 * @return string
	 */
	public static function title_date( DateTimeInterface $date ): string {
		$switched = determine_locale() !== get_locale() && switch_to_locale( get_locale() );
		$text     = self::long( $date );
		if ( $switched ) {
			restore_previous_locale();
		}
		return $text;
	}

	/**
	 * A time in the site's time format (Settings → General).
	 *
	 * @param DateTimeInterface $date Date and time.
	 * @return string
	 */
	public static function time( DateTimeInterface $date ): string {
		return self::format( (string) get_option( 'time_format' ), $date );
	}

	/**
	 * A program's stored clock time ("18:00") in the site's time format.
	 *
	 * @param string $clock Time as H:i.
	 * @return string The formatted time, or the input unchanged if it is not H:i.
	 */
	public static function clock( string $clock ): string {
		$time = DateTimeImmutable::createFromFormat( '!H:i', $clock, new DateTimeZone( 'UTC' ) );
		return $time ? self::time( $time ) : $clock;
	}

	/**
	 * A program's start and end times, e.g. "6:00 pm – 9:00 pm".
	 *
	 * @param string $start Start time as H:i.
	 * @param string $end   End time as H:i.
	 * @return string
	 */
	public static function clock_range( string $start, string $end ): string {
		return self::clock( $start ) . ' – ' . self::clock( $end );
	}

	/**
	 * A program's weekdays as the language's abbreviations, e.g. "Mon, Thu".
	 *
	 * @param array<mixed> $days Lowercase English day names, as stored.
	 * @return string
	 */
	public static function weekdays( array $days ): string {
		global $wp_locale;

		$labels = array();
		foreach ( $days as $day ) {
			$index = array_search( is_string( $day ) ? strtolower( trim( $day ) ) : '', self::DAYS, true );
			if ( false !== $index ) {
				$labels[] = $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $index ) );
			}
		}
		return implode( ', ', $labels );
	}

	/**
	 * A date and time in the site's formats, e.g. "January 5, 2027 at 6:00 pm".
	 *
	 * @param DateTimeInterface $date Date and time.
	 * @return string
	 */
	public static function date_time( DateTimeInterface $date ): string {
		return sprintf(
			/* translators: 1: a date, 2: a time, both in the site's formats. */
			__( '%1$s at %2$s', 'shelterkit-events' ),
			self::format( (string) get_option( 'date_format' ), $date ),
			self::time( $date )
		);
	}
}
