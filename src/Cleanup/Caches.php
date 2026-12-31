<?php
/**
 * Cleanup: caches.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Cleanup;

use HejChris\HejLocation\Current\Resolver;
use HejChris\HejLocation\Location\Public_Location;
use HejChris\HejLocation\Map\Grid;
use HejChris\HejLocation\Map\Points;
use HejChris\HejLocation\Map\Renderer as Map_Renderer;
use HejChris\HejLocation\Meta\Meta_Registry;
use HejChris\HejLocation\Stats\Statistics;

defined( 'ABSPATH' ) || exit;

/**
 * Resets every cache of the current site: map points and rendered maps
 * (public and admin), grids, statistics, the name of the current location
 * and the place parts of posts (_hejlocation_parts).
 *
 * All of them are rebuilt on the next read; nothing here is data. The one
 * place that knows these caches: the uninstaller and WP-CLI use it too.
 */
final class Caches {

	/**
	 * What a flush would remove.
	 *
	 * @return array{maps: int, parts: int}
	 */
	public static function count(): array {
		global $wpdb;

		$parts = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A count for the dry run of an admin tool.
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", Meta_Registry::PARTS )
		);

		return array(
			'maps'  => count( self::map_transients() ),
			'parts' => $parts,
		);
	}

	/**
	 * Resets every cache.
	 *
	 * @return array{maps: int, parts: int} What was removed.
	 */
	public static function flush(): array {
		$counts = self::count();

		// A new revision makes every map, point and statistics cache miss, also
		// in a persistent object cache, where transients cannot be listed.
		Points::invalidate();
		self::delete_map_caches();
		Statistics::flush();
		delete_transient( Resolver::CACHE );
		delete_post_meta_by_key( Meta_Registry::PARTS );
		Public_Location::flush();

		/**
		 * Fires after the caches of the site were reset.
		 *
		 * @since 0.8.0
		 */
		do_action( 'hejlocation_caches_flushed' );

		return $counts;
	}

	/**
	 * Deletes the map caches (points, rendered maps, grids), not the revision.
	 *
	 * @return void
	 */
	public static function delete_map_caches(): void {
		delete_transient( Points::CACHE );

		foreach ( self::map_transients() as $name ) {
			delete_transient( $name );
		}

		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( Grid::CACHE_GROUP );
		}
	}

	/**
	 * Names of the rendered map transients in the options table.
	 *
	 * One transient per parameter set, so the names are found by prefix.
	 * With a persistent object cache the transients live there instead and
	 * the revision makes them miss.
	 *
	 * @return string[]
	 */
	private static function map_transients(): array {
		global $wpdb;

		$names = array();

		foreach ( array( Map_Renderer::CACHE_PREFIX, Map_Renderer::ADMIN_CACHE_PREFIX ) as $prefix ) {
			$found = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lookup by prefix; no API lists transients.
				$wpdb->prepare(
					"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
					$wpdb->esc_like( '_transient_' . $prefix ) . '%'
				)
			);

			foreach ( $found as $name ) {
				$names[] = substr( (string) $name, strlen( '_transient_' ) );
			}
		}

		return $names;
	}
}
