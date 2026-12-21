<?php
/**
 * Place database status.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Database;

defined( 'ABSPATH' ) || exit;

/**
 * What is loaded in the place database (site option, network-wide).
 *
 * @phpstan-type Status_Data array{dataset: string, data_date: string, places: int, imported_at: int, imported_by: array{user_id: int, site_id: int}, data_hash: string, names_hash: string}
 */
final class Status {

	/**
	 * Site option name.
	 *
	 * @var string
	 */
	public const string OPTION = 'hej_location_db';

	/**
	 * Only the bundled base data.
	 *
	 * @var string
	 */
	public const string BASE = 'base';

	/**
	 * Datasets that can be loaded in addition to the base data.
	 *
	 * @var string[]
	 */
	public const array FULL_DATASETS = array( 'cities500', 'cities1000' );

	/**
	 * Returns the status; null if nothing was imported yet.
	 *
	 * @return array|null
	 * @phpstan-return Status_Data|null
	 */
	public static function get(): ?array {
		$stored = get_site_option( self::OPTION );

		if ( ! is_array( $stored ) || ! isset( $stored['dataset'] ) || ! is_string( $stored['dataset'] ) ) {
			return null;
		}

		$dataset = in_array( $stored['dataset'], self::FULL_DATASETS, true ) ? $stored['dataset'] : self::BASE;
		$by      = isset( $stored['imported_by'] ) && is_array( $stored['imported_by'] ) ? $stored['imported_by'] : array();

		return array(
			'dataset'     => $dataset,
			'data_date'   => isset( $stored['data_date'] ) ? (string) $stored['data_date'] : '',
			'places'      => isset( $stored['places'] ) ? (int) $stored['places'] : 0,
			'imported_at' => isset( $stored['imported_at'] ) ? (int) $stored['imported_at'] : 0,
			'imported_by' => array(
				'user_id' => isset( $by['user_id'] ) ? (int) $by['user_id'] : 0,
				'site_id' => isset( $by['site_id'] ) ? (int) $by['site_id'] : 0,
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
				),
				'data_hash'   => $info['base_hash'],
				'names_hash'  => self::BASE === $dataset ? '' : $info['names_hash'],
			)
		);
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

		return null !== $status && self::BASE !== $status['dataset'] && Data_Info::get()['names_hash'] !== $status['names_hash'];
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
