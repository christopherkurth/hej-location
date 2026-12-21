<?php
/**
 * Uninstall routine.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Uninstall;

use HejChris\Location\Admin\Database_Notice;
use HejChris\Location\Current\Resolver;
use HejChris\Location\Current\Store;
use HejChris\Location\Database\Import_Job;
use HejChris\Location\Database\Schema;
use HejChris\Location\Database\Status;
use HejChris\Location\Database\Temp_Dir;
use HejChris\Location\Jobs\Job_Runner;
use HejChris\Location\Map\Grid;
use HejChris\Location\Map\Points;
use HejChris\Location\Map\Renderer as Map_Renderer;
use HejChris\Location\Meta\Meta_Registry;
use HejChris\Location\Names\Recalculate_Job;
use HejChris\Location\Plugin;
use HejChris\Location\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Removes the plugin's data when it is deleted.
 *
 * Per site, always: the settings, the version option, the current location
 * and its cached name, the map revision and the map caches.
 * Per site, always: the GPS cache of attachments (_hej_location_gps), which
 * is only a copy of what the image files hold.
 * Per site, only if "delete_data" is set there: all location meta.
 * The Geodata fields (geo_*) are shared with other plugins, so they are only
 * removed from posts that also have _hej_location_exact.
 *
 * Network-wide, always, once after all sites: the place database (tables,
 * status, job state, temporary folder). It is only a lookup copy of
 * GeoNames, not user data, so delete_data does not apply to it.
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

		delete_post_meta_by_key( Meta_Registry::ATTACHMENT_GPS );

		delete_option( Settings::OPTION );
		delete_option( Plugin::VERSION_OPTION );
		delete_option( Store::OPTION );
		delete_transient( Resolver::CACHE );
		self::delete_map_caches();
		delete_option( Recalculate_Job::DONE_OPTION );
		delete_option( Job_Runner::STATE_PREFIX . Recalculate_Job::ID );
		delete_transient( Job_Runner::LOCK_PREFIX . Recalculate_Job::ID );
	}

	/**
	 * Deletes the map revision and caches of the current site.
	 *
	 * The rendered maps are one transient per parameter set, so their names
	 * are not known here; they are found by prefix. With a persistent object
	 * cache the transients live there and expire by themselves.
	 *
	 * @return void
	 */
	private static function delete_map_caches(): void {
		global $wpdb;

		delete_option( Points::REVISION_OPTION );
		delete_transient( Points::CACHE );

		$names = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time lookup on uninstall.
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( '_transient_' . Map_Renderer::CACHE_PREFIX ) . '%'
			)
		);

		foreach ( $names as $name ) {
			delete_transient( substr( (string) $name, strlen( '_transient_' ) ) );
		}

		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( Grid::CACHE_GROUP );
		}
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
	 * Removes network-wide data: the place database and its leftovers.
	 *
	 * @return void
	 */
	private static function uninstall_network(): void {
		// The folder before the tables: Temp_Dir needs the main site's
		// uploads path, which does not depend on anything removed here.
		Temp_Dir::remove();
		Schema::drop_all();
		Status::delete();
		delete_site_option( Job_Runner::STATE_PREFIX . Import_Job::ID );
		delete_site_transient( Job_Runner::LOCK_PREFIX . Import_Job::ID );
		delete_site_transient( 'hej_location_db_upgrade_lock' );
		delete_site_transient( Schema::SIZE_CACHE );

		// User meta is network-wide, so once here and not per site.
		delete_metadata( 'user', 0, Database_Notice::USER_META, '', true );

		/**
		 * Fires after the per-site data was removed on uninstall.
		 *
		 * @since 0.1.0
		 */
		do_action( 'hej_location/uninstalled' );
	}
}
