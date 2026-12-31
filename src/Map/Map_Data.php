<?php
/**
 * Bundled map data.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Map;

defined( 'ABSPATH' ) || exit;

/**
 * Country raster and country table from data/ (built by bin/build-map.php
 * from Natural Earth).
 *
 * The file is run-length encoded JSON (map-countries.json). Decoded, the
 * raster holds one byte per cell of an equal lat/lng grid (0 = sea,
 * else a country index). It is read only when a grid has to be computed and
 * kept for the rest of the request. It is never put into the object cache:
 * decoded it is several megabytes, more than Memcached accepts per item.
 * The derived grids are cached instead (Grid).
 *
 * @phpstan-type Country array{index: int, iso: string, continent: string, name: string, name_de: string, name_en: string, bbox: array{0: float, 1: float, 2: float, 3: float}}
 */
final class Map_Data {

	/**
	 * Info file name.
	 *
	 * @var string
	 */
	public const string INFO_FILE = 'map-info.json';

	/**
	 * Parsed info, cached per request.
	 *
	 * @var array{resolution: float, width: int, height: int, file: string, sha256: string, version: string, countries: array<int, Country>}|null
	 */
	private static ?array $info = null;

	/**
	 * Decoded raster, cached per request.
	 *
	 * @var string|null
	 */
	private static ?string $raster = null;

	/**
	 * Index per ISO code.
	 *
	 * @var array<string, int>|null
	 */
	private static ?array $by_iso = null;

