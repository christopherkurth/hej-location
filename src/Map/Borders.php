<?php
/**
 * Country borders of a dot grid.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Map;

defined( 'ABSPATH' ) || exit;

/**
 * Which land nodes of a grid give way so neighbouring countries stand apart
 * like puzzle pieces, by a gap of one dot.
 *
 * Neighbours are all eight around a node. With only the four straight ones,
 * two countries would still touch corner to corner along every diagonal
 * border, as close as two dots inside a country, and the border would read
 * as closed there. With eight, dots of different countries are always at
 * least two spacings apart, as across a straight border with one row taken
 * out: the most even one-dot gap.
 *
 * Of two nodes of different countries, the one of the country with more
 * dots on this map gives way (equal: the higher index), so the gap always
 * lies in the bigger country and small ones never vanish. Sea is no border.
 * A country that would still lose every dot (a thin strip next to a
 * smaller one) gets one back, and its neighbours give way there instead if
 * they can spare a dot. The rule depends only on the grid, so it needs no
 * order and gives the same gaps every time.
 */
final class Borders {

	/**
	 * Offsets of the eight neighbours (column, row).
	 *
	 * @var array<int, array{0: int, 1: int}>
	 */
	private const array NEIGHBOURS = array(
		array( -1, -1 ),
		array( 0, -1 ),
		array( 1, -1 ),
		array( -1, 0 ),
		array( 1, 0 ),
		array( -1, 1 ),
		array( 0, 1 ),
		array( 1, 1 ),
	);

	/**
	 * Land nodes that give way.
	 *
	 * @param array<int, int> $land Country index per land node (key row * cols + col).
	 * @param int             $cols Columns.
	 * @param int             $rows Rows.
	 * @return array<int, true> Gap nodes as keys.
	 */
	public static function gaps( array $land, int $cols, int $rows ): array {
		$size      = array_count_values( $land );
		$gaps      = array();
		$conflicts = array();

		foreach ( $land as $key => $country ) {
			foreach ( self::neighbours( $key, $cols, $rows ) as $other_key ) {
				$other = $land[ $other_key ] ?? 0;

				if ( 0 === $other || $other === $country ) {
					continue;
				}

				$conflicts[ $key ] = ( $conflicts[ $key ] ?? 0 ) + 1;

				if ( $size[ $country ] > $size[ $other ] || ( $size[ $country ] === $size[ $other ] && $country > $other ) ) {
					$gaps[ $key ] = true;
				}
			}
		}

		$left = $size;
		foreach ( array_keys( $gaps ) as $key ) {
			--$left[ $land[ $key ] ];
		}

		foreach ( $left as $country => $count ) {
			if ( $count > 0 ) {
				continue;
			}

			// The node with the fewest foreign neighbours stays.
			$best = null;
			foreach ( $land as $key => $owner ) {
				if ( $owner === $country && ( null === $best || $conflicts[ $key ] < $conflicts[ $best ] ) ) {
					$best = $key;
				}
			}

			if ( null === $best ) {
				continue;
			}

			unset( $gaps[ $best ] );
			$left[ $country ] = 1;

			// Taking a dot never empties a country, so nothing cascades.
			foreach ( self::neighbours( $best, $cols, $rows ) as $other_key ) {
				$other = $land[ $other_key ] ?? 0;

				if ( 0 !== $other && $other !== $country && ! isset( $gaps[ $other_key ] ) && $left[ $other ] > 1 ) {
					$gaps[ $other_key ] = true;
					--$left[ $other ];
				}
			}
		}

		ksort( $gaps );

		return $gaps;
	}

	/**
	 * Keys of the neighbours of a node inside the grid.
	 *
	 * @param int $key  Node.
	 * @param int $cols Columns.
	 * @param int $rows Rows.
	 * @return int[]
	 */
	private static function neighbours( int $key, int $cols, int $rows ): array {
		$col  = $key % $cols;
		$row  = intdiv( $key, $cols );
		$keys = array();

		foreach ( self::NEIGHBOURS as [ $dc, $dr ] ) {
			$c = $col + $dc;
			$r = $row + $dr;

			if ( $c >= 0 && $r >= 0 && $c < $cols && $r < $rows ) {
				$keys[] = $r * $cols + $c;
			}
		}

		return $keys;
	}
}
