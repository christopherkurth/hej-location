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