	/**
	 * The parsed info.
	 *
	 * @return array{resolution: float, width: int, height: int, file: string, sha256: string, version: string, countries: array<int, Country>}
	 */
	public static function info(): array {
		if ( null !== self::$info ) {
			return self::$info;
		}

		$path = HEJLOCATION_PATH . 'data/' . self::INFO_FILE;
		$raw  = is_readable( $path ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of this plugin.
		$json = is_string( $raw ) ? json_decode( $raw, true ) : null;
		$json = is_array( $json ) ? $json : array();

		$countries = array();
		foreach ( isset( $json['countries'] ) && is_array( $json['countries'] ) ? $json['countries'] : array() as $country ) {
			if ( ! is_array( $country ) || ! isset( $country['index'] ) ) {
				continue;
			}
			$bbox  = isset( $country['bbox'] ) && is_array( $country['bbox'] ) && 4 === count( $country['bbox'] ) ? array_map( 'floatval', array_values( $country['bbox'] ) ) : array( 0.0, 0.0, 0.0, 0.0 );
			$index = (int) $country['index'];

			$countries[ $index ] = array(
				'index'     => $index,
				'iso'       => (string) ( $country['iso'] ?? '' ),
				'continent' => (string) ( $country['continent'] ?? '' ),
				'name'      => (string) ( $country['name'] ?? '' ),
				'name_de'   => (string) ( $country['name_de'] ?? '' ),
				'name_en'   => (string) ( $country['name_en'] ?? '' ),
				'bbox'      => array( $bbox[0], $bbox[1], $bbox[2], $bbox[3] ),
			);
		}

		self::$info = array(
			'resolution' => isset( $json['resolution'] ) ? (float) $json['resolution'] : 0.0,
			'width'      => isset( $json['width'] ) ? (int) $json['width'] : 0,
			'height'     => isset( $json['height'] ) ? (int) $json['height'] : 0,
			'file'       => isset( $json['file'] ) ? basename( (string) $json['file'] ) : '',
			'sha256'     => isset( $json['sha256'] ) ? (string) $json['sha256'] : '',
			'version'    => isset( $json['version'] ) ? (string) $json['version'] : '',
			'countries'  => $countries,
		);

		return self::$info;
	}

	/**
	 * Whether the data is there and complete.
	 *
	 * @return bool
	 */
	public static function is_available(): bool {
		$info = self::info();

		return $info['resolution'] > 0 && $info['width'] > 0 && $info['height'] > 0 && '' !== $info['file'] && is_readable( HEJLOCATION_PATH . 'data/' . $info['file'] );
	}

	/**
	 * Checksum of the raster: part of every cache key, so new data never
	 * meets an old grid.
	 *
	 * @return string
	 */
	public static function hash(): string {
		return self::info()['sha256'];
	}

	/**
	 * Country index at a coordinate.
	 *
	 * @param float $lat Latitude.
	 * @param float $lng Longitude.
	 * @return int 0 for sea or without data.
	 */
	public static function country_at( float $lat, float $lng ): int {
		$raster = self::raster();

		if ( '' === $raster ) {
			return 0;
		}

		$info = self::info();
		$col  = (int) floor( ( $lng + 180 ) / $info['resolution'] );
		$row  = (int) floor( ( 90 - $lat ) / $info['resolution'] );
		$col  = max( 0, min( $info['width'] - 1, $col ) );
		$row  = max( 0, min( $info['height'] - 1, $row ) );

		return ord( $raster[ $row * $info['width'] + $col ] );
	}

	/**
	 * All countries, keyed by index.
	 *
	 * @return array<int, Country>
	 */
	public static function countries(): array {
		return self::info()['countries'];
	}

	/**
	 * A country by index.
	 *
	 * @param int $index Index.
	 * @return Country|null
	 */
	public static function country( int $index ): ?array {
		return self::info()['countries'][ $index ] ?? null;
	}

	/**
	 * Index of an ISO code.
	 *
	 * @param string $iso ISO 3166-1 alpha-2 code.
	 * @return int|null
	 */
	public static function index_of( string $iso ): ?int {
		if ( null === self::$by_iso ) {
			self::$by_iso = array();
			foreach ( self::countries() as $index => $country ) {
				if ( '' !== $country['iso'] ) {
					self::$by_iso[ $country['iso'] ] = $index;
				}
			}
		}

		return self::$by_iso[ strtoupper( $iso ) ] ?? null;
	}

	/**
	 * Name of a country in a language.
	 *
	 * @param string $iso  ISO code.
	 * @param string $lang Language (de, en or '' for the standard name).
	 * @return string The code itself if unknown.
	 */
	public static function country_name( string $iso, string $lang ): string {
		$index   = self::index_of( $iso );
		$country = null === $index ? null : self::country( $index );

		if ( null === $country ) {
			return strtoupper( $iso );
		}

		$name = match ( $lang ) {
			'de'    => $country['name_de'],
			'en'    => $country['name_en'],
			default => $country['name'],
		};

		return '' !== $name ? $name : $country['name'];
	}

	/**
	 * Size of the decoded raster in bytes (0 while not loaded).
	 *
	 * @return int
	 */
	public static function loaded_size(): int {
		return null === self::$raster ? 0 : strlen( self::$raster );
	}

	/**
	 * The decoded raster, loaded on first use.
	 *
	 * @return string Empty if the data is missing or broken.
	 */
	private static function raster(): string {
		if ( null !== self::$raster ) {
			return self::$raster;
		}

		self::$raster = '';

		if ( ! self::is_available() ) {
			return '';
		}

		$info = self::info();
		$raw  = file_get_contents( HEJLOCATION_PATH . 'data/' . basename( $info['file'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of this plugin.

		self::$raster = is_string( $raw ) ? self::decode( $raw, $info['width'], $info['height'], array_keys( $info['countries'] ) ) : '';

		return self::$raster;
	}

	/**
	 * Decodes the run-length encoded raster (written by bin/build-map.php).
	 *
	 * One array per row, in it value and length alternating. Every row must
	 * have the full width and only known values: a missing run would shift
	 * everything after it, and no map is better than a wrong one.
	 *
	 * @param string $json    File content.
	 * @param int    $width   Cells per row.
	 * @param int    $height  Rows.
	 * @param int[]  $indexes Known country indexes.
	 * @return string One byte per cell; empty if anything is wrong.
	 */
	public static function decode( string $json, int $width, int $height, array $indexes ): string {
		$rows = json_decode( $json, true, 3 );

		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || $height < 1 || count( $rows ) !== $height ) {
			return '';
		}

		$bytes = array( 0 => "\0" );
		foreach ( $indexes as $index ) {
			if ( $index > 0 && $index < 256 ) {
				$bytes[ $index ] = chr( $index );
			}
		}

		$raster = '';
		foreach ( $rows as $runs ) {
			if ( ! is_array( $runs ) || ! array_is_list( $runs ) || 0 !== count( $runs ) % 2 ) {
				return '';
			}

			$left  = $width;
			$count = count( $runs );
			for ( $i = 0; $i < $count; $i += 2 ) {
				$value  = $runs[ $i ];
				$length = $runs[ $i + 1 ];

				// Checked before str_repeat(): a wrong length must not fill the memory.
				if ( ! is_int( $value ) || ! is_int( $length ) || ! isset( $bytes[ $value ] ) || $length < 1 || $length > $left ) {
					return '';
				}

				$raster .= str_repeat( $bytes[ $value ], $length );
				$left   -= $length;
			}

			if ( 0 !== $left ) {
				return '';
			}
		}

		return $raster;
	}
}
