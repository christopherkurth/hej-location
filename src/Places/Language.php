<?php
/**
 * Place name language.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Places;

defined( 'ABSPATH' ) || exit;

/**
 * Which language place names are returned in.
 */
final class Language {

	/**
	 * Languages with own names; '' is the GeoNames standard name.
	 *
	 * The one whitelist for REST, WP-CLI and the provider. More languages
	 * need new data from bin/build-data.php first.
	 *
	 * @var string[]
	 */
	public const array SUPPORTED = array( 'de', 'en', '' );

	/**
	 * Language for the current site.
	 *
	 * @return string
	 */
	public static function current(): string {
		return self::from_locale( get_locale() );
	}

	/**
	 * Language for a locale: de_DE and de_DE_formal → de, en_GB → en.
	 *
	 * @param string $locale Locale.
	 * @return string A value of SUPPORTED.
	 */
	public static function from_locale( string $locale ): string {
		$lang = strtolower( substr( $locale, 0, 2 ) );
		$lang = in_array( $lang, self::SUPPORTED, true ) ? $lang : '';

		/**
		 * Filters the language of place names for a locale.
		 *
		 * Only values of Language::SUPPORTED are accepted.
		 *
		 * @since 0.2.0
		 *
		 * @param string $lang   Language ('' = GeoNames standard name).
		 * @param string $locale Locale.
		 */
		$filtered = apply_filters( 'hejlocation_place_language', $lang, $locale );

		return self::sanitize( $filtered ) ?? $lang;
	}

	/**
	 * A supported language or null.
	 *
	 * @param mixed $value Value.
	 * @return string|null
	 */
	public static function sanitize( mixed $value ): ?string {
		return is_string( $value ) && in_array( $value, self::SUPPORTED, true ) ? $value : null;
	}
}
