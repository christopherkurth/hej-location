<?php
/**
 * Prints the network state a screenshot run must not change.
 *
 * Run: wp --url=<main site> eval-file bin/screenshots/snapshot.php --use-include
 *
 * Place tables (CHECKSUM), the plugin's network options, every site's hejlocation_* options
 * (hashes), sites, users and the number of tables. bin/screenshots/run.sh diffs two of these.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

global $wpdb;

$hejlocation_snap_lines = array();

foreach ( array( 'hejlocation_places', 'hejlocation_place_names' ) as $hejlocation_snap_table ) {
	$hejlocation_snap_row     = $wpdb->get_row( 'CHECKSUM TABLE `' . $wpdb->base_prefix . $hejlocation_snap_table . '`', ARRAY_N ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Dev script; table name from the prefix and a constant.
	$hejlocation_snap_lines[] = 'table ' . $hejlocation_snap_table . ' ' . ( is_array( $hejlocation_snap_row ) ? (string) $hejlocation_snap_row[1] : 'missing' );
}

if ( is_multisite() ) {
	$hejlocation_snap_rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, MD5(meta_value) AS h FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s ORDER BY meta_key", '%hej\_location%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $hejlocation_snap_rows as $hejlocation_snap_row ) {
		// Opening the tab "Place database" refreshes the expired size cache (same value, new
		// expiry): the value is compared, its timeout is not.
		if ( str_starts_with( $hejlocation_snap_row->meta_key, '_site_transient_timeout_' ) ) {
			continue;
		}
		$hejlocation_snap_lines[] = 'network ' . $hejlocation_snap_row->meta_key . ' ' . $hejlocation_snap_row->h;
	}

	foreach ( get_sites( array( 'number' => 0 ) ) as $hejlocation_snap_site ) {
		$hejlocation_snap_lines[] = 'site ' . $hejlocation_snap_site->blog_id . ' ' . $hejlocation_snap_site->path;
		$hejlocation_snap_options = $wpdb->get_blog_prefix( (int) $hejlocation_snap_site->blog_id ) . 'options';
		$hejlocation_snap_rows    = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, MD5(option_value) AS h FROM `{$hejlocation_snap_options}` WHERE option_name LIKE %s ORDER BY option_name", '%hej\_location%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from the prefix.
		foreach ( $hejlocation_snap_rows as $hejlocation_snap_row ) {
			$hejlocation_snap_lines[] = 'option ' . $hejlocation_snap_site->blog_id . ' ' . $hejlocation_snap_row->option_name . ' ' . $hejlocation_snap_row->h;
		}
	}
}

$hejlocation_snap_lines[] = 'users ' . implode( ',', $wpdb->get_col( "SELECT user_login FROM {$wpdb->users} ORDER BY ID" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$hejlocation_snap_lines[] = 'tables ' . (string) $wpdb->get_var( 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

echo implode( "\n", $hejlocation_snap_lines ), "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output.
