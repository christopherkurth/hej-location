<?php
/**
 * REST endpoint for the current location.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Rest;

use HejChris\HejLocation\Current\Builder;
use HejChris\HejLocation\Current\Current_Source;
use HejChris\HejLocation\Current\Editor_State;
use HejChris\HejLocation\Current\Public_State;
use HejChris\HejLocation\Current\Store;
use HejChris\HejLocation\Location\Location_Input;
use HejChris\HejLocation\Location\Name_Origin;
use InvalidArgumentException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET, PUT and DELETE hej-location/v1/current.
 *
 * GET without context is public and cacheable (one minute): name, country,
 * level, times, stale and mode, never coordinates. GET with context=edit,
 * PUT and DELETE need the capability on the source site (when following),
 * with the wp_rest nonce for cookie authentication. They answer with the
 * editor state, also without coordinates: the dashboard does not need them.
 */
final class Current_Controller {

	/**
	 * Seconds a public answer may be cached.
	 *
	 * @var int
	 */
	public const int MAX_AGE = 60;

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
		$input = Location_Input::schema();

		register_rest_route(
			Database_Controller::REST_NAMESPACE,
			'/current',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get' ),
					'permission_callback' => array( $this, 'can_read' ),
					'args'                => array(
						'context' => array(
							'type'    => 'string',
							'enum'    => array( 'view', 'edit' ),
							'default' => 'view',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'put' ),
					'permission_callback' => array( $this, 'can_set' ),
					'args'                => array(
						'lat'         => $input['lat'],
						'lng'         => $input['lng'],
						'precision'   => $input['precision'],
						'address'     => $input['address'],
						'name_origin' => $input['name_origin'],
						'source'      => array(
							'type'    => 'string',
							'enum'    => array( Current_Source::MANUAL->value, Current_Source::DEVICE->value ),
							'default' => Current_Source::MANUAL->value,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete' ),
					'permission_callback' => array( $this, 'can_set' ),
				),
			)
		);
	}

	/**
	 * Permission for GET: public, the edit context only with the capability.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_read( WP_REST_Request $request ): bool|WP_Error {
		return 'edit' === $request->get_param( 'context' ) ? $this->can_set() : true;
	}

	/**
	 * Permission for changes: the capability on the source site.
	 *
	 * @return true|WP_Error
	 */
	public function can_set(): bool|WP_Error {
		if ( ( new Store() )->can_set( get_current_user_id() ) ) {
			return true;
		}

		return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to set the current location.', 'hej-location' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * GET.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get( WP_REST_Request $request ): WP_REST_Response {
		if ( 'edit' === $request->get_param( 'context' ) ) {
			return $this->editor_response();
		}

		$response = new WP_REST_Response( ( new Public_State() )->build() );
		$response->header( 'Cache-Control', 'public, max-age=' . self::MAX_AGE );

		return $response;
	}

	/**
	 * PUT: sets the current location by hand or from the device; now is its time.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function put( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$store = new Store();

		if ( ! $store->is_active() ) {
			return self::disabled();
		}

		$source = Current_Source::tryFrom( (string) $request->get_param( 'source' ) ) ?? Current_Source::MANUAL;

		try {
			$location = Location_Input::from_array(
				array(
					'lat'         => $request->get_param( 'lat' ),
					'lng'         => $request->get_param( 'lng' ),
					'precision'   => $request->get_param( 'precision' ),
					'address'     => $request->get_param( 'address' ),
					'name_origin' => $request->get_param( 'name_origin' ) ?? Name_Origin::AUTO->value,
					'source'      => Current_Source::DEVICE === $source ? 'device' : 'manual',
					// The current location is public by definition.
					'public'      => true,
				)
			);
		} catch ( InvalidArgumentException $e ) {
			$message = Location_Input::ERROR_NULL_ISLAND === $e->getCode()
				? __( 'The coordinates 0/0 are not a valid location. They usually mean that no position was known.', 'hej-location' )
				: __( 'The location is invalid.', 'hej-location' );

			return new WP_Error( 'rest_invalid_param', $message, array( 'status' => 400 ) );
		}

		$store->set( ( new Builder( $store ) )->from_input( $location, $source, get_current_user_id() ) );

		return $this->editor_response();
	}

	/**
	 * DELETE: empties the current location.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete(): WP_REST_Response|WP_Error {
		$store = new Store();

		if ( ! $store->is_active() ) {
			return self::disabled();
		}

		$store->clear();

		return $this->editor_response();
	}

	/**
	 * Editor state as response, never cached.
	 *
	 * @return WP_REST_Response
	 */
	private function editor_response(): WP_REST_Response {
		$response = new WP_REST_Response( ( new Editor_State() )->build() );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Error: switched off here or on the source.
	 *
	 * @return WP_Error
	 */
	private static function disabled(): WP_Error {
		return new WP_Error( 'hejlocation_current_disabled', __( 'The current location is switched off.', 'hej-location' ), array( 'status' => 409 ) );
	}
}
