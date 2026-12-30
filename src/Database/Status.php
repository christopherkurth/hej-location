<?php
/**
 * Place database status.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Database;

defined( 'ABSPATH' ) || exit;

/**
 * What is loaded in the place database (site option, network-wide).
 *
 * @phpstan-type Status_Data array{dataset: string, data_date: string, places: int, imported_at: int, imported_by: array{user_id: int, site_id: int, via: string}, data_hash: string, names_hash: string}
 */
final class Status {

	/**
	 * Site option name.
	 *
	 * @var string
	 */
	public const string OPTION = 'hejlocation_db';

	/**
	 * Only the bundled base data.
	 *
	 * @var string
	 */
	public const string BASE = 'base';

	/**
	 * Tables hold more than the base data, but no valid status says what:
	 * the status was lost or damaged and rebuilt from the tables.
	 *
	 * Treated like a full dataset (never replaced automatically); the
	 * settings page asks for an update.
	 *
	 * @var string
	 */
	public const string UNKNOWN = 'unknown';

	/**
	 * Datasets that can be loaded in addition to the base data.
	 *
	 * @var string[]
	 */
	public const array FULL_DATASETS = array( 'cities500', 'cities1000' );

	/**
	 * How an import was started: WP-CLI, a user in the admin, or the plugin
	 * itself (base data on activation and upgrade). Empty: stored before
	 * 0.4.0, unknown.
	 *
	 * @var string[]
	 */
	public const array VIA = array( 'cli', 'user', 'auto' );

	/**
	 * Returns the status; null if none is stored or it is invalid.
	 *
	 * An unknown dataset value is invalid, not "base": reading it as base
	 * once let the upgrader replace a loaded full version with the base data.
	 *
	 * @return array|null
	 * @phpstan-return Status_Data|null
	 */
	public static function get(): ?array {
		$stored = get_site_option( self::OPTION );

		if ( ! is_array( $stored ) || ! isset( $stored['dataset'] ) || ! is_string( $stored['dataset'] ) ) {
			return null;
		}

		$dataset = $stored['dataset'];

		if ( ! in_array( $dataset, array_merge( array( self::BASE, self::UNKNOWN ), self::FULL_DATASETS ), true ) ) {
			return null;
		}

		$by = isset( $stored['imported_by'] ) && is_array( $stored['imported_by'] ) ? $stored['imported_by'] : array();

		return array(
			'dataset'     => $dataset,
			'data_date'   => isset( $stored['data_date'] ) ? (string) $stored['data_date'] : '',
			'places'      => isset( $stored['places'] ) ? (int) $stored['places'] : 0,
			'imported_at' => isset( $stored['imported_at'] ) ? (int) $stored['imported_at'] : 0,
			'imported_by' => array(
				'user_id' => isset( $by['user_id'] ) ? (int) $by['user_id'] : 0,
				'site_id' => isset( $by['site_id'] ) ? (int) $by['site_id'] : 0,
				'via'     => isset( $by['via'] ) && in_array( $by['via'], self::VIA, true ) ? (string) $by['via'] : '',
			),
			'data_hash'   => isset( $stored['data_hash'] ) ? (string) $stored['data_hash'] : '',
			'names_hash'  => isset( $stored['names_hash'] ) ? (string) $stored['names_hash'] : '',
		);
	}

	/**
	 * Stores the status after a successful import.
	 *
	 * @param string $dataset   Dataset.
	 * @param string $data_date GeoNames data date (Y-m-d).
	 * @param int    $places    Number of places.
	 * @return void
	 */
	public static function set( string $dataset, string $data_date, int $places ): void {
		$info = Data_Info::get();

		update_site_option(
			self::OPTION,
			array(
				'dataset'     => $dataset,
				'data_date'   => $data_date,
				'places'      => $places,
				'imported_at' => time(),
				'imported_by' => array(
					'user_id' => get_current_user_id(),
					'site_id' => get_current_blog_id(),
					'via'     => self::via(),
				),
				'data_hash'   => $info['base_hash'],
				'names_hash'  => self::BASE === $dataset ? '' : $info['names_hash'],
			)
		);
	}

	/**
	 * How the running import was started.
	 *
	 * @return string One of VIA.
	 */
	private static function via(): string {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'cli';
		}

		return get_current_user_id() > 0 ? 'user' : 'auto';
	}

	/**
	 * Rebuilds a lost or invalid status from the tables, without importing.
	 *
	 * About as many places as the bundled base data: base (the hash stays
	 * empty, so the upgrader refreshes the base data once, which replaces
	 * base data only). More: unknown, kept until someone updates.
	 *
	 * @param int $places Number of places in the table.
	 * @return string The dataset stored.
	 */
	public static function reconstruct( int $places ): string {
		$dataset = $places <= self::base_limit() ? self::BASE : self::UNKNOWN;

		update_site_option(
			self::OPTION,
			array(
				'dataset'     => $dataset,
				'data_date'   => '',
				'places'      => $places,
				'imported_at' => 0,
				'imported_by' => array(
					'user_id' => 0,
					'site_id' => 0,
					'via'     => '',
				),
				'data_hash'   => '',
				'names_hash'  => '',
			)
		);

		return $dataset;
	}

	/**
	 * Most places the tables can hold and still count as base data.
	 *
	 * Half again the bundled rows: room for a newer base file, far below
	 * any full version (cities1000 has well over 100,000 places).
	 *
	 * @return int
	 */
	public static function base_limit(): int {
		$rows = Data_Info::get()['base_rows'];

		return (int) ( ( $rows > 0 ? $rows : 10000 ) * 1.5 );
	}

	/**
	 * Whether the data date of the loaded places is unknown.
	 *
	 * @return bool
	 */
	public static function is_unknown(): bool {
		return self::UNKNOWN === self::dataset();
	}

	/**
	 * Dataset currently loaded.
	 *
	 * @return string
	 */
	public static function dataset(): string {
		return self::get()['dataset'] ?? self::BASE;
	}

	/**
	 * Whether the full dataset is loaded.
	 *
	 * @return bool
	 */
	public static function is_full(): bool {
		return self::BASE !== self::dataset();
	}

	/**
	 * Whether the plugin brings a newer name list than the loaded full dataset.
	 *
	 * Never imported automatically: the full dataset needs a download, which
	 * needs consent. The settings page only suggests it.
	 *
	 * @return bool
	 */
	public static function has_new_names(): bool {
		$status = self::get();

		// Unknown data gets its own hint ("please update"), not this one.
		return null !== $status && in_array( $status['dataset'], self::FULL_DATASETS, true ) && ! Data_Info::is_current( Data_Info::NAMES_FILE, $status['names_hash'] );
	}

	/**
	 * Deletes the status.
	 *
	 * @return void
	 */
	public static function delete(): void {
		delete_site_option( self::OPTION );
	}
}
