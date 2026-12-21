<?php
/**
 * Uninstall routine.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Uninstall;

use HejChris\Location\Meta\Meta_Registry;
use HejChris\Location\Plugin;
use HejChris\Location\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Removes the plugin's data when it is deleted.
 *
 * Per site, always: the settings and the version option.
 * Per site, only if "delete_data" is set there: all location meta.
 * The Geodata fields (geo_*) are shared with other plugins, so they are only
 * removed from posts that also have _hej_location_exact.
 *
 * Network-wide data (the location database of a later stage) goes into
 * uninstall_network(), which runs once after all sites.
 */
final class Uninstaller {

	/**
	 * Runs the uninstall for every site.
	 *
	 * @return void
	 */
	public static function run(): void {
		if ( is_multisite() ) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);

			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::uninstall_site();
				restore_current_blog();
			}
		} else {
			self::uninstall_site();
		}

		self::uninstall_network();
	}

	/**
	 * Removes the data of the current site.
	 *
	 * @return void
	 */
	private static function uninstall_site(): void {
		// Read the choice before the option is gone. Read raw, without the
		// default settings filter: no other plugin code should decide this.
		$stored      = get_option( Settings::OPTION, array() );
		$delete_data = is_array( $stored ) && ! empty( $stored['delete_data'] );

		if ( $delete_data ) {
			self::delete_post_meta();
		}

		delete_option( Settings::OPTION );
		delete_option( Plugin::VERSION_OPTION );
	}

	/**
	 * Deletes the location meta of all posts on the current site.
	 *
	 * Direct queries: delete_post_meta_by_key() cannot limit geo_* to posts
	 * with a HEJ Location location, and looping over every post would be slow
	 * on large sites.
	 *
	 * @return void
	 */
	private static function delete_post_meta(): void {
		global $wpdb;

		$geo_keys     = Meta_Registry::geo_keys();
		$placeholders = implode( ', ', array_fill( 0, count( $geo_keys ), '%s' ) );

		// 1. geo_* only where _hej_location_exact exists, so Geodata of other
		// plugins (e.g. HEJ Microblog) stays. A self-join, because MySQL does
		// not allow a subquery on the table a DELETE removes rows from.
		// Must run before step 2, which removes the _hej_location_exact marker.
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $placeholders holds one %s per key, filled by the spread arguments.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time bulk delete on uninstall; caches are flushed below.
			$wpdb->prepare(
				"DELETE geo FROM {$wpdb->postmeta} AS geo
				INNER JOIN {$wpdb->postmeta} AS marker
					ON marker.post_id = geo.post_id AND marker.meta_key = %s
				WHERE geo.meta_key IN ( {$placeholders} )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from $wpdb and generated placeholders only.
				Meta_Registry::EXACT,
				...$geo_keys
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		// 2. All keys of this plugin.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time bulk delete on uninstall; caches are flushed below.
			$wpdb->prepare(
				"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
				$wpdb->esc_like( Meta_Registry::OWN_PREFIX ) . '%'
			)
		);

		// The rows were removed behind the meta API's back.
		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( 'post_meta' );
		} else {
			wp_cache_flush();
		}
	}

	/**
	 * Removes network-wide data.
	 *
	 * Nothing yet in 0.1.0. The network-wide location database of a later
	 * stage is dropped here, once, after all sites.
	 *
	 * @return void
	 */
	private static function uninstall_network(): void {
		/**
		 * Fires after the per-site data was removed on uninstall.
		 *
		 * @since 0.1.0
		 */
		do_action( 'hej_location/uninstalled' );
	}
}
