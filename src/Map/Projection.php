<?php
/**
 * Mercator projection.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Map;

defined( 'ABSPATH' ) || exit;

/**
 * Web Mercator in a unit square: x 0 (180° W) to 1 (180° E), y 0 (about
 * 85° N) to 1 (about 85° S). Equal distances in this space are equal
 * distances on the map, which is what the grid needs.
 */
final class Projection {

	/**
	 * Northern edge of the world view.
	 *
	 * @var float
	 */
	public const float WORLD_NORTH = 78.0;

	/**
	 * Southern edge of the world view.
	 *
	 * @var float
	 */
	public const float WORLD_SOUTH = -58.0;

	/**
	 * Mercator cannot show the poles; latitudes are clamped to this.
	 *
	 * @var float
	 */
	public const float MAX_LATITUDE = 85.0;

	/**
	 * Projects a coordinate.
	 *
	 * @param float $lat  Latitude.
	 * @param float $lng  Longitude.
	 * @param float $west Longitude at x = 0. A map across the date line
	 *                    (Oceania, Fiji) moves it, so 179° W lies east of
	 *                    178° E; the default keeps the classic world.
	 * @return array{0: float, 1: float} x, y.
	 */
	public static function forward( float $lat, float $lng, float $west = -180.0 ): array {
		$lat = max( -self::MAX_LATITUDE, min( self::MAX_LATITUDE, $lat ) );
		$phi = deg2rad( $lat );

		// Into [west, west + 360]: with the default, 180° stays at x = 1.
		while ( $lng < $west ) {
			$lng += 360.0;
		}
		while ( $lng > $west + 360.0 ) {
			$lng -= 360.0;
		}

		return array(
			( $lng - $west ) / 360.0,
			( M_PI - log( tan( M_PI / 4 + $phi / 2 ) ) ) / ( 2 * M_PI ),
		);
	}

	/**
	 * Projects back.
	 *
	 * @param float $x    x.
	 * @param float $y    y.
	 * @param float $west Longitude at x = 0, as for forward().
	 * @return array{0: float, 1: float} Latitude, longitude in [-180, 180].
	 */
	public static function inverse( float $x, float $y, float $west = -180.0 ): array {
		$lng = $x * 360.0 + $west;

		while ( $lng > 180.0 ) {
			$lng -= 360.0;
		}
		while ( $lng < -180.0 ) {
			$lng += 360.0;
		}

		return array(
			rad2deg( atan( sinh( M_PI * ( 1 - 2 * $y ) ) ) ),
			$lng,
		);
	}
}
