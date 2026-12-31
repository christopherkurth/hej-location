<?php
/**
 * Schema.org Place of a post.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Schema;

use HejChris\HejLocation\Location\Public_Location;
use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the Schema.org Place (for contentLocation) from Public_Location.
 *
 * HEJ Location prints no JSON-LD of its own: SEOPress gets the Place through
 * Integration\Seopress, every other SEO plugin or theme through
 * hejlocation_schema_place(). Null if the setting "schema" is off or the
 * location is not public.
 */
final class Schema_Place {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Public location.
	 *
	 * @var Public_Location
	 */
	private Public_Location $public_location;

	/**
	 * Creates the builder.
	 *
	 * @param Settings|null        $settings        Settings; a new instance if omitted.
	 * @param Public_Location|null $public_location Public location; a new instance if omitted.
	 */
	public function __construct( ?Settings $settings = null, ?Public_Location $public_location = null ) {
		$this->settings        = $settings ?? new Settings();
		$this->public_location = $public_location ?? new Public_Location( $this->settings );
	}

	/**
	 * The Place of a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, mixed>|null
	 */
	public function for_post( int $post_id ): ?array {
		if ( ! (bool) $this->settings->get( 'schema' ) ) {
			return null;
		}

		$package = $this->public_location->for_post( $post_id );

		if ( null === $package ) {
			return null;
		}

		$place = array( '@type' => 'Place' );

		if ( null !== $package['name'] ) {
			$place['name'] = $package['name'];
		}

		// Google asks for the ISO code in addressCountry; the name only if the
		// code is unknown.
		$address = array_filter(
			array(
				'addressLocality' => $package['place'],
				'addressRegion'   => $package['region'],
				'addressCountry'  => $package['country_code'] ?? $package['country'],
			),
			static fn ( $value ): bool => null !== $value
		);

		if ( array() !== $address ) {
			$place['address'] = array_merge( array( '@type' => 'PostalAddress' ), $address );
		}

		if ( null !== $package['latitude'] && null !== $package['longitude'] ) {
			$place['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => $package['latitude'],
				'longitude' => $package['longitude'],
			);
		}

		if ( 1 === count( $place ) ) {
			return null;
		}

		/**
		 * Filters the Schema.org Place of a post.
		 *
		 * Built from hejlocation_public_location; return null for none.
		 *
		 * @since 0.7.0
		 *
		 * @param array $place   Place with name, address (PostalAddress) and geo (GeoCoordinates) where known.
		 * @param int   $post_id Post ID.
		 */
		$filtered = apply_filters( 'hejlocation_schema_place', $place, $post_id );

		return is_array( $filtered ) && array() !== $filtered ? $filtered : null;
	}
}
