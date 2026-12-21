<?php
/**
 * Post meta registration.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Meta;

use HejChris\Location\Location\Name_Origin;
use HejChris\Location\Location\Precision;
use HejChris\Location\Location\Source;
use HejChris\Location\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the location meta fields for every enabled post type.
 *
 * The meta keys live here as constants, so the repository and the
 * uninstaller use exactly the same names.
 *
 * None of the fields is shown in the REST API in 0.1.0. A later stage adds a
 * dedicated output that only contains public locations and never the exact
 * coordinates.
 */
final class Meta_Registry {

	/**
	 * Coordinates in storage precision: array( 'lat' => float, 'lng' => float ).
	 *
	 * Its presence marks a post as having a HEJ Location location.
	 *
	 * @var string
	 */
	public const string EXACT = '_hej_location_exact';

	/**
	 * ISO 3166-1 alpha-2 country code.
	 *
	 * @var string
	 */
	public const string COUNTRY = '_hej_location_country';

	/**
	 * Output precision of the post (a Precision value).
	 *
	 * @var string
	 */
	public const string PRECISION = '_hej_location_precision';

	/**
	 * Origin of the place name (a Name_Origin value).
	 *
	 * @var string
	 */
	public const string NAME_ORIGIN = '_hej_location_name_origin';

	/**
	 * Origin of the coordinates (a Source value).
	 *
	 * @var string
	 */
	public const string SOURCE = '_hej_location_source';

	/**
	 * Geodata latitude, in output precision only.
	 *
	 * @var string
	 */
	public const string GEO_LATITUDE = 'geo_latitude';

	/**
	 * Geodata longitude, in output precision only.
	 *
	 * @var string
	 */
	public const string GEO_LONGITUDE = 'geo_longitude';

	/**
	 * Geodata place name.
	 *
	 * @var string
	 */
	public const string GEO_ADDRESS = 'geo_address';

	/**
	 * Geodata visibility: 1 public, 0 private. Missing means private.
	 *
	 * @var string
	 */
	public const string GEO_PUBLIC = 'geo_public';

	/**
	 * Prefix shared by all keys of this plugin.
	 *
	 * @var string
	 */
	public const string OWN_PREFIX = '_hej_location_';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Creates the registry.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Keys that belong to this plugin only.
	 *
	 * @return string[]
	 */
	public static function own_keys(): array {
		return array( self::EXACT, self::COUNTRY, self::PRECISION, self::NAME_ORIGIN, self::SOURCE );
	}

	/**
	 * WordPress Geodata keys, shared with other plugins.
	 *
	 * @return string[]
	 */
	public static function geo_keys(): array {
		return array( self::GEO_LATITUDE, self::GEO_LONGITUDE, self::GEO_ADDRESS, self::GEO_PUBLIC );
	}

	/**
	 * All keys written by the repository.
	 *
	 * @return string[]
	 */
	public static function all_keys(): array {
		return array_merge( self::own_keys(), self::geo_keys() );
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// Late on init so post types registered on init are known. Priority 25
		// runs after HEJ Microblog (20), which registers the Geodata fields
		// with REST access for its editor; see register_geo_meta().
		add_action( 'init', array( $this, 'register_meta' ), 25 );
	}

	/**
	 * Registers the fields for all enabled post types.
	 *
	 * @return void
	 */
	public function register_meta(): void {
		foreach ( $this->settings->enabled_post_types() as $post_type ) {
			$this->register_own_meta( $post_type );
			$this->register_geo_meta( $post_type );
		}
	}

	/**
	 * Registers the plugin's own fields.
	 *
	 * @param string $post_type Post type.
	 * @return void
	 */
	private function register_own_meta( string $post_type ): void {
		$fields = array(
			self::EXACT       => array(
				'type'              => 'object',
				'description'       => 'Coordinates in storage precision.',
				'sanitize_callback' => array( self::class, 'sanitize_exact' ),
			),
			self::COUNTRY     => array(
				'type'              => 'string',
				'description'       => 'ISO 3166-1 alpha-2 country code.',
				'sanitize_callback' => array( self::class, 'sanitize_country' ),
			),
			self::PRECISION   => array(
				'type'              => 'string',
				'description'       => 'Output precision.',
				'sanitize_callback' => array( self::class, 'sanitize_precision' ),
			),
			self::NAME_ORIGIN => array(
				'type'              => 'string',
				'description'       => 'Origin of the place name.',
				'sanitize_callback' => array( self::class, 'sanitize_name_origin' ),
			),
			self::SOURCE      => array(
				'type'              => 'string',
				'description'       => 'Origin of the coordinates.',
				'sanitize_callback' => array( self::class, 'sanitize_source' ),
			),
		);

		foreach ( $fields as $key => $args ) {
			register_post_meta( $post_type, $key, $this->args( $args ) );
		}
	}

