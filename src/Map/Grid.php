<?php
/**
 * Dot grid of a map.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Map;

defined( 'ABSPATH' ) || exit;

/**
 * A square grid, even in the projected space (equal distances on the map),
 * and which of its nodes are land.
 *
 * A node is land if its back-projection falls into a cell of an allowed
 * country. The spacing follows from the frame, its share of land and a
 * target number of land dots, so a country map is as dense as a world map.
 *
 * In SVG units the spacing is always 10 and node (c, r) sits at
 * (10c + 5, 10r + 5): whole numbers keep the markup short.
 */
final class Grid {

	/**
	 * Target number of land dots per density.
	 *
	 * @var array<string, int>
	 */
	public const array DENSITIES = array(
		'coarse' => 1500,
		'normal' => 3000,
		'fine'   => 6000,
	);

	/**
	 * Spacing in SVG units.
	 *
	 * @var int
	 */
	public const int UNIT = 10;

	/**
	 * Most nodes (land and sea) of one grid, so a frame with little land
	 * (a tiny country) cannot make the grid explode.
	 *
	 * @var int
	 */
	private const int MAX_NODES = 60000;

	/**
	 * Object cache group.
	 *
	 * @var string
	 */
	public const string CACHE_GROUP = 'hej_location_map';

	/**
	 * Left edge (projected).
	 *
	 * @var float
	 */
	private float $x0;

	/**
	 * Top edge (projected).
	 *
	 * @var float
	 */
	private float $y0;

	/**
	 * Spacing (projected).
	 *
	 * @var float
	 */
	private float $spacing;

	/**
	 * Columns.
	 *
	 * @var int
	 */
	private int $cols;

	/**
	 * Rows.
	 *
	 * @var int
	 */
	private int $rows;

	/**
	 * Longitude at projected x = 0 (see Projection).
	 *
	 * @var float
	 */
	private float $west;

	/**
	 * Land nodes as keys (row * cols + col).
	 *
	 * @var array<int, true>
	 */
	private array $land;

	/**
	 * Whether the grid came from the cache.
	 *
	 * @var bool
	 */
	private bool $cached = false;

	/**
	 * Creates a grid.
	 *
	 * @param float            $x0      Left edge.
	 * @param float            $y0      Top edge.
	 * @param float            $spacing Spacing.
	 * @param int              $cols    Columns.
	 * @param int              $rows    Rows.
	 * @param array<int, true> $land    Land nodes.
	 * @param float            $west    Longitude at x = 0.
	 */
	private function __construct( float $x0, float $y0, float $spacing, int $cols, int $rows, array $land, float $west = -180.0 ) {
		$this->x0      = $x0;
		$this->y0      = $y0;
		$this->spacing = $spacing;
		$this->cols    = $cols;
		$this->rows    = $rows;
		$this->land    = $land;
		$this->west    = $west;
	}

	/**
	 * Target land dots per density after the filter.
	 *
	 * @param string $density Density.
	 * @return int
	 */
	public static function target( string $density ): int {
		$target = self::DENSITIES[ $density ] ?? self::DENSITIES['normal'];

		/**
		 * Filters the target number of land dots of a map.
		 *
		 * @since 0.5.0
		 *
		 * @param int    $target  Land dots (100 to 20,000).
		 * @param string $density coarse, normal or fine.
		 */
		$filtered = apply_filters( 'hej_location/map_density', $target, $density );

		return is_numeric( $filtered ) ? max( 100, min( 20000, (int) $filtered ) ) : $target;
	}

