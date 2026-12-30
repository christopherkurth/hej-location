<?php
/**
 * Relative time.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Current;

defined( 'ABSPATH' ) || exit;

/**
 * "2 days ago" on the server, for pages without JavaScript.
 *
 * Own strings instead of human_time_diff(): "%s ago" around "2 Tage" gives
 * "vor 2 Tage" in German, which needs the dative ("vor 2 Tagen", "vor einer
 * Stunde"). The units and rounding match assets/js/current.js and the
 * dashboard, so all show the same.
 */
final class Relative_Time {

	/**
	 * Relative time of a past moment.
	 *
	 * @param int      $time Unix time.
	 * @param int|null $now  Unix time; now if omitted.
	 * @return string
	 */
	public static function format( int $time, ?int $now = null ): string {
		$minutes = max( 1, (int) round( max( 0, ( $now ?? time() ) - $time ) / MINUTE_IN_SECONDS ) );

		if ( $minutes < 60 ) {
			/* translators: %s: number of minutes */
			return sprintf( _n( '%s minute ago', '%s minutes ago', $minutes, 'hej-location' ), number_format_i18n( $minutes ) );
		}

		$hours = (int) round( $minutes / 60 );

		if ( $hours < 24 ) {
			/* translators: %s: number of hours */
			return sprintf( _n( '%s hour ago', '%s hours ago', $hours, 'hej-location' ), number_format_i18n( $hours ) );
		}

		$days = (int) round( $hours / 24 );

		/* translators: %s: number of days */
		return sprintf( _n( '%s day ago', '%s days ago', $days, 'hej-location' ), number_format_i18n( $days ) );
	}

	/**
	 * The texts for exactly one unit, for assets/js/current.js.
	 *
	 * Intl.RelativeTimeFormat agrees with the translations from two units on,
	 * but says "vor 1 Stunde" where the translation may say "vor einer Stunde".
	 *
	 * @return array{minute: string, hour: string, day: string}
	 */
	public static function singles(): array {
		return array(
			/* translators: %s: number of minutes */
			'minute' => sprintf( _n( '%s minute ago', '%s minutes ago', 1, 'hej-location' ), number_format_i18n( 1 ) ),
			/* translators: %s: number of hours */
			'hour'   => sprintf( _n( '%s hour ago', '%s hours ago', 1, 'hej-location' ), number_format_i18n( 1 ) ),
			/* translators: %s: number of days */
			'day'    => sprintf( _n( '%s day ago', '%s days ago', 1, 'hej-location' ), number_format_i18n( 1 ) ),
		);
	}
}
