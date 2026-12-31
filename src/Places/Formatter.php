<?php
/**
 * Place name formatter.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Places;

use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the place name stored in geo_address.
 *
 * Name formats (setting name_format):
 * - locality_country:        "Jena, Germany"
 * - locality_region_country: "Jena, Thuringia, Germany"
 * A region becomes "Thuringia, Germany", a country "Germany".
 */
final class Formatter {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Creates the formatter.
	 *
	 * @param Settings|null $settings Settings; a new instance if omitted.
	 */
	public function __construct( ?Settings $settings = null ) {
		$this->settings = $settings ?? new Settings();
	}

	/**
	 * Formats a place.
	 *
	 * @param Place       $place  Place.
	 * @param string|null $format A name format (Settings::NAME_FORMATS) instead of the setting.
	 * @return string
	 */
	public function format( Place $place, ?string $format = null ): string {
		$format = null !== $format && in_array( $format, Settings::NAME_FORMATS, true ) ? $format : (string) $this->settings->get( 'name_format' );
		$parts  = array( $place->name );

		if ( Place_Type::LOCALITY === $place->type && 'locality_region_country' === $format ) {
			$parts[] = $place->region;
		}

		$parts[] = $place->country;

		// No region known, or a name equal to the next part ("Berlin, Berlin"):
		// drop it, it adds nothing.
		$clean = array();
		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( '' !== $part && end( $clean ) !== $part ) {
				$clean[] = $part;
			}
		}

		$address = implode( ', ', $clean );

		/**
		 * Filters the formatted place name.
		 *
		 * @since 0.2.0
		 *
		 * @param string $address Place name.
		 * @param Place  $place   Place.
		 * @param string $format  Name format setting.
		 */
		$filtered = apply_filters( 'hejlocation_format_address', $address, $place, $format );

		return is_string( $filtered ) ? sanitize_text_field( $filtered ) : $address;
	}
}
