<?php
/**
 * Database engine check for the place database.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Whether the place database can run on this installation.
 *
 * The place database uses MySQL/MariaDB SQL (RENAME TABLE for the swap,
 * information_schema, GROUP_CONCAT in the search). The SQLite Database
 * Integration plugin (and so the WordPress Playground) translates only part
 * of it, so on SQLite the place database stays off as a whole: no tables, no
 * import, search and reverse search answer empty. Everything that does not
 * need place names (coordinates by hand, maps, current location) works.
 *
 * This is the one check; every entry point of the place database asks it.
 */
final class Engine {

	/**
	 * Cached result of the detection (the engine cannot change in a request).
	 *
	 * @var bool|null
	 */
	private static ?bool $sqlite = null;

	/**
	 * Whether WordPress runs on SQLite.
	 *
	 * The SQLite Database Integration plugin defines DB_ENGINE "sqlite" and
	 * SQLITE_DB_DROPIN_VERSION in its db.php drop-in and replaces $wpdb with
	 * WP_SQLite_DB; any of the three counts, so older and newer versions and
	 * forks are recognised.
	 *
	 * @return bool
	 */
	public static function is_sqlite(): bool {
		global $wpdb;

		if ( null === self::$sqlite ) {
			self::$sqlite = ( defined( 'DB_ENGINE' ) && 'sqlite' === strtolower( (string) constant( 'DB_ENGINE' ) ) )
				|| defined( 'SQLITE_DB_DROPIN_VERSION' )
				|| ( is_object( $wpdb ) && false !== stripos( get_class( $wpdb ), 'sqlite' ) );
		}

		return self::$sqlite;
	}

	/**
	 * Whether the place database is available.
	 *
	 * @return bool
	 */
	public static function is_supported(): bool {
		$supported = ! self::is_sqlite();

		/**
		 * Filters whether the place database is available.
		 *
		 * May only switch it off (e.g. on a database server that lacks a
		 * feature); true never switches it on under SQLite.
		 *
		 * @since 1.0.0
		 *
		 * @param bool $supported Whether the place database is available.
		 */
		$filtered = apply_filters( 'hejlocation_place_database_supported', $supported );

		return $supported && true === $filtered;
	}

	/**
	 * The notice shown wherever the place database would appear.
	 *
	 * @return string
	 */
	public static function notice(): string {
		return __( 'The place database needs MySQL or MariaDB. SQLite will be supported in one of the next versions.', 'hej-location' );
	}
}
