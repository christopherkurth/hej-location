<?php
/**
 * REST endpoint for the GPS data of images.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Rest;

use HejChris\HejLocation\Media\Attachment_Gps;
use HejChris\HejLocation\Media\Post_Images;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET hej-location/v1/attachments/gps?ids=1,2,3.
 *
 * Returns only images with GPS data, with exact coordinates, for the "location
 * from photo" list. The route needs upload_files; each image additionally
 * needs edit_post, others are left out without an error, so the list does
 * not reveal which images of other people have GPS data.
 */
final class Attachments_Controller {

	/**
	 * GPS service.
	 *
	 * @var Attachment_Gps
	 */
	private Attachment_Gps $gps;

	/**
	 * Creates the controller.
	 *
	 * @param Attachment_Gps $gps GPS service.
	 */
	public function __construct( Attachment_Gps $gps ) {
		$this->gps = $gps;
	}

	/**
	 * Registers the hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			Database_Controller::REST_NAMESPACE,
			'/attachments/gps',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get' ),
				'permission_callback' => static fn(): bool => current_user_can( 'upload_files' ),
				'args'                => array(
					'ids'     => array(
						'description' => __( 'Attachment IDs, comma-separated.', 'hej-location' ),
						'type'        => 'array',
						'items'       => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'minItems'    => 1,
						'maxItems'    => Post_Images::MAX,
						'required'    => true,
					),
					'refresh' => array(
						'description' => __( 'Read the files again instead of the cached data.', 'hej-location' ),
						'type'        => 'boolean',
						'default'     => false,
					),
				),
			)
		);
	}

	/**
	 * GET: images with GPS data, in the order of the IDs.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get( WP_REST_Request $request ): WP_REST_Response {
		$ids     = array_unique( array_map( 'intval', (array) $request->get_param( 'ids' ) ) );
		$refresh = (bool) $request->get_param( 'refresh' );
		$items   = array();

		foreach ( $ids as $id ) {
			if ( $id <= 0 || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}

			$gps = $this->gps->get( $id, $refresh );

			if ( null === $gps ) {
				continue;
			}

			$file      = get_attached_file( $id );
			$thumbnail = wp_get_attachment_image_url( $id, 'thumbnail' );

			$items[] = array(
				'id'          => $id,
				'filename'    => is_string( $file ) ? wp_basename( $file ) : '',
				'thumbnail'   => is_string( $thumbnail ) ? $thumbnail : '',
				'captured_at' => null === $gps['captured_at'] ? '' : gmdate( 'Y-m-d\TH:i:s\Z', $gps['captured_at'] ),
				'lat'         => $gps['lat'],
				'lng'         => $gps['lng'],
			);
		}

		return new WP_REST_Response( $items );
	}
}
