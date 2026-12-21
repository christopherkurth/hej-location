<?php
/**
 * Checks the country borders of the dot map.
 *
 * Builds each frame (as Map\Renderer does) without borders and with the
 * styles gap and shade, and checks:
 * - auto chooses gap for DE,AT,CH and auto, shade for Europe and the world
 *   (Grid::GAP_MAX_KM), at every density;
 * - gap: no two remaining dots of different countries touch (all eight
 *   neighbours), every country keeps a dot, Liechtenstein, Luxembourg and
 *   Andorra show on the map of Europe, DE/PL and DE/CH are gaps, no place or
 *   gap coordinate is located into a gap;
 * - shade: no dot is removed, the shaded dots are exactly the gap dots (one
 *   side of each border, so the line is one dot wide), every border has a
 *   shaded side, the small countries keep an unshaded dot of their own, and
 *   every place sits on the same dot as without borders.
 *
 * Run on a site with: wp eval-file tests/borders.php --use-include
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

use HejChris\Location\Map\Grid;
use HejChris\Location\Map\Map_Data;
use HejChris\Location\Map\Points;
use HejChris\Location\Map\Region;

defined( 'ABSPATH' ) || exit;

wp_cache_flush_group( Grid::CACHE_GROUP );

$hej_location_failed = 0;

/**
 * Logs a check and counts failures.
 *
 * @param bool   $ok   Result.
 * @param string $text Description.
 * @return void
 */
$hej_location_check = static function ( bool $ok, string $text ) use ( &$hej_location_failed ): void {
	if ( ! $ok ) {
		++$hej_location_failed;
	}
	WP_CLI::log( ( $ok ? '  ok    ' : '  FAIL  ' ) . $text );
};

/**
 * Raster country of a node of a grid.
 *
 * @param Grid $grid Grid.
 * @param int  $col  Column.
 * @param int  $row  Row.
 * @return int
 */
$hej_location_raster = static fn( Grid $grid, int $col, int $row ): int => Map_Data::country_at( ...$grid->coordinate( $col, $row ) );

/**
 * Pairs of 8-neighbouring land nodes of different countries (each pair once).
 *
 * @param array<int, int> $nodes Country per node key.
 * @param int             $cols  Columns.
 * @return array<int, array{0: int, 1: int}>
 */
$hej_location_pairs = static function ( array $nodes, int $cols ): array {
	$pairs = array();
	foreach ( $nodes as $key => $country ) {
		$col = $key % $cols;
		foreach ( array( array( 1, 0 ), array( 0, 1 ), array( 1, 1 ), array( -1, 1 ) ) as [ $dc, $dr ] ) {
			$c = $col + $dc;
			$k = $key + $dr * $cols + $dc;
			if ( $c >= 0 && $c < $cols && isset( $nodes[ $k ] ) && $nodes[ $k ] !== $country ) {
				$pairs[] = array( $key, $k );
			}
		}
	}
	return $pairs;
};

$hej_location_index = static fn( string $iso ): int => (int) Map_Data::index_of( $iso );

// Places of the site, as the renderer splits them (dots only).
$hej_location_places = array();
foreach ( ( new Points() )->rows() as $hej_location_row ) {
	if ( 'country' !== $hej_location_row['precision'] ) {
		$hej_location_places[] = $hej_location_row;
	}
}

$hej_location_expected = array(
	'world'            => 'shade',
	'continent:EU'     => 'shade',
	'country:DE,AT,CH' => 'gap',
	'auto'             => 'gap',
);

