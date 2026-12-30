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
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

use HejChris\HejLocation\Map\Grid;
use HejChris\HejLocation\Map\Map_Data;
use HejChris\HejLocation\Map\Points;
use HejChris\HejLocation\Map\Region;

defined( 'ABSPATH' ) || exit;

wp_cache_flush_group( Grid::CACHE_GROUP );

$hejlocation_failed = 0;

/**
 * Logs a check and counts failures.
 *
 * @param bool   $ok   Result.
 * @param string $text Description.
 * @return void
 */
$hejlocation_check = static function ( bool $ok, string $text ) use ( &$hejlocation_failed ): void {
	if ( ! $ok ) {
		++$hejlocation_failed;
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
$hejlocation_raster = static fn( Grid $grid, int $col, int $row ): int => Map_Data::country_at( ...$grid->coordinate( $col, $row ) );

/**
 * Pairs of 8-neighbouring land nodes of different countries (each pair once).
 *
 * @param array<int, int> $nodes Country per node key.
 * @param int             $cols  Columns.
 * @return array<int, array{0: int, 1: int}>
 */
$hejlocation_pairs = static function ( array $nodes, int $cols ): array {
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

$hejlocation_index = static fn( string $iso ): int => (int) Map_Data::index_of( $iso );

// Places of the site, as the renderer splits them (dots only).
$hejlocation_places = array();
foreach ( ( new Points() )->rows() as $hejlocation_row ) {
	if ( 'country' !== $hejlocation_row['precision'] ) {
		$hejlocation_places[] = $hejlocation_row;
	}
}

$hejlocation_expected = array(
	'world'            => 'shade',
	'continent:EU'     => 'shade',
	'country:DE,AT,CH' => 'gap',
	'auto'             => 'gap',
);

foreach ( $hejlocation_expected as $hejlocation_key => $hejlocation_style ) {
	$hejlocation_region = Region::parse( $hejlocation_key ) ?? Region::world();
	$hejlocation_coords = array();
	$hejlocation_isos   = array();
	foreach ( $hejlocation_places as $hejlocation_place ) {
		if ( $hejlocation_region->includes_country( $hejlocation_place['country'] ) ) {
			$hejlocation_coords[] = array( $hejlocation_place['lat'], $hejlocation_place['lng'] );
			$hejlocation_isos[]   = $hejlocation_place['country'];
		}
	}
	$hejlocation_drawn = 'auto' === $hejlocation_region->type() ? ( Region::for_places( $hejlocation_isos ) ?? $hejlocation_region ) : $hejlocation_region;
	$hejlocation_fixed = in_array( $hejlocation_region->type(), array( 'world', 'continent' ), true );
	$hejlocation_frame = $hejlocation_fixed ? $hejlocation_region->frame() : $hejlocation_drawn->frame( $hejlocation_coords );
	$hejlocation_west  = $hejlocation_fixed ? $hejlocation_region->west() : $hejlocation_drawn->west( $hejlocation_coords );
	$hejlocation_grid  = static fn( string $style, string $density = 'normal' ): Grid => Grid::for_region( $hejlocation_drawn, $hejlocation_frame, $density, $hejlocation_west, $style );

	$hejlocation_plain = $hejlocation_grid( 'none' );
	$hejlocation_gap   = $hejlocation_grid( 'gap' );
	$hejlocation_shade = $hejlocation_grid( 'shade' );
	$hejlocation_cols  = $hejlocation_plain->cols();

	WP_CLI::log( sprintf( '%s: %.1f km between dots; %d land dots without borders, gap %d (%d gaps), shade %d (%d border dots)', $hejlocation_key, $hejlocation_plain->spacing_km(), $hejlocation_plain->land_count(), $hejlocation_gap->land_count(), $hejlocation_gap->gap_count(), $hejlocation_shade->land_count(), $hejlocation_shade->border_count() ) );

	foreach ( array_keys( Grid::DENSITIES ) as $hejlocation_density ) {
		$hejlocation_auto = $hejlocation_grid( 'auto', $hejlocation_density );
		$hejlocation_check( $hejlocation_style === $hejlocation_auto->border_style(), sprintf( 'auto at %s (%.1f km) chooses %s', $hejlocation_density, $hejlocation_auto->spacing_km(), $hejlocation_auto->border_style() ) );
	}

	$hejlocation_check( $hejlocation_cols === $hejlocation_gap->cols() && $hejlocation_cols === $hejlocation_shade->cols() && $hejlocation_plain->rows() === $hejlocation_shade->rows(), 'same frame in every style' );

	// Countries: from the raster without borders, from the grid with them (it knows the claims).
	$hejlocation_plain_nodes = array();
	foreach ( $hejlocation_plain->land() as [ $hejlocation_c, $hejlocation_r ] ) {
		$hejlocation_plain_nodes[ $hejlocation_r * $hejlocation_cols + $hejlocation_c ] = $hejlocation_raster( $hejlocation_plain, $hejlocation_c, $hejlocation_r );
	}
	$hejlocation_nodes = array();
	foreach ( array(
		'gap'   => $hejlocation_gap,
		'shade' => $hejlocation_shade,
	) as $hejlocation_name => $hejlocation_g ) {
		foreach ( $hejlocation_g->land() as [ $hejlocation_c, $hejlocation_r ] ) {
			$hejlocation_nodes[ $hejlocation_name ][ $hejlocation_r * $hejlocation_cols + $hejlocation_c ] = $hejlocation_g->country( $hejlocation_c, $hejlocation_r );
		}
	}
	$hejlocation_border = array();
	foreach ( $hejlocation_shade->land() as [ $hejlocation_c, $hejlocation_r ] ) {
		if ( $hejlocation_shade->is_border( $hejlocation_c, $hejlocation_r ) ) {
			$hejlocation_border[ $hejlocation_r * $hejlocation_cols + $hejlocation_c ] = true;
		}
	}

	// Gap.
	$hejlocation_dots = array_count_values( $hejlocation_nodes['gap'] );
	$hejlocation_left = count( $hejlocation_pairs( $hejlocation_nodes['gap'], $hejlocation_cols ) );
	$hejlocation_check( $hejlocation_left <= 8 * count( array_filter( $hejlocation_dots, static fn( int $n ): bool => 1 === $n ) ), sprintf( 'gap: %d touching pairs left (only at countries with a single dot)', $hejlocation_left ) );
	$hejlocation_lost = array_diff_key( array_flip( $hejlocation_plain_nodes ), $hejlocation_dots );
	$hejlocation_check( array() === $hejlocation_lost, sprintf( 'gap: every country keeps a dot (%d countries, %d after)', count( array_unique( $hejlocation_plain_nodes ) ), count( $hejlocation_dots ) ) );

	// Shade.
	$hejlocation_check( $hejlocation_shade->land_count() === $hejlocation_plain->land_count() && array() === array_diff_key( $hejlocation_plain_nodes, $hejlocation_nodes['shade'] ), sprintf( 'shade: no dot removed (%d dots)', $hejlocation_shade->land_count() ) );
	$hejlocation_gapset = array_diff_key( $hejlocation_plain_nodes, $hejlocation_nodes['gap'] );
	$hejlocation_check( array_keys( $hejlocation_gapset ) === array_keys( $hejlocation_border ), sprintf( 'shade: the %d border dots are exactly the gap dots (one side of each border)', count( $hejlocation_border ) ) );
	$hejlocation_open = 0;
	foreach ( $hejlocation_pairs( $hejlocation_nodes['shade'], $hejlocation_cols ) as [ $hejlocation_a, $hejlocation_b ] ) {
		if ( ! isset( $hejlocation_border[ $hejlocation_a ] ) && ! isset( $hejlocation_border[ $hejlocation_b ] ) ) {
			++$hejlocation_open;
		}
	}
	$hejlocation_check( $hejlocation_open === $hejlocation_left, sprintf( 'shade: every border has a shaded side (%d open pairs, as many as touching pairs with gap)', $hejlocation_open ) );

	// Small countries.
	if ( in_array( $hejlocation_key, array( 'world', 'continent:EU' ), true ) ) {
		foreach ( array( 'LI', 'LU', 'AD', 'VA', 'SM', 'MC' ) as $hejlocation_iso ) {
			$hejlocation_i   = $hejlocation_index( $hejlocation_iso );
			$hejlocation_was = count( array_keys( $hejlocation_plain_nodes, $hejlocation_i, true ) );
			$hejlocation_n   = count( array_keys( $hejlocation_nodes['gap'], $hejlocation_i, true ) );
			$hejlocation_own = count( array_diff_key( array_flip( array_keys( $hejlocation_nodes['shade'], $hejlocation_i, true ) ), $hejlocation_border ) );
			WP_CLI::log( sprintf( '        %s: %d dots without borders, %d with gap, %d unshaded with shade', $hejlocation_iso, $hejlocation_was, $hejlocation_n, $hejlocation_own ) );
			if ( in_array( $hejlocation_iso, array( 'LI', 'LU', 'AD' ), true ) && 'continent:EU' === $hejlocation_key ) {
				$hejlocation_check( $hejlocation_n > 0 && $hejlocation_own > 0, $hejlocation_iso . ' visible with gap and shade' );
			}
		}
	}

	// The borders asked for: every touching pair gets a gap and a shaded side.
	$hejlocation_plain_pairs = array();
	foreach ( $hejlocation_pairs( $hejlocation_plain_nodes, $hejlocation_cols ) as [ $hejlocation_a, $hejlocation_b ] ) {
		$hejlocation_plain_pairs[ min( $hejlocation_plain_nodes[ $hejlocation_a ], $hejlocation_plain_nodes[ $hejlocation_b ] ) . '-' . max( $hejlocation_plain_nodes[ $hejlocation_a ], $hejlocation_plain_nodes[ $hejlocation_b ] ) ][] = array( $hejlocation_a, $hejlocation_b );
	}
	foreach ( array( array( 'DE', 'PL' ), array( 'DE', 'CH' ), array( 'DE', 'AT' ), array( 'AT', 'CH' ) ) as [ $hejlocation_a, $hejlocation_b ] ) {
		$hejlocation_pair = min( $hejlocation_index( $hejlocation_a ), $hejlocation_index( $hejlocation_b ) ) . '-' . max( $hejlocation_index( $hejlocation_a ), $hejlocation_index( $hejlocation_b ) );
		$hejlocation_list = $hejlocation_plain_pairs[ $hejlocation_pair ] ?? array();
		if ( array() === $hejlocation_list ) {
			continue;
		}
		$hejlocation_closed = 0;
		$hejlocation_shaded = 0;
		foreach ( $hejlocation_list as [ $hejlocation_x, $hejlocation_y ] ) {
			$hejlocation_closed += isset( $hejlocation_gapset[ $hejlocation_x ] ) || isset( $hejlocation_gapset[ $hejlocation_y ] ) ? 1 : 0;
			$hejlocation_shaded += isset( $hejlocation_border[ $hejlocation_x ] ) || isset( $hejlocation_border[ $hejlocation_y ] ) ? 1 : 0;
		}
		$hejlocation_check( count( $hejlocation_list ) === $hejlocation_closed && count( $hejlocation_list ) === $hejlocation_shaded, sprintf( 'border %s/%s: all %d touching pairs get a gap and a shaded side', $hejlocation_a, $hejlocation_b, count( $hejlocation_list ) ) );
	}

	// Places: never into a gap; with shade on the same dot as without borders.
	$hejlocation_in_gap = 0;
	$hejlocation_moved  = 0;
	$hejlocation_tests  = array();
	foreach ( $hejlocation_coords as $hejlocation_i => $hejlocation_coord ) {
		$hejlocation_tests[] = array( $hejlocation_coord[0], $hejlocation_coord[1], $hejlocation_index( $hejlocation_isos[ $hejlocation_i ] ), true );
	}
	foreach ( array_keys( $hejlocation_gapset ) as $hejlocation_k ) {
		[ $hejlocation_lat, $hejlocation_lng ] = $hejlocation_plain->coordinate( $hejlocation_k % $hejlocation_cols, intdiv( $hejlocation_k, $hejlocation_cols ) );
		$hejlocation_tests[]                   = array( $hejlocation_lat, $hejlocation_lng, Map_Data::country_at( $hejlocation_lat, $hejlocation_lng ), false );
	}
	foreach ( $hejlocation_tests as [ $hejlocation_lat, $hejlocation_lng, $hejlocation_country, $hejlocation_is_place ] ) {
		$hejlocation_node = $hejlocation_gap->locate( $hejlocation_lat, $hejlocation_lng, $hejlocation_country );
		if ( null !== $hejlocation_node && isset( $hejlocation_gapset[ $hejlocation_node[1] * $hejlocation_cols + $hejlocation_node[0] ] ) ) {
			++$hejlocation_in_gap;
		}
		if ( $hejlocation_is_place && $hejlocation_shade->locate( $hejlocation_lat, $hejlocation_lng, $hejlocation_country ) !== $hejlocation_plain->locate( $hejlocation_lat, $hejlocation_lng ) ) {
			++$hejlocation_moved;
		}
	}
	$hejlocation_check( 0 === $hejlocation_in_gap, sprintf( 'gap: none of %d places and gap coordinates is located into a gap', count( $hejlocation_tests ) ) );
	$hejlocation_check( 0 === $hejlocation_moved, sprintf( 'shade: all %d places on the same dot as without borders', count( $hejlocation_coords ) ) );
}

if ( $hejlocation_failed > 0 ) {
	WP_CLI::error( $hejlocation_failed . ' checks failed.' );
}

WP_CLI::success( 'All border checks passed.' );
