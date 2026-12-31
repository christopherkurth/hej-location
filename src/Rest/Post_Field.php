<?php
/**
 * REST field hejlocation on wp/v2 posts.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Rest;

use HejChris\HejLocation\Location\Precision;
use HejChris\HejLocation\Location\Public_Location;
use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the public location to the wp/v2 responses of enabled post types.
 *
 * The value is Public_Location's package or null, the same in every context:
 * editors get _hejlocation_exact only from hej-location/v1, never here.
 * Read-only; locations are written through hej-location/v1.
 */
final class Post_Field {

	/**
	 * Field name.
	 *
	 * @var string
	 */
	public const string FIELD = 'hejlocation';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Public location.
	 *
	 * @var Public_Location
	 */
	private Public_Location $public_location;

	/**
	 * Creates the field.
	 *
	 * @param Settings        $settings        Settings.
	 * @param Public_Location $public_location Public location.
	 */
	public function __construct( Settings $settings, Public_Location $public_location ) {
		$this->settings        = $settings;
		$this->public_location = $public_location;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_field' ) );
	}

	/**
	 * Registers the field for every enabled post type that is in the REST API.
	 *
	 * @return void
	 */
	public function register_field(): void {
		$types = array_values(
			array_filter(
				$this->settings->enabled_post_types(),
				static function ( string $type ): bool {
					$object = get_post_type_object( $type );

					return null !== $object && $object->show_in_rest;
				}
			)
		);

		if ( array() === $types ) {
			return;
		}

		register_rest_field(
			$types,
			self::FIELD,
			array(
				'get_callback' => array( $this, 'get_value' ),
				'schema'       => self::schema(),
			)
		);
	}

	/**
	 * Value of the field.
	 *
	 * Not typed: REST callback.
	 *
	 * @param mixed $item Prepared response data (with id).
	 * @return array<string, mixed>|null
	 */
	public function get_value( $item ): ?array {
		$post_id = is_array( $item ) && isset( $item['id'] ) && is_numeric( $item['id'] ) ? (int) $item['id'] : 0;

		return $post_id > 0 ? $this->public_location->for_post( $post_id ) : null;
	}

	/**
	 * JSON schema of the field.
	 *
	 * @return array<string, mixed>
	 */
	public static function schema(): array {
		$text       = array(
			'type'    => array( 'string', 'null' ),
			'context' => array( 'view', 'embed', 'edit' ),
		);
		$coordinate = array(
			'type'    => array( 'number', 'null' ),
			'context' => array( 'view', 'embed', 'edit' ),
		);

		return array(
			'description' => 'Public location of the post at its output precision, or null if it is not public.',
			'type'        => array( 'object', 'null' ),
			'context'     => array( 'view', 'embed', 'edit' ),
			'readonly'    => true,
			'properties'  => array(
				'name'         => array_merge( $text, array( 'description' => 'Place name as shown.' ) ),
				'place'        => array_merge( $text, array( 'description' => 'Locality.' ) ),
				'region'       => array_merge( $text, array( 'description' => 'Region.' ) ),
				'country'      => array_merge( $text, array( 'description' => 'Country.' ) ),
				'country_code' => array_merge( $text, array( 'description' => 'ISO 3166-1 alpha-2 country code.' ) ),
				'precision'    => array(
					'description' => 'Output precision.',
					'type'        => 'string',
					'enum'        => array_map( static fn ( Precision $p ): string => $p->value, Precision::cases() ),
					'context'     => array( 'view', 'embed', 'edit' ),
				),
				'latitude'     => array_merge( $coordinate, array( 'description' => 'Latitude at the output precision; null at precision country.' ) ),
				'longitude'    => array_merge( $coordinate, array( 'description' => 'Longitude at the output precision; null at precision country.' ) ),
			),
		);
	}
}
