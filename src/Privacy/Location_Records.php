<?php
/**
 * Posts that name a user as the one who last saved or changed their location.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Privacy;

use HejChris\HejLocation\Meta\Meta_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Counts the records of _hejlocation_set_by for the privacy tools.
 *
 * In all post types, also those no longer enabled: the user ID is stored
 * there as well.
 */
final class Location_Records {

	/**
	 * Number of posts on the current site that record a user.
	 *
	 * @param int $user_id User ID.
	 * @return int
	 */
	public static function count( int $user_id ): int {
		global $wpdb;

		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only on a privacy request; no meta API counts posts by value.
			$wpdb->prepare( "SELECT COUNT( DISTINCT post_id ) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s", Meta_Registry::SET_BY, (string) $user_id )
		);
	}
}