foreach ( $hej_location_expected as $hej_location_key => $hej_location_style ) {
	$hej_location_region = Region::parse( $hej_location_key ) ?? Region::world();
	$hej_location_coords = array();
	$hej_location_isos   = array();
	foreach ( $hej_location_places as $hej_location_place ) {
		if ( $hej_location_region->includes_country( $hej_location_place['country'] ) ) {
			$hej_location_coords[] = array( $hej_location_place['lat'], $hej_location_place['lng'] );
			$hej_location_isos[]   = $hej_location_place['country'];
		}
	}
	$hej_location_drawn = 'auto' === $hej_location_region->type() ? ( Region::for_places( $hej_location_isos ) ?? $hej_location_region ) : $hej_location_region;
	$hej_location_fixed = in_array( $hej_location_region->type(), array( 'world', 'continent' ), true );
	$hej_location_frame = $hej_location_fixed ? $hej_location_region->frame() : $hej_location_drawn->frame( $hej_location_coords );
	$hej_location_west  = $hej_location_fixed ? $hej_location_region->west() : $hej_location_drawn->west( $hej_location_coords );
	$hej_location_grid  = static fn( string $style, string $density = 'normal' ): Grid => Grid::for_region( $hej_location_drawn, $hej_location_frame, $density, $hej_location_west, $style );

	$hej_location_plain = $hej_location_grid( 'none' );
	$hej_location_gap   = $hej_location_grid( 'gap' );
	$hej_location_shade = $hej_location_grid( 'shade' );
	$hej_location_cols  = $hej_location_plain->cols();

	WP_CLI::log( sprintf( '%s: %.1f km between dots; %d land dots without borders, gap %d (%d gaps), shade %d (%d border dots)', $hej_location_key, $hej_location_plain->spacing_km(), $hej_location_plain->land_count(), $hej_location_gap->land_count(), $hej_location_gap->gap_count(), $hej_location_shade->land_count(), $hej_location_shade->border_count() ) );

	foreach ( array_keys( Grid::DENSITIES ) as $hej_location_density ) {
		$hej_location_auto = $hej_location_grid( 'auto', $hej_location_density );
		$hej_location_check( $hej_location_style === $hej_location_auto->border_style(), sprintf( 'auto at %s (%.1f km) chooses %s', $hej_location_density, $hej_location_auto->spacing_km(), $hej_location_auto->border_style() ) );
	}

	$hej_location_check( $hej_location_cols === $hej_location_gap->cols() && $hej_location_cols === $hej_location_shade->cols() && $hej_location_plain->rows() === $hej_location_shade->rows(), 'same frame in every style' );

	// Countries: from the raster without borders, from the grid with them (it knows the claims).
	$hej_location_plain_nodes = array();
	foreach ( $hej_location_plain->land() as [ $hej_location_c, $hej_location_r ] ) {
		$hej_location_plain_nodes[ $hej_location_r * $hej_location_cols + $hej_location_c ] = $hej_location_raster( $hej_location_plain, $hej_location_c, $hej_location_r );
	}
	$hej_location_nodes = array();
	foreach ( array(
		'gap'   => $hej_location_gap,
		'shade' => $hej_location_shade,
	) as $hej_location_name => $hej_location_g ) {
		foreach ( $hej_location_g->land() as [ $hej_location_c, $hej_location_r ] ) {
			$hej_location_nodes[ $hej_location_name ][ $hej_location_r * $hej_location_cols + $hej_location_c ] = $hej_location_g->country( $hej_location_c, $hej_location_r );
		}
	}
	$hej_location_border = array();
	foreach ( $hej_location_shade->land() as [ $hej_location_c, $hej_location_r ] ) {
		if ( $hej_location_shade->is_border( $hej_location_c, $hej_location_r ) ) {
			$hej_location_border[ $hej_location_r * $hej_location_cols + $hej_location_c ] = true;
		}
	}

	// Gap.
	$hej_location_dots = array_count_values( $hej_location_nodes['gap'] );
	$hej_location_left = count( $hej_location_pairs( $hej_location_nodes['gap'], $hej_location_cols ) );
	$hej_location_check( $hej_location_left <= 8 * count( array_filter( $hej_location_dots, static fn( int $n ): bool => 1 === $n ) ), sprintf( 'gap: %d touching pairs left (only at countries with a single dot)', $hej_location_left ) );
	$hej_location_lost = array_diff_key( array_flip( $hej_location_plain_nodes ), $hej_location_dots );
	$hej_location_check( array() === $hej_location_lost, sprintf( 'gap: every country keeps a dot (%d countries, %d after)', count( array_unique( $hej_location_plain_nodes ) ), count( $hej_location_dots ) ) );

	// Shade.
	$hej_location_check( $hej_location_shade->land_count() === $hej_location_plain->land_count() && array() === array_diff_key( $hej_location_plain_nodes, $hej_location_nodes['shade'] ), sprintf( 'shade: no dot removed (%d dots)', $hej_location_shade->land_count() ) );
	$hej_location_gapset = array_diff_key( $hej_location_plain_nodes, $hej_location_nodes['gap'] );
	$hej_location_check( array_keys( $hej_location_gapset ) === array_keys( $hej_location_border ), sprintf( 'shade: the %d border dots are exactly the gap dots (one side of each border)', count( $hej_location_border ) ) );
	$hej_location_open = 0;
	foreach ( $hej_location_pairs( $hej_location_nodes['shade'], $hej_location_cols ) as [ $hej_location_a, $hej_location_b ] ) {
		if ( ! isset( $hej_location_border[ $hej_location_a ] ) && ! isset( $hej_location_border[ $hej_location_b ] ) ) {
			++$hej_location_open;
		}
	}
	$hej_location_check( $hej_location_open === $hej_location_left, sprintf( 'shade: every border has a shaded side (%d open pairs, as many as touching pairs with gap)', $hej_location_open ) );

	// Small countries.
	if ( in_array( $hej_location_key, array( 'world', 'continent:EU' ), true ) ) {
		foreach ( array( 'LI', 'LU', 'AD', 'VA', 'SM', 'MC' ) as $hej_location_iso ) {
			$hej_location_i   = $hej_location_index( $hej_location_iso );
			$hej_location_was = count( array_keys( $hej_location_plain_nodes, $hej_location_i, true ) );
			$hej_location_n   = count( array_keys( $hej_location_nodes['gap'], $hej_location_i, true ) );
			$hej_location_own = count( array_diff_key( array_flip( array_keys( $hej_location_nodes['shade'], $hej_location_i, true ) ), $hej_location_border ) );
			WP_CLI::log( sprintf( '        %s: %d dots without borders, %d with gap, %d unshaded with shade', $hej_location_iso, $hej_location_was, $hej_location_n, $hej_location_own ) );
			if ( in_array( $hej_location_iso, array( 'LI', 'LU', 'AD' ), true ) && 'continent:EU' === $hej_location_key ) {
				$hej_location_check( $hej_location_n > 0 && $hej_location_own > 0, $hej_location_iso . ' visible with gap and shade' );
			}
		}
	}

	// The borders asked for: every touching pair gets a gap and a shaded side.
	$hej_location_plain_pairs = array();
	foreach ( $hej_location_pairs( $hej_location_plain_nodes, $hej_location_cols ) as [ $hej_location_a, $hej_location_b ] ) {
		$hej_location_plain_pairs[ min( $hej_location_plain_nodes[ $hej_location_a ], $hej_location_plain_nodes[ $hej_location_b ] ) . '-' . max( $hej_location_plain_nodes[ $hej_location_a ], $hej_location_plain_nodes[ $hej_location_b ] ) ][] = array( $hej_location_a, $hej_location_b );
	}
	foreach ( array( array( 'DE', 'PL' ), array( 'DE', 'CH' ), array( 'DE', 'AT' ), array( 'AT', 'CH' ) ) as [ $hej_location_a, $hej_location_b ] ) {
		$hej_location_pair = min( $hej_location_index( $hej_location_a ), $hej_location_index( $hej_location_b ) ) . '-' . max( $hej_location_index( $hej_location_a ), $hej_location_index( $hej_location_b ) );
		$hej_location_list = $hej_location_plain_pairs[ $hej_location_pair ] ?? array();
		if ( array() === $hej_location_list ) {
			continue;
		}
		$hej_location_closed = 0;
		$hej_location_shaded = 0;
		foreach ( $hej_location_list as [ $hej_location_x, $hej_location_y ] ) {
			$hej_location_closed += isset( $hej_location_gapset[ $hej_location_x ] ) || isset( $hej_location_gapset[ $hej_location_y ] ) ? 1 : 0;
			$hej_location_shaded += isset( $hej_location_border[ $hej_location_x ] ) || isset( $hej_location_border[ $hej_location_y ] ) ? 1 : 0;
		}
		$hej_location_check( count( $hej_location_list ) === $hej_location_closed && count( $hej_location_list ) === $hej_location_shaded, sprintf( 'border %s/%s: all %d touching pairs get a gap and a shaded side', $hej_location_a, $hej_location_b, count( $hej_location_list ) ) );
	}

	// Places: never into a gap; with shade on the same dot as without borders.
	$hej_location_in_gap = 0;
	$hej_location_moved  = 0;
	$hej_location_tests  = array();
	foreach ( $hej_location_coords as $hej_location_i => $hej_location_coord ) {
		$hej_location_tests[] = array( $hej_location_coord[0], $hej_location_coord[1], $hej_location_index( $hej_location_isos[ $hej_location_i ] ), true );
	}
	foreach ( array_keys( $hej_location_gapset ) as $hej_location_k ) {
		[ $hej_location_lat, $hej_location_lng ] = $hej_location_plain->coordinate( $hej_location_k % $hej_location_cols, intdiv( $hej_location_k, $hej_location_cols ) );
		$hej_location_tests[]                    = array( $hej_location_lat, $hej_location_lng, Map_Data::country_at( $hej_location_lat, $hej_location_lng ), false );
	}
	foreach ( $hej_location_tests as [ $hej_location_lat, $hej_location_lng, $hej_location_country, $hej_location_is_place ] ) {
		$hej_location_node = $hej_location_gap->locate( $hej_location_lat, $hej_location_lng, $hej_location_country );
		if ( null !== $hej_location_node && isset( $hej_location_gapset[ $hej_location_node[1] * $hej_location_cols + $hej_location_node[0] ] ) ) {
			++$hej_location_in_gap;
		}
		if ( $hej_location_is_place && $hej_location_shade->locate( $hej_location_lat, $hej_location_lng, $hej_location_country ) !== $hej_location_plain->locate( $hej_location_lat, $hej_location_lng ) ) {
			++$hej_location_moved;
		}
	}
	$hej_location_check( 0 === $hej_location_in_gap, sprintf( 'gap: none of %d places and gap coordinates is located into a gap', count( $hej_location_tests ) ) );
	$hej_location_check( 0 === $hej_location_moved, sprintf( 'shade: all %d places on the same dot as without borders', count( $hej_location_coords ) ) );
}

if ( $hej_location_failed > 0 ) {
	WP_CLI::error( $hej_location_failed . ' checks failed.' );
}

WP_CLI::success( 'All border checks passed.' );
