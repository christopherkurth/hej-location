<?php
/**
 * Location value object.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Location;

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
}
