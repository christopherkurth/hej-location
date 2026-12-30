<?php
/**
 * Checks the bundled map data (data/map-countries.json) and its decoder.
 *
 * Expected: decoded, the file has the checksum in map-info.json (the bytes
 * the raster of 1.0.3 had), and anything broken gives no map at all, never a
 * shifted one. Prints time and memory. Changes nothing:
 * wp eval-file tests/map-data.php --use-include
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

use HejChris\HejLocation\Map\Map_Data;

defined( 'ABSPATH' ) || exit;

$hejlocation_failed = 0;
$hejlocation_cases  = 0;

$hejlocation_check = static function ( bool $ok, string $label ) use ( &$hejlocation_failed, &$hejlocation_cases ): void {
	++$hejlocation_cases;
	$hejlocation_failed += $ok ? 0 : 1;
	WP_CLI::log( ( $ok ? '  ok    ' : '  FAIL  ' ) . $label );
};

$hejlocation_info    = Map_Data::info();
$hejlocation_indexes = array_keys( $hejlocation_info['countries'] );
$hejlocation_json    = (string) file_get_contents( HEJLOCATION_PATH . 'data/' . $hejlocation_info['file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file of this plugin.

WP_CLI::log( 'Bundled file' );
$hejlocation_check( 'map-countries.json' === $hejlocation_info['file'], 'map-info.json names map-countries.json' );

memory_reset_peak_usage();
$hejlocation_before = memory_get_usage();
$hejlocation_start  = microtime( true );
$hejlocation_raster = Map_Data::decode( $hejlocation_json, $hejlocation_info['width'], $hejlocation_info['height'], $hejlocation_indexes );
$hejlocation_time   = ( microtime( true ) - $hejlocation_start ) * 1000;
$hejlocation_peak   = ( memory_get_peak_usage() - $hejlocation_before ) / MB_IN_BYTES;

$hejlocation_check( hash( 'sha256', $hejlocation_raster ) === $hejlocation_info['sha256'], 'decoded, it has the checksum in map-info.json' );
$hejlocation_check( strlen( $hejlocation_raster ) === $hejlocation_info['width'] * $hejlocation_info['height'], sprintf( '%s cells', number_format( strlen( $hejlocation_raster ) ) ) );
$hejlocation_country = Map_Data::country( Map_Data::country_at( 38.72, -9.14 ) );
$hejlocation_check( 'PT' === ( $hejlocation_country['iso'] ?? '' ), 'Lisbon is in Portugal' );
$hejlocation_check( 0 === Map_Data::country_at( -40.0, -120.0 ), 'the south Pacific is sea' );
WP_CLI::log( sprintf( '        decoded in %.1f ms, %.1f MB at the peak, %.1f MB kept (file %s bytes)', $hejlocation_time, $hejlocation_peak, strlen( $hejlocation_raster ) / MB_IN_BYTES, number_format( strlen( $hejlocation_json ) ) ) );

WP_CLI::log( 'Broken data gives no map' );
$hejlocation_check( "\0\0\1\2" === Map_Data::decode( '[[0,2],[1,1,2,1]]', 2, 2, array( 1, 2 ) ), 'control: a small raster is decoded' );
foreach ( array(
	'empty file'            => '',
	'truncated file'        => '[[0,2],[1,1',
	'not a list'            => '{"a":[0,2],"b":[1,2]}',
	'row missing'           => '[[0,2]]',
	'row too many'          => '[[0,2],[1,2],[0,2]]',
	'row too short'         => '[[0,2],[1,1]]',
	'row too long'          => '[[0,2],[1,3]]',
	'huge length'           => '[[0,2],[1,9000000000]]',
	'value without length'  => '[[0,2],[1,2,1]]',
	'unknown country'       => '[[0,2],[3,2]]',
	'negative value'        => '[[0,2],[-1,2]]',
	'length zero'           => '[[0,2],[1,0,1,2]]',
	'text instead of value' => '[[0,2],["1",2]]',
	'fraction as length'    => '[[0,2],[1,2.0]]',
	'nested too deep'       => '[[0,2],[[1],2]]',
	'row is a number'       => '[[0,2],5]',
) as $hejlocation_label => $hejlocation_case ) {
	$hejlocation_check( '' === Map_Data::decode( $hejlocation_case, 2, 2, array( 1, 2 ) ), $hejlocation_label );
}

if ( $hejlocation_failed > 0 ) {
	WP_CLI::error( "$hejlocation_failed of $hejlocation_cases checks failed." );
}

WP_CLI::success( "All $hejlocation_cases checks passed." );
