<?php
/**
 * Place value object.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Places;

use HejChris\HejLocation\Location\Precision;

defined( 'ABSPATH' ) || exit;

/**
 * A place found by a provider, with names in the requested language.
 */
final readonly class Place {

	/**
	 * Creates a place.
	 *
	 * @param string     $provider     Provider ID, e.g. "geonames".
	 * @param string     $id           Place ID within the provider.
	 * @param string     $name         Name of the place itself.
	 * @param string     $region       Region name, '' for countries and regions.
	 * @param string     $country      Country name, '' for countries.
	 * @param string     $country_code ISO 3166-1 alpha-2 code.
	 * @param float      $latitude     Latitude.
	 * @param float      $longitude    Longitude.
	 * @param Place_Type $type         Type.
	 * @param string     $matched      Name the search matched, if it is not $name; '' otherwise.
	 */
	public function __construct(
		public string $provider,
		public string $id,
		public string $name,
		public string $region,
		public string $country,
		public string $country_code,
		public float $latitude,
		public float $longitude,
		public Place_Type $type,
		public string $matched = '',
	) {
	}

	/**
	 * A precision no finer than this place can back up.
	 *
	 * A region or country as answer means nothing finer is known about the
	 * coordinates, so "locality" would promise more than the name says. A
	 * locality limits nothing: exact stays exact.
	 *
	 * @param Precision $precision Requested precision.
	 * @return Precision
	 */
	public function limit( Precision $precision ): Precision {
		return Place_Type::LOCALITY === $this->type ? $precision : Precision::coarser( $precision, $this->precision() );
	}

	/**
	 * Copy with the name a search matched.
	 *
	 * @param string $matched Matched name.
	 * @return Place
	 */
	public function with_matched( string $matched ): Place {
		return new Place( $this->provider, $this->id, $this->name, $this->region, $this->country, $this->country_code, $this->latitude, $this->longitude, $this->type, $matched );
	}

	/**
	 * Precision the place stands for.
	 *
	 * @return Precision
	 */
	public function precision(): Precision {
		return $this->type->precision();
	}

	/**
	 * Plain array, e.g. for REST and WP-CLI.
	 *
	 * @return array{provider: string, id: string, name: string, region: string, country: string, country_code: string, latitude: float, longitude: float, type: string, precision: string, matched: string}
	 */
	public function to_array(): array {
		return array(
			'provider'     => $this->provider,
			'id'           => $this->id,
			'name'         => $this->name,
			'region'       => $this->region,
			'country'      => $this->country,
			'country_code' => $this->country_code,
			'latitude'     => $this->latitude,
			'longitude'    => $this->longitude,
			'type'         => $this->type->value,
			'precision'    => $this->precision()->value,
			'matched'      => $this->matched,
		);
	}
}
