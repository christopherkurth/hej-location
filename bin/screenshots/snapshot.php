<?php
/**
 * Prints the network state a screenshot run must not change.
 *
 * Run: wp --url=<main site> eval-file bin/screenshots/snapshot.php --use-include
 *
 * Place tables (CHECKSUM), the plugin's network options, every site's hej_location_* options
 * (hashes), sites, users and the number of tables. bin/screenshots/run.sh diffs two of these.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

global $wpdb;

$hej_location_snap_lines = array();

foreach ( array( 'hej_location_places', 'hej_location_place_names' ) as $hej_location_snap_table ) {
	$hej_location_snap_row     = $wpdb->get_row( 'CHECKSUM TABLE `' . $wpdb->base_prefix . $hej_location_snap_table . '`', ARRAY_N ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Dev script; table name from the prefix and a constant.
	$hej_location_snap_lines[] = 'table ' . $hej_location_snap_table . ' ' . ( is_array( $hej_location_snap_row ) ? (string) $hej_location_snap_row[1] : 'missing' );
}

if ( is_multisite() ) {
	$hej_location_snap_rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, MD5(meta_value) AS h FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s ORDER BY meta_key", '%hej\_location%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $hej_location_snap_rows as $hej_location_snap_row ) {
		// Opening the tab "Place database" refreshes the expired size cache (same value, new
		// expiry): the value is compared, its timeout is not.
		if ( str_starts_with( $hej_location_snap_row->meta_key, '_site_transient_timeout_' ) ) {
			continue;
		}
		$hej_location_snap_lines[] = 'network ' . $hej_location_snap_row->meta_key . ' ' . $hej_location_snap_row->h;
	}

	foreach ( get_sites( array( 'number' => 0 ) ) as $hej_location_snap_site ) {
		$hej_location_snap_lines[] = 'site ' . $hej_location_snap_site->blog_id . ' ' . $hej_location_snap_site->path;
		$hej_location_snap_options = $wpdb->get_blog_prefix( (int) $hej_location_snap_site->blog_id ) . 'options';
		$hej_location_snap_rows    = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, MD5(option_value) AS h FROM `{$hej_location_snap_options}` WHERE option_name LIKE %s ORDER BY option_name", '%hej\_location%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from the prefix.
		foreach ( $hej_location_snap_rows as $hej_location_snap_row ) {
			$hej_location_snap_lines[] = 'option ' . $hej_location_snap_site->blog_id . ' ' . $hej_location_snap_row->option_name . ' ' . $hej_location_snap_row->h;
		}
	}
}

$hej_location_snap_lines[] = 'users ' . implode( ',', $wpdb->get_col( "SELECT user_login FROM {$wpdb->users} ORDER BY ID" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$hej_location_snap_lines[] = 'tables ' . (string) $wpdb->get_var( 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

echo implode( "\n", $hej_location_snap_lines ), "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output.
