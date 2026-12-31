<?php
/**
 * Map region.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Map;

defined( 'ABSPATH' ) || exit;

/**
 * What a map shows: the world, a continent, one or more countries, or
 * automatically the area of all places.
 *
 * Written as world, continent:EU, country:DE,AT,CH or auto. parse() is the
 * whitelist; anything else is rejected.
 *
 * World and continent draw all land in their frame. A country region draws
 * only the chosen countries, never their neighbours. Auto becomes a country
 * region of the countries that have places (see for_places()): drawing all
 * land would fill a frame inside Europe edge to edge.
 */
final class Region {

	/**
	 * Region types.
	 *
	 * @var string[]
	 */
	public const array TYPES = array( 'world', 'continent', 'country', 'auto' );

	/**
	 * Continent frames: south, west, north, east in degrees.
	 *
	 * Fixed frames instead of the GeoNames continent of each country: there
	 * Russia belongs to Europe (the frame would reach the Pacific) and
	 * Turkey to Asia (a hole in Europe). East may lie beyond 180: Oceania
	 * reaches 165° W, so Fiji, Tonga and Samoa are on it.
	 *
	 * @var array<string, array{0: float, 1: float, 2: float, 3: float}>
	 */
	public const array CONTINENTS = array(
		'EU' => array( 34.0, -25.0, 71.5, 45.0 ),
		'AS' => array( -11.0, 25.0, 78.0, 180.0 ),
		'AF' => array( -36.0, -26.0, 38.0, 60.0 ),
		'NA' => array( 5.0, -170.0, 78.0, -50.0 ),
		'SA' => array( -56.0, -92.0, 13.5, -32.0 ),
		'OC' => array( -48.0, 110.0, 1.0, 195.0 ),
	);

	/**
	 * Most countries in one country region.
	 *
	 * @var int
	 */
	public const int MAX_COUNTRIES = 20;

	/**
	 * Margin around country and auto frames, share of width or height.
	 *
	 * @var float
	 */
	private const float MARGIN = 0.05;

	/**
	 * Narrowest and widest frame (width / height); a frame outside is padded.
	 *
	 * @var array{0: float, 1: float}
	 */
	private const array ASPECT = array( 0.8, 2.2 );

	/**
	 * Smallest span in degrees of an auto frame (one place alone would
	 * otherwise fill the map with a handful of dots).
	 *
	 * @var float
	 */
	private const float MIN_SPAN_AUTO = 4.0;

	/**
	 * Smallest span in degrees of a country frame (Vatican, Monaco).
	 *
	 * @var float
	 */
	private const float MIN_SPAN_COUNTRY = 1.5;

	/**
	 * Type.
	 *
	 * @var string
	 */
	private string $type;

	/**
	 * Continent code (continent regions).
	 *
	 * @var string
	 */
	private string $continent;

	/**
	 * ISO codes (country regions), sorted.
	 *
	 * @var string[]
	 */
	private array $countries;

	/**
	 * Creates a region; use parse().
	 *
	 * @param string   $type      Type.
	 * @param string   $continent Continent code.
	 * @param string[] $countries ISO codes.
	 */
	private function __construct( string $type, string $continent = '', array $countries = array() ) {
		$this->type      = $type;
		$this->continent = $continent;
		$this->countries = $countries;
	}

	/**
	 * The world.
	 *
	 * @return Region
	 */
	public static function world(): Region {
		return new self( 'world' );
	}

	/**
	 * What auto means for a set of places: the countries they lie in.
	 *
	 * @param string[] $countries ISO codes of the places.
	 * @return Region|null Null without countries or with more than MAX_COUNTRIES
	 *                     (then auto draws all land in the frame of the places).
	 */
	public static function for_places( array $countries ): ?Region {
		$codes = array_values( array_unique( array_filter( array_map( 'strtoupper', $countries ), static fn( string $iso ): bool => null !== Map_Data::index_of( $iso ) ) ) );
		sort( $codes );

		return array() !== $codes && count( $codes ) <= self::MAX_COUNTRIES ? new self( 'country', '', $codes ) : null;
	}

