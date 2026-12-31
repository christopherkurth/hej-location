<?php
/**
 * REST endpoint for the live current location on maps.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Rest;

use HejChris\HejLocation\Map\Renderer;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET hej-location/v1/map/current?map=<key>: where the current location
 * sits on a map, so a page from a cache can move its dot.
 *
 * Public, and it only gives what the map itself shows: the grid position
 * in viewBox units and the name. Never coordinates.
 *
 * A map is named by the md5 part of its cache key (data-map on the
 * figure). Only maps a page has rendered are known, so nobody can make the
 * site build and store maps for arbitrary parameters. When the stored map
 * is outdated, it is built again into the same transient the next page
 * view would use.
 */
final class Map_Controller {

	/**
	 * Seconds a public answer may be cached, as for /current.
	 *
	 * @var int
	 */
	public const int MAX_AGE = 60;

	/**
	 * Map renderer.
	 *
	 * @var Renderer
	 */
	private Renderer $renderer;

	/**
	 * Creates the controller.
	 *
	 * @param Renderer $renderer Map renderer.
	 */
	public function __construct( Renderer $renderer ) {
		$this->renderer = $renderer;
	}

	/**
	 * Registers the hooks.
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
			'/map/current',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'map' => array(
						'type'     => 'string',
						'required' => true,
						'pattern'  => '^[0-9a-f]{32}$',
					),
				),
			)
		);
	}

	/**
	 * GET: position of the current location on a map.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$args = $this->renderer->stored_args( Renderer::CACHE_PREFIX . (string) $request->get_param( 'map' ) );

		if ( null === $args || ! $args['show_current'] ) {
			return new WP_Error( 'hejlocation_unknown_map', __( 'Unknown map.', 'hej-location' ), array( 'status' => 404 ) );
		}

		$result  = $this->renderer->cached( $args );
		$stats   = $result['stats'];
		$marker  = $stats['current'] ? $this->renderer->marker() : null;
		$current = null;

		if ( null !== $marker && $stats['current_x'] >= 0 ) {
			$current = array(
				'x'          => $stats['current_x'],
				'y'          => $stats['current_y'],
				'name'       => $marker['name'],
				'expires_at' => $marker['expires_at'],
			);
		}

		$response = new WP_REST_Response(
			array(
				'view_box' => $stats['view_box'],
				'current'  => $current,
			)
		);
		$response->header( 'Cache-Control', 'public, max-age=' . self::MAX_AGE );

		return $response;
	}
}
