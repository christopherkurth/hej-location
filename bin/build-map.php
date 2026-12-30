<?php
/**
 * Builds the bundled map data from Natural Earth (development only).
 *
 * Usage: composer build-map   (or: php bin/build-map.php [--refresh] [--resolution=0.1])
 *
 * Downloads Natural Earth "Admin 0 – Countries" 1:50m (public domain) into
 * .cache/naturalearth/ (once; --refresh downloads again) and writes:
 * - data/map-countries.json    country raster of an equal lat/lng grid,
 *                              run-length encoded: one array per row from
 *                              north to south, in it value and length
 *                              alternating from west to east; the value is
 *                              0 = sea, else the country index from
 *                              map-info.json
 * - data/map-info.json         resolution, source, license note, checksum
 *                              of the decoded raster (one byte per cell)
 *                              and the table index => ISO code, continent,
 *                              names (de/en) and main area bounding box
 *
 * Continents come from the GeoNames countryInfo.txt (.cache/geonames/, see
 * bin/build-data.php), names from data/places-base.txt, so the map uses
 * the same codes and names as the place database.
 *
 * This file is not part of the release ZIP (.distignore, .gitattributes).
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Build;

use RuntimeException;

// Not a WordPress file: it must only run on the command line.
PHP_SAPI === 'cli' || exit( 1 );

/**
 * Reads the Natural Earth shapefile and writes the country raster.
 */
final class Map_Builder {

	/**
	 * Download URL; the only host contacted.
	 *
	 * @var string
	 */
	private const string URL = 'https://naciscdn.org/naturalearth/50m/cultural/ne_50m_admin_0_countries.zip';

	/**
	 * Base name of the files inside the ZIP.
	 *
	 * @var string
	 */
	private const string BASE = 'ne_50m_admin_0_countries';

	/**
	 * Units without an ISO code that GeoNames counts to a country.
	 *
	 * Keyed by ADM0_A3. Everything else without a code stays land without a
	 * country: drawn on world and continent maps, never in a country view.
	 *
	 * @var array<string, string>
	 */
	private const array ISO_FALLBACK = array(
		'SOL' => 'SO', // Somaliland.
		'CYN' => 'CY', // Northern Cyprus.
		'KAB' => 'KZ', // Baikonur.
		'CNM' => 'CY', // Cyprus U.N. buffer zone.
		'ESB' => 'CY', // Dhekelia.
		'WSB' => 'CY', // Akrotiri.
	);

	/**
	 * Parts of a country this close (degrees) to its main area belong to it.
	 *
	 * @var float
	 */
	private const float MAIN_AREA_GAP = 5.0;

	/**
	 * Plugin root directory.
	 *
	 * @var string
	 */
	private string $root;

	/**
	 * Cache directory for the download.
	 *
	 * @var string
	 */
	private string $cache;

	/**
	 * Creates the builder.
	 *
	 * @param string $root Plugin root directory.
	 */
	public function __construct( string $root ) {
		$this->root  = $root;
		$this->cache = $root . '/.cache/naturalearth';
	}

	/**
	 * Reads the command line and runs the build.
	 *
	 * @param array<mixed> $argv Command line arguments.
	 * @return void
	 *
	 * @throws RuntimeException On a wrong argument or a failed build.
	 */
	public function main( array $argv ): void {
		$resolution = 0.1;
		foreach ( $argv as $arg ) {
			if ( is_string( $arg ) && str_starts_with( $arg, '--resolution=' ) ) {
				$resolution = (float) substr( $arg, 13 );
			}
		}

		if ( ! in_array( $resolution, array( 0.1, 0.2, 0.25, 0.5 ), true ) ) {
			throw new RuntimeException( 'Resolution must be 0.1, 0.2, 0.25 or 0.5' );
		}

		$this->run( in_array( '--refresh', $argv, true ), $resolution );
	}

