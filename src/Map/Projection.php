<?php
/**
 * Mercator projection.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Map;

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
	 * @param float $lat Latitude.
	 * @param float $lng Longitude.
	 * @return array{0: float, 1: float} x, y.
	 */
	public static function forward( float $lat, float $lng ): array {
		$lat = max( -self::MAX_LATITUDE, min( self::MAX_LATITUDE, $lat ) );
		$phi = deg2rad( $lat );

		return array(
			( $lng + 180.0 ) / 360.0,
			( M_PI - log( tan( M_PI / 4 + $phi / 2 ) ) ) / ( 2 * M_PI ),
		);
	}

	/**
	 * Projects back.
	 *
	 * @param float $x x.
	 * @param float $y y.
	 * @return array{0: float, 1: float} Latitude, longitude.
	 */
	public static function inverse( float $x, float $y ): array {
		return array(
			rad2deg( atan( sinh( M_PI * ( 1 - 2 * $y ) ) ) ),
			$x * 360.0 - 180.0,
		);
	}
}
