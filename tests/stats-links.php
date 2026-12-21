<?php
/**
 * Checks the links of the statistics map: frame (Automatic, Europe, World)
 * and the toggle "Show country borders", for every combination of region
 * and borders in the query (also missing and invalid values).
 *
 * Expected: borders=0 means off, anything else (missing, 1, junk) on; frame
 * links keep the borders state, the toggle keeps the frame and sets the
 * opposite; aria-pressed matches; the map is drawn with that state.
 *
 * Renders the tab as user 1 (manage_options). Run on a site with:
 * wp eval-file tests/stats-links.php --use-include
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

use HejChris\Location\Admin\Stats_Section;
use HejChris\Location\Map\Renderer;
use HejChris\Location\Stats\Statistics;
use HejChris\Location\Settings\Settings;
use HejChris\Location\Settings\Settings_Page;

defined( 'ABSPATH' ) || exit;

wp_set_current_user( 1 );

$hej_location_failed = 0;
$hej_location_cases  = 0;
$hej_location_base   = Settings_Page::url( 'stats' );
$hej_location_rows   = ( new Statistics( new Settings() ) )->data()['rows'];

/**
 * The land paths of a map's markup.
 *
 * @param string $html Markup.
 * @return string
 */
$hej_location_land = static fn( string $html ): string => preg_match_all( '/<path class="hej-location-map__land[^"]*" d="[^"]*"/', $html, $m ) ? implode( '', $m[0] ) : '';

// Query value of region => view it must show.
$hej_location_regions = array(
	null     => 'auto',
	'auto'   => 'auto',
	'europe' => 'europe',
	'world'  => 'world',
	'mars'   => 'auto',
);

// Query value of borders => state it must show.
$hej_location_borders = array(
	null  => true,
	'1'   => true,
	'0'   => false,
	'yes' => true,
);

/**
 * Expected link: frame and borders as plain query arguments.
 *
 * @param string $base    Tab URL.
 * @param string $view    View.
 * @param bool   $borders Borders on.
 * @return string
 */
$hej_location_expect = static fn( string $base, string $view, bool $borders ): string => $base . ( 'auto' !== $view ? '&region=' . $view : '' ) . ( $borders ? '' : '&borders=0' );

foreach ( $hej_location_regions as $hej_location_region => $hej_location_view ) {
	foreach ( $hej_location_borders as $hej_location_border => $hej_location_on ) {
		++$hej_location_cases;
		$_GET = array(
			'page' => 'hej-location',
			'tab'  => 'stats',
		);
		if ( '' !== (string) $hej_location_region ) {
			$_GET['region'] = (string) $hej_location_region;
		}
		if ( '' !== (string) $hej_location_border ) {
			$_GET['borders'] = (string) $hej_location_border;
		}

		ob_start();
		( new Stats_Section( new Settings() ) )->render();
		$hej_location_html = (string) ob_get_clean();

		// Every switcher link: href, aria-pressed, text.
		preg_match_all( '/<a\s+href="([^"]*)"\s+class="([^"]*)"\s+role="button"\s+aria-pressed="(true|false)"\s*>([^<]*)</', $hej_location_html, $hej_location_m, PREG_SET_ORDER );

		$hej_location_errors = array();
		$hej_location_found  = array();
		foreach ( $hej_location_m as [ , $hej_location_href, $hej_location_class, $hej_location_pressed, $hej_location_text ] ) {
			$hej_location_href = html_entity_decode( $hej_location_href );
			if ( str_contains( $hej_location_class, 'hej-location-stats__toggle' ) ) {
				$hej_location_found['toggle'] = true;
				$hej_location_want            = $hej_location_expect( $hej_location_base, $hej_location_view, ! $hej_location_on );
				if ( $hej_location_href !== $hej_location_want ) {
					$hej_location_errors[] = "toggle → $hej_location_href, expected $hej_location_want";
				}
				if ( ( $hej_location_on ? 'true' : 'false' ) !== $hej_location_pressed ) {
					$hej_location_errors[] = "toggle aria-pressed=$hej_location_pressed";
				}
				if ( str_contains( $hej_location_class, 'button-primary' ) ) {
					$hej_location_errors[] = 'toggle is a primary button';
				}
				continue;
			}
			$hej_location_target = 'auto';
			if ( preg_match( '/[?&]region=([a-z]+)/', $hej_location_href, $hej_location_r ) ) {
				$hej_location_target = $hej_location_r[1];
			}
			$hej_location_found[ $hej_location_target ] = true;
			$hej_location_want                          = $hej_location_expect( $hej_location_base, $hej_location_target, $hej_location_on );
			if ( $hej_location_href !== $hej_location_want ) {
				$hej_location_errors[] = trim( $hej_location_text ) . " → $hej_location_href, expected $hej_location_want";
			}
			if ( ( $hej_location_target === $hej_location_view ? 'true' : 'false' ) !== $hej_location_pressed ) {
				$hej_location_errors[] = trim( $hej_location_text ) . " aria-pressed=$hej_location_pressed";
			}
		}
		foreach ( array( 'auto', 'europe', 'world', 'toggle' ) as $hej_location_need ) {
			if ( ! isset( $hej_location_found[ $hej_location_need ] ) ) {
				$hej_location_errors[] = "link $hej_location_need missing";
			}
		}

		// The map is the admin map of that frame with that state, and differs from the other state.
		$hej_location_map   = static fn( bool $borders ): string => $hej_location_land(
			( new Renderer() )->render_admin(
				array(
					'region'  => Stats_Section::VIEWS[ $hej_location_view ],
					'density' => 'normal',
					'borders' => $borders,
				),
				$hej_location_rows
			)
		);
		$hej_location_drawn = $hej_location_land( $hej_location_html );
		if ( $hej_location_drawn !== $hej_location_map( $hej_location_on ) || $hej_location_drawn === $hej_location_map( ! $hej_location_on ) ) {
			$hej_location_errors[] = 'map not drawn with borders ' . ( $hej_location_on ? 'on' : 'off' );
		}

		$hej_location_label = sprintf( 'region=%-6s borders=%-4s → %-6s %s', '' === (string) $hej_location_region ? '–' : $hej_location_region, '' === (string) $hej_location_border ? '–' : $hej_location_border, $hej_location_view, $hej_location_on ? 'on' : 'off' );
		if ( array() === $hej_location_errors ) {
			WP_CLI::log( '  ok    ' . $hej_location_label );
		} else {
			++$hej_location_failed;
			WP_CLI::log( '  FAIL  ' . $hej_location_label . ': ' . implode( '; ', $hej_location_errors ) );
		}
	}
}

if ( $hej_location_failed > 0 ) {
	WP_CLI::error( "$hej_location_failed of $hej_location_cases combinations failed." );
}

WP_CLI::success( "All $hej_location_cases combinations give the expected links." );
