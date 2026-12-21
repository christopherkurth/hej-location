<?php
/**
 * Builds the bundled place data from GeoNames (development only).
 *
 * Usage: composer build-data   (or: php bin/build-data.php [--refresh])
 *
 * Downloads the GeoNames dump files into .cache/geonames/ (once; --refresh
 * downloads again) and writes:
 * - data/places-base.tsv.gz       countries, regions (admin1) and capitals
 * - data/names-cities15000.tsv.gz de/en names of cities >= 15,000 inhabitants
 *                                 where they differ from the standard name
 * - data/data-info.json           data date, row counts, checksums
 *
 * This file is not part of the release ZIP (.distignore, .gitattributes).
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Build;

use RuntimeException;

// Not a WordPress file: it must only run on the command line.
PHP_SAPI === 'cli' || exit( 1 );

/**
 * Reads the GeoNames dumps and writes the bundled data files.
 *
 * The large dumps (allCountries, alternateNamesV2) are read line by line
 * from inside the ZIP via the zip:// stream wrapper, so memory stays small
 * and nothing is unpacked to disk.
 */
final class Data_Builder {

	/**
	 * Download base URL; the only host contacted.
	 *
	 * @var string
	 */
	private const string BASE_URL = 'https://download.geonames.org/export/dump/';

	/**
	 * Files to download (file name => file inside the ZIP, or null for plain text).
	 *
	 * @var array<string, string|null>
	 */
	private const array FILES = array(
		'countryInfo.txt'      => null,
		'admin1CodesASCII.txt' => null,
		'cities15000.zip'      => 'cities15000.txt',
		'allCountries.zip'     => 'allCountries.txt',
		'alternateNamesV2.zip' => 'alternateNamesV2.txt',
	);

	/**
	 * Languages that get their own names.
	 *
	 * @var string[]
	 */
	private const array LANGUAGES = array( 'de', 'en' );

	/**
	 * Plugin root directory.
	 *
	 * @var string
	 */
	private string $root;

	/**
	 * Cache directory for downloads.
	 *
	 * @var string
	 */
	private string $cache;

	/**
	 * Places of the base file, keyed by geoname ID.
	 *
	 * @var array<int, array{type: string, cc: string, admin1: string, lat: string, lng: string, pop: int, fcode: string, name: string}>
	 */
	private array $base = array();

	/**
	 * Standard names of cities >= 15,000, keyed by geoname ID.
	 *
	 * @var array<int, string>
	 */
	private array $cities = array();

	/**
	 * Best alternate name per ID and language: [id][lang] => [score, name].
	 *
	 * @var array<int, array<string, array{0: int, 1: string}>>
	 */
	private array $names = array();

	/**
	 * Creates the builder.
	 *
	 * @param string $root Plugin root directory.
	 */
	public function __construct( string $root ) {
		$this->root  = $root;
		$this->cache = $root . '/.cache/geonames';
	}

