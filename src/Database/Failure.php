<?php
/**
 * Failed setup of the place database.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Remembers that the tables or the base data could not be set up.
 *
 * While a failure of the running plugin version is stored, the upgrader does
 * not try again: the cause (a missing CREATE permission, a full disk) does not
 * go away between two requests. The tab "Place database" shows it and offers
 * the retry; a successful import and an update of the plugin end it too.
 */
final class Failure {

	/**
	 * Site option with { version, time, error }.
	 *
	 * @var string
	 */
	public const string OPTION = 'hejlocation_db_failure';

	/**
	 * Stores a failure.
	 *
	 * @param string $error Message of the database; may be empty.
	 * @return void
	 */
	public static function set( string $error ): void {
		update_site_option(
			self::OPTION,
			array(
				'version' => HEJLOCATION_VERSION,
				'time'    => time(),
				'error'   => mb_substr( wp_strip_all_tags( $error ), 0, 500 ),
			)
		);
	}

	/**
	 * The failure of the running plugin version.
	 *
	 * @return array{time: int, error: string}|null
	 */
	public static function get(): ?array {
		$stored = get_site_option( self::OPTION );

		if ( ! is_array( $stored ) || HEJLOCATION_VERSION !== ( $stored['version'] ?? '' ) ) {
			return null;
		}

		return array(
			'time'  => isset( $stored['time'] ) ? (int) $stored['time'] : 0,
			'error' => isset( $stored['error'] ) && is_string( $stored['error'] ) ? $stored['error'] : '',
		);
	}

	/**
	 * Forgets the failure.
	 *
	 * @return void
	 */
	public static function clear(): void {
		delete_site_option( self::OPTION );
	}
}