	/**
	 * Runs the build.
	 *
	 * @param bool  $refresh    Download again even if cached.
	 * @param float $resolution Cell size in degrees.
	 * @return void
	 *
	 * @throws RuntimeException If a file cannot be downloaded, read or written.
	 */
	public function run( bool $refresh, float $resolution ): void {
		if ( ! is_dir( $this->cache ) && ! mkdir( $this->cache, 0775, true ) ) {
			throw new RuntimeException( 'Cannot create ' . $this->cache );
		}

		$zip     = $this->download( $refresh );
		$version = trim( (string) file_get_contents( 'zip://' . $zip . '#' . self::BASE . '.VERSION.txt' ) );
		$records = $this->read_dbf( $zip );
		$shapes  = $this->read_shp( $zip );

		if ( count( $records ) !== count( $shapes ) ) {
			throw new RuntimeException( 'Shapefile and attribute table differ in length' );
		}

		$continents = $this->read_continents();
		$names      = $this->read_names();

		// One index per ISO code, so units GeoNames merges (Somaliland into
		// Somalia) share it; units without a code each get their own.
		$units = array();
		foreach ( $records as $i => $record ) {
			$iso = $record['ISO_A2_EH'];
			if ( ! preg_match( '/^[A-Z]{2}$/', $iso ) ) {
				$iso = self::ISO_FALLBACK[ $record['ADM0_A3'] ] ?? '';
			}
			$key             = '' === $iso ? '#' . $record['ADM0_A3'] : $iso;
			$units[ $key ][] = $i;
		}

		ksort( $units, SORT_STRING );
		// Codes first, then the units without one.
		uksort( $units, static fn( string $a, string $b ): int => array( str_starts_with( $a, '#' ), $a ) <=> array( str_starts_with( $b, '#' ), $b ) );

		if ( count( $units ) > 255 ) {
			throw new RuntimeException( 'More than 255 countries do not fit into one byte' );
		}

		$width  = (int) round( 360 / $resolution );
		$height = (int) round( 180 / $resolution );
		$grid   = str_repeat( "\0", $width * $height );

		$countries = array();
		$paint     = array();
		$index     = 0;
		$missing   = array();

		foreach ( $units as $key => $members ) {
			++$index;
			$iso   = str_starts_with( $key, '#' ) ? '' : $key;
			$rings = array();
			foreach ( $members as $member ) {
				foreach ( $shapes[ $member ] as $ring ) {
					$rings[] = $ring;
				}
			}

			$first = $records[ $members[0] ];
			$geo   = '' !== $iso ? ( $names[ $iso ] ?? null ) : null;

			if ( '' !== $iso && null === $geo ) {
				$missing[] = $iso;
			}

			$countries[] = array(
				'index'     => $index,
				'iso'       => $iso,
				'continent' => '' !== $iso ? ( $continents[ $iso ] ?? '' ) : '',
				'name'      => $geo['name'] ?? $first['NAME'],
				'name_de'   => $geo['name_de'] ?? ( '' !== $first['NAME_DE'] ? $first['NAME_DE'] : $first['NAME'] ),
				'name_en'   => $geo['name_en'] ?? ( '' !== $first['NAME_EN'] ? $first['NAME_EN'] : $first['NAME'] ),
				'bbox'      => $this->main_area( $rings ),
			);

			$paint[] = array(
				'index' => $index,
				'rings' => $rings,
				'area'  => array_sum( array_map( fn( array $ring ): float => abs( $this->ring_area( $ring ) ), $rings ) ),
			);
		}

		// Large countries first, so enclaves (Vatican, San Marino, Lesotho)
		// are painted over their surroundings and stay visible.
		usort( $paint, static fn( array $a, array $b ): int => $b['area'] <=> $a['area'] );

		$start = microtime( true );
		foreach ( $paint as $unit ) {
			$this->rasterize( $grid, $width, $height, $resolution, $unit['index'], $unit['rings'] );
		}

		// A country too small to cover any cell centre still gets the cell of
		// its largest part, so it exists in a country view and as a target.
		$counts    = count_chars( $grid, 1 );
		$fallbacks = array();
		foreach ( $paint as $unit ) {
			if ( isset( $counts[ $unit['index'] ] ) ) {
				continue;
			}
			$largest = $unit['rings'][0];
			foreach ( $unit['rings'] as $ring ) {
				if ( abs( $this->ring_area( $ring ) ) > abs( $this->ring_area( $largest ) ) ) {
					$largest = $ring;
				}
			}
			[ $lat, $lng ]                = $this->ring_centre( $largest );
			$col                          = max( 0, min( $width - 1, (int) floor( ( $lng + 180 ) / $resolution ) ) );
			$row                          = max( 0, min( $height - 1, (int) floor( ( 90 - $lat ) / $resolution ) ) );
			$grid[ $row * $width + $col ] = chr( $unit['index'] );
			$fallback                     = $countries[ $unit['index'] - 1 ];
			$fallbacks[]                  = '' !== $fallback['iso'] ? $fallback['iso'] : $fallback['name'];
		}

		$this->log( sprintf( 'rasterized %d countries in %.1f s', count( $paint ), microtime( true ) - $start ) );

		$data_dir = $this->root . '/data';
		// JSON: WordPress.org allows only common file types in a plugin and no
		// compressed files.
		$file = $data_dir . '/map-countries.json';

		if ( false === file_put_contents( $file, $this->encode( $grid, $width ) ) ) {
			throw new RuntimeException( "Cannot write $file" );
		}

		$info = array(
			'source'     => 'Natural Earth, Admin 0 – Countries, 1:50m (https://www.naturalearthdata.com/)',
			'license'    => 'Public domain. Made with Natural Earth.',
			'version'    => $version,
			'built_at'   => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'resolution' => $resolution,
			'width'      => $width,
			'height'     => $height,
			'file'       => 'map-countries.json',
			'sha256'     => hash( 'sha256', $grid ),
			'countries'  => $countries,
		);

		file_put_contents( $data_dir . '/map-info.json', json_encode( $info, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" );

		$this->log( sprintf( 'countries %d (%d without code), fallback cells: %s', count( $countries ), count( array_filter( $countries, static fn( array $c ): bool => '' === $c['iso'] ) ), array() !== $fallbacks ? implode( ', ', $fallbacks ) : '-' ) );
		if ( array() !== $missing ) {
			$this->log( 'not in the GeoNames base data (Natural Earth names used): ' . implode( ', ', $missing ) );
		}
		$this->log( sprintf( 'raster %d x %d at %s°: %s bytes, as JSON %s bytes', $width, $height, $resolution, number_format( strlen( $grid ) ), number_format( (int) filesize( $file ) ) ) );
		$this->log( sprintf( 'map-info.json %s bytes', number_format( (int) filesize( $data_dir . '/map-info.json' ) ) ) );
	}

	/**
	 * Run-length encodes the raster; Map\Map_Data::decode() reads it.
	 *
	 * One line per row, so a change of the data stays readable in a diff.
	 *
	 * @param string $grid  Raster, one byte per cell.
	 * @param int    $width Cells per row.
	 * @return string JSON: one array per row with value and length alternating.
	 */
	private function encode( string $grid, int $width ): string {
		$rows = array();

		foreach ( str_split( $grid, $width ) as $line ) {
			$runs = array();

			for ( $col = 0; $col < $width; $col += $length ) {
				$length = strspn( $line, $line[ $col ], $col );
				$runs[] = ord( $line[ $col ] );
				$runs[] = $length;
			}

			$rows[] = json_encode( $runs );
		}

		return "[\n" . implode( ",\n", $rows ) . "\n]\n";
	}

	/**
	 * Downloads the ZIP into the cache unless it is there already.
	 *
	 * @param bool $refresh Download again.
	 * @return string Path of the ZIP.
	 *
	 * @throws RuntimeException If the download fails.
	 */
	private function download( bool $refresh ): string {
		$path = $this->cache . '/' . self::BASE . '.zip';

		if ( ! $refresh && is_file( $path ) && filesize( $path ) > 0 ) {
			$this->log( 'cached   ' . basename( $path ) );
			return $path;
		}

		$this->log( 'download ' . basename( $path ) );

		$tmp    = $path . '.part';
		$handle = fopen( $tmp, 'wb' );
		$curl   = curl_init( self::URL );

		if ( false === $handle || false === $curl ) {
			throw new RuntimeException( 'Cannot download ' . self::URL );
		}

		curl_setopt_array(
			$curl,
			array(
				CURLOPT_FILE           => $handle,
				CURLOPT_FOLLOWLOCATION => false,
				CURLOPT_FAILONERROR    => true,
				CURLOPT_FILETIME       => true,
				CURLOPT_USERAGENT      => 'hej-location-build-map',
				CURLOPT_CONNECTTIMEOUT => 30,
			)
		);

		$ok    = curl_exec( $curl );
		$mtime = (int) curl_getinfo( $curl, CURLINFO_FILETIME );
		$error = curl_error( $curl );
		fclose( $handle );

		if ( true !== $ok ) {
			unlink( $tmp );
			throw new RuntimeException( 'Download failed: ' . $error );
		}

		rename( $tmp, $path );
		touch( $path, $mtime > 0 ? $mtime : time() );

		return $path;
	}

	/**
	 * Reads the attribute table (dBASE III).
	 *
	 * @param string $zip ZIP path.
	 * @return array<int, array<string, string>> Records with the needed fields.
	 *
	 * @throws RuntimeException If the file cannot be read.
	 */
	private function read_dbf( string $zip ): array {
		$data = file_get_contents( 'zip://' . $zip . '#' . self::BASE . '.dbf' );

		if ( false === $data || strlen( $data ) < 32 ) {
			throw new RuntimeException( 'Cannot read the attribute table' );
		}

		$count  = unpack( 'V', $data, 4 )[1];
		$header = unpack( 'v', $data, 8 )[1];
		$length = unpack( 'v', $data, 10 )[1];
		$fields = array();
		$offset = 32;
		$pos    = 1; // Byte 0 of a record is the deletion flag.

		while ( "\r" !== $data[ $offset ] ) {
			$name            = rtrim( substr( $data, $offset, 11 ), "\0" );
			$size            = ord( $data[ $offset + 16 ] );
			$fields[ $name ] = array( $pos, $size );
			$pos            += $size;
			$offset         += 32;
		}

		$wanted  = array( 'ADM0_A3', 'NAME', 'NAME_DE', 'NAME_EN', 'ISO_A2_EH' );
		$records = array();

		for ( $i = 0; $i < $count; $i++ ) {
			$raw = substr( $data, $header + $i * $length, $length );
			$row = array();
			foreach ( $wanted as $field ) {
				if ( ! isset( $fields[ $field ] ) ) {
					throw new RuntimeException( "Field $field is missing" );
				}
				$row[ $field ] = trim( substr( $raw, $fields[ $field ][0], $fields[ $field ][1] ) );
			}
			$records[] = $row;
		}

		return $records;
	}

	/**
	 * Reads the polygons of the shapefile.
	 *
	 * @param string $zip ZIP path.
	 * @return array<int, array<int, array<int, array{0: float, 1: float}>>> Per record its rings of [lng, lat].
	 *
	 * @throws RuntimeException If the file cannot be read.
	 */
	private function read_shp( string $zip ): array {
		$data = file_get_contents( 'zip://' . $zip . '#' . self::BASE . '.shp' );

		if ( false === $data || strlen( $data ) < 100 ) {
			throw new RuntimeException( 'Cannot read the shapefile' );
		}

		$shapes = array();
		$offset = 100;
		$size   = strlen( $data );

		while ( $offset + 8 <= $size ) {
			$length  = unpack( 'N', $data, $offset + 4 )[1] * 2;
			$content = $offset + 8;
			$type    = unpack( 'V', $data, $content )[1];
			$rings   = array();

			// 5 = polygon; null shapes (0) stay empty.
			if ( 5 === $type ) {
				$parts  = unpack( 'V', $data, $content + 36 )[1];
				$points = unpack( 'V', $data, $content + 40 )[1];
				$starts = array_values( unpack( 'V' . $parts, $data, $content + 44 ) );
				$coords = array_values( unpack( 'e' . ( $points * 2 ), $data, $content + 44 + 4 * $parts ) );

				$starts[] = $points;
				for ( $p = 0; $p < $parts; $p++ ) {
					$ring = array();
					for ( $k = $starts[ $p ]; $k < $starts[ $p + 1 ]; $k++ ) {
						$ring[] = array( $coords[ 2 * $k ], $coords[ 2 * $k + 1 ] );
					}
					$rings[] = $ring;
				}
			}

			$shapes[] = $rings;
			$offset   = $content + $length;
		}

		return $shapes;
	}

	/**
	 * Continent per ISO code from the GeoNames countryInfo.txt.
	 *
	 * @return array<string, string>
	 *
	 * @throws RuntimeException If the file is missing.
	 */
	private function read_continents(): array {
		$path = $this->root . '/.cache/geonames/countryInfo.txt';

		if ( ! is_readable( $path ) ) {
			throw new RuntimeException( "Missing $path: run composer build-data once" );
		}

		$continents = array();
		foreach ( (array) file( $path, FILE_IGNORE_NEW_LINES ) as $line ) {
			if ( ! is_string( $line ) || '' === $line || '#' === $line[0] ) {
				continue;
			}
			$f = explode( "\t", $line );
			if ( isset( $f[8] ) ) {
				$continents[ $f[0] ] = $f[8];
			}
		}

		return $continents;
	}

	/**
	 * Country names from the bundled GeoNames base data.
	 *
	 * @return array<string, array{name: string, name_de: string, name_en: string}>
	 *
	 * @throws RuntimeException If the file is missing.
	 */
	private function read_names(): array {
		$path = $this->root . '/data/places-base.txt';
		$file = is_readable( $path ) ? fopen( $path, 'rb' ) : false;

		if ( false === $file ) {
			throw new RuntimeException( "Missing $path: run composer build-data once" );
		}

		$names = array();
		while ( true ) {
			$line = fgets( $file );
			if ( false === $line ) {
				break;
			}
			$f = explode( "\t", rtrim( $line, "\r\n" ) );
			if ( 'country' !== ( $f[1] ?? '' ) ) {
				continue;
			}
			$names[ $f[2] ] = array(
				'name'    => $f[8],
				'name_de' => '' !== ( $f[9] ?? '' ) ? $f[9] : $f[8],
				'name_en' => '' !== ( $f[10] ?? '' ) ? $f[10] : $f[8],
			);
		}
		fclose( $file );

		return $names;
	}

	/**
	 * Fills the cells whose centre lies inside the rings (even-odd rule).
	 *
	 * Even-odd over all rings of a country handles holes (a lake, an
	 * enclave) without knowing which ring is a hole.
	 *
	 * @param string                                            $grid       Raster, changed in place.
	 * @param int                                               $width      Columns.
	 * @param int                                               $height     Rows.
	 * @param float                                             $resolution Cell size in degrees.
	 * @param int                                               $index      Country index.
	 * @param array<int, array<int, array{0: float, 1: float}>> $rings Rings of [lng, lat].
	 * @return void
	 */
	private function rasterize( string &$grid, int $width, int $height, float $resolution, int $index, array $rings ): void {
		// Edges bucketed by the rows they cross, so each row only looks at
		// the few edges that matter.
		$buckets = array();
		foreach ( $rings as $ring ) {
			$n = count( $ring );
			for ( $k = 0; $k < $n; $k++ ) {
				[ $x1, $y1 ] = $ring[ $k ];
				[ $x2, $y2 ] = $ring[ ( $k + 1 ) % $n ];
				if ( $y1 === $y2 ) {
					continue;
				}
				// Rows whose centre latitude lies in [min, max).
				$top    = max( 0, (int) ceil( ( 90 - max( $y1, $y2 ) ) / $resolution - 0.5 ) );
				$bottom = min( $height - 1, (int) floor( ( 90 - min( $y1, $y2 ) ) / $resolution - 0.5 ) );
				for ( $row = $top; $row <= $bottom; $row++ ) {
					$buckets[ $row ][] = array( $x1, $y1, $x2, $y2 );
				}
			}
		}

		$byte = chr( $index );

		foreach ( $buckets as $row => $edges ) {
			$lat = 90 - ( $row + 0.5 ) * $resolution;
			$xs  = array();
			foreach ( $edges as [ $x1, $y1, $x2, $y2 ] ) {
				if ( ( $y1 <= $lat && $lat < $y2 ) || ( $y2 <= $lat && $lat < $y1 ) ) {
					$xs[] = $x1 + ( $lat - $y1 ) * ( $x2 - $x1 ) / ( $y2 - $y1 );
				}
			}
			sort( $xs );
			$base  = $row * $width;
			$count = count( $xs );
			for ( $k = 0; $k + 1 < $count; $k += 2 ) {
				$from = max( 0, (int) ceil( ( $xs[ $k ] + 180 ) / $resolution - 0.5 ) );
				$to   = min( $width - 1, (int) ceil( ( $xs[ $k + 1 ] + 180 ) / $resolution - 0.5 ) - 1 );
				for ( $col = $from; $col <= $to; $col++ ) {
					$grid[ $base + $col ] = $byte;
				}
			}
		}
	}

	/**
	 * Bounding box of the main area: the largest part and every part close
	 * to it (again and again, so island chains stay together).
	 *
	 * Far-away parts (French Guiana for France, Hawaii for the USA) would
	 * stretch a country view to half the world, so they are left out of the
	 * frame. Distances are measured around the date line: the eastern
	 * islands of Fiji at 179° W are next to Viti Levu at 178° E. Such a box
	 * keeps west in [-180, 180) and has an east beyond 180 (Fiji: 182.x).
	 *
	 * @param array<int, array<int, array{0: float, 1: float}>> $rings Rings of [lng, lat].
	 * @return array{0: float, 1: float, 2: float, 3: float} South, west, north, east.
	 */
	private function main_area( array $rings ): array {
		$parts = array();
		foreach ( $rings as $ring ) {
			$area = $this->ring_area( $ring );
			// Shapefile outer rings run clockwise (negative area); holes do
			// not widen a frame.
			if ( $area >= 0 ) {
				continue;
			}
			$lngs    = array_column( $ring, 0 );
			$lats    = array_column( $ring, 1 );
			$parts[] = array(
				'area' => -$area,
				'box'  => array( min( $lats ), min( $lngs ), max( $lats ), max( $lngs ) ),
			);
		}

		if ( array() === $parts ) {
			return array( 0.0, 0.0, 0.0, 0.0 );
		}

		usort( $parts, static fn( array $a, array $b ): int => $b['area'] <=> $a['area'] );

		$box  = $parts[0]['box'];
		$used = array( 0 => true );

		do {
			$grown = false;
			foreach ( $parts as $i => $part ) {
				if ( isset( $used[ $i ] ) ) {
					continue;
				}
				// The part as it is, or one turn east or west, whichever is nearest.
				$p   = $part['box'];
				$gap = INF;
				foreach ( array( 0.0, 360.0, -360.0 ) as $turn ) {
					$q = array( $part['box'][0], $part['box'][1] + $turn, $part['box'][2], $part['box'][3] + $turn );
					$d = max( $q[0] - $box[2], $box[0] - $q[2], $q[1] - $box[3], $box[1] - $q[3], 0.0 );
					if ( $d < $gap ) {
						$gap = $d;
						$p   = $q;
					}
				}
				if ( $gap <= self::MAIN_AREA_GAP ) {
					$box        = array( min( $box[0], $p[0] ), min( $box[1], $p[1] ), max( $box[2], $p[2] ), max( $box[3], $p[3] ) );
					$used[ $i ] = true;
					$grown      = true;
				}
			}
		} while ( $grown );

		if ( $box[1] < -180.0 ) {
			$box[1] += 360.0;
			$box[3] += 360.0;
		}

		return array_map( static fn( float $v ): float => round( $v, 2 ), $box );
	}

	/**
	 * Signed area of a ring (shoelace, in square degrees).
	 *
	 * @param array<int, array{0: float, 1: float}> $ring Ring of [lng, lat].
	 * @return float Positive counter-clockwise, negative clockwise.
	 */
	private function ring_area( array $ring ): float {
		$sum = 0.0;
		$n   = count( $ring );
		for ( $k = 0; $k < $n; $k++ ) {
			$a    = $ring[ $k ];
			$b    = $ring[ ( $k + 1 ) % $n ];
			$sum += $a[0] * $b[1] - $b[0] * $a[1];
		}

		return $sum / 2;
	}

	/**
	 * Centre of a ring (mean of its points; good enough for a tiny island).
	 *
	 * @param array<int, array{0: float, 1: float}> $ring Ring of [lng, lat].
	 * @return array{0: float, 1: float} Latitude, longitude.
	 */
	private function ring_centre( array $ring ): array {
		$n = max( 1, count( $ring ) );

		return array( array_sum( array_column( $ring, 1 ) ) / $n, array_sum( array_column( $ring, 0 ) ) / $n );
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
	( new Map_Builder( dirname( __DIR__ ) ) )->main( (array) ( $_SERVER['argv'] ?? array() ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Command line arguments of a build script; main() whitelists them.
} catch ( RuntimeException $e ) {
	fwrite( STDERR, $e->getMessage() . "\n" );
	exit( 1 );
}