	/**
	 * The grid for a region and frame, from the cache if possible.
	 *
	 * @param Region                                        $region  Region.
	 * @param array{0: float, 1: float, 2: float, 3: float} $frame   Projected frame.
	 * @param string                                        $density Density.
	 * @param float                                         $west    Longitude at x = 0 of the frame.
	 * @return Grid
	 */
	public static function for_region( Region $region, array $frame, string $density, float $west = -180.0 ): Grid {
		$target = self::target( $density );
		$key    = 'grid_' . md5( implode( '|', array( $region->key(), implode( ',', array_map( static fn( float $v ): string => sprintf( '%.6f', $v ), $frame ) ), sprintf( '%.6f', $west ), $target, Map_Data::hash() ) ) );
		$cached = wp_cache_get( $key, self::CACHE_GROUP );

		if ( is_array( $cached ) && isset( $cached['x0'], $cached['y0'], $cached['spacing'], $cached['cols'], $cached['rows'], $cached['land'] ) && is_array( $cached['land'] ) ) {
			$grid         = new self( (float) $cached['x0'], (float) $cached['y0'], (float) $cached['spacing'], (int) $cached['cols'], (int) $cached['rows'], array_fill_keys( array_map( 'intval', $cached['land'] ), true ), $west );
			$grid->cached = true;

			return $grid;
		}

		$grid = self::build( $region->allowed(), $frame, $target, $west );

		wp_cache_set(
			$key,
			array(
				'x0'      => $grid->x0,
				'y0'      => $grid->y0,
				'spacing' => $grid->spacing,
				'cols'    => $grid->cols,
				'rows'    => $grid->rows,
				'land'    => array_keys( $grid->land ),
			),
			self::CACHE_GROUP,
			DAY_IN_SECONDS
		);

		return $grid;
	}

	/**
	 * Computes a grid.
	 *
	 * @param int[]|null                                    $allowed Allowed country indices, null for all land.
	 * @param array{0: float, 1: float, 2: float, 3: float} $frame   Projected frame.
	 * @param int                                           $target  Target land dots.
	 * @param float                                         $west    Longitude at x = 0.
	 * @return Grid
	 */
	private static function build( ?array $allowed, array $frame, int $target, float $west ): Grid {
		$allowed = null === $allowed ? null : array_fill_keys( $allowed, true );
		$width   = max( 1e-9, $frame[2] - $frame[0] );
		$height  = max( 1e-9, $frame[3] - $frame[1] );

		// First guess from a coarse sample of the land share, then one
		// correction with the real count.
		$share   = max( 0.002, self::land_share( $allowed, $frame, $west ) );
		$spacing = self::limit( sqrt( $width * $height * $share / $target ), $width, $height );
		$grid    = self::lay( $allowed, $frame, $spacing, $west );
		$count   = count( $grid->land );

		if ( $count > 0 && abs( $count - $target ) > $target * 0.1 ) {
			$grid = self::lay( $allowed, $frame, self::limit( $spacing * sqrt( $count / $target ), $width, $height ), $west );
		}

		return $grid;
	}

	/**
	 * Keeps the spacing above the node limit.
	 *
	 * @param float $spacing Spacing.
	 * @param float $width   Frame width.
	 * @param float $height  Frame height.
	 * @return float
	 */
	private static function limit( float $spacing, float $width, float $height ): float {
		return max( $spacing, sqrt( $width * $height / self::MAX_NODES ) );
	}

	/**
	 * Lays a grid with a spacing over the frame, centred.
	 *
	 * @param array<int, true>|null                         $allowed Allowed indices.
	 * @param array{0: float, 1: float, 2: float, 3: float} $frame   Frame.
	 * @param float                                         $spacing Spacing.
	 * @param float                                         $west    Longitude at x = 0.
	 * @return Grid
	 */
	private static function lay( ?array $allowed, array $frame, float $spacing, float $west ): Grid {
		$cols = max( 1, (int) round( ( $frame[2] - $frame[0] ) / $spacing ) );
		$rows = max( 1, (int) round( ( $frame[3] - $frame[1] ) / $spacing ) );
		$x0   = ( $frame[0] + $frame[2] ) / 2 - $cols * $spacing / 2;
		$y0   = ( $frame[1] + $frame[3] ) / 2 - $rows * $spacing / 2;
		$land = array();

		for ( $r = 0; $r < $rows; $r++ ) {
			$y = $y0 + ( $r + 0.5 ) * $spacing;
			for ( $c = 0; $c < $cols; $c++ ) {
				[ $lat, $lng ] = Projection::inverse( $x0 + ( $c + 0.5 ) * $spacing, $y, $west );
				if ( self::is_land( $allowed, $lat, $lng ) ) {
					$land[ $r * $cols + $c ] = true;
				}
			}
		}

		return new self( $x0, $y0, $spacing, $cols, $rows, $land, $west );
	}

