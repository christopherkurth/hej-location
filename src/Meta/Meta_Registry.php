<?php
/**
 * Post meta registration.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Meta;

use HejChris\HejLocation\Location\Name_Origin;
use HejChris\HejLocation\Location\Precision;
use HejChris\HejLocation\Location\Source;
use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the location meta fields for every enabled post type.
 *
 * The meta keys live here as constants, so the repository and the
 * uninstaller use exactly the same names.
 *
 * None of the fields is shown in the REST API. Public locations go out through
 * Location\Public_Location, which reads geo_* at the output precision and
 * never _hejlocation_exact.
 */
final class Meta_Registry {

	/**
	 * Coordinates in storage precision: array( 'lat' => float, 'lng' => float ).
	 *
	 * Its presence marks a post as having a HEJ Location location.
	 *
	 * @var string
	 */
	public const string EXACT = '_hejlocation_exact';

	/**
	 * ISO 3166-1 alpha-2 country code.
	 *
	 * @var string
	 */
	public const string COUNTRY = '_hejlocation_country';

	/**
	 * Output precision of the post (a Precision value).
	 *
	 * @var string
	 */
	public const string PRECISION = '_hejlocation_precision';

	/**
	 * Origin of the place name (a Name_Origin value).
	 *
	 * @var string
	 */
	public const string NAME_ORIGIN = '_hejlocation_name_origin';

	/**
	 * Origin of the coordinates (a Source value).
	 *
	 * @var string
	 */
	public const string SOURCE = '_hejlocation_source';

	/**
	 * When the location was taken, ISO 8601 in UTC ("2026-12-21T10:00:00Z").
	 *
	 * Photo capture time, else the moment it was entered. Stage 4 decides
	 * with it whether a current location is still fresh.
	 *
	 * @var string
	 */
	public const string CAPTURED_AT = '_hejlocation_captured_at';

	/**
	 * Whether the post location may become the current location of the site.
	 *
	 * Missing: automatic (yes if the post is fresh). '1': yes, under "newest
	 * wins". '0': no. Written only when the author ticks or unticks it, so an
	 * untouched checkbox never stores an outdated default.
	 *
	 * @var string
	 */
	public const string USE_CURRENT = '_hejlocation_use_current';

	/**
	 * User who last saved the location or changed "use as current location"
	 * (user ID, since 1.0.3).
	 *
	 * Cron publishes scheduled posts without a user; Current\Post_Listener
	 * then checks this one. Missing for older posts. Only the repository
	 * writes it: a user who could set it could borrow someone else's rights.
	 *
	 * @var string
	 */
	public const string SET_BY = '_hejlocation_set_by';

	/**
	 * Change counter for the block editor (integer, no location data).
	 *
	 * The location is saved through its own endpoint, not as post meta.
	 * Bumping this counter makes the post dirty, so "Update" becomes active
	 * when only the location changed.
	 *
	 * @var string
	 */
	public const string REV = '_hejlocation_rev';

	/**
	 * Cached parts of the place name (place, region, country) at the output
	 * precision, see Location\Place_Parts. A cache, never registered for REST.
	 *
	 * @var string
	 */
	public const string PARTS = '_hejlocation_parts';

	/**
	 * Attachment meta: cached GPS data of the original image file,
	 * array( 'lat', 'lng', 'captured_at' ) or array( 'none' => true ).
	 *
	 * @var string
	 */
	public const string ATTACHMENT_GPS = '_hejlocation_gps';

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
	public const string OWN_PREFIX = '_hejlocation_';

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
		return array( self::EXACT, self::COUNTRY, self::PRECISION, self::NAME_ORIGIN, self::SOURCE, self::CAPTURED_AT, self::USE_CURRENT, self::SET_BY, self::PARTS );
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
			self::CAPTURED_AT => array(
				'type'              => 'string',
				'description'       => 'When the location was taken (ISO 8601, UTC).',
				'sanitize_callback' => array( self::class, 'sanitize_captured_at' ),
			),
			self::USE_CURRENT => array(
				'type'              => 'string',
				'description'       => 'Use as current location: 1 yes, 0 no, missing automatic.',
				'sanitize_callback' => array( self::class, 'sanitize_use_current' ),
			),
			self::SET_BY      => array(
				'type'              => 'integer',
				'description'       => 'User who last saved the location or the choice.',
				'sanitize_callback' => 'absint',
			),
		);

		foreach ( $fields as $key => $args ) {
			// Nobody may write these fields through the generic meta ways of
			// core (XML-RPC custom fields): that would skip the validation, the
			// rounding and the permission checks of REST and the meta box,
			// which write through the repository and do not ask this callback.
			register_post_meta( $post_type, $key, $this->args( array( 'auth_callback' => '__return_false' ) + $args ) );
		}

		// The only field in the REST API, and only in the edit context: the
		// block editor bumps it to enable "Update". It holds no location data.
		register_post_meta(
			$post_type,
			self::REV,
			$this->args(
				array(
					'type'              => 'integer',
					'description'       => 'Change counter of the location (no location data).',
					'default'           => 0,
					'sanitize_callback' => 'absint',
					'show_in_rest'      => array(
						'schema' => array(
							'type'    => 'integer',
							'context' => array( 'edit' ),
						),
					),
				)
			)
		);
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
	 * Sanitizes a capture time.
	 *
	 * @param mixed $value Raw value.
	 * @return string ISO 8601 in UTC, or empty if invalid.
	 */
	public static function sanitize_captured_at( $value ): string {
		$time = is_string( $value ) && '' !== $value ? strtotime( $value ) : false;

		return false === $time ? '' : gmdate( 'Y-m-d\TH:i:s\Z', $time );
	}

	/**
	 * Sanitizes the "use as current location" choice.
	 *
	 * @param mixed $value Raw value.
	 * @return string '1' or '0' ('0' for anything unclear: privacy first).
	 */
	public static function sanitize_use_current( $value ): string {
		return '1' === ( is_scalar( $value ) ? (string) $value : '' ) ? '1' : '0';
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