	/**
	 * Parses a region value.
	 *
	 * @param mixed $value Value such as continent:EU.
	 * @return Region|null Null if invalid.
	 */
	public static function parse( mixed $value ): ?Region {
		if ( ! is_string( $value ) ) {
			return null;
		}

		$value = strtolower( trim( $value ) );

		if ( 'world' === $value || '' === $value ) {
			return self::world();
		}

		if ( 'auto' === $value ) {
			return new self( 'auto' );
		}

		if ( str_starts_with( $value, 'continent:' ) ) {
			$code = strtoupper( substr( $value, 10 ) );

			return isset( self::continents()[ $code ] ) ? new self( 'continent', $code ) : null;
		}

		if ( str_starts_with( $value, 'country:' ) ) {
			$codes = array();
			foreach ( explode( ',', substr( $value, 8 ) ) as $code ) {
				$code = strtoupper( trim( $code ) );
				if ( 1 !== preg_match( '/^[A-Z]{2}$/', $code ) || null === Map_Data::index_of( $code ) ) {
					return null;
				}
				$codes[ $code ] = true;
			}

			$codes = array_keys( $codes );
			sort( $codes );

			return array() !== $codes && count( $codes ) <= self::MAX_COUNTRIES ? new self( 'country', '', $codes ) : null;
		}

		return null;
	}

	/**
	 * Continent frames after the filter.
	 *
	 * @return array<string, array{0: float, 1: float, 2: float, 3: float}>
	 */
	public static function continents(): array {
		/**
		 * Filters the continent frames of the map.
		 *
		 * Keys are upper-case codes (continent:XX), values south, west,
		 * north, east in degrees. Invalid entries are dropped.
		 *
		 * @since 0.5.0
		 *
		 * @param array $continents Frames.
		 */
		$filtered = apply_filters( 'hejlocation_map_continents', self::CONTINENTS );

		if ( ! is_array( $filtered ) ) {
			return self::CONTINENTS;
		}

		$continents = array();
		foreach ( $filtered as $code => $frame ) {
			if ( ! is_string( $code ) || 1 !== preg_match( '/^[A-Z]{2}$/', $code ) || ! is_array( $frame ) || 4 !== count( $frame ) ) {
				continue;
			}
			$frame = array_map( 'floatval', array_values( $frame ) );
			if ( $frame[0] < $frame[2] && $frame[1] < $frame[3] && $frame[3] - $frame[1] <= 360.0 ) {
				$continents[ $code ] = array( $frame[0], $frame[1], $frame[2], $frame[3] );
			}
		}

		return $continents;
	}

	/**
	 * Normalized value (also part of cache keys).
	 *
	 * @return string
	 */
	public function key(): string {
		return match ( $this->type ) {
			'continent' => 'continent:' . $this->continent,
			'country'   => 'country:' . implode( ',', $this->countries ),
			default     => $this->type,
		};
	}

	/**
	 * Type.
	 *
	 * @return string
	 */
	public function type(): string {
		return $this->type;
	}

	/**
	 * Continent code of a continent region.
	 *
	 * @return string
	 */
	public function continent(): string {
		return $this->continent;
	}

	/**
	 * ISO codes of a country region.
	 *
	 * @return string[]
	 */
	public function countries(): array {
		return $this->countries;
	}

	/**
	 * Country indices whose cells are land on this map.
	 *
	 * @return int[]|null Null: all land.
	 */
	public function allowed(): ?array {
		if ( 'country' !== $this->type ) {
			return null;
		}

		return array_values( array_filter( array_map( array( Map_Data::class, 'index_of' ), $this->countries ), 'is_int' ) );
	}

	/**
	 * Whether a place of a country belongs on this map.
	 *
	 * Only a country region asks; the others decide by the frame.
	 *
	 * @param string $iso ISO code ('' unknown).
	 * @return bool
	 */
	public function includes_country( string $iso ): bool {
		return 'country' !== $this->type || in_array( strtoupper( $iso ), $this->countries, true );
	}

	/**
	 * Whether a country-only place is listed on this map.
	 *
	 * @param string $iso ISO code.
	 * @return bool
	 */
	public function lists_country( string $iso ): bool {
		if ( 'continent' === $this->type ) {
			$index   = Map_Data::index_of( $iso );
			$country = null === $index ? null : Map_Data::country( $index );

			return null !== $country && $country['continent'] === $this->continent;
		}

		return $this->includes_country( $iso );
	}

	/**
	 * Longitude at projected x = 0 for this region.
	 *
	 * The world keeps 180° W. Every other region is centred on its own
	 * middle, so a frame across the date line (Oceania, Fiji, places on
	 * both sides) stays in one piece.
	 *
	 * @param array<int, array{0: float, 1: float}> $places Latitude/longitude of the places, as for frame().
	 * @return float
	 */
	public function west( array $places = array() ): float {
		$bounds = 'world' === $this->type ? null : $this->bounds( $places );

		return null === $bounds ? -180.0 : ( $bounds[1] + $bounds[3] ) / 2 - 180.0;
	}

