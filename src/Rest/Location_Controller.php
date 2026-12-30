<?php
/**
 * REST endpoint for the location of a post.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Rest;

use HejChris\HejLocation\Location\Legacy_Geo;
use HejChris\HejLocation\Location\Location_Input;
use HejChris\HejLocation\Location\Repository;
use HejChris\HejLocation\Settings\Settings;
use InvalidArgumentException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET, PUT and DELETE hej-location/v1/posts/<id>/location.
 *
 * For the block editor. The answer contains the exact coordinates, so the
 * route is open only to users who may edit this one post; public output
 * never goes through here. Writes only through the Repository.
 */
final class Location_Controller {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Creates the controller.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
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
		$id = array(
			'id' => array(
				'description' => __( 'Post ID.', 'hej-location' ),
				'type'        => 'integer',
				'minimum'     => 1,
				'required'    => true,
			),
		);

		register_rest_route(
			Database_Controller::REST_NAMESPACE,
			'/posts/(?P<id>\d+)/location',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get' ),
					'permission_callback' => array( $this, 'can_edit' ),
					'args'                => $id,
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'put' ),
					'permission_callback' => array( $this, 'can_edit' ),
					'args'                => $id + Location_Input::schema() + array(
						'use_current' => array(
							'description' => __( 'Use as current location: 1 yes, 0 no, empty automatic.', 'hej-location' ),
							'type'        => 'string',
							'enum'        => array( '', '0', '1' ),
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete' ),
					'permission_callback' => array( $this, 'can_edit' ),
					'args'                => $id,
				),
			)
		);
	}

	/**
	 * Permission: the post exists, its type is enabled, and the user may edit it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_edit( WP_REST_Request $request ): bool|WP_Error {
		$post_id   = (int) $request->get_param( 'id' );
		$post_type = get_post_type( $post_id );

		if ( ! is_string( $post_type ) || ! $this->settings->is_enabled( $post_type ) ) {
			return new WP_Error( 'rest_post_invalid_id', __( 'Invalid post ID.', 'hej-location' ), array( 'status' => 404 ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to edit the location of this post.', 'hej-location' ), array( 'status' => rest_authorization_required_code() ) );
		}

		return true;
	}

	/**
	 * GET: the location, or foreign Geodata that could be adopted.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( $this->state( (int) $request->get_param( 'id' ) ) );
	}

	/**
	 * PUT: saves the location.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function put( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post_id = (int) $request->get_param( 'id' );
		$data    = array();

		foreach ( array_keys( Location_Input::schema() ) as $key ) {
			$data[ $key ] = $request->get_param( $key );
		}

		try {
			$location = Location_Input::from_array( $data );
		} catch ( InvalidArgumentException $e ) {
			$message = Location_Input::ERROR_NULL_ISLAND === $e->getCode()
				? __( 'The coordinates 0/0 are not a valid location. They usually mean that no position was known.', 'hej-location' )
				: __( 'The location is invalid.', 'hej-location' );

			return new WP_Error( 'rest_invalid_param', $message, array( 'status' => 400 ) );
		}

		$repository = new Repository( $this->settings );
		$choice     = $request->get_param( 'use_current' );

		// Before save(): the current location is decided on location_saved
		// and must see the new choice.
		if ( is_string( $choice ) ) {
			$repository->set_use_current( $post_id, $choice );
		}

		$repository->save( $post_id, $location );

		return new WP_REST_Response( $this->state( $post_id ) );
	}

	/**
	 * DELETE: removes the location.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function delete( WP_REST_Request $request ): WP_REST_Response {
		$post_id = (int) $request->get_param( 'id' );

		( new Repository( $this->settings ) )->delete( $post_id );

		return new WP_REST_Response( $this->state( $post_id ) );
	}

	/**
	 * Response body: location (as stored, with exact coordinates and the
	 * choice "use as current location") and legacy Geodata.
	 *
	 * @param int $post_id Post ID.
	 * @return array{location: array<string, mixed>|null, legacy: array<string, mixed>|null}
	 */
	private function state( int $post_id ): array {
		$repository = new Repository( $this->settings );
		$location   = $repository->get( $post_id );

		return array(
			'location' => null === $location ? null : Location_Input::to_array( $location ) + array( 'use_current' => $repository->use_current( $post_id ) ),
			'legacy'   => null === $location ? ( new Legacy_Geo( $this->settings ) )->find( $post_id ) : null,
		);
	}
}
