<?php
/**
 * Place database schema.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Database;

use InvalidArgumentException;
use RuntimeException;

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
 *
 * Every statement here can fail (missing permissions, a full disk). The errors
 * are never printed: they are kept in last_error(), and the callers decide
 * what to show and where.
 */
final class Schema {

	/**
	 * Places table (without prefix).
	 *
	 * @var string
	 */
	public const string PLACES = 'hejlocation_places';

	/**
	 * Place names table (without prefix).
	 *
	 * @var string
	 */
	public const string NAMES = 'hejlocation_place_names';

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
	public const string VERSION_OPTION = 'hejlocation_db_schema';

	/**
	 * Site transient with the measured table size.
	 *
	 * @var string
	 */
	public const string SIZE_CACHE = 'hejlocation_db_size';

	/**
	 * Characters of search_key in the index lang_search.
	 *
	 * With lang (7) the index has 187 characters: below the 191 characters
	 * that fit into 767 bytes with utf8mb4, the limit of the InnoDB row
	 * formats COMPACT and REDUNDANT. The column itself keeps its full length,
	 * so a longer name is still compared as a whole.
	 *
	 * @var int
	 */
	private const int SEARCH_INDEX = 180;

	/**
	 * Columns every table must have to count as installed.
	 *
	 * @var array<string, string[]>
	 */
	private const array COLUMNS = array(
		self::PLACES => array( 'geoname_id', 'type', 'country_code', 'admin1_code', 'latitude', 'longitude', 'population', 'feature_code' ),
		self::NAMES  => array( 'geoname_id', 'lang', 'name', 'search_key' ),
	);

	/**
	 * Message of the last statement that failed.
	 *
	 * @var string
	 */
	private static string $last_error = '';

	/**
	 * Result of exists() for is_ready(), per request; null: not looked up.
	 *
	 * @var bool|null
	 */
	private static ?bool $found = null;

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
	 * Message of the last statement that failed; empty if the database gave none.
	 *
	 * @return string
	 */
	public static function last_error(): string {
		return self::$last_error;
	}

	/**
	 * Runs a task without printing or logging database errors.
	 *
	 * With WP_DEBUG_DISPLAY WordPress prints them into the page or in front of
	 * a REST response.
	 *
	 * @template T
	 *
	 * @param callable(): T $task Task.
	 * @return T
	 */
	public static function quietly( callable $task ): mixed {
		global $wpdb;

		$before = $wpdb->suppress_errors( true );

		try {
			return $task();
		} finally {
			$wpdb->suppress_errors( (bool) $before );
		}
	}

	/**
	 * Creates or updates the live tables.
	 *
	 * The schema version is stored only after a look at the result: dbDelta()
	 * reports what it tried, not whether it worked.
	 *
	 * @return bool False if a table or a column is missing afterwards; see last_error().
	 */
	public static function install(): bool {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		self::$last_error = '';

		// One table at a time: the next statement resets $wpdb->last_error.
		foreach ( self::create_sql( '' ) as $sql ) {
			self::quietly( static fn() => dbDelta( $sql ) );

			if ( '' === self::$last_error ) {
				self::$last_error = (string) $wpdb->last_error;
			}
		}

		if ( ! self::exists() ) {
			return false;
		}

		self::$last_error = '';
		self::$found      = true;
		update_site_option( self::VERSION_OPTION, self::VERSION );

		return true;
	}

	/**
	 * Whether both live tables exist with all their columns.
	 *
	 * @return bool
	 */
	public static function exists(): bool {
		global $wpdb;

		foreach ( self::COLUMNS as $base => $columns ) {
			$table = self::table( $base );
			$found = self::quietly( static fn() => $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema check, must see the current state; table name from constants only.

			if ( array() !== array_diff( $columns, $found ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether the place database can be queried: installed and still there.
	 *
	 * The tables are looked up once per request at most, and only if the
	 * version says they are installed.
	 *
	 * @return bool
	 */
	public static function is_ready(): bool {
		if ( self::VERSION !== get_site_option( self::VERSION_OPTION ) ) {
			return false;
		}

		self::$found ??= self::exists();

		return self::$found;
	}

	/**
	 * Creates empty "_new" tables, replacing leftovers of an earlier run.
	 *
	 * @return void
	 *
	 * @throws RuntimeException If a table cannot be created or a leftover cannot be removed.
	 */
	public static function create_new_tables(): void {
		self::drop( self::NEW );

		// CREATE TABLE without IF NOT EXISTS: a leftover that could not be
		// dropped must not be filled a second time.
		foreach ( self::create_sql( self::NEW ) as $sql ) {
			if ( ! self::run( $sql ) ) {
				$error = self::$last_error;
				self::drop( self::NEW );
				self::$last_error = $error;

				throw new RuntimeException(
					esc_html(
						sprintf(
							/* translators: %s: error message of the database */
							__( 'The tables of the place database cannot be created: %s', 'hej-location' ),
							$error
						)
					)
				);
			}
		}
	}

	/**
	 * Runs one statement and keeps its error.
	 *
	 * @param string $sql DDL built from constants only.
	 * @return bool
	 */
	private static function run( string $sql ): bool {
		global $wpdb;

		$result           = self::quietly( static fn() => $wpdb->query( $sql ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- DDL built from constants only.
		self::$last_error = false === $result ? (string) $wpdb->last_error : '';

		return false !== $result;
	}

	/**
	 * Replaces the live tables with the "_new" tables.
	 *
	 * One RENAME TABLE statement for all four renames, which MySQL runs
	 * atomically: readers see either the old or the new data, never a mix.
	 *
	 * On any failure the live tables stay as they are.
	 *
	 * @return bool False if it failed; see last_error().
	 */
	public static function swap(): bool {
		self::drop( self::OLD );

		if ( ! self::exists() && ! self::install() ) {
			return false;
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

		if ( ! self::run( $sql ) ) {
			return false;
		}

		self::drop( self::OLD );

		// InnoDB statistics in information_schema refer to the old tables
		// after the rename until they are refreshed; size() reads them.
		self::run( "ANALYZE TABLE `{$places}`, `{$names}`" );
		delete_site_transient( self::SIZE_CACHE );

		// The new tables have the current schema, and they work.
		self::$found = true;
		update_site_option( self::VERSION_OPTION, self::VERSION );
		Failure::clear();

		return true;
	}

	/**
	 * Drops the tables with a suffix.
	 *
	 * @param string $suffix '', self::NEW or self::OLD.
	 * @return void
	 */
	public static function drop( string $suffix ): void {
		foreach ( array( self::PLACES, self::NAMES ) as $base ) {
			self::run( 'DROP TABLE IF EXISTS `' . self::table( $base, $suffix ) . '`' );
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

		self::$found = null;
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

		$table = self::table( self::PLACES, $suffix );

		return (int) self::quietly( static fn() => $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from constants only.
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
		$search  = self::SEARCH_INDEX;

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
				KEY lang_search (lang,search_key({$search}))
			) {$charset};",
		);
	}
}