	/**
	 * Frame in projected units.
	 *
	 * @param array<int, array{0: float, 1: float}> $places Latitude/longitude of the places (auto and country:
	 *                                                      a country frame also takes in its places).
	 * @return array{0: float, 1: float, 2: float, 3: float} x0, y0, x1, y1, for the projection with west().
	 */
	public function frame( array $places = array() ): array {
		$world  = array( Projection::WORLD_SOUTH, -180.0, Projection::WORLD_NORTH, 180.0 );
		$bounds = 'world' === $this->type ? null : $this->bounds( $places );

		if ( null === $bounds ) {
			return $this->project( $world, -180.0 );
		}

		$west = ( $bounds[1] + $bounds[3] ) / 2 - 180.0;

		return match ( $this->type ) {
			'continent' => $this->fit( $this->project( $bounds, $west ), false ),
			'country'   => $this->fit( $this->project( self::min_span( $bounds, self::MIN_SPAN_COUNTRY ), $west ), true ),
			default     => $this->fit( $this->project( self::min_span( $bounds, self::MIN_SPAN_AUTO ), $west ), true ),
		};
	}

	/**
	 * Bounds in degrees before margin and aspect: south, west, north, east.
	 *
	 * Longitudes are joined around the globe: the bounds take the shortest
	 * arc that covers everything, so east may lie beyond 180.
	 *
	 * @param array<int, array{0: float, 1: float}> $places Latitude/longitude of the places.
	 * @return array{0: float, 1: float, 2: float, 3: float}|null Null when nothing defines them.
	 */
	private function bounds( array $places ): ?array {
		if ( 'continent' === $this->type ) {
			return self::continents()[ $this->continent ] ?? null;
		}

		$boxes = array();
		foreach ( $places as [ $lat, $lng ] ) {
			$boxes[] = array( $lat, $lng, $lat, $lng );
		}
		foreach ( 'country' === $this->type ? $this->countries : array() as $iso ) {
			$index   = Map_Data::index_of( $iso );
			$country = null === $index ? null : Map_Data::country( $index );
			if ( null !== $country ) {
				$boxes[] = $country['bbox'];
			}
		}

		if ( array() === $boxes ) {
			return null;
		}

		$arc = self::arc( array_map( static fn( array $box ): array => array( $box[1], $box[3] ), $boxes ) );

		return array( (float) min( array_column( $boxes, 0 ) ), $arc[0], (float) max( array_column( $boxes, 2 ) ), $arc[1] );
	}

	/**
	 * Shortest arc of longitude that covers all intervals.
	 *
	 * Joins overlapping intervals, then cuts the globe at the widest gap
	 * between them (also the one across the date line).
	 *
	 * @param array<int, array{0: float, 1: float}> $intervals West and east (east >= west, may exceed 180).
	 * @return array{0: float, 1: float} West in [-180, 180), east up to west + 360.
	 */
	public static function arc( array $intervals ): array {
		$norm = array();
		foreach ( $intervals as [ $w, $e ] ) {
			$width = max( 0.0, $e - $w );
			if ( $width >= 360.0 ) {
				return array( -180.0, 180.0 );
			}
			$w = fmod( $w + 180.0, 360.0 );
			$w = ( $w < 0 ? $w + 360.0 : $w ) - 180.0;

			$norm[] = array( $w, $w + $width );
		}

		if ( array() === $norm ) {
			return array( -180.0, 180.0 );
		}

		usort( $norm, static fn( array $a, array $b ): int => $a[0] <=> $b[0] );

		$merged = array();
		foreach ( $norm as $interval ) {
			$last = count( $merged ) - 1;
			if ( $last >= 0 && $interval[0] <= $merged[ $last ][1] ) {
				$merged[ $last ][1] = max( $merged[ $last ][1], $interval[1] );
			} else {
				$merged[] = $interval;
			}
		}

		// An interval running past 180 may reach the first ones again.
		$last = count( $merged ) - 1;
		while ( $last > 0 && $merged[ $last ][1] - 360.0 >= $merged[0][0] ) {
			$first = array_shift( $merged );
			--$last;

			$merged[ $last ][1] = max( $merged[ $last ][1], $first[1] + 360.0 );
		}

		// The gap across the date line first, then the gaps between.
		$gap   = $merged[0][0] + 360.0 - $merged[ $last ][1];
		$start = $merged[0][0];
		for ( $i = 1; $i <= $last; $i++ ) {
			$between = $merged[ $i ][0] - $merged[ $i - 1 ][1];
			if ( $between > $gap ) {
				$gap   = $between;
				$start = $merged[ $i ][0];
			}
		}

		if ( $gap <= 0.0 ) {
			return array( -180.0, 180.0 );
		}

		return array( $start, $start + 360.0 - $gap );
	}

