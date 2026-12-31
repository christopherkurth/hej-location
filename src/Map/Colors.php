<?php
/**
 * Map colours.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Map;

defined( 'ABSPATH' ) || exit;

/**
 * Colours chosen in a block, Bricks element or shortcode, as CSS variables
 * on the map.
 *
 * Three choices: land, one accent and the current location. The four dot
 * levels come from the accent in map.css (color-mix towards the land
 * colour): four free pickers easily give a scale that is not ordered, and
 * then "stronger means more posts" no longer holds. Mixing with the land
 * keeps the order, the distance to the land and follows the dark scheme.
 * The variables --hej-location-map-dot-1 … -4 still win for fine control.
 *
 * Values are whitelisted: hex, rgb()/hsl() and friends with plain numbers,
 * var(--name) (theme palettes, Bricks variables) and colour keywords.
 */
final class Colors {

	/**
	 * Argument names and their CSS variables.
	 *
	 * @var array<string, string>
	 */
	public const array VARIABLES = array(
		'land'          => '--hej-location-map-land',
		'accent'        => '--hej-location-map-accent',
		'current_color' => '--hej-location-map-current',
	);

	/**
	 * A safe CSS colour or ''.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize( mixed $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = strtolower( trim( $value ) );

		$patterns = array(
			'/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/',
			'/^(?:rgb|rgba|hsl|hsla|hwb|lab|lch|oklab|oklch)\([0-9a-z.,%\/\s+-]{1,80}\)$/',
			'/^var\(--[a-z0-9_-]{1,80}\)$/',
			'/^[a-z]{3,20}$/',
		);

		foreach ( $patterns as $pattern ) {
			if ( 1 === preg_match( $pattern, $value ) ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * Inline style with the chosen colours.
	 *
	 * @param array<string, string> $colors Sanitized colours by argument name.
	 * @return string '' without any choice.
	 */
	public static function style( array $colors ): string {
		$style = '';

		foreach ( self::VARIABLES as $arg => $variable ) {
			if ( '' !== ( $colors[ $arg ] ?? '' ) ) {
				$style .= $variable . ':' . $colors[ $arg ] . ';';
			}
		}

		return $style;
	}
}
