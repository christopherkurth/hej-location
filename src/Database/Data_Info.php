<?php
/**
 * Bundled data info.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Reads data/data-info.json, written by bin/build-data.php.
 */
final class Data_Info {

	/**
	 * Base data file.
	 *
	 * @var string
	 */
	public const string BASE_FILE = 'places-base.tsv.gz';

	/**
	 * Name list file.
	 *
	 * @var string
	 */
	public const string NAMES_FILE = 'names-cities15000.tsv.gz';

	/**
	 * Parsed info, cached per request.
	 *
	 * @var array{geonames_date: string, built_at: string, base_rows: int, names_rows: int, base_hash: string, names_hash: string}|null
	 */
	private static ?array $info = null;

	/**
	 * Returns the info.
	 *
	 * @return array{geonames_date: string, built_at: string, base_rows: int, names_rows: int, base_hash: string, names_hash: string}
	 */
	public static function get(): array {
		if ( null !== self::$info ) {
			return self::$info;
		}

		$raw  = is_readable( self::path( 'data-info.json' ) ) ? file_get_contents( self::path( 'data-info.json' ) ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of this plugin.
		$json = is_string( $raw ) ? json_decode( $raw, true ) : null;
		$json = is_array( $json ) ? $json : array();

		$files = isset( $json['files'] ) && is_array( $json['files'] ) ? $json['files'] : array();
		$base  = isset( $files[ self::BASE_FILE ] ) && is_array( $files[ self::BASE_FILE ] ) ? $files[ self::BASE_FILE ] : array();
		$names = isset( $files[ self::NAMES_FILE ] ) && is_array( $files[ self::NAMES_FILE ] ) ? $files[ self::NAMES_FILE ] : array();

		self::$info = array(
			'geonames_date' => isset( $json['geonames_date'] ) ? (string) $json['geonames_date'] : '',
			'built_at'      => isset( $json['built_at'] ) ? (string) $json['built_at'] : '',
			'base_rows'     => isset( $base['rows'] ) ? (int) $base['rows'] : 0,
			'names_rows'    => isset( $names['rows'] ) ? (int) $names['rows'] : 0,
			'base_hash'     => isset( $base['sha256'] ) ? (string) $base['sha256'] : '',
			'names_hash'    => isset( $names['sha256'] ) ? (string) $names['sha256'] : '',
		);

		return self::$info;
	}

	/**
	 * Path of a bundled data file.
	 *
	 * @param string $file File name.
	 * @return string
	 */
	public static function path( string $file ): string {
		return HEJ_LOCATION_PATH . 'data/' . basename( $file );
	}
}