	/**
	 * Runs the build.
	 *
	 * @param bool $refresh Download again even if cached.
	 * @return void
	 *
	 * @throws RuntimeException If a file cannot be downloaded, read or written.
	 */
	public function run( bool $refresh ): void {
		if ( ! is_dir( $this->cache ) && ! mkdir( $this->cache, 0775, true ) ) {
			throw new RuntimeException( 'Cannot create ' . $this->cache );
		}

		$dates = array();
		foreach ( array_keys( self::FILES ) as $file ) {
			$dates[] = $this->download( $file, $refresh );
		}

		$this->read_countries();
		$this->read_admin1();
		$this->read_cities15000();
		$this->read_all_countries();
		$this->read_alternate_names();

		$data_dir = $this->root . '/data';
		if ( ! is_dir( $data_dir ) && ! mkdir( $data_dir, 0775, true ) ) {
			throw new RuntimeException( 'Cannot create ' . $data_dir );
		}

		$base_rows  = $this->write_base( $data_dir . '/places-base.tsv.gz' );
		$names_rows = $this->write_names( $data_dir . '/names-cities15000.tsv.gz' );

		$info = array(
			'source'        => 'GeoNames (https://www.geonames.org/), CC BY 4.0',
			'geonames_date' => gmdate( 'Y-m-d', max( $dates ) ),
			'built_at'      => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'files'         => array(
				'places-base.tsv.gz'       => array(
					'rows'   => $base_rows,
					'sha256' => hash_file( 'sha256', $data_dir . '/places-base.tsv.gz' ),
				),
				'names-cities15000.tsv.gz' => array(
					'rows'   => $names_rows,
					'sha256' => hash_file( 'sha256', $data_dir . '/names-cities15000.tsv.gz' ),
				),
			),
		);

		file_put_contents( $data_dir . '/data-info.json', json_encode( $info, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );

		$this->report( $data_dir, $base_rows, $names_rows );
	}

	/**
	 * Downloads a file into the cache unless it is there already.
	 *
	 * The file's mtime is set to the server's Last-Modified date, which is
	 * the GeoNames data date reported in data-info.json.
	 *
	 * @param string $file    File name.
	 * @param bool   $refresh Download again.
	 * @return int Unix time of the data.
	 *
	 * @throws RuntimeException If the download fails.
	 */
	private function download( string $file, bool $refresh ): int {
		$path = $this->cache . '/' . $file;

		if ( ! $refresh && is_file( $path ) && filesize( $path ) > 0 ) {
			$this->log( "cached   $file" );
			return (int) filemtime( $path );
		}

		$this->log( "download $file" );

		$tmp    = $path . '.part';
		$handle = fopen( $tmp, 'wb' );
		$curl   = curl_init( self::BASE_URL . $file );

		if ( false === $handle || false === $curl ) {
			throw new RuntimeException( "Cannot download $file" );
		}

		curl_setopt_array(
			$curl,
			array(
				CURLOPT_FILE           => $handle,
				CURLOPT_FOLLOWLOCATION => false,
				CURLOPT_FAILONERROR    => true,
				CURLOPT_FILETIME       => true,
				CURLOPT_USERAGENT      => 'hej-location-build-data',
				CURLOPT_CONNECTTIMEOUT => 30,
			)
		);

		$ok    = curl_exec( $curl );
		$mtime = (int) curl_getinfo( $curl, CURLINFO_FILETIME );
		$error = curl_error( $curl );
		fclose( $handle );

		if ( true !== $ok ) {
			unlink( $tmp );
			throw new RuntimeException( "Download of $file failed: $error" );
		}

		rename( $tmp, $path );
		$mtime = $mtime > 0 ? $mtime : time();
		touch( $path, $mtime );

		return $mtime;
	}

	/**
	 * Opens a cached file for line-wise reading, inside the ZIP if needed.
	 *
	 * @param string $file Cached file name.
	 * @return resource
	 *
	 * @throws RuntimeException If the file cannot be opened.
	 */
	private function open( string $file ) {
		$inner  = self::FILES[ $file ];
		$path   = $this->cache . '/' . $file;
		$handle = null === $inner ? fopen( $path, 'rb' ) : fopen( 'zip://' . $path . '#' . $inner, 'rb' );

		if ( false === $handle ) {
			throw new RuntimeException( "Cannot read $file" );
		}

		return $handle;
	}

	/**
	 * Countries from countryInfo.txt.
	 *
	 * @return void
	 */
	private function read_countries(): void {
		$handle = $this->open( 'countryInfo.txt' );

		while ( true ) {
			$line = fgets( $handle );

			if ( false === $line ) {
				break;
			}

			if ( '#' === $line[0] ) {
				continue;
			}

			$f  = explode( "\t", rtrim( $line, "\r\n" ) );
			$id = (int) ( $f[16] ?? 0 );

			if ( $id <= 0 ) {
				continue;
			}

			$this->base[ $id ] = array(
				'type'   => 'country',
				'cc'     => $f[0],
				'admin1' => '',
				'lat'    => '',
				'lng'    => '',
				'pop'    => (int) $f[7],
				'fcode'  => '',
				'name'   => $f[4],
			);
		}

		fclose( $handle );
		$this->log( 'countries ' . count( $this->base ) );
	}

	/**
	 * Regions from admin1CodesASCII.txt.
	 *
	 * @return void
	 */
	private function read_admin1(): void {
		$handle = $this->open( 'admin1CodesASCII.txt' );
		$count  = 0;

		while ( true ) {
			$line = fgets( $handle );

			if ( false === $line ) {
				break;
			}

			$f  = explode( "\t", rtrim( $line, "\r\n" ) );
			$id = (int) ( $f[3] ?? 0 );

			if ( $id <= 0 || ! str_contains( $f[0], '.' ) ) {
				continue;
			}

			[ $cc, $admin1 ] = explode( '.', $f[0], 2 );

			$this->base[ $id ] = array(
				'type'   => 'region',
				'cc'     => $cc,
				'admin1' => $admin1,
				'lat'    => '',
				'lng'    => '',
				'pop'    => 0,
				'fcode'  => 'ADM1',
				'name'   => $f[1],
			);
			++$count;
		}

		fclose( $handle );
		$this->log( "regions $count" );
	}

	/**
	 * Standard names of cities >= 15,000 inhabitants.
	 *
	 * @return void
	 */
	private function read_cities15000(): void {
		$handle = $this->open( 'cities15000.zip' );

		while ( true ) {
			$line = fgets( $handle );

			if ( false === $line ) {
				break;
			}

			$f = explode( "\t", $line, 3 );

			if ( isset( $f[1] ) ) {
				$this->cities[ (int) $f[0] ] = $f[1];
			}
		}

		fclose( $handle );
		$this->log( 'cities15000 ' . count( $this->cities ) );
	}

	/**
	 * Coordinates, population and feature codes from allCountries, plus the
	 * capitals (feature code PPLC).
	 *
	 * Neither countryInfo nor admin1Codes contain coordinates, so they are
	 * taken from the country (PCL*) and ADM1 points here.
	 *
	 * @return void
	 */
	private function read_all_countries(): void {
		$handle   = $this->open( 'allCountries.zip' );
		$capitals = 0;

		while ( true ) {
			$line = fgets( $handle );

			if ( false === $line ) {
				break;
			}

			$id = (int) strstr( $line, "\t", true );

			// Cheap check first: only base places and capitals are needed out
			// of about 13 million lines.
			if ( ! isset( $this->base[ $id ] ) && ! str_contains( $line, "\tPPLC\t" ) ) {
				continue;
			}

			$f = explode( "\t", rtrim( $line, "\r\n" ) );

			if ( isset( $this->base[ $id ] ) ) {
				$this->base[ $id ]['lat']   = $f[4];
				$this->base[ $id ]['lng']   = $f[5];
				$this->base[ $id ]['fcode'] = $f[7];
				if ( 'region' === $this->base[ $id ]['type'] || 0 === $this->base[ $id ]['pop'] ) {
					$this->base[ $id ]['pop'] = (int) $f[14];
				}
				continue;
			}

			if ( 'P' !== $f[6] || 'PPLC' !== $f[7] ) {
				continue;
			}

			$this->base[ $id ] = array(
				'type'   => 'locality',
				'cc'     => $f[8],
				'admin1' => $f[10],
				'lat'    => $f[4],
				'lng'    => $f[5],
				'pop'    => (int) $f[14],
				'fcode'  => $f[7],
				'name'   => $f[1],
			);
			++$capitals;
		}

		fclose( $handle );

		// A base place without a point in allCountries cannot be used.
		$missing = 0;
		foreach ( $this->base as $id => $place ) {
			if ( '' === $place['lat'] ) {
				unset( $this->base[ $id ] );
				++$missing;
			}
		}

		$this->log( "capitals $capitals, dropped without coordinates $missing" );
	}

	/**
	 * Picks the best de/en name per place from alternateNamesV2.
	 *
	 * Order: preferred short name, preferred name, plain name, and a short
	 * name that is not preferred only if nothing else exists. Historic and
	 * colloquial names are never used.
	 *
	 * @return void
	 */
	private function read_alternate_names(): void {
		$handle = $this->open( 'alternateNamesV2.zip' );

		while ( true ) {
			$line = fgets( $handle );

			if ( false === $line ) {
				break;
			}

			$f = explode( "\t", rtrim( $line, "\r\n" ) );

			if ( ! isset( $f[3] ) || ! in_array( $f[2], self::LANGUAGES, true ) ) {
				continue;
			}

			$id = (int) $f[1];
			if ( ! isset( $this->base[ $id ] ) && ! isset( $this->cities[ $id ] ) ) {
				continue;
			}

			$preferred  = '1' === ( $f[4] ?? '' );
			$short      = '1' === ( $f[5] ?? '' );
			$colloquial = '1' === ( $f[6] ?? '' );
			$historic   = '1' === ( $f[7] ?? '' );
			$name       = trim( str_replace( array( "\t", "\n", "\r" ), ' ', $f[3] ) );

			if ( $colloquial || $historic || '' === $name ) {
				continue;
			}

			// GeoNames flags the everyday name as preferred AND short
			// ("Deutschland"), the official one only as preferred
			// ("Bundesrepublik Deutschland"). So among preferred names the
			// short one wins; a short name that is not preferred ("USA") is
			// the last resort.
			$score = match ( true ) {
				$preferred && $short => 4,
				$preferred           => 3,
				! $short             => 2,
				default              => 1,
			};

			// Strictly greater: on a tie the first entry in the file stays.
			if ( ! isset( $this->names[ $id ][ $f[2] ] ) || $score > $this->names[ $id ][ $f[2] ][0] ) {
				$this->names[ $id ][ $f[2] ] = array( $score, $name );
			}
		}

		fclose( $handle );
		$this->log( 'names for ' . count( $this->names ) . ' places' );
	}

	/**
	 * Writes places-base.tsv.gz.
	 *
	 * Columns: geoname_id, type, country_code, admin1_code, latitude,
	 * longitude, population, feature_code, name, name_de, name_en.
	 * name_de/name_en are empty when they equal the standard name.
	 *
	 * @param string $path Target file.
	 * @return int Rows written.
	 *
	 * @throws RuntimeException If the file cannot be written.
	 */
	private function write_base( string $path ): int {
		$order = array(
			'country'  => 0,
			'region'   => 1,
			'locality' => 2,
		);

		uksort(
			$this->base,
			fn( int $a, int $b ): int => array( $order[ $this->base[ $a ]['type'] ], $a ) <=> array( $order[ $this->base[ $b ]['type'] ], $b )
		);

		$gz = gzopen( $path, 'wb9' );
		if ( false === $gz ) {
			throw new RuntimeException( "Cannot write $path" );
		}

		foreach ( $this->base as $id => $p ) {
			$row = array( $id, $p['type'], $p['cc'], $p['admin1'], $p['lat'], $p['lng'], $p['pop'], $p['fcode'], $p['name'] );
			foreach ( self::LANGUAGES as $lang ) {
				$row[] = $this->different_name( $id, $lang, $p['name'] );
			}
			gzwrite( $gz, implode( "\t", $row ) . "\n" );
		}

		gzclose( $gz );

		return count( $this->base );
	}

	/**
	 * Writes names-cities15000.tsv.gz (geoname_id, lang, name).
	 *
	 * Base places are skipped: their names are in the base file already.
	 *
	 * @param string $path Target file.
	 * @return int Rows written.
	 *
	 * @throws RuntimeException If the file cannot be written.
	 */
	private function write_names( string $path ): int {
		ksort( $this->cities );

		$gz = gzopen( $path, 'wb9' );
		if ( false === $gz ) {
			throw new RuntimeException( "Cannot write $path" );
		}

		$rows = 0;
		foreach ( $this->cities as $id => $standard ) {
			if ( isset( $this->base[ $id ] ) ) {
				continue;
			}
			foreach ( self::LANGUAGES as $lang ) {
				$name = $this->different_name( $id, $lang, $standard );
				if ( '' !== $name ) {
					gzwrite( $gz, "$id\t$lang\t$name\n" );
					++$rows;
				}
			}
		}

		gzclose( $gz );

		return $rows;
	}

	/**
	 * The chosen name in a language, or '' if it equals the standard name.
	 *
	 * @param int    $id       Geoname ID.
	 * @param string $lang     Language.
	 * @param string $standard Standard name.
	 * @return string
	 */
	private function different_name( int $id, string $lang, string $standard ): string {
		$name = $this->names[ $id ][ $lang ][1] ?? '';

		return $name === $standard ? '' : $name;
	}

	/**
	 * Prints sizes and row counts.
	 *
	 * @param string $data_dir   Data directory.
	 * @param int    $base_rows  Rows in the base file.
	 * @param int    $names_rows Rows in the names file.
	 * @return void
	 */
	private function report( string $data_dir, int $base_rows, int $names_rows ): void {
		$total = 0;
		foreach ( array(
			'places-base.tsv.gz'       => $base_rows,
			'names-cities15000.tsv.gz' => $names_rows,
		) as $file => $rows ) {
			$packed   = (int) filesize( "$data_dir/$file" );
			$unpacked = strlen( (string) gzdecode( (string) file_get_contents( "$data_dir/$file" ) ) );
			$total   += $packed;
			$this->log( sprintf( '%-26s %8d rows  %9s packed  %9s unpacked', $file, $rows, number_format( $packed ), number_format( $unpacked ) ) );
		}
		$this->log( sprintf( 'total packed %s bytes', number_format( $total ) ) );
	}

	/**
	 * Prints a line.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	private function log( string $message ): void {
		fwrite( STDOUT, $message . "\n" );
	}
}

ini_set( 'memory_limit', '1G' );

try {
	( new Data_Builder( dirname( __DIR__ ) ) )->run( in_array( '--refresh', (array) ( $_SERVER['argv'] ?? array() ), true ) );
} catch ( RuntimeException $e ) {
	fwrite( STDERR, $e->getMessage() . "\n" );
	exit( 1 );
}
