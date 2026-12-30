<?php
/**
 * Location value object.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Location;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * One location as attached to a post.
 *
 * Immutable and always valid: the constructor rejects coordinates outside
 * the globe and malformed country codes, so code that receives a Location
 * never has to check it again.
 */
final readonly class Location {

	/**
	 * Coordinates closer to 0/0 than this (in degrees, both values) are
	 * treated as no location.
	 *
	 * 0/0 ("Null Island", in the sea off Ghana) is what devices, cameras and
	 * importers write when they had no position. Real places there are
	 * practically never meant.
	 *
	 * @var float
	 */
	public const float NULL_ISLAND_TOLERANCE = 0.0001;

	/**
	 * ISO 3166-1 alpha-2 code in upper case, or an empty string.
	 *
	 * @var string
	 */
	public string $country_code;

	/**
	 * Creates a location.
	 *
	 * @param float       $latitude     Latitude, -90 to 90.
	 * @param float       $longitude    Longitude, -180 to 180.
	 * @param string      $address      Place name, e.g. "Jena, Germany".
	 * @param string      $country_code ISO 3166-1 alpha-2 code, empty allowed.
	 * @param Precision   $precision    Output precision.
	 * @param Name_Origin $name_origin  Where the place name comes from.
	 * @param Source      $source       Where the coordinates come from.
	 * @param bool        $is_public    Whether the location may be shown.
	 * @param int|null    $captured_at  When the location was taken (Unix time, UTC): the
	 *                                  photo's capture time, else the moment it was entered.
	 *
	 * @throws InvalidArgumentException If a coordinate or the country code is invalid.
	 */
	public function __construct(
		public float $latitude,
		public float $longitude,
		public string $address = '',
		string $country_code = '',
		public Precision $precision = Precision::LOCALITY,
		public Name_Origin $name_origin = Name_Origin::AUTO,
		public Source $source = Source::MANUAL,
		public bool $is_public = false,
		public ?int $captured_at = null,
	) {
		// is_finite() also rejects NAN, which would pass both range checks.
		if ( ! is_finite( $latitude ) || $latitude < -90.0 || $latitude > 90.0 ) {
			throw new InvalidArgumentException( 'Latitude must be between -90 and 90.' );
		}

		if ( ! is_finite( $longitude ) || $longitude < -180.0 || $longitude > 180.0 ) {
			throw new InvalidArgumentException( 'Longitude must be between -180 and 180.' );
		}

		$country_code = strtoupper( trim( $country_code ) );

		if ( '' !== $country_code && 1 !== preg_match( '/^[A-Z]{2}$/', $country_code ) ) {
			throw new InvalidArgumentException( 'Country code must be ISO 3166-1 alpha-2.' );
		}

		$this->country_code = $country_code;
	}

	/**
	 * Whether coordinates are the placeholder 0/0 rather than a place.
	 *
	 * The one check for all input: editor, REST, meta box, photos, adoption.
	 * Not done in the constructor, so stored data stays readable.
	 *
	 * @param float $latitude  Latitude.
	 * @param float $longitude Longitude.
	 * @return bool
	 */
	public static function is_null_island( float $latitude, float $longitude ): bool {
		return abs( $latitude ) < self::NULL_ISLAND_TOLERANCE && abs( $longitude ) < self::NULL_ISLAND_TOLERANCE;
	}
}