	/**
	 * Registers the Geodata fields where no one else did.
	 *
	 * Other code (HEJ Microblog, Simple Location) may register the same keys
	 * with REST access for its own editor. Registering them again here would
	 * replace that registration and break it, so a foreign registration wins.
	 *
	 * @param string $post_type Post type.
	 * @return void
	 */
	private function register_geo_meta( string $post_type ): void {
		$fields = array(
			self::GEO_LATITUDE  => array(
				'type'              => 'string',
				'description'       => 'Latitude in output precision.',
				'sanitize_callback' => array( self::class, 'sanitize_latitude' ),
			),
			self::GEO_LONGITUDE => array(
				'type'              => 'string',
				'description'       => 'Longitude in output precision.',
				'sanitize_callback' => array( self::class, 'sanitize_longitude' ),
			),
			self::GEO_ADDRESS   => array(
				'type'              => 'string',
				'description'       => 'Place name.',
				'sanitize_callback' => 'sanitize_text_field',
			),
			self::GEO_PUBLIC    => array(
				'type'              => 'integer',
				'description'       => 'Whether the location is public (1) or private (0).',
				'sanitize_callback' => array( self::class, 'sanitize_public' ),
			),
		);

		foreach ( $fields as $key => $args ) {
			if ( registered_meta_key_exists( 'post', $key, $post_type ) || registered_meta_key_exists( 'post', $key, '' ) ) {
				continue;
			}

			register_post_meta( $post_type, $key, $this->args( $args ) );
		}
	}

	/**
	 * Completes the arguments shared by all fields.
	 *
	 * @param array<string, mixed> $args Field arguments.
	 * @return array<string, mixed>
	 */
	private function args( array $args ): array {
		return array_merge(
			array(
				'single'        => true,
				'show_in_rest'  => false,
				'auth_callback' => array( self::class, 'can_edit' ),
			),
			$args
		);
	}

	/**
	 * Auth callback: only users who may edit the post may change its location.
	 *
	 * Not typed: core passes the values of the auth_{$object_type}_meta_{$meta_key} filter.
	 *
	 * @param mixed $allowed   Whether the user can add the meta (ignored).
	 * @param mixed $meta_key  Meta key.
	 * @param mixed $object_id Post ID.
	 * @return bool
	 */
	public static function can_edit( $allowed, $meta_key, $object_id ): bool {
		unset( $allowed, $meta_key );

		return current_user_can( 'edit_post', absint( $object_id ) );
	}

	/**
	 * Sanitizes the exact coordinates.
	 *
	 * @param mixed $value Raw value.
	 * @return array{lat: float, lng: float}|array{}
	 */
	public static function sanitize_exact( $value ): array {
		if ( ! is_array( $value ) || ! isset( $value['lat'], $value['lng'] ) ) {
			return array();
		}

		$lat = self::coordinate( $value['lat'], 90.0 );
		$lng = self::coordinate( $value['lng'], 180.0 );

		if ( null === $lat || null === $lng ) {
			return array();
		}

		return array(
			'lat' => $lat,
			'lng' => $lng,
		);
	}

	/**
	 * Sanitizes a latitude.
	 *
	 * @param mixed $value Raw value.
	 * @return string Empty if invalid.
	 */
	public static function sanitize_latitude( $value ): string {
		$lat = self::coordinate( $value, 90.0 );

		return null === $lat ? '' : (string) $lat;
	}

	/**
	 * Sanitizes a longitude.
	 *
	 * @param mixed $value Raw value.
	 * @return string Empty if invalid.
	 */
	public static function sanitize_longitude( $value ): string {
		$lng = self::coordinate( $value, 180.0 );

		return null === $lng ? '' : (string) $lng;
	}

	/**
	 * Sanitizes the visibility flag.
	 *
	 * @param mixed $value Raw value.
	 * @return int 1 or 0.
	 */
	public static function sanitize_public( $value ): int {
		return filter_var( $value, FILTER_VALIDATE_BOOLEAN ) ? 1 : 0;
	}

	/**
	 * Sanitizes a country code.
	 *
	 * @param mixed $value Raw value.
	 * @return string Upper-case alpha-2 code or empty.
	 */
	public static function sanitize_country( $value ): string {
		$code = is_string( $value ) ? strtoupper( trim( $value ) ) : '';

		return 1 === preg_match( '/^[A-Z]{2}$/', $code ) ? $code : '';
	}

	/**
	 * Sanitizes a precision value.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_precision( $value ): string {
		return ( Precision::tryFrom( is_string( $value ) ? $value : '' ) ?? Precision::LOCALITY )->value;
	}

	/**
	 * Sanitizes a name origin value.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_name_origin( $value ): string {
		// Unknown means manual: an unknown name must never be overwritten.
		return ( Name_Origin::tryFrom( is_string( $value ) ? $value : '' ) ?? Name_Origin::MANUAL )->value;
	}

	/**
	 * Sanitizes a source value.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_source( $value ): string {
		return ( Source::tryFrom( is_string( $value ) ? $value : '' ) ?? Source::MANUAL )->value;
	}

	/**
	 * Parses a coordinate within +/- $limit.
	 *
	 * @param mixed $value Raw value.
	 * @param float $limit Absolute limit (90 or 180).
	 * @return float|null Null if invalid.
	 */
	public static function coordinate( mixed $value, float $limit ): ?float {
		if ( ! is_numeric( $value ) ) {
			return null;
		}

		$number = (float) $value;

		return is_finite( $number ) && abs( $number ) <= $limit ? $number : null;
	}
}
