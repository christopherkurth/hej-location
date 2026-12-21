<?php
/**
 * Parses the microformats of the block "Post location" with php-mf2.
 *
 * Needs the dev dependencies (composer install). Run on a site with:
 * wp eval-file tests/microformats.php [<post-id>…] --use-include
 *
 * Without IDs it checks post 27063 of Site 2. For every post the h-adr found
 * by php-mf2 inside an h-entry must match Public_Location's package exactly;
 * a post without package must render no microformats. Further cases reduce
 * the package through hej_location/public_location (region, country,
 * private) and so check the markup without writing anything.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

use HejChris\Location\Location\Post_Renderer;
use HejChris\Location\Location\Public_Location;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

$hej_location_ids = array_values( array_filter( array_map( 'absint', isset( $args ) && is_array( $args ) ? $args : array() ) ) );

if ( array() === $hej_location_ids ) {
	$hej_location_ids = array( 27063 );
}

/**
 * Renders the block for a post inside an h-entry and returns the first
 * location of the entry as php-mf2 sees it.
 *
 * @param int $post_id Post ID.
 * @return array{markup: string, location: array<string, mixed>|string|null}
 */
function hej_location_test_parse( int $post_id ): array {
	Public_Location::flush();

	$markup = ( new Post_Renderer() )->render( array( 'post_id' => $post_id ) );
	$html   = '<div class="h-entry"><p class="p-name">Test</p>' . $markup . '</div>';
	$parsed = Mf2\parse( $html, 'https://example.org/' );
	$entry  = $parsed['items'][0] ?? array();

	return array(
		'markup'   => $markup,
		'location' => $entry['properties']['location'][0] ?? null,
	);
}

/**
 * Differences between the parsed location and the package.
 *
 * @param array<string, mixed>|string|null $location Parsed location.
 * @param array<string, mixed>|null        $package  Package.
 * @return string[]
 */
function hej_location_test_diff( $location, ?array $package ): array {
	if ( null === $package ) {
		return null === $location ? array() : array( 'location found without a public package' );
	}

	if ( ! is_array( $location ) || array( 'h-adr' ) !== ( $location['type'] ?? null ) ) {
		return array( 'no h-adr location' );
	}

	$props = $location['properties'] ?? array();
	$diffs = array();
	$map   = array(
		'name'      => 'name',
		'place'     => 'locality',
		'region'    => 'region',
		'country'   => 'country-name',
		'latitude'  => 'latitude',
		'longitude' => 'longitude',
	);

	foreach ( $map as $field => $property ) {
		$expected = $package[ $field ];
		$actual   = $props[ $property ][0] ?? null;

		if ( is_float( $expected ) ) {
			$ok = is_string( $actual ) && is_numeric( $actual ) && abs( (float) $actual - $expected ) < 1e-9;
		} else {
			$ok = $expected === $actual;
		}

		if ( ! $ok ) {
			$diffs[] = sprintf( '%s: expected %s, got %s', $property, wp_json_encode( $expected ), wp_json_encode( $actual ) );
		}
	}

	foreach ( array_keys( $props ) as $property ) {
		if ( ! in_array( $property, $map, true ) ) {
			$diffs[] = 'unexpected property ' . $property;
		}
	}

	return $diffs;
}

// Reductions applied through the public filter: name => fields set to null (or null for "private").
$hej_location_reductions = array(
	'as stored' => array(),
	'region'    => array( 'place', 'latitude', 'longitude' ),
	'country'   => array( 'place', 'region', 'latitude', 'longitude' ),
	'private'   => null,
);

$hej_location_failed = 0;
$hej_location_count  = 0;

foreach ( $hej_location_ids as $hej_location_id ) {
	foreach ( $hej_location_reductions as $hej_location_case => $hej_location_fields ) {
		$hej_location_filter = static function ( $package ) use ( $hej_location_fields ) {
			if ( null === $hej_location_fields || ! is_array( $package ) ) {
				return null;
			}

			foreach ( $hej_location_fields as $field ) {
				$package[ $field ] = null;
			}

			return $package;
		};

		add_filter( 'hej_location/public_location', $hej_location_filter );
		Public_Location::flush();
		$hej_location_package = ( new Public_Location() )->for_post( $hej_location_id );
		$hej_location_result  = hej_location_test_parse( $hej_location_id );
		remove_filter( 'hej_location/public_location', $hej_location_filter );

		$hej_location_diffs = hej_location_test_diff( $hej_location_result['location'], $hej_location_package );

		// The coordinates must never be visible text.
		if ( '' !== $hej_location_result['markup'] && 1 === preg_match( '/>[^<]*\d+\.\d+[^<]*</', $hej_location_result['markup'] ) ) {
			$hej_location_diffs[] = 'a coordinate is visible text';
		}

		++$hej_location_count;

		if ( array() !== $hej_location_diffs ) {
			++$hej_location_failed;
		}

		WP_CLI::log(
			sprintf(
				'%s #%d %-9s %s',
				array() === $hej_location_diffs ? 'OK  ' : 'FAIL',
				$hej_location_id,
				$hej_location_case,
				array() === $hej_location_diffs ? wp_json_encode( $hej_location_result['location']['properties'] ?? null, JSON_UNESCAPED_UNICODE ) : implode( '; ', $hej_location_diffs )
			)
		);
	}
}

Public_Location::flush();

if ( $hej_location_failed > 0 ) {
	WP_CLI::error( sprintf( '%d of %d cases failed.', $hej_location_failed, $hej_location_count ) );
}

WP_CLI::success( sprintf( 'All %d cases passed.', $hej_location_count ) );
