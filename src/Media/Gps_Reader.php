<?php
/**
 * GPS reader for image files.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Media;

use HejChris\HejLocation\Location\Location;

defined( 'ABSPATH' ) || exit;

/**
 * Reads coordinates and capture time from the EXIF data of a file.
 *
 * Needs the PHP extension exif; without it nothing is returned (the system
 * status on the settings page already says so).
 */
final class Gps_Reader {

	/**
	 * Reads a file.
	 *
	 * @param string $path Absolute path.
	 * @return array{lat: float, lng: float, captured_at: int|null}|null Null without GPS data.
	 */
	public function read( string $path ): ?array {
		if ( ! function_exists( 'exif_read_data' ) || '' === $path || ! is_readable( $path ) ) {
			return null;
		}

		// exif_read_data() warns about every odd tag in a camera file; such a
		// file is common and no error of this site.
		$exif = @exif_read_data( $path, 'GPS', true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Warnings about malformed tags in uploaded files.

		if ( ! is_array( $exif ) || ! isset( $exif['GPS'] ) || ! is_array( $exif['GPS'] ) ) {
			return null;
		}

		$gps = $exif['GPS'];
		$lat = self::degrees( $gps['GPSLatitude'] ?? null, $gps['GPSLatitudeRef'] ?? 'N' );
		$lng = self::degrees( $gps['GPSLongitude'] ?? null, $gps['GPSLongitudeRef'] ?? 'E' );

		// 0/0 is what some cameras write when they had no fix.
		if ( null === $lat || null === $lng || abs( $lat ) > 90 || abs( $lng ) > 180 || Location::is_null_island( $lat, $lng ) ) {
			return null;
		}

		$exif_section = isset( $exif['EXIF'] ) && is_array( $exif['EXIF'] ) ? $exif['EXIF'] : array();

		return array(
			'lat'         => round( $lat, 6 ),
			'lng'         => round( $lng, 6 ),
			'captured_at' => self::captured_at( $exif_section, $gps ),
		);
	}

	/**
	 * Degrees, minutes and seconds as rationals ("50/1") to decimal degrees.
	 *
	 * @param mixed $parts Array of up to three rationals.
	 * @param mixed $ref   N, S, E or W.
	 * @return float|null
	 */
	public static function degrees( mixed $parts, mixed $ref ): ?float {
		if ( ! is_array( $parts ) || array() === $parts ) {
			return null;
		}

		$values = array();
		foreach ( array_slice( array_values( $parts ), 0, 3 ) as $part ) {
			$value = self::rational( $part );

			if ( null === $value ) {
				return null;
			}

			$values[] = $value;
		}

		$degrees = $values[0] + ( $values[1] ?? 0.0 ) / 60 + ( $values[2] ?? 0.0 ) / 3600;
		$ref     = is_string( $ref ) ? strtoupper( trim( $ref ) ) : '';

		return in_array( $ref, array( 'S', 'W' ), true ) ? -$degrees : $degrees;
	}

	/**
	 * A rational ("4/3") or number to float.
	 *
	 * @param mixed $value Value.
	 * @return float|null Null if invalid or divided by zero.
	 */
	public static function rational( mixed $value ): ?float {
		if ( is_int( $value ) || is_float( $value ) ) {
			return (float) $value;
		}

		if ( ! is_string( $value ) ) {
			return null;
		}

		if ( 1 === preg_match( '#^\s*(-?\d+(?:\.\d+)?)\s*/\s*(\d+(?:\.\d+)?)\s*$#', $value, $match ) ) {
			return 0.0 === (float) $match[2] ? null : (float) $match[1] / (float) $match[2];
		}

		return is_numeric( $value ) ? (float) $value : null;
	}

	/**
	 * Capture time in UTC.
	 *
	 * DateTimeOriginal is local camera time; with OffsetTimeOriginal it can
	 * be converted exactly. Without the offset the GPS time stamp (always
	 * UTC) is used if present, else the local time is taken as UTC.
	 *
	 * @param array<string, mixed> $exif EXIF section.
	 * @param array<string, mixed> $gps  GPS section.
	 * @return int|null Unix time.
	 */
	private static function captured_at( array $exif, array $gps ): ?int {
		$local = isset( $exif['DateTimeOriginal'] ) && is_string( $exif['DateTimeOriginal'] ) ? trim( $exif['DateTimeOriginal'] ) : '';
		// PHP's exif extension does not know the tag name of 0x9011 (EXIF 2.31).
		$offset = $exif['OffsetTimeOriginal'] ?? $exif['UndefinedTag:0x9011'] ?? '';
		$offset = is_string( $offset ) ? trim( $offset ) : '';

		if ( '' !== $local && 1 === preg_match( '/^[+-]\d{2}:\d{2}$/', $offset ) ) {
			return self::time( $local, $offset );
		}

		$gps_time = self::gps_time( $gps );

		return $gps_time ?? ( '' === $local ? null : self::time( $local, '+00:00' ) );
	}

	/**
	 * GPSDateStamp + GPSTimeStamp (UTC).
	 *
	 * @param array<string, mixed> $gps GPS section.
	 * @return int|null
	 */
	private static function gps_time( array $gps ): ?int {
		$date = isset( $gps['GPSDateStamp'] ) && is_string( $gps['GPSDateStamp'] ) ? trim( $gps['GPSDateStamp'] ) : '';
		$time = isset( $gps['GPSTimeStamp'] ) && is_array( $gps['GPSTimeStamp'] ) ? array_values( $gps['GPSTimeStamp'] ) : array();

		if ( '' === $date || 3 !== count( $time ) ) {
			return null;
		}

		$parts = array_map( array( self::class, 'rational' ), $time );

		if ( in_array( null, $parts, true ) ) {
			return null;
		}

		return self::time( sprintf( '%s %02d:%02d:%02d', $date, (int) $parts[0], (int) $parts[1], (int) $parts[2] ), '+00:00' );
	}

	/**
	 * EXIF date ("2026:12:20 14:30:00") with an offset ("+01:00") to Unix time.
	 *
	 * Plain arithmetic: the offset comes from the file, so the default time
	 * zone of the site plays no part.
	 *
	 * @param string $value  EXIF date.
	 * @param string $offset Offset "+01:00".
	 * @return int|null
	 */
	private static function time( string $value, string $offset ): ?int {
		if ( 1 !== preg_match( '/^(\d{4}):(\d{2}):(\d{2}) (\d{2}):(\d{2}):(\d{2})$/', $value, $d ) || 1 !== preg_match( '/^([+-])(\d{2}):(\d{2})$/', $offset, $o ) ) {
			return null;
		}

		// "0000:00:00 00:00:00" is the camera's "unknown".
		if ( (int) $d[1] < 1900 || ! checkdate( (int) $d[2], (int) $d[3], (int) $d[1] ) ) {
			return null;
		}

		$local   = gmmktime( (int) $d[4], (int) $d[5], (int) $d[6], (int) $d[2], (int) $d[3], (int) $d[1] );
		$seconds = ( (int) $o[2] * 3600 + (int) $o[3] * 60 ) * ( '-' === $o[1] ? -1 : 1 );

		return $local - $seconds;
	}
}
