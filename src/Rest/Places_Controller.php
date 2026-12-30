<?php
/**
 * REST endpoints for place search.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Rest;

use HejChris\HejLocation\Location\Precision;
use HejChris\HejLocation\Places\Formatter;
use HejChris\HejLocation\Places\GeoNames_Provider;
use HejChris\HejLocation\Places\Language;
use HejChris\HejLocation\Places\Place;
use HejChris\HejLocation\Places\Providers;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET hej-location/v1/places and hej-location/v1/places/reverse.
 *
 * For the editor (stage 3): anyone who can edit posts may look up places.
 * Answers only come from the local database.
 */
final class Places_Controller {

	/**
	 * Registers the hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$lang = array(
			'description' => __( 'Language of the place names; empty for the GeoNames standard names. Default: language of the site.', 'hej-location' ),
			'type'        => 'string',
			'enum'        => Language::SUPPORTED,
		);

		register_rest_route(
			Database_Controller::REST_NAMESPACE,
			'/places',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'search' ),
				'permission_callback' => array( $this, 'can_search' ),
				'args'                => array(
					'search' => array(
						'description' => __( 'Beginning of the place name.', 'hej-location' ),
						'type'        => 'string',
						'required'    => true,
						'minLength'   => GeoNames_Provider::MIN_QUERY,
						'maxLength'   => 100,
					),
					'lang'   => $lang,
					'limit'  => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => GeoNames_Provider::MAX_RESULTS,
						'default' => GeoNames_Provider::MAX_RESULTS,
					),
				),
			)
		);

		register_rest_route(
			Database_Controller::REST_NAMESPACE,
			'/places/reverse',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'reverse' ),
				'permission_callback' => array( $this, 'can_search' ),
				'args'                => array(
					'lat'       => array(
						'type'     => 'number',
						'required' => true,
						'minimum'  => -90,
						'maximum'  => 90,
					),
					'lng'       => array(
						'type'     => 'number',
						'required' => true,
						'minimum'  => -180,
						'maximum'  => 180,
					),
					'precision' => array(
						'type'    => 'string',
						'enum'    => array_map( static fn( Precision $p ): string => $p->value, Precision::cases() ),
						'default' => Precision::LOCALITY->value,
					),
					'lang'      => $lang,
				),
			)
		);
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public function can_search(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * GET places.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function search( WP_REST_Request $request ): WP_REST_Response {
		$places = Providers::active()->search(
			sanitize_text_field( (string) $request->get_param( 'search' ) ),
			$this->lang( $request ),
			(int) $request->get_param( 'limit' )
		);

		$formatter = new Formatter();

		return new WP_REST_Response( array_map( static fn( Place $place ): array => self::place( $place, $formatter ), $places ) );
	}

	/**
	 * GET places/reverse.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function reverse( WP_REST_Request $request ): WP_REST_Response {
		$provider = Providers::active();
		$place    = $provider->reverse(
			(float) $request->get_param( 'lat' ),
			(float) $request->get_param( 'lng' ),
			$this->lang( $request ),
			Precision::tryFrom( (string) $request->get_param( 'precision' ) ) ?? Precision::LOCALITY
		);

		if ( null === $place ) {
			return new WP_REST_Response( null );
		}

		// "limited": the provider could answer at most with the country
		// (only base data loaded); the editor then shows a hint.
		return new WP_REST_Response( self::place( $place, new Formatter() ) + array( 'limited' => $provider->is_limited() ) );
	}

	/**
	 * A place for the response, with the name as it would be stored.
	 *
	 * @param Place     $place     Place.
	 * @param Formatter $formatter Formatter.
	 * @return array<string, mixed>
	 */
	private static function place( Place $place, Formatter $formatter ): array {
		return $place->to_array() + array( 'address' => $formatter->format( $place ) );
	}

	/**
	 * Language from the request, else the site language.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	private function lang( WP_REST_Request $request ): string {
		$lang = $request->get_param( 'lang' );

		return null === $lang ? Language::current() : ( Language::sanitize( $lang ) ?? Language::current() );
	}
}
