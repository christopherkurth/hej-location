<?php
/**
 * Map region.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Map;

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
	 * Turkey to Asia (a hole in Europe).
	 *
	 * @var array<string, array{0: float, 1: float, 2: float, 3: float}>
	 */
	public const array CONTINENTS = array(
		'EU' => array( 34.0, -25.0, 71.5, 45.0 ),
		'AS' => array( -11.0, 25.0, 78.0, 180.0 ),
		'AF' => array( -36.0, -26.0, 38.0, 60.0 ),
		'NA' => array( 5.0, -170.0, 78.0, -50.0 ),
		'SA' => array( -56.0, -92.0, 13.5, -32.0 ),
		'OC' => array( -48.0, 110.0, 1.0, 180.0 ),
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
		$filtered = apply_filters( 'hej_location/map_continents', self::CONTINENTS );

		if ( ! is_array( $filtered ) ) {
			return self::CONTINENTS;
		}

		$continents = array();
		foreach ( $filtered as $code => $frame ) {
			if ( ! is_string( $code ) || 1 !== preg_match( '/^[A-Z]{2}$/', $code ) || ! is_array( $frame ) || 4 !== count( $frame ) ) {
				continue;
			}
			$frame = array_map( 'floatval', array_values( $frame ) );
			if ( $frame[0] < $frame[2] && $frame[1] < $frame[3] ) {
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
	 * Frame in projected units.
	 *
	 * @param array<int, array{0: float, 1: float}> $places Latitude/longitude of the places (auto and country:
	 *                                                      a country frame also takes in its places).
	 * @return array{0: float, 1: float, 2: float, 3: float} x0, y0, x1, y1.
	 */
	public function frame( array $places = array() ): array {
		$world = array( Projection::WORLD_SOUTH, -180.0, Projection::WORLD_NORTH, 180.0 );

		switch ( $this->type ) {
			case 'continent':
				return $this->fit( $this->project( self::continents()[ $this->continent ] ?? $world ), false );

			case 'country':
				$bounds = null;
				foreach ( $places as [ $lat, $lng ] ) {
					$bounds = self::union( $bounds, array( $lat, $lng, $lat, $lng ) );
				}
				foreach ( $this->countries as $iso ) {
					$index   = Map_Data::index_of( $iso );
					$country = null === $index ? null : Map_Data::country( $index );
					if ( null !== $country ) {
						$bounds = self::union( $bounds, $country['bbox'] );
					}
				}

				return null === $bounds ? $this->project( $world ) : $this->fit( $this->project( self::min_span( $bounds, self::MIN_SPAN_COUNTRY ) ), true );

			case 'auto':
				$bounds = null;
				foreach ( $places as [ $lat, $lng ] ) {
					$bounds = self::union( $bounds, array( $lat, $lng, $lat, $lng ) );
				}

				return null === $bounds ? $this->project( $world ) : $this->fit( $this->project( self::min_span( $bounds, self::MIN_SPAN_AUTO ) ), true );

			default:
				return $this->project( $world );
		}
	}

	/**
	 * Projects south, west, north, east to x0, y0, x1, y1.
	 *
	 * @param array{0: float, 1: float, 2: float, 3: float} $bounds Bounds in degrees.
	 * @return array{0: float, 1: float, 2: float, 3: float}
	 */
	private function project( array $bounds ): array {
		[ $x0, $y0 ] = Projection::forward( $bounds[2], $bounds[1] );
		[ $x1, $y1 ] = Projection::forward( $bounds[0], $bounds[3] );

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
	 * Union of two bounds.
	 *
	 * @param array{0: float, 1: float, 2: float, 3: float}|null $a Bounds or null.
	 * @param array{0: float, 1: float, 2: float, 3: float}      $b Bounds.
	 * @return array{0: float, 1: float, 2: float, 3: float}
	 */
	private static function union( ?array $a, array $b ): array {
		if ( null === $a ) {
			return $b;
		}

		return array( min( $a[0], $b[0] ), min( $a[1], $b[1] ), max( $a[2], $b[2] ), max( $a[3], $b[3] ) );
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
		if ( $e - $w < $span ) {
			$mid = ( $e + $w ) / 2;
			$w   = max( -180.0, $mid - $span / 2 );
			$e   = min( 180.0, $mid + $span / 2 );
		}

		return array( $s, $w, $n, $e );
	}
}
