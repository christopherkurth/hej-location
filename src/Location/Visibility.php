<?php
/**
 * Visibility of a post location (geo_public).
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Location;

use HejChris\HejLocation\Meta\Meta_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * The one rule for geo_public, for PHP and for SQL.
 *
 * Public only if at least one row says 1 and no row says anything else.
 * Missing means private, and so do contradicting rows (0 and 1): old imports
 * and custom field APIs add rows instead of replacing them, and when the data
 * contradicts itself, the restrictive reading must win everywhere alike.
 *
 * A password or the post status is not part of this rule; every output
 * checks them itself.
 */
final class Visibility {

	/**
	 * Whether the location of a post is marked as public.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_public( int $post_id ): bool {
		// Raw: get_post_meta() would answer with the default another plugin
		// registered for geo_public where no row exists at all.
		$values = get_metadata_raw( 'post', $post_id, Meta_Registry::GEO_PUBLIC, false );

		if ( ! is_array( $values ) || array() === $values ) {
			return false;
		}

		foreach ( $values as $value ) {
			if ( ! is_scalar( $value ) || '1' !== (string) $value ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The same rule as an SQL condition.
	 *
	 * CAST … AS BINARY compares byte by byte like PHP does; the collation of
	 * the column would also accept "1 " with a space. NULL is not 1 either.
	 *
	 * @param string $post_id Column with the post ID, e.g. "p.ID". Never user input.
	 * @return string Prepared condition in parentheses.
	 */
	public static function sql( string $post_id ): string {
		global $wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb and a column name given by the calling code.
		return (string) $wpdb->prepare(
			"( EXISTS ( SELECT 1 FROM {$wpdb->postmeta} AS hej_pub WHERE hej_pub.post_id = {$post_id} AND hej_pub.meta_key = %s )
				AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} AS hej_nopub WHERE hej_nopub.post_id = {$post_id} AND hej_nopub.meta_key = %s
					AND ( hej_nopub.meta_value IS NULL OR CAST( hej_nopub.meta_value AS BINARY ) <> CAST( '1' AS BINARY ) ) ) )",
			Meta_Registry::GEO_PUBLIC,
			Meta_Registry::GEO_PUBLIC
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * The same rule for a query that groups the meta rows of each post.
	 *
	 * For whole-site queries: one pass over the rows is several times faster
	 * than two subqueries per post.
	 *
	 * @param string $alias Alias of the joined postmeta table. Never user input.
	 * @return string Aggregate condition in parentheses.
	 */
	public static function group_sql( string $alias ): string {
		global $wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A table alias given by the calling code.
		return (string) $wpdb->prepare(
			"( COUNT( CASE WHEN {$alias}.meta_key = %s THEN 1 END ) > 0
				AND COUNT( CASE WHEN {$alias}.meta_key = %s AND ( {$alias}.meta_value IS NULL OR CAST( {$alias}.meta_value AS BINARY ) <> CAST( '1' AS BINARY ) ) THEN 1 END ) = 0 )",
			Meta_Registry::GEO_PUBLIC,
			Meta_Registry::GEO_PUBLIC
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * The value get_post_meta() returns, for a query that groups the meta rows of each post.
	 *
	 * With duplicated rows that is the oldest one (lowest meta_id); no output
	 * may show the value of another row. The padded ID in front makes MIN()
	 * find that row and is cut off again.
	 *
	 * @param string $alias    Alias of the joined postmeta table. Never user input.
	 * @param string $meta_key Meta key.
	 * @return string Aggregate expression; NULL without a row.
	 */
	public static function first_value_sql( string $alias, string $meta_key ): string {
		global $wpdb;

		return (string) $wpdb->prepare(
			"SUBSTRING( MIN( CASE WHEN {$alias}.meta_key = %s THEN CONCAT( LPAD( {$alias}.meta_id, 20, '0' ), COALESCE( {$alias}.meta_value, '' ) ) END ), 21 )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A table alias given by the calling code.
			$meta_key
		);
	}

	/**
	 * Whether the current user may learn which posts of others have a private location.
	 *
	 * For everything that lists or counts posts without a check per post: who
	 * may edit the published posts of others sees their locations in the
	 * editor anyway; everyone else must not find out by filtering or counting.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function can_list_private( string $post_type ): bool {
		$object = get_post_type_object( $post_type );

		if ( null === $object || ! current_user_can( $object->cap->edit_others_posts ) ) { // phpcs:ignore WordPress.WP.Capabilities.Undetermined -- Capability of the post type object.
			return false;
		}

		// Missing on post types without map_meta_cap, which have no such capability.
		return ! isset( $object->cap->edit_published_posts ) || current_user_can( $object->cap->edit_published_posts ); // phpcs:ignore WordPress.WP.Capabilities.Undetermined -- As above.
	}
}
