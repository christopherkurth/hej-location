<?php
/**
 * Integration with HEJ Microblog.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Integration;

use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Lets HEJ Location take over the location of micro posts (post type
 * hej_micro of the HEJ Microblog plugin) where it is enabled.
 *
 * - Hides the location UI of HEJ Microblog in the editor: it writes geo_*
 *   with exact coordinates and without _hejlocation_exact, which would
 *   undo the output precision.
 * - Transitional: supplies the GPS data HEJ Microblog keeps in
 *   _hej_micro_gps (it removes GPS from the image files) through
 *   hejlocation_attachment_gps, until HEJ Microblog serves that filter
 *   itself. Runs last and only if nobody answered before, so HEJ Microblog's
 *   own answer always wins, whatever its priority.
 *
 * HEJ Microblog 1.0.0-beta.2 renames its hooks and functions from hej_micro…
 * to hej_microblog_…. Both names are handled; the old ones are transitional
 * and go once HEJ Microblog 1.0.0 is released.
 *
 * Does nothing while HEJ Microblog is not active: the hooks are then never called.
 */
final class Microblog {

	/**
	 * Post type of micro posts.
	 *
	 * @var string
	 */
	public const string POST_TYPE = 'hej_micro';

	/**
	 * Attachment meta of HEJ Microblog with the GPS data read before removal.
	 *
	 * @var string
	 */
	public const string GPS_META = '_hej_micro_gps';

	/**
	 * Priority of the GPS bridge: last, so any other answer (above all HEJ
	 * Microblog's own one) comes first.
	 *
	 * @var int
	 */
	public const int GPS_PRIORITY = PHP_INT_MAX;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Creates the integration.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'hej_microblog_location_ui', array( $this, 'location_ui' ), 20 );
		// Transitional: name up to HEJ Microblog 1.0.0-beta.1; goes once 1.0.0 is released.
		add_filter( 'hej_micro/location_ui', array( $this, 'location_ui' ), 20 );
		add_filter( 'hejlocation_attachment_gps', array( $this, 'attachment_gps' ), self::GPS_PRIORITY, 2 );
	}

	/**
	 * Hides the location UI of HEJ Microblog where HEJ Location handles micro posts.
	 *
	 * Not typed: filter callback.
	 *
	 * @param mixed $show Whether HEJ Microblog shows its location UI.
	 * @return mixed
	 */
	public function location_ui( $show ) {
		return $this->settings->is_enabled( self::POST_TYPE ) ? false : $show;
	}

	/**
	 * GPS data from HEJ Microblog's attachment meta (transitional).
	 *
	 * Answers only if no earlier callback did: once HEJ Microblog serves
	 * hejlocation_attachment_gps itself, its answer wins.
	 *
	 * Expected format: array( 'latitude' => float|string, 'longitude' => float|string,
	 * 'timestamp' => ISO 8601 string, … ). Anything else gives null.
	 *
	 * Not typed: filter callback.
	 *
	 * @param mixed $gps           GPS data from earlier callbacks.
	 * @param mixed $attachment_id Attachment ID.
	 * @return mixed
	 */
	public function attachment_gps( $gps, $attachment_id ) {
		if ( null !== $gps || ! is_numeric( $attachment_id ) ) {
			return $gps;
		}

		$data = $this->microblog_gps( (int) $attachment_id );

		if ( ! is_array( $data ) || ! isset( $data['latitude'], $data['longitude'] ) || ! is_numeric( $data['latitude'] ) || ! is_numeric( $data['longitude'] ) ) {
			return null;
		}

		$timestamp = isset( $data['timestamp'] ) && is_string( $data['timestamp'] ) ? strtotime( $data['timestamp'] ) : false;

		return array(
			'lat'         => (float) $data['latitude'],
			'lng'         => (float) $data['longitude'],
			'captured_at' => false === $timestamp ? null : $timestamp,
		);
	}

	/**
	 * Raw GPS data of an image as HEJ Microblog stores it.
	 *
	 * The public functions of HEJ Microblog come first because they also apply
	 * its own filter; the meta is the fallback for versions without them.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return mixed
	 */
	private function microblog_gps( int $attachment_id ) {
		if ( function_exists( 'hej_microblog_get_attachment_gps' ) ) {
			return hej_microblog_get_attachment_gps( $attachment_id );
		}

		// Transitional: name up to HEJ Microblog 1.0.0-beta.1; goes once 1.0.0 is released.
		if ( function_exists( 'hej_micro_get_attachment_gps' ) ) {
			return hej_micro_get_attachment_gps( $attachment_id );
		}

		return get_post_meta( $attachment_id, self::GPS_META, true );
	}
}
