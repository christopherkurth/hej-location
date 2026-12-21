<?php
/**
 * Place database schema.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Database;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Creates, swaps and drops the two place tables.
 *
 * The tables use $wpdb->base_prefix: one database for the whole network.
 * Every table name in SQL comes from table(), which only accepts the
 * constants below and a fixed list of suffixes, so no user input can ever
 * end up in a table name.
 *
 * Imports always write into the "_new" tables and replace the live tables
 * with one atomic RENAME TABLE, so the old data stays in use until the new
 * data is complete.
 */
final class Schema {

	/**
	 * Places table (without prefix).
	 *
	 * @var string
	 */
	public const string PLACES = 'hej_location_places';

	/**
	 * Place names table (without prefix).
	 *
	 * @var string
	 */
	public const string NAMES = 'hej_location_place_names';

	/**
	 * Suffix of the tables an import writes into.
	 *
	 * @var string
	 */
	public const string NEW = '_new';

	/**
	 * Suffix of the replaced tables until they are dropped.
	 *
	 * @var string
	 */
	public const string OLD = '_old';

	/**
	 * Schema version; a change triggers dbDelta() in Upgrader.
	 *
	 * @var string
	 */
	public const string VERSION = '1';

	/**
	 * Site option with the installed schema version.
	 *
	 * @var string
	 */
	public const string VERSION_OPTION = 'hej_location_db_schema';

	/**
	 * Site transient with the measured table size.
	 *
	 * @var string
	 */
	public const string SIZE_CACHE = 'hej_location_db_size';

	/**
	 * Full table name.
	 *
	 * @param string $base   self::PLACES or self::NAMES.
	 * @param string $suffix '', self::NEW or self::OLD.
	 * @return string
	 *
	 * @throws InvalidArgumentException For any other table or suffix.
	 */
	public static function table( string $base, string $suffix = '' ): string {
		global $wpdb;

		if ( ! in_array( $base, array( self::PLACES, self::NAMES ), true ) || ! in_array( $suffix, array( '', self::NEW, self::OLD ), true ) ) {
			throw new InvalidArgumentException( 'Unknown table.' );
		}

		return $wpdb->base_prefix . $base . $suffix;
	}

	/**
	 * Creates or updates the live tables.
	 *
	 * @return void
	 */
	public static function install(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( self::create_sql( '' ) );
		update_site_option( self::VERSION_OPTION, self::VERSION );
	}

	/**
	 * Whether the live tables exist.
	 *
	 * @return bool
	 */
	public static function exists(): bool {
		global $wpdb;

		$table = self::table( self::PLACES );

		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check, must see the current state.
	}

	/**
	 * Creates empty "_new" tables, replacing leftovers of an earlier run.
	 *
	 * @return void
	 */
	public static function create_new_tables(): void {
		global $wpdb;

		self::drop( self::NEW );

		foreach ( self::create_sql( self::NEW ) as $sql ) {
			$wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- DDL built from constants only.
		}
	}

