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
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

use HejChris\HejLocation\Admin\Stats_Section;
use HejChris\HejLocation\Map\Renderer;
use HejChris\HejLocation\Stats\Statistics;
use HejChris\HejLocation\Settings\Settings;
use HejChris\HejLocation\Settings\Settings_Page;

defined( 'ABSPATH' ) || exit;

wp_set_current_user( 1 );

$hejlocation_failed = 0;
$hejlocation_cases  = 0;
$hejlocation_base   = Settings_Page::url( 'stats' );
$hejlocation_rows   = ( new Statistics( new Settings() ) )->data()['rows'];

/**
 * The land paths of a map's markup.
 *
 * @param string $html Markup.
 * @return string
 */
$hejlocation_land = static fn( string $html ): string => preg_match_all( '/<path class="hej-location-map__land[^"]*" d="[^"]*"/', $html, $m ) ? implode( '', $m[0] ) : '';

// Query value of region => view it must show.
$hejlocation_regions = array(
	null     => 'auto',
	'auto'   => 'auto',
	'europe' => 'europe',
	'world'  => 'world',
	'mars'   => 'auto',
);

// Query value of borders => state it must show.
$hejlocation_borders = array(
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
$hejlocation_expect = static fn( string $base, string $view, bool $borders ): string => $base . ( 'auto' !== $view ? '&region=' . $view : '' ) . ( $borders ? '' : '&borders=0' );

foreach ( $hejlocation_regions as $hejlocation_region => $hejlocation_view ) {
	foreach ( $hejlocation_borders as $hejlocation_border => $hejlocation_on ) {
		++$hejlocation_cases;
		$_GET = array(
			'page' => 'hej-location',
			'tab'  => 'stats',
		);
		if ( '' !== (string) $hejlocation_region ) {
			$_GET['region'] = (string) $hejlocation_region;
		}
		if ( '' !== (string) $hejlocation_border ) {
			$_GET['borders'] = (string) $hejlocation_border;
		}

		ob_start();
		( new Stats_Section( new Settings() ) )->render();
		$hejlocation_html = (string) ob_get_clean();

		// Every switcher link: href, aria-pressed, text.
		preg_match_all( '/<a\s+href="([^"]*)"\s+class="([^"]*)"\s+role="button"\s+aria-pressed="(true|false)"\s*>([^<]*)</', $hejlocation_html, $hejlocation_m, PREG_SET_ORDER );

		$hejlocation_errors = array();
		$hejlocation_found  = array();
		foreach ( $hejlocation_m as [ , $hejlocation_href, $hejlocation_class, $hejlocation_pressed, $hejlocation_text ] ) {
			$hejlocation_href = html_entity_decode( $hejlocation_href );
			if ( str_contains( $hejlocation_class, 'hej-location-stats__toggle' ) ) {
				$hejlocation_found['toggle'] = true;
				$hejlocation_want            = $hejlocation_expect( $hejlocation_base, $hejlocation_view, ! $hejlocation_on );
				if ( $hejlocation_href !== $hejlocation_want ) {
					$hejlocation_errors[] = "toggle → $hejlocation_href, expected $hejlocation_want";
				}
				if ( ( $hejlocation_on ? 'true' : 'false' ) !== $hejlocation_pressed ) {
					$hejlocation_errors[] = "toggle aria-pressed=$hejlocation_pressed";
				}
				if ( str_contains( $hejlocation_class, 'button-primary' ) ) {
					$hejlocation_errors[] = 'toggle is a primary button';
				}
				continue;
			}
			$hejlocation_target = 'auto';
			if ( preg_match( '/[?&]region=([a-z]+)/', $hejlocation_href, $hejlocation_r ) ) {
				$hejlocation_target = $hejlocation_r[1];
			}
			$hejlocation_found[ $hejlocation_target ] = true;
			$hejlocation_want                         = $hejlocation_expect( $hejlocation_base, $hejlocation_target, $hejlocation_on );
			if ( $hejlocation_href !== $hejlocation_want ) {
				$hejlocation_errors[] = trim( $hejlocation_text ) . " → $hejlocation_href, expected $hejlocation_want";
			}
			if ( ( $hejlocation_target === $hejlocation_view ? 'true' : 'false' ) !== $hejlocation_pressed ) {
				$hejlocation_errors[] = trim( $hejlocation_text ) . " aria-pressed=$hejlocation_pressed";
			}
		}
		foreach ( array( 'auto', 'europe', 'world', 'toggle' ) as $hejlocation_need ) {
			if ( ! isset( $hejlocation_found[ $hejlocation_need ] ) ) {
				$hejlocation_errors[] = "link $hejlocation_need missing";
			}
		}

		// The map is the admin map of that frame with that state, and differs from the other state.
		$hejlocation_map   = static fn( bool $borders ): string => $hejlocation_land(
			( new Renderer() )->render_admin(
				array(
					'region'  => Stats_Section::VIEWS[ $hejlocation_view ],
					'density' => 'normal',
					'borders' => $borders,
				),
				$hejlocation_rows
			)
		);
		$hejlocation_drawn = $hejlocation_land( $hejlocation_html );
		if ( $hejlocation_drawn !== $hejlocation_map( $hejlocation_on ) || $hejlocation_drawn === $hejlocation_map( ! $hejlocation_on ) ) {
			$hejlocation_errors[] = 'map not drawn with borders ' . ( $hejlocation_on ? 'on' : 'off' );
		}

		$hejlocation_label = sprintf( 'region=%-6s borders=%-4s → %-6s %s', '' === (string) $hejlocation_region ? '–' : $hejlocation_region, '' === (string) $hejlocation_border ? '–' : $hejlocation_border, $hejlocation_view, $hejlocation_on ? 'on' : 'off' );
		if ( array() === $hejlocation_errors ) {
			WP_CLI::log( '  ok    ' . $hejlocation_label );
		} else {
			++$hejlocation_failed;
			WP_CLI::log( '  FAIL  ' . $hejlocation_label . ': ' . implode( '; ', $hejlocation_errors ) );
		}
	}
}

if ( $hejlocation_failed > 0 ) {
	WP_CLI::error( "$hejlocation_failed of $hejlocation_cases combinations failed." );
}

WP_CLI::success( "All $hejlocation_cases combinations give the expected links." );
