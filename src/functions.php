<?php
/**
 * Template functions for themes.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'hej_location_map' ) ) {
	/**
	 * Markup of the dot map of the public post locations.
	 *
	 * The same arguments as the shortcode [hej_location_map], checked the
	 * same way: region (world, continent:EU, country:DE,AT,CH, auto),
	 * post_types (array or comma list), density (coarse, normal, fine),
	 * show_current (bool) and label.
	 *
	 * @since 0.5.0
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return string Markup, already escaped; empty without map data.
	 */
	function hej_location_map( array $args = array() ): string {
		return ( new \HejChris\Location\Map\Renderer() )->render( $args );
	}
}

if ( ! function_exists( 'hej_location_schema_place' ) ) {
	/**
	 * Schema.org Place of a post's public location, for contentLocation.
	 *
	 * For SEO plugins and themes other than SEOPress, which HEJ Location
	 * serves itself: HEJ Location prints no JSON-LD of its own. Name, address
	 * (PostalAddress) and geo (GeoCoordinates, at the output precision, none at
	 * precision country) where known; filtered by hej_location_schema_place.
	 *
	 * @since 0.7.0
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, mixed>|null Null if the location is not public or the setting Schema.org is off.
	 */
	function hej_location_schema_place( int $post_id ): ?array {
		return ( new \HejChris\Location\Schema\Schema_Place() )->for_post( $post_id );
	}
}