	/**
	 * Share of land in a frame, from a 60 x 60 sample.
	 *
	 * @param array<int, true>|null                         $allowed Allowed indices.
	 * @param array{0: float, 1: float, 2: float, 3: float} $frame   Frame.
	 * @param float                                         $west    Longitude at x = 0.
	 * @return float
	 */
	private static function land_share( ?array $allowed, array $frame, float $west ): float {
		$steps = 60;
		$hits  = 0;

		for ( $i = 0; $i < $steps; $i++ ) {
			$y = $frame[1] + ( $i + 0.5 ) * ( $frame[3] - $frame[1] ) / $steps;
			for ( $k = 0; $k < $steps; $k++ ) {
				[ $lat, $lng ] = Projection::inverse( $frame[0] + ( $k + 0.5 ) * ( $frame[2] - $frame[0] ) / $steps, $y, $west );
				if ( self::is_land( $allowed, $lat, $lng ) ) {
					++$hits;
				}
			}
		}

		return $hits / ( $steps * $steps );
	}

	/**
	 * Whether a coordinate is land of an allowed country.
	 *
	 * @param array<int, true>|null $allowed Allowed indices.
	 * @param float                 $lat     Latitude.
	 * @param float                 $lng     Longitude.
	 * @return bool
	 */
	private static function is_land( ?array $allowed, float $lat, float $lng ): bool {
		$index = Map_Data::country_at( $lat, $lng );

		return null === $allowed ? 0 !== $index : isset( $allowed[ $index ] );
	}

	/**
	 * Node nearest to a coordinate: the nearest land node within two
	 * spacings, else the nearest node itself (a place on a small island or
	 * right at the coast still shows).
	 *
	 * @param float $lat Latitude.
	 * @param float $lng Longitude.
	 * @return array{0: int, 1: int}|null Column and row, null outside the grid.
	 */
	public function locate( float $lat, float $lng ): ?array {
		[ $x, $y ] = Projection::forward( $lat, $lng, $this->west );
		$fc        = ( $x - $this->x0 ) / $this->spacing - 0.5;
		$fr        = ( $y - $this->y0 ) / $this->spacing - 0.5;

		if ( $fc < -0.5 || $fr < -0.5 || $fc > $this->cols - 0.5 || $fr > $this->rows - 0.5 ) {
			return null;
		}

		$best   = null;
		$dist   = INF;
		$last_r = (int) ceil( $fr ) + 1;
		$last_c = (int) ceil( $fc ) + 1;
		for ( $r = (int) floor( $fr ) - 1; $r <= $last_r; $r++ ) {
			for ( $c = (int) floor( $fc ) - 1; $c <= $last_c; $c++ ) {
				if ( $r < 0 || $c < 0 || $r >= $this->rows || $c >= $this->cols || ! isset( $this->land[ $r * $this->cols + $c ] ) ) {
					continue;
				}
				$d = ( $c - $fc ) ** 2 + ( $r - $fr ) ** 2;
				if ( $d < $dist ) {
					$dist = $d;
					$best = array( $c, $r );
				}
			}
		}

		return $best ?? array( max( 0, min( $this->cols - 1, (int) round( $fc ) ) ), max( 0, min( $this->rows - 1, (int) round( $fr ) ) ) );
	}

	/**
	 * Columns.
	 *
	 * @return int
	 */
	public function cols(): int {
		return $this->cols;
	}

	/**
	 * Rows.
	 *
	 * @return int
	 */
	public function rows(): int {
		return $this->rows;
	}

	/**
	 * Land nodes, sorted by row and column.
	 *
	 * @return array<int, array{0: int, 1: int}> Column and row.
	 */
	public function land(): array {
		$keys = array_keys( $this->land );
		sort( $keys );

		return array_map( fn( int $key ): array => array( $key % $this->cols, intdiv( $key, $this->cols ) ), $keys );
	}

	/**
	 * Number of land nodes.
	 *
	 * @return int
	 */
	public function land_count(): int {
		return count( $this->land );
	}

	/**
	 * Number of all nodes.
	 *
	 * @return int
	 */
	public function node_count(): int {
		return $this->cols * $this->rows;
	}

	/**
	 * Whether the grid came from the object cache.
	 *
	 * @return bool
	 */
	public function is_cached(): bool {
		return $this->cached;
	}
}
