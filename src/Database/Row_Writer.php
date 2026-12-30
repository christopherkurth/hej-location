<?php
/**
 * Batched row writer.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Database;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Collects places and names and writes them with multi-row INSERTs.
 *
 * One prepared statement per batch instead of one per row: an import of
 * 200,000 places would otherwise need 400,000 round trips.
 *
 * INSERT IGNORE, because the same place can come twice (a capital is in the
 * base data and in cities500); the first row wins.
 */
final class Row_Writer {

	/**
	 * Rows per statement.
	 *
	 * @var int
	 */
	private const int BATCH = 500;

	/**
	 * Pending place rows.
	 *
	 * @var array<int, array{0: int, 1: string, 2: string, 3: string, 4: float, 5: float, 6: int, 7: string}>
	 */
	private array $places = array();

	/**
	 * Pending name rows.
	 *
	 * @var array<int, array{0: int, 1: string, 2: string, 3: string}>
	 */
	private array $names = array();

	/**
	 * Table suffix written to.
	 *
	 * @var string
	 */
	private string $suffix;

	/**
	 * Creates the writer.
	 *
	 * @param string $suffix Table suffix, usually Schema::NEW.
	 */
	public function __construct( string $suffix = Schema::NEW ) {
		$this->suffix = $suffix;
	}

	/**
	 * Adds a place.
	 *
	 * @param int    $id           Geoname ID.
	 * @param string $type         Place type value.
	 * @param string $country_code Country code.
	 * @param string $admin1_code  Admin1 code.
	 * @param float  $latitude     Latitude.
	 * @param float  $longitude    Longitude.
	 * @param int    $population   Population.
	 * @param string $feature_code Feature code.
	 * @return void
	 */
	public function add_place( int $id, string $type, string $country_code, string $admin1_code, float $latitude, float $longitude, int $population, string $feature_code ): void {
		$this->places[] = array(
			$id,
			$type,
			substr( strtoupper( $country_code ), 0, 2 ),
			substr( $admin1_code, 0, 20 ),
			max( -90.0, min( 90.0, $latitude ) ),
			max( -180.0, min( 180.0, $longitude ) ),
			max( 0, min( 4294967295, $population ) ),
			substr( $feature_code, 0, 10 ),
		);

		if ( count( $this->places ) >= self::BATCH ) {
			$this->flush_places();
		}
	}

	/**
	 * Adds a name.
	 *
	 * @param int    $id   Geoname ID.
	 * @param string $lang Language, '' for the standard name.
	 * @param string $name Name.
	 * @return void
	 */
	public function add_name( int $id, string $lang, string $name ): void {
		$name = mb_substr( trim( $name ), 0, 200 );

		if ( '' === $name ) {
			return;
		}

		$this->names[] = array( $id, substr( $lang, 0, 7 ), $name, mb_substr( Search_Key::make( $name ), 0, 200 ) );

		if ( count( $this->names ) >= self::BATCH ) {
			$this->flush_names();
		}
	}

	/**
	 * Writes all pending rows.
	 *
	 * @return void
	 */
	public function flush(): void {
		$this->flush_places();
		$this->flush_names();
	}

	/**
	 * Writes pending places.
	 *
	 * @return void
	 *
	 * @throws RuntimeException If the database refuses the rows.
	 */
	private function flush_places(): void {
		if ( array() === $this->places ) {
			return;
		}

		$this->insert(
			Schema::table( Schema::PLACES, $this->suffix ),
			'(geoname_id, type, country_code, admin1_code, latitude, longitude, population, feature_code)',
			'(%d, %s, %s, %s, %f, %f, %d, %s)',
			$this->places
		);
		$this->places = array();
	}

	/**
	 * Writes pending names.
	 *
	 * @return void
	 */
	private function flush_names(): void {
		if ( array() === $this->names ) {
			return;
		}

		$this->insert(
			Schema::table( Schema::NAMES, $this->suffix ),
			'(geoname_id, lang, name, search_key)',
			'(%d, %s, %s, %s)',
			$this->names
		);
		$this->names = array();
	}

	/**
	 * Runs one multi-row INSERT IGNORE.
	 *
	 * @param string                             $table       Table name from Schema::table().
	 * @param string                             $columns     Column list (constant).
	 * @param string                             $placeholder Placeholders of one row (constant).
	 * @param array<int, list<int|float|string>> $rows Rows.
	 * @return void
	 *
	 * @throws RuntimeException If the database refuses the rows.
	 */
	private function insert( string $table, string $columns, string $placeholder, array $rows ): void {
		global $wpdb;

		$values = array_merge( ...$rows );
		$sql    = "INSERT IGNORE INTO `{$table}` {$columns} VALUES " . implode( ', ', array_fill( 0, count( $rows ), $placeholder ) );

		$result = Schema::quietly( static fn() => $wpdb->query( $wpdb->prepare( $sql, $values ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Table and columns from constants, values prepared.

		if ( false === $result ) {
			throw new RuntimeException( 'Database insert failed: ' . esc_html( $wpdb->last_error ) );
		}
	}
}
