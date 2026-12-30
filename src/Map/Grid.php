<?php
/**
 * Dot grid of a map.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Map;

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
 *
 * With borders, every land node knows its country and a country too small
 * to hit a node of its own (Vatican, Liechtenstein) takes over the land node
 * at its place (claimable()). The nodes Borders picks then either become
 * gaps and are left out (style gap, for dots close together) or stay and are
 * drawn a little darker (style shade). One left-out row is a narrow gap on a
 * map of a few countries, but where a dot stands for tens of kilometres it
 * eats small countries and merges places: Europe and the world would fall
 * apart into confetti. The spacing is that of the grid without borders, so
 * every version of a map has the same frame and, with shade, the same dots.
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
	 * Largest dot spacing in km (at the middle of the frame) with the style
	 * gap; above it, auto chooses shade.
	 *
	 * Measured at normal density (coarse / fine in brackets): DE,AT,CH
	 * 12.6 km (17.8 / 8.9), auto around Germany 15.6 km (22.0 / 11.0),
	 * Europe 51 km (73 / 36), the world 280 km (396 / 198). 30 km lies in
	 * the empty band between the maps of a few countries and a continent.
	 *
	 * @var float
	 */
	public const float GAP_MAX_KM = 30.0;

	/**
	 * Border styles a grid can be asked for.
	 *
	 * @var string[]
	 */
	public const array BORDER_STYLES = array( 'none', 'auto', 'gap', 'shade' );

	/**
	 * Object cache group.
	 *
	 * @var string
	 */
	public const string CACHE_GROUP = 'hejlocation_map';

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
	 * Land nodes (row * cols + col) and their country index; 0 where the
	 * country is not kept (a cached grid without borders).
	 *
	 * @var array<int, int>
	 */
	private array $land;

	/**
	 * Land nodes left out as border gaps.
	 *
	 * @var array<int, true>
	 */
	private array $gaps = array();

	/**
	 * Land nodes drawn darker as a border (style shade).
	 *
	 * @var array<int, true>
	 */
	private array $shade = array();

	/**
	 * Border style in effect: none, gap or shade. With gap or shade the grid
	 * knows the countries of its nodes.
	 *
	 * @var string
	 */
	private string $style = 'none';

	/**
	 * Whether the grid came from the cache.
	 *
	 * @var bool
	 */
	private bool $cached = false;

	/**
	 * Creates a grid.
	 *
	 * @param float           $x0      Left edge.
	 * @param float           $y0      Top edge.
	 * @param float           $spacing Spacing.
	 * @param int             $cols    Columns.
	 * @param int             $rows    Rows.
	 * @param array<int, int> $land    Country index per land node.
	 * @param float           $west    Longitude at x = 0.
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
		$filtered = apply_filters( 'hejlocation_map_density', $target, $density );

		return is_numeric( $filtered ) ? max( 100, min( 20000, (int) $filtered ) ) : $target;
	}

	/**
	 * The grid for a region and frame, from the cache if possible.
	 *
	 * @param Region                                        $region  Region.
	 * @param array{0: float, 1: float, 2: float, 3: float} $frame   Projected frame.
	 * @param string                                        $density Density.
	 * @param float                                         $west    Longitude at x = 0 of the frame.
	 * @param string                                        $borders Border style: none, auto (by the spacing), gap or shade.
	 * @return Grid
	 */
	public static function for_region( Region $region, array $frame, string $density, float $west = -180.0, string $borders = 'none' ): Grid {
		$borders = in_array( $borders, self::BORDER_STYLES, true ) ? $borders : 'none';
		$target  = self::target( $density );
		// auto needs no style of its own in the key: it follows from the same inputs.
		$key    = 'grid_' . md5( implode( '|', array( $region->key(), implode( ',', array_map( static fn( float $v ): string => sprintf( '%.6f', $v ), $frame ) ), sprintf( '%.6f', $west ), $target, $borders, self::GAP_MAX_KM, Map_Data::hash() ) ) );
		$cached = wp_cache_get( $key, self::CACHE_GROUP );
		$grid   = is_array( $cached ) ? self::from_cache( $cached, $west ) : null;

		if ( null !== $grid ) {
			return $grid;
		}

		$grid = self::build( $region->allowed(), $frame, $target, $west );

		if ( 'none' !== $borders ) {
			$grid->mark_borders( $region->allowed(), 'auto' === $borders ? self::style_for( $grid->spacing_km() ) : $borders );
		}

		$data = array(
			'x0'      => $grid->x0,
			'y0'      => $grid->y0,
			'spacing' => $grid->spacing,
			'cols'    => $grid->cols,
			'rows'    => $grid->rows,
			'land'    => array_keys( $grid->land ),
		);

		// Countries only with borders: plain grids stay as small as before.
		if ( 'none' !== $grid->style ) {
			$data['style']     = $grid->style;
			$data['countries'] = array_values( $grid->land );
			$data['gaps']      = array_keys( $grid->gaps );
			$data['shade']     = array_keys( $grid->shade );
		}

		wp_cache_set( $key, $data, self::CACHE_GROUP, DAY_IN_SECONDS );

		return $grid;
	}

	/**
	 * Border style auto resolves to for a dot spacing.
	 *
	 * @param float $km Dot spacing in km.
	 * @return string gap or shade.
	 */
	public static function style_for( float $km ): string {
		return $km <= self::GAP_MAX_KM ? 'gap' : 'shade';
	}

	/**
	 * A grid from its cache entry.
	 *
	 * @param array<mixed> $cached Cache entry.
	 * @param float        $west   Longitude at x = 0.
	 * @return Grid|null Null for an incomplete entry.
	 */
	private static function from_cache( array $cached, float $west ): ?Grid {
		if ( ! isset( $cached['x0'], $cached['y0'], $cached['spacing'], $cached['cols'], $cached['rows'], $cached['land'] ) || ! is_array( $cached['land'] ) ) {
			return null;
		}

		$keys  = array_map( 'intval', array_values( $cached['land'] ) );
		$style = isset( $cached['style'] ) && in_array( $cached['style'], array( 'gap', 'shade' ), true ) ? $cached['style'] : 'none';

		if ( 'none' === $style ) {
			$countries = array_fill( 0, count( $keys ), 0 );
		} elseif ( isset( $cached['countries'], $cached['gaps'], $cached['shade'] ) && is_array( $cached['countries'] ) && is_array( $cached['gaps'] ) && is_array( $cached['shade'] ) && count( $cached['countries'] ) === count( $keys ) ) {
			$countries = array_map( 'intval', array_values( $cached['countries'] ) );
		} else {
			return null;
		}

		$grid = new self( (float) $cached['x0'], (float) $cached['y0'], (float) $cached['spacing'], (int) $cached['cols'], (int) $cached['rows'], array_combine( $keys, $countries ), $west );

		if ( 'none' !== $style ) {
			$grid->style = $style;
			$grid->gaps  = array_fill_keys( array_map( 'intval', (array) $cached['gaps'] ), true );
			$grid->shade = array_fill_keys( array_map( 'intval', (array) $cached['shade'] ), true );
		}

		$grid->cached = true;

		return $grid;
	}

	/**
	 * Gives small countries their node, then takes out the border nodes
	 * (gap) or marks them (shade).
	 *
	 * @param int[]|null $allowed Allowed country indices, null for all land.
	 * @param string     $style   gap or shade.
	 * @return void
	 */
	private function mark_borders( ?array $allowed, string $style ): void {
		$allowed = null === $allowed ? null : array_fill_keys( $allowed, true );
		$size    = array_count_values( $this->land );

		foreach ( Map_Data::countries() as $index => $country ) {
			if ( isset( $size[ $index ] ) || ( null !== $allowed && ! isset( $allowed[ $index ] ) ) ) {
				continue;
			}

			$spot = $this->spot_of( $index, $country['bbox'] );

			if ( null === $spot ) {
				continue;
			}

			$key = $this->claimable( $spot, $size );

			if ( null === $key ) {
				continue;
			}

			--$size[ $this->land[ $key ] ];
			$this->land[ $key ] = $index;
			$size[ $index ]     = 1;
		}

		// The same nodes in both styles: one side of the border, so a shaded line is one dot wide.
		$border      = Borders::gaps( $this->land, $this->cols, $this->rows );
		$this->style = $style;

		if ( 'shade' === $style ) {
			$this->shade = $border;
			return;
		}

		$this->gaps = $border;
		$this->land = array_diff_key( $this->land, $border );
	}

	/**
	 * The node a country without one takes over: the land node under it if
	 * its owner can spare it, else (at the coast, or an owner with a single
	 * node) the nearest of the eight around it that belongs to a country it
	 * borders. A country at sea (an island) gets none: the old rule stays,
	 * too small means no dot. A country never gives up its last node.
	 *
	 * @param array{key: int, col: float, row: float, touches: array<int, true>} $spot Where the country lies.
	 * @param array<int, int>                                                    $size Nodes per country.
	 * @return int|null Node key.
	 */
	private function claimable( array $spot, array $size ): ?int {
		$key = $spot['key'];

		if ( isset( $this->land[ $key ] ) && ( $size[ $this->land[ $key ] ] ?? 0 ) > 1 ) {
			return $key;
		}

		$col  = $key % $this->cols;
		$row  = intdiv( $key, $this->cols );
		$best = null;
		$dist = INF;
		for ( $r = $row - 1; $r <= $row + 1; $r++ ) {
			for ( $c = $col - 1; $c <= $col + 1; $c++ ) {
				$owner = $c >= 0 && $c < $this->cols ? ( $this->land[ $r * $this->cols + $c ] ?? 0 ) : 0;
				if ( 0 === $owner || ! isset( $spot['touches'][ $owner ] ) || ( $size[ $owner ] ?? 0 ) < 2 ) {
					continue;
				}
				$d = ( $c + 0.5 - $spot['col'] ) ** 2 + ( $r + 0.5 - $spot['row'] ) ** 2;
				if ( $d < $dist ) {
					$dist = $d;
					$best = $r * $this->cols + $c;
				}
			}
		}

		return $best;
	}

	/**
	 * Where a country without a node lies: its raster cell nearest to the
	 * middle of its bbox, and the countries its cells border.
	 *
	 * @param int                                           $index Country index.
	 * @param array{0: float, 1: float, 2: float, 3: float} $bbox  South, west, north, east (east may lie beyond 180).
	 * @return array{key: int, col: float, row: float, touches: array<int, true>}|null Null outside the grid or without a cell.
	 */
	private function spot_of( int $index, array $bbox ): ?array {
		[ $south, $west, $north, $east ] = $bbox;

		$resolution = Map_Data::info()['resolution'];

		// Far outside the frame: no need to look at its cells.
		if ( $resolution <= 0 || null === $this->node_at( ( $south + $north ) / 2, ( $west + $east ) / 2, 1 ) ) {
			return null;
		}

		// Only small countries can lack a node; a big bbox is an archipelago at sea.
		$rows = (int) ceil( ( $north - $south ) / $resolution );
		$cols = (int) ceil( ( $east - $west ) / $resolution );

		if ( $rows * $cols > 10000 ) {
			return null;
		}

		$best    = null;
		$dist    = INF;
		$touches = array();
		for ( $r = 0; $r <= $rows; $r++ ) {
			$lat = $south + ( $r + 0.5 ) * $resolution;
			for ( $c = 0; $c <= $cols; $c++ ) {
				$lng = $west + ( $c + 0.5 ) * $resolution;
				if ( Map_Data::country_at( $lat, self::wrap( $lng ) ) !== $index ) {
					continue;
				}
				foreach ( array( array( $resolution, 0.0 ), array( -$resolution, 0.0 ), array( 0.0, $resolution ), array( 0.0, -$resolution ) ) as [ $dlat, $dlng ] ) {
					$touches[ Map_Data::country_at( $lat + $dlat, self::wrap( $lng + $dlng ) ) ] = true;
				}
				$d = ( $lat - ( $south + $north ) / 2 ) ** 2 + ( $lng - ( $west + $east ) / 2 ) ** 2;
				if ( $d < $dist ) {
					$dist = $d;
					$best = array( $lat, $lng );
				}
			}
		}

		$key = null === $best ? null : $this->node_at( $best[0], $best[1] );

		if ( null === $best || null === $key ) {
			return null;
		}

		unset( $touches[0], $touches[ $index ] );
		[ $x, $y ] = Projection::forward( $best[0], $best[1], $this->west );

		return array(
			'key'     => $key,
			'col'     => ( $x - $this->x0 ) / $this->spacing,
			'row'     => ( $y - $this->y0 ) / $this->spacing,
			'touches' => $touches,
		);
	}

	/**
	 * A longitude back into [-180, 180] (bboxes may reach beyond 180; the
	 * raster lookup clamps instead of wrapping).
	 *
	 * @param float $lng Longitude.
	 * @return float
	 */
	private static function wrap( float $lng ): float {
		return $lng > 180.0 ? $lng - 360.0 : ( $lng < -180.0 ? $lng + 360.0 : $lng );
	}

	/**
	 * Key of the node a coordinate falls on.
	 *
	 * @param float $lat    Latitude.
	 * @param float $lng    Longitude.
	 * @param int   $margin Nodes the coordinate may lie outside the grid.
	 * @return int|null Null outside the grid.
	 */
	private function node_at( float $lat, float $lng, int $margin = 0 ): ?int {
		[ $x, $y ] = Projection::forward( $lat, $lng, $this->west );
		$col       = (int) floor( ( $x - $this->x0 ) / $this->spacing );
		$row       = (int) floor( ( $y - $this->y0 ) / $this->spacing );

		if ( $col < -$margin || $row < -$margin || $col >= $this->cols + $margin || $row >= $this->rows + $margin ) {
			return null;
		}

		return max( 0, min( $this->rows - 1, $row ) ) * $this->cols + max( 0, min( $this->cols - 1, $col ) );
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
				$index         = self::land_index( $allowed, $lat, $lng );
				if ( 0 !== $index ) {
					$land[ $r * $cols + $c ] = $index;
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
				if ( 0 !== self::land_index( $allowed, $lat, $lng ) ) {
					++$hits;
				}
			}
		}

		return $hits / ( $steps * $steps );
	}

	/**
	 * Country index at a coordinate if it is land of an allowed country.
	 *
	 * @param array<int, true>|null $allowed Allowed indices.
	 * @param float                 $lat     Latitude.
	 * @param float                 $lng     Longitude.
	 * @return int 0 for sea or a country not drawn.
	 */
	private static function land_index( ?array $allowed, float $lat, float $lng ): int {
		$index = Map_Data::country_at( $lat, $lng );

		return null === $allowed || isset( $allowed[ $index ] ) ? $index : 0;
	}

	/**
	 * Node nearest to a coordinate: the nearest land node within two
	 * spacings, else the nearest node itself (a place on a small island or
	 * right at the coast still shows).
	 *
	 * With gaps, a node of the place's own country wins within that reach,
	 * so a place at a border stays in its own piece, and the place never
	 * lands in a gap: only the remaining land nodes count. Shade keeps every
	 * node, so places sit exactly as without borders.
	 *
	 * @param float $lat     Latitude.
	 * @param float $lng     Longitude.
	 * @param int   $country Country index of the place (0 unknown).
	 * @return array{0: int, 1: int}|null Column and row, null outside the grid.
	 */
	public function locate( float $lat, float $lng, int $country = 0 ): ?array {
		[ $x, $y ] = Projection::forward( $lat, $lng, $this->west );
		$fc        = ( $x - $this->x0 ) / $this->spacing - 0.5;
		$fr        = ( $y - $this->y0 ) / $this->spacing - 0.5;

		if ( $fc < -0.5 || $fr < -0.5 || $fc > $this->cols - 0.5 || $fr > $this->rows - 0.5 ) {
			return null;
		}

		$best   = null;
		$dist   = INF;
		$own    = null;
		$near   = INF;
		$prefer = 'gap' === $this->style && 0 !== $country;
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
				if ( $prefer && $d < $near && $this->land[ $r * $this->cols + $c ] === $country ) {
					$near = $d;
					$own  = array( $c, $r );
				}
			}
		}

		if ( null !== ( $own ?? $best ) ) {
			return $own ?? $best;
		}

		$col = max( 0, min( $this->cols - 1, (int) round( $fc ) ) );
		$row = max( 0, min( $this->rows - 1, (int) round( $fr ) ) );

		return isset( $this->gaps[ $row * $this->cols + $col ] ) ? $this->nearest_land( $col, $row ) : array( $col, $row );
	}

	/**
	 * Nearest remaining land node to a gap node, ring by ring.
	 *
	 * @param int $col Column.
	 * @param int $row Row.
	 * @return array{0: int, 1: int} The node itself if the grid has no land left.
	 */
	private function nearest_land( int $col, int $row ): array {
		$limit = max( $this->cols, $this->rows );

		for ( $ring = 1; $ring <= $limit; $ring++ ) {
			$best = null;
			$dist = INF;
			for ( $r = $row - $ring; $r <= $row + $ring; $r++ ) {
				for ( $c = $col - $ring; $c <= $col + $ring; $c++ ) {
					if ( ( abs( $r - $row ) !== $ring && abs( $c - $col ) !== $ring ) || $r < 0 || $c < 0 || $r >= $this->rows || $c >= $this->cols || ! isset( $this->land[ $r * $this->cols + $c ] ) ) {
						continue;
					}
					$d = ( $c - $col ) ** 2 + ( $r - $row ) ** 2;
					if ( $d < $dist ) {
						$dist = $d;
						$best = array( $c, $r );
					}
				}
			}
			if ( null !== $best ) {
				return $best;
			}
		}

		return array( $col, $row );
	}

	/**
	 * Distance between two dots in km, at the middle latitude of the frame
	 * (Mercator stretches it towards the poles).
	 *
	 * @return float
	 */
	public function spacing_km(): float {
		$lat = Projection::inverse( 0.0, $this->y0 + $this->rows * $this->spacing / 2, $this->west )[0];

		return $this->spacing * 40075.017 * cos( deg2rad( $lat ) );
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
	 * Country index of a remaining land node.
	 *
	 * @param int $col Column.
	 * @param int $row Row.
	 * @return int 0 for sea, a gap, or a grid without borders.
	 */
	public function country( int $col, int $row ): int {
		return $col < 0 || $col >= $this->cols ? 0 : ( $this->land[ $row * $this->cols + $col ] ?? 0 );
	}

	/**
	 * Coordinate of the middle of a node.
	 *
	 * @param int $col Column.
	 * @param int $row Row.
	 * @return array{0: float, 1: float} Latitude, longitude.
	 */
	public function coordinate( int $col, int $row ): array {
		return Projection::inverse( $this->x0 + ( $col + 0.5 ) * $this->spacing, $this->y0 + ( $row + 0.5 ) * $this->spacing, $this->west );
	}

	/**
	 * Border style in effect.
	 *
	 * @return string none, gap or shade.
	 */
	public function border_style(): string {
		return $this->style;
	}

	/**
	 * Whether a land node is drawn as a border (style shade).
	 *
	 * @param int $col Column.
	 * @param int $row Row.
	 * @return bool
	 */
	public function is_border( int $col, int $row ): bool {
		return $col >= 0 && $col < $this->cols && isset( $this->shade[ $row * $this->cols + $col ] );
	}

	/**
	 * Number of land nodes drawn as a border (style shade).
	 *
	 * @return int
	 */
	public function border_count(): int {
		return count( $this->shade );
	}

	/**
	 * Number of land nodes left out as border gaps.
	 *
	 * @return int
	 */
	public function gap_count(): int {
		return count( $this->gaps );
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
