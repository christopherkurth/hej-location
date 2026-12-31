<?php
/**
 * WP-CLI: wp hej-location map.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Cli;

use HejChris\HejLocation\Cleanup\Caches;
use HejChris\HejLocation\Location\Precision;
use HejChris\HejLocation\Map\Map_Data;
use HejChris\HejLocation\Map\Points;
use HejChris\HejLocation\Map\Region;
use HejChris\HejLocation\Map\Renderer;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the dot map and shows its figures (use --url for the site).
 */
final class Map_Command {

	/**
	 * Renders a map.
	 *
	 * ## OPTIONS
	 *
	 * [--region=<region>]
	 * : world, auto, continent:EU or country:DE,AT,CH.
	 * ---
	 * default: world
	 * ---
	 *
	 * [--density=<density>]
	 * : Dot density.
	 * ---
	 * default: normal
	 * options:
	 *   - coarse
	 *   - normal
	 *   - fine
	 * ---
	 *
	 * [--post_types=<types>]
	 * : Comma-separated post types (default: all enabled).
	 *
	 * [--show_current]
	 * : Mark the current location.
	 *
	 * [--label=<label>]
	 * : Title of the map.
	 *
	 * [--legend]
	 * : Show the legend below the map.
	 *
	 * [--[no-]borders]
	 * : Draw country borders (default): a gap of one dot where dots are at most 30 km apart, else
	 * darker dots along the border (filter hejlocation_map_border_style). --no-borders draws without.
	 *
	 * [--land=<color>]
	 * : Land colour (hex, rgb(), hsl(), var(--name)).
	 *
	 * [--accent=<color>]
	 * : Accent colour; the four dot levels are derived from it.
	 *
	 * [--current_color=<color>]
	 * : Colour of the current location.
	 *
	 * [--output=<file>]
	 * : Also write the map into a file: *.svg gets the SVG element alone,
	 * *.html a page with the plugin stylesheet and script to try it out.
	 *
	 * [--[no-]cache]
	 * : Use the cache (default). --no-cache builds again without reading or writing it.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hej-location map render --region=continent:EU --output=/tmp/europe.svg
	 *
	 * @param string[]                   $args       Positional arguments.
	 * @param array<string, string|bool> $assoc_args Named arguments.
	 * @return void
	 */
	public function render( array $args, array $assoc_args ): void {
		unset( $args );

		if ( ! Map_Data::is_available() ) {
			WP_CLI::error( 'The map data in data/ is missing. Run composer build-map.' );
		}

		$region = (string) ( $assoc_args['region'] ?? 'world' );
		if ( null === Region::parse( $region ) ) {
			WP_CLI::error( "Unknown region: $region" );
		}

		$renderer = new Renderer();
		$params   = $renderer->args(
			array(
				'region'        => $region,
				'density'       => $assoc_args['density'] ?? 'normal',
				'post_types'    => $assoc_args['post_types'] ?? '',
				'show_current'  => ! empty( $assoc_args['show_current'] ),
				'label'         => $assoc_args['label'] ?? '',
				'legend'        => ! empty( $assoc_args['legend'] ),
				'borders'       => false !== ( $assoc_args['borders'] ?? true ),
				'land'          => $assoc_args['land'] ?? '',
				'accent'        => $assoc_args['accent'] ?? '',
				'current_color' => $assoc_args['current_color'] ?? '',
			)
		);

		$start = microtime( true );

		if ( false === ( $assoc_args['cache'] ?? true ) ) {
			$result        = $renderer->build( $params, $params['show_current'] ? $renderer->marker() : null );
			$result['hit'] = false;
		} else {
			$result = $renderer->cached( $params );
		}

		$time = microtime( true ) - $start;

		if ( '' === $result['svg'] ) {
			WP_CLI::error( 'Nothing rendered.' );
		}

		$stats = $result['stats'];

		WP_CLI\Utils\format_items(
			'table',
			array(
				array(
					'region'       => $params['region'],
					'density'      => $params['density'],
					'bytes'        => $stats['bytes'],
					'grid nodes'   => $stats['nodes'],
					'borders'      => $stats['border_style'],
					'land dots'    => $stats['land'],
					'border gaps'  => $stats['gaps'],
					'border dots'  => $stats['border'],
					'highlighted'  => $stats['highlighted'],
					'posts'        => $stats['posts'],
					'country only' => $stats['country_only'],
					'current'      => $stats['current'] ? 'yes' : 'no',
					'cache'        => $result['hit'] ? 'hit' : 'built',
					'ms'           => (int) round( $time * 1000 ),
				),
			),
			array( 'region', 'density', 'borders', 'bytes', 'grid nodes', 'land dots', 'border gaps', 'border dots', 'highlighted', 'posts', 'country only', 'current', 'cache', 'ms' )
		);

		if ( isset( $assoc_args['output'] ) && is_string( $assoc_args['output'] ) && '' !== $assoc_args['output'] ) {
			$figure = str_replace( '__HEJLOCATION_MAP_UID__', 'hej-location-map-1', $result['svg'] );
			$markup = str_ends_with( strtolower( $assoc_args['output'] ), '.svg' ) ? $this->svg_only( $figure ) : $this->standalone( $figure );

			if ( false === file_put_contents( $assoc_args['output'], $markup ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- CLI output file chosen by the user.
				WP_CLI::error( 'Cannot write ' . $assoc_args['output'] );
			}

			WP_CLI::success( sprintf( 'Written to %s (%s bytes; the SVG element %s bytes).', $assoc_args['output'], number_format( strlen( $markup ) ), number_format( strlen( $this->svg_only( $figure ) ) ) ) );
		}
	}

	/**
	 * Shows the figures of the map data of this site.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hej-location map stats --url=example.com/de/
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function stats( array $args, array $assoc_args ): void {
		unset( $args, $assoc_args );

		$cached = Points::is_cached();
		$start  = microtime( true );
		$rows   = ( new Points() )->rows();
		$time   = microtime( true ) - $start;

		$posts   = 0;
		$country = 0;
		foreach ( $rows as $row ) {
			$posts += $row['count'];
			if ( Precision::COUNTRY->value === $row['precision'] ) {
				$country += $row['count'];
			}
		}

		$renderer = new Renderer();
		$maps     = array();
		foreach ( array( 'world', 'auto' ) as $region ) {
			$key    = $renderer->cache_key( $renderer->args( array( 'region' => $region ) ) );
			$stored = get_transient( $key );
			$maps[] = $region . ': ' . ( is_array( $stored ) ? ( ( $stored['map_rev'] ?? 0 ) === Points::revision() ? 'current' : 'outdated' ) : 'none' );
		}

		$info  = Map_Data::info();
		$items = array(
			'revision'        => (string) Points::revision(),
			'locations cache' => $cached ? 'current' : 'rebuilt now',
			'location groups' => (string) count( $rows ),
			'posts'           => (string) $posts,
			'country only'    => (string) $country,
			'query ms'        => (string) (int) round( $time * 1000 ),
			'map cache'       => implode( ', ', $maps ),
			'map data'        => sprintf( 'Natural Earth %s, %d x %d at %s°, %d countries', $info['version'], $info['width'], $info['height'], $info['resolution'], count( $info['countries'] ) ),
			'map file bytes'  => (string) ( is_readable( HEJLOCATION_PATH . 'data/' . $info['file'] ) ? (int) filesize( HEJLOCATION_PATH . 'data/' . $info['file'] ) : 0 ),
		);

		$list = array();
		foreach ( $items as $field => $value ) {
			$list[] = array(
				'field' => $field,
				'value' => $value,
			);
		}

		WP_CLI\Utils\format_items( 'table', $list, array( 'field', 'value' ) );
	}

	/**
	 * Raises the map revision and deletes the map caches, so every map is built again.
	 *
	 * `wp hej-location cleanup caches` also resets the place parts and names.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hej-location map flush
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function flush( array $args, array $assoc_args ): void {
		unset( $args, $assoc_args );

		Points::invalidate();
		Caches::delete_map_caches();
		WP_CLI::success( 'Map revision is now ' . Points::revision() . '.' );
	}

	/**
	 * Wraps the markup in a page that shows it like the front end (with the
	 * plugin stylesheet inlined), so the file can be opened in a browser.
	 *
	 * @param string $markup Map markup.
	 * @return string
	 */
	private function standalone( string $markup ): string {
		$css = file_get_contents( HEJLOCATION_PATH . 'assets/css/map.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of this plugin.
		$js  = file_get_contents( HEJLOCATION_PATH . 'assets/js/map.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of this plugin.

		return "<!DOCTYPE html>\n<html lang=\"" . esc_attr( str_replace( '_', '-', get_locale() ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>HEJ Location map</title>'
			. '<style>body{font-family:system-ui,sans-serif;max-width:960px;margin:2rem auto;padding:0 1rem}' . ( is_string( $css ) ? $css : '' ) . '</style></head><body>'
			. $markup
			. '<script>' . ( is_string( $js ) ? $js : '' ) . "</script></body></html>\n";
	}

	/**
	 * The <svg> element of a page.
	 *
	 * @param string $markup Markup.
	 * @return string
	 */
	private function svg_only( string $markup ): string {
		$start = strpos( $markup, '<svg' );
		$end   = strpos( $markup, '</svg>' );

		return false === $start || false === $end ? '' : substr( $markup, $start, $end + 6 - $start );
	}
}
