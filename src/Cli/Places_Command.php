<?php
/**
 * WP-CLI: wp hej-location places.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Cli;

use HejChris\HejLocation\Location\Precision;
use HejChris\HejLocation\Places\Formatter;
use HejChris\HejLocation\Places\GeoNames_Provider;
use HejChris\HejLocation\Places\Language;
use HejChris\HejLocation\Places\Place;
use HejChris\HejLocation\Places\Providers;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Searches the place database.
 */
final class Places_Command {

	/**
	 * Fields shown by default.
	 *
	 * @var string[]
	 */
	private const array FIELDS = array( 'id', 'type', 'name', 'region', 'country', 'country_code', 'latitude', 'longitude', 'address' );

	/**
	 * Searches places by the beginning of their name.
	 *
	 * ## OPTIONS
	 *
	 * <query>
	 * : Beginning of the name, at least 2 characters.
	 *
	 * [--lang=<lang>]
	 * : de, en, or empty for the GeoNames standard names. Default: site language.
	 *
	 * [--limit=<limit>]
	 * : Maximum results (1–10).
	 * ---
	 * default: 10
	 * ---
	 *
	 * [--format=<format>]
	 * : table, json, csv or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp hej-location places search "Jen" --lang=de
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function search( array $args, array $assoc_args ): void {
		$lang   = self::lang( $assoc_args );
		$places = Providers::active()->search( (string) $args[0], $lang, (int) ( $assoc_args['limit'] ?? GeoNames_Provider::MAX_RESULTS ) );

		self::output( $places, $assoc_args['format'] ?? 'table' );
	}

	/**
	 * Finds the place at coordinates.
	 *
	 * ## OPTIONS
	 *
	 * <lat>
	 * : Latitude.
	 *
	 * <lng>
	 * : Longitude.
	 *
	 * [--precision=<precision>]
	 * : exact, locality, region or country.
	 * ---
	 * default: locality
	 * options:
	 *   - exact
	 *   - locality
	 *   - region
	 *   - country
	 * ---
	 *
	 * [--lang=<lang>]
	 * : de, en, or empty for the GeoNames standard names. Default: site language.
	 *
	 * [--format=<format>]
	 * : table, json, csv or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp hej-location places reverse 50.927054 11.589237 --precision=region
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function reverse( array $args, array $assoc_args ): void {
		if ( ! is_numeric( $args[0] ) || ! is_numeric( $args[1] ) || abs( (float) $args[0] ) > 90 || abs( (float) $args[1] ) > 180 ) {
			WP_CLI::error( 'Latitude must be between -90 and 90, longitude between -180 and 180.' );
		}

		$precision = Precision::tryFrom( $assoc_args['precision'] ?? 'locality' );
		if ( null === $precision ) {
			WP_CLI::error( 'Unknown precision.' );
		}

		$place = Providers::active()->reverse( (float) $args[0], (float) $args[1], self::lang( $assoc_args ), $precision );

		if ( null === $place ) {
			WP_CLI::warning( 'No place found near these coordinates.' );
			return;
		}

		self::output( array( $place ), $assoc_args['format'] ?? 'table' );
	}

	/**
	 * Language from --lang, only from the whitelist.
	 *
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return string
	 */
	private static function lang( array $assoc_args ): string {
		if ( ! array_key_exists( 'lang', $assoc_args ) ) {
			return Language::current();
		}

		// "--lang" without a value arrives as true.
		$lang = Language::sanitize( true === $assoc_args['lang'] ? '' : $assoc_args['lang'] );

		if ( null === $lang ) {
			WP_CLI::error( 'Unknown language. Use de, en or an empty value.' );
		}

		return (string) $lang;
	}

	/**
	 * Prints places.
	 *
	 * @param Place[] $places Places.
	 * @param string  $format Format.
	 * @return void
	 */
	private static function output( array $places, string $format ): void {
		$formatter = new Formatter();
		$items     = array();

		foreach ( $places as $place ) {
			$items[] = $place->to_array() + array( 'address' => $formatter->format( $place ) );
		}

		WP_CLI\Utils\format_items( $format, $items, self::FIELDS );
	}
}
