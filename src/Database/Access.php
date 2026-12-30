<?php
/**
 * Who may change the place database.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Database;

defined( 'ABSPATH' ) || exit;

/**
 * The one place that defines the capability for loading, updating,
 * cancelling and resetting the place database.
 *
 * All sites of a network share the tables, so on multisite only those who
 * manage the network may change them. manage_options, which every site
 * administrator has, is enough on a single site only.
 */
final class Access {

	/**
	 * The capability needed.
	 *
	 * @return string
	 */
	public static function capability(): string {
		return is_multisite() ? 'manage_network_options' : 'manage_options';
	}

	/**
	 * Whether the current user may change the place database.
	 *
	 * @return bool
	 */
	public static function can_manage(): bool {
		return current_user_can( self::capability() );
	}
}
