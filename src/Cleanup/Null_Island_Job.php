<?php
/**
 * Cleanup: invalid 0/0 Geodata.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Cleanup;

use HejChris\HejLocation\Jobs\Step_Result;
use HejChris\HejLocation\Location\Location;
use HejChris\HejLocation\Meta\Meta_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Removes geo_* at 0/0 (Location::is_null_island()) from posts without a
 * HEJ Location location.
 *
 * Such data is a broken leftover (an app that saved "no position" as 0/0);
 * it is never adopted and never shown. Posts with _hejlocation_exact are
 * never touched: there geo_* is ours and follows the exact location.
 * Only the enabled post types, unless all_post_types is set (WP-CLI).
 */
final class Null_Island_Job extends Cleanup_Job {

	/**
	 * Job ID.
	 *
	 * @var string
	 */
	public const string ID = 'cleanup_null_island';

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data     Data.
	 * @param float                $deadline Deadline.
	 * @return Step_Result
	 */
	public function step( array $data, float $deadline ): Step_Result {
		global $wpdb;

		$types = self::post_types( $data );
		$done  = null === $types;
		$last  = (int) ( $data['cursor'][0] ?? 0 );

		while ( ! $done && microtime( true ) < $deadline ) {
			// Candidates only; the values are checked in PHP with the one rule
			// for 0/0, which also covers "0.0" or "-0.00001".
			$condition = self::type_condition( (array) $types );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $condition is prepared in type_condition().
			$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin batch job; the result changes with every step.
				$wpdb->prepare(
					"SELECT DISTINCT p.ID FROM {$wpdb->posts} AS p
					INNER JOIN {$wpdb->postmeta} AS lat ON lat.post_id = p.ID AND lat.meta_key = %s
					LEFT JOIN {$wpdb->postmeta} AS marker ON marker.post_id = p.ID AND marker.meta_key = %s
					WHERE marker.meta_id IS NULL AND p.ID > %d AND {$condition}
					ORDER BY p.ID ASC LIMIT %d",
					Meta_Registry::GEO_LATITUDE,
					Meta_Registry::EXACT,
					$last,
					self::BATCH
				)
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			if ( array() === $ids ) {
				$done = true;
				break;
			}

			$ids = array_map( 'intval', $ids );
			update_meta_cache( 'post', $ids );

			foreach ( $ids as $post_id ) {
				$last = $post_id;
				$lat  = Meta_Registry::coordinate( get_post_meta( $post_id, Meta_Registry::GEO_LATITUDE, true ), 90.0 );
				$lng  = Meta_Registry::coordinate( get_post_meta( $post_id, Meta_Registry::GEO_LONGITUDE, true ), 180.0 );

				if ( null === $lat || null === $lng || ! Location::is_null_island( $lat, $lng ) ) {
					continue;
				}

				$data = self::found(
					$data,
					array(
						'post_id' => $post_id,
						'type'    => (string) get_post_type( $post_id ),
						'title'   => wp_strip_all_tags( get_the_title( $post_id ) ),
					)
				);

				if ( ! $data['dry_run'] ) {
					// Through the meta API, so caches and Map\Invalidator follow.
					foreach ( Meta_Registry::geo_keys() as $key ) {
						delete_post_meta( $post_id, $key );
					}
					$data['changed'] = (int) $data['changed'] + 1;
				}
			}
		}

		$data['cursor'] = array( $last, '' );
		$found          = (int) $data['found'];

		if ( $done ) {
			$message = $data['dry_run']
				/* translators: %s: number of posts */
				? sprintf( _n( 'Dry run: %s post has invalid 0/0 Geodata. Nothing was changed.', 'Dry run: %s posts have invalid 0/0 Geodata. Nothing was changed.', $found, 'hej-location' ), number_format_i18n( $found ) )
				/* translators: %s: number of posts */
				: sprintf( _n( 'Done. Invalid 0/0 Geodata was removed from %s post.', 'Done. Invalid 0/0 Geodata was removed from %s posts.', (int) $data['changed'], 'hej-location' ), number_format_i18n( (int) $data['changed'] ) );

			return new Step_Result( $data, true, 1.0, $message );
		}

		[ $data, $progress ] = self::progress( $data, $last );

		return new Step_Result(
			$data,
			false,
			$progress,
			/* translators: %s: number of posts found so far */
			sprintf( __( 'Checking Geodata … %s found so far', 'hej-location' ), number_format_i18n( $found ) )
		);
	}
}