	/**
	 * Replaces the live tables with the "_new" tables.
	 *
	 * One RENAME TABLE statement for all four renames, which MySQL runs
	 * atomically: readers see either the old or the new data, never a mix.
	 *
	 * @return bool
	 */
	public static function swap(): bool {
		global $wpdb;

		self::drop( self::OLD );

		if ( ! self::exists() ) {
			self::install();
		}

		$places = self::table( self::PLACES );
		$names  = self::table( self::NAMES );
		$sql    = sprintf(
			'RENAME TABLE `%1$s` TO `%2$s`, `%3$s` TO `%1$s`, `%4$s` TO `%5$s`, `%6$s` TO `%4$s`',
			$places,
			$places . self::OLD,
			$places . self::NEW,
			$names,
			$names . self::OLD,
			$names . self::NEW
		);

		$result = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- DDL built from constants only.

		self::drop( self::OLD );

		if ( false !== $result ) {
			// InnoDB statistics in information_schema refer to the old tables
			// after the rename until they are refreshed; size() reads them.
			$wpdb->query( "ANALYZE TABLE `{$places}`, `{$names}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from constants only.
			delete_site_transient( self::SIZE_CACHE );
		}

		return false !== $result;
	}

	/**
	 * Drops the tables with a suffix.
	 *
	 * @param string $suffix '', self::NEW or self::OLD.
	 * @return void
	 */
	public static function drop( string $suffix ): void {
		global $wpdb;

		foreach ( array( self::PLACES, self::NAMES ) as $base ) {
			$wpdb->query( 'DROP TABLE IF EXISTS `' . self::table( $base, $suffix ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- DDL built from constants only.
		}
	}

	/**
	 * Drops all tables, including leftovers of interrupted imports.
	 *
	 * @return void
	 */
	public static function drop_all(): void {
		foreach ( array( '', self::NEW, self::OLD ) as $suffix ) {
			self::drop( $suffix );
		}

		delete_site_option( self::VERSION_OPTION );
		delete_site_transient( self::SIZE_CACHE );
	}

	/**
	 * Size of the live tables in MB (data and indexes), rounded to 0.1.
	 *
	 * From information_schema, cached for ten minutes: the query is cheap but
	 * runs on every status display, and the size only changes with an import,
	 * which clears the cache.
	 *
	 * @return array{places: float, names: float, total: float}
	 */
	public static function size(): array {
		global $wpdb;

		$cached = get_site_transient( self::SIZE_CACHE );

		if ( is_array( $cached ) && isset( $cached['places'], $cached['names'], $cached['total'] ) ) {
			return array(
				'places' => (float) $cached['places'],
				'names'  => (float) $cached['names'],
				'total'  => (float) $cached['total'],
			);
		}

		$places = self::table( self::PLACES );
		$names  = self::table( self::NAMES );

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Metadata query, cached in a site transient.
			$wpdb->prepare(
				'SELECT table_name AS name, data_length + index_length AS bytes FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ( %s, %s )',
				$places,
				$names
			),
			ARRAY_A
		);

		$bytes = array(
			$places => 0,
			$names  => 0,
		);
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$bytes[ (string) $row['name'] ] = (int) $row['bytes'];
		}

		$size = array(
			'places' => round( $bytes[ $places ] / MB_IN_BYTES, 1 ),
			'names'  => round( $bytes[ $names ] / MB_IN_BYTES, 1 ),
			'total'  => round( ( $bytes[ $places ] + $bytes[ $names ] ) / MB_IN_BYTES, 1 ),
		);

		set_site_transient( self::SIZE_CACHE, $size, 10 * MINUTE_IN_SECONDS );

		return $size;
	}

	/**
	 * Number of places in a table.
	 *
	 * @param string $suffix '', self::NEW or self::OLD.
	 * @return int
	 */
	public static function count_places( string $suffix = '' ): int {
		global $wpdb;

		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . self::table( self::PLACES, $suffix ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Table name from constants only.
	}

	/**
	 * CREATE TABLE statements in the format dbDelta() expects.
	 *
	 * @param string $suffix Table suffix.
	 * @return string[]
	 */
	private static function create_sql( string $suffix ): array {
		global $wpdb;

		$charset = $wpdb->get_charset_collate();
		$places  = self::table( self::PLACES, $suffix );
		$names   = self::table( self::NAMES, $suffix );

		// dbDelta() is picky: two spaces after PRIMARY KEY, one field per line.
		return array(
			"CREATE TABLE {$places} (
				geoname_id bigint(20) unsigned NOT NULL,
				type varchar(10) NOT NULL,
				country_code char(2) NOT NULL DEFAULT '',
				admin1_code varchar(20) NOT NULL DEFAULT '',
				latitude decimal(9,6) NOT NULL,
				longitude decimal(9,6) NOT NULL,
				population int(10) unsigned NOT NULL DEFAULT 0,
				feature_code varchar(10) NOT NULL DEFAULT '',
				PRIMARY KEY  (geoname_id),
				KEY coordinates (latitude,longitude),
				KEY hierarchy (country_code,admin1_code,type),
				KEY type_population (type,population)
			) {$charset};",
			"CREATE TABLE {$names} (
				geoname_id bigint(20) unsigned NOT NULL,
				lang varchar(7) NOT NULL DEFAULT '',
				name varchar(200) NOT NULL,
				search_key varchar(200) NOT NULL,
				PRIMARY KEY  (geoname_id,lang),
				KEY lang_search (lang,search_key)
			) {$charset};",
		);
	}
}
