<?php
/**
 * GPS data of attachments.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Media;

use HejChris\HejLocation\Location\Location;
use HejChris\HejLocation\Meta\Meta_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Coordinates and capture time of an image, for "location from photo".
 *
 * Order of lookup:
 * 1. Filter hejlocation_attachment_gps, before any file access: code that
 *    removed GPS from the files (HEJ Microblog) can supply it. Not cached.
 * 2. Cache _hejlocation_gps (attachment meta).
 * 3. EXIF of the original file. wp_get_original_image_path(), because
 *    "-scaled" copies and sizes are written without EXIF.
 *
 * @phpstan-type Gps array{lat: float, lng: float, captured_at: int|null}
 */
final class Attachment_Gps {

	/**
	 * Reader.
	 *
	 * @var Gps_Reader
	 */
	private Gps_Reader $reader;

	/**
	 * Creates the service.
	 *
	 * @param Gps_Reader|null $reader Reader; a new instance if omitted.
	 */
	public function __construct( ?Gps_Reader $reader = null ) {
		$this->reader = $reader ?? new Gps_Reader();
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'on_generate_metadata' ), 10, 2 );
	}

	/**
	 * Reads the GPS data of a fresh upload into the cache.
	 *
	 * Not typed: core passes the values of the filter.
	 *
	 * @param mixed $metadata      Attachment metadata.
	 * @param mixed $attachment_id Attachment ID.
	 * @return mixed The metadata, unchanged.
	 */
	public function on_generate_metadata( $metadata, $attachment_id ) {
		if ( is_numeric( $attachment_id ) ) {
			$this->get( (int) $attachment_id, true );
		}

		return $metadata;
	}

	/**
	 * GPS data of an image.
	 *
	 * @param int  $attachment_id Attachment ID.
	 * @param bool $refresh       Read the file again instead of the cache.
	 * @return array|null Null if the image has no GPS data.
	 * @phpstan-return Gps|null
	 */
	public function get( int $attachment_id, bool $refresh = false ): ?array {
		if ( 'attachment' !== get_post_type( $attachment_id ) || ! wp_attachment_is_image( $attachment_id ) ) {
			return null;
		}

		/**
		 * Filters the GPS data of an image before its file is read.
		 *
		 * Return array( 'lat' => float, 'lng' => float, 'captured_at' => int|string|null )
		 * to supply the data (e.g. for images whose GPS data was removed from
		 * the files), or null to let HEJ Location read the file.
		 *
		 * @since 0.3.0
		 *
		 * @param array|null $gps           GPS data, null by default.
		 * @param int        $attachment_id Attachment ID.
		 */
		$filtered = apply_filters( 'hejlocation_attachment_gps', null, $attachment_id );
		$filtered = self::validate( $filtered );

		if ( null !== $filtered ) {
			return $filtered;
		}

		if ( ! $refresh ) {
			$cached = get_post_meta( $attachment_id, Meta_Registry::ATTACHMENT_GPS, true );

			if ( is_array( $cached ) && ! empty( $cached['none'] ) ) {
				return null;
			}

			$cached = self::validate( $cached );

			if ( null !== $cached ) {
				return $cached;
			}
		}

		$path = wp_get_original_image_path( $attachment_id );
		$gps  = is_string( $path ) ? $this->reader->read( $path ) : null;

		update_post_meta( $attachment_id, Meta_Registry::ATTACHMENT_GPS, $gps ?? array( 'none' => true ) );

		return $gps;
	}

	/**
	 * Checks GPS data from a filter or the cache.
	 *
	 * @param mixed $value Value.
	 * @return array|null
	 * @phpstan-return Gps|null
	 */
	public static function validate( mixed $value ): ?array {
		if ( ! is_array( $value ) ) {
			return null;
		}

		$lat = Meta_Registry::coordinate( $value['lat'] ?? null, 90.0 );
		$lng = Meta_Registry::coordinate( $value['lng'] ?? null, 180.0 );

		// Also for filter results: 0/0 from another plugin is no position either.
		if ( null === $lat || null === $lng || Location::is_null_island( $lat, $lng ) ) {
			return null;
		}

		$captured_at = $value['captured_at'] ?? null;

		if ( is_string( $captured_at ) && '' !== $captured_at && ! is_numeric( $captured_at ) ) {
			$captured_at = strtotime( $captured_at );
		}

		return array(
			'lat'         => $lat,
			'lng'         => $lng,
			'captured_at' => is_numeric( $captured_at ) ? (int) $captured_at : null,
		);
	}
}
