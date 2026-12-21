<?php
/**
 * Integration with HEJ Microblog.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Integration;

use HejChris\Location\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Lets HEJ Location take over the location of micro posts (post type
 * hej_micro of the HEJ Microblog theme module) where it is enabled.
 *
 * - Hides the location UI of HEJ Microblog in the editor: it writes geo_*
 *   with exact coordinates and without _hej_location_exact, which would
 *   undo the output precision.
 * - Transitional: supplies the GPS data HEJ Microblog keeps in
 *   _hej_micro_gps (it removes GPS from the image files) through
 *   hej_location/attachment_gps, until HEJ Microblog serves that filter
 *   itself. Runs late and only if nobody answered before.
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
		add_filter( 'hej_micro/location_ui', array( $this, 'location_ui' ), 20 );
		add_filter( 'hej_location/attachment_gps', array( $this, 'attachment_gps' ), 20, 2 );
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

		$attachment_id = (int) $attachment_id;
		// The public function of HEJ Microblog also applies its own filter.
		$data = function_exists( 'hej_micro_get_attachment_gps' )
			? hej_micro_get_attachment_gps( $attachment_id )
			: get_post_meta( $attachment_id, self::GPS_META, true );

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
}