	/**
	 * Projects south, west, north, east to x0, y0, x1, y1.
	 *
	 * @param array{0: float, 1: float, 2: float, 3: float} $bounds Bounds in degrees.
	 * @param float                                         $west   Longitude at x = 0.
	 * @return array{0: float, 1: float, 2: float, 3: float}
	 */
	private function project( array $bounds, float $west ): array {
		[ $x0, $y0 ] = Projection::forward( $bounds[2], $bounds[1], $west );
		[ $x1, $y1 ] = Projection::forward( $bounds[0], $bounds[3], $west );

		return array( $x0, $y0, $x1, $y1 );
	}

	/**
	 * Adds a margin and pads the frame to a usable aspect ratio.
	 *
	 * @param array{0: float, 1: float, 2: float, 3: float} $frame  Projected frame.
	 * @param bool                                          $margin Whether to add the margin.
	 * @return array{0: float, 1: float, 2: float, 3: float}
	 */
	private function fit( array $frame, bool $margin ): array {
		[ $x0, $y0, $x1, $y1 ] = $frame;
		$w                     = $x1 - $x0;
		$h                     = $y1 - $y0;

		if ( $margin ) {
			$pad = self::MARGIN * max( $w, $h );
			$x0 -= $pad;
			$x1 += $pad;
			$y0 -= $pad;
			$y1 += $pad;
			$w  += 2 * $pad;
			$h  += 2 * $pad;
		}

		if ( $w / $h < self::ASPECT[0] ) {
			$grow = ( $h * self::ASPECT[0] - $w ) / 2;
			$x0  -= $grow;
			$x1  += $grow;
		} elseif ( $w / $h > self::ASPECT[1] ) {
			$grow = ( $w / self::ASPECT[1] - $h ) / 2;
			$y0  -= $grow;
			$y1  += $grow;
		}

		// Keep the frame inside the projected world, shifting before cutting.
		[ , $top ]    = Projection::forward( Projection::MAX_LATITUDE, 0.0 );
		[ , $bottom ] = Projection::forward( -Projection::MAX_LATITUDE, 0.0 );

		return self::combine( self::clamp( $x0, $x1, 0.0, 1.0 ), self::clamp( $y0, $y1, $top, $bottom ) );
	}

	/**
	 * Combines x and y ranges into a frame.
	 *
	 * @param array{0: float, 1: float} $x x range.
	 * @param array{0: float, 1: float} $y y range.
	 * @return array{0: float, 1: float, 2: float, 3: float}
	 */
	private static function combine( array $x, array $y ): array {
		return array( $x[0], $y[0], $x[1], $y[1] );
	}

	/**
	 * Moves a range inside limits, cutting it only if it is too long.
	 *
	 * @param float $from Start.
	 * @param float $to   End.
	 * @param float $min  Lower limit.
	 * @param float $max  Upper limit.
	 * @return array{0: float, 1: float}
	 */
	private static function clamp( float $from, float $to, float $min, float $max ): array {
		if ( $from < $min ) {
			$to  += $min - $from;
			$from = $min;
		}
		if ( $to > $max ) {
			$from -= $to - $max;
			$to    = $max;
		}

		return array( max( $min, $from ), $to );
	}

	/**
	 * Widens bounds to a minimum span around their centre.
	 *
	 * @param array{0: float, 1: float, 2: float, 3: float} $bounds Bounds.
	 * @param float                                         $span   Minimum span in degrees.
	 * @return array{0: float, 1: float, 2: float, 3: float}
	 */
	private static function min_span( array $bounds, float $span ): array {
		[ $s, $w, $n, $e ] = $bounds;

		if ( $n - $s < $span ) {
			$mid = ( $n + $s ) / 2;
			$s   = max( -Projection::MAX_LATITUDE, $mid - $span / 2 );
			$n   = min( Projection::MAX_LATITUDE, $mid + $span / 2 );
		}
		// Longitudes are not clamped: the projection wraps around the globe.
		if ( $e - $w < $span ) {
			$mid = ( $e + $w ) / 2;
			$w   = $mid - $span / 2;
			$e   = $mid + $span / 2;
		}

		return array( $s, $w, $n, $e );
	}
}
