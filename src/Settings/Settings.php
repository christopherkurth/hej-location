<?php
/**
 * Site settings.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Settings;

use HejChris\HejLocation\Current\Network;
use HejChris\HejLocation\Location\Precision;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, defaults and sanitizes the option hejlocation_settings.
 *
 * One option per site. Every reader goes through get(), so a missing or
 * partial option always falls back to the defaults.
 *
 * @phpstan-type SettingsArray array{post_types: string[], storage_precision: string, output_precision: string, name_format: string, schema: bool, glance: bool, delete_data: bool, current_enabled: bool, current_source_site: int, current_precision: string, current_ttl: int, current_stale_mode: string}
 */
final class Settings {

	/**
	 * Option name (per site).
	 *
	 * @var string
	 */
	public const string OPTION = 'hejlocation_settings';

	/**
	 * Name formats offered on the settings page.
	 *
	 * @var string[]
	 */
	public const array NAME_FORMATS = array( 'locality_country', 'locality_region_country' );

	/**
	 * Post types left out of the offered list by default.
	 *
	 * Public post types that are not content a location belongs to. Removed
	 * before the filter hejlocation_available_post_types, so a site can add
	 * them back (unlike attachment, which is always removed).
	 *
	 * - bricks_template: Bricks Builder templates (registered as public so
	 *   templates can be previewed on the front end).
	 *
	 * @var string[]
	 */
	public const array EXCLUDED_POST_TYPES = array( 'bricks_template' );

	/**
	 * What the current location shows after its period: "Last in …" or nothing.
	 *
	 * @var string[]
	 */
	public const array STALE_MODES = array( 'last', 'hide' );

	/**
	 * Shortest and longest period of the current location, in hours.
	 *
	 * @var int[]
	 */
	public const array TTL_RANGE = array( 1, 24 );

	/**
	 * Fields per tab of the settings page.
	 *
	 * Each tab is its own form and submits only its own fields; sanitize()
	 * keeps the stored values of all others.
	 *
	 * @var array<string, string[]>
	 */
	public const array TAB_FIELDS = array(
		'general'  => array( 'post_types', 'storage_precision', 'output_precision', 'name_format', 'schema', 'glance' ),
		'current'  => array( 'current_enabled', 'current_source_site', 'current_precision', 'current_ttl', 'current_stale_mode' ),
		'advanced' => array( 'delete_data' ),
	);

	/**
	 * Request key that names the tab a form belongs to.
	 *
	 * @var string
	 */
	public const string TAB_KEY = '_tab';

	/**
	 * Site whose option is read; null for the current site.
	 *
	 * @var int|null
	 */
	private ?int $site_id;

	/**
	 * Creates the settings of a site.
	 *
	 * @param int|null $site_id Site ID (multisite); null for the current site.
	 */
	public function __construct( ?int $site_id = null ) {
		$this->site_id = $site_id;
	}

	/**
	 * Settings of another site of the network.
	 *
	 * Reads that site's option without switching to it; the filters of the
	 * current request apply, which is what a reader of the values expects.
	 *
	 * @param int $site_id Site ID.
	 * @return Settings
	 */
	public static function for_site( int $site_id ): Settings {
		return new self( $site_id );
	}

	/**
	 * Default values.
	 *
	 * @return SettingsArray
	 */
	public static function defaults(): array {
		$defaults = array(
			'post_types'          => array(),
			'storage_precision'   => Precision::EXACT->value,
			'output_precision'    => Precision::LOCALITY->value,
			'name_format'         => 'locality_country',
			'schema'              => true,
			'glance'              => true,
			'delete_data'         => false,
			'current_enabled'     => false,
			'current_source_site' => 0,
			'current_precision'   => Precision::LOCALITY->value,
			'current_ttl'         => 24,
			'current_stale_mode'  => 'last',
		);

		/**
		 * Filters the default settings.
		 *
		 * Filtered values go through the same sanitizing as saved ones.
		 *
		 * @since 0.1.0
		 *
		 * @param array $defaults Default settings.
		 */
		$filtered = apply_filters( 'hejlocation_default_settings', $defaults );

		return is_array( $filtered ) ? self::normalize( $filtered, $defaults ) : $defaults;
	}

	/**
	 * Returns all settings, completed with the defaults.
	 *
	 * @return SettingsArray
	 */
	public function all(): array {
		$defaults = self::defaults();
		$stored   = null !== $this->site_id && is_multisite() && get_current_blog_id() !== $this->site_id
			? get_blog_option( $this->site_id, self::OPTION, array() )
			: get_option( self::OPTION, array() );

		return is_array( $stored ) ? self::normalize( $stored, $defaults ) : $defaults;
	}

	/**
	 * Returns one setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed Null for unknown keys.
	 */
	public function get( string $key ): mixed {
		return $this->all()[ $key ] ?? null;
	}

	/**
	 * Post types locations can be attached to.
	 *
	 * @return string[]
	 */
	public function enabled_post_types(): array {
		$post_types = $this->all()['post_types'];

		/**
		 * Filters the post types HEJ Location is enabled for.
		 *
		 * @since 0.1.0
		 *
		 * @param string[] $post_types Post type names.
		 */
		$filtered = apply_filters( 'hejlocation_post_types', $post_types );

		if ( ! is_array( $filtered ) ) {
			return $post_types;
		}

		return array_values( array_unique( array_filter( array_map( 'sanitize_key', array_filter( $filtered, 'is_string' ) ) ) ) );
	}

	/**
	 * Whether a post type is enabled.
	 *
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	public function is_enabled( string $post_type ): bool {
		return in_array( $post_type, $this->enabled_post_types(), true );
	}

	/**
	 * Storage precision.
	 *
	 * @return Precision
	 */
	public function storage_precision(): Precision {
		return Precision::from( $this->all()['storage_precision'] );
	}

	/**
	 * Default output precision.
	 *
	 * @return Precision
	 */
	public function output_precision(): Precision {
		return Precision::from( $this->all()['output_precision'] );
	}

	/**
	 * Whether the current location is switched on for this site.
	 *
	 * @return bool
	 */
	public function current_enabled(): bool {
		return $this->all()['current_enabled'];
	}

	/**
	 * Site whose current location this site follows; 0 for its own.
	 *
	 * Only the stored choice: Current\Store checks whether it is still valid.
	 *
	 * @return int
	 */
	public function current_source_site(): int {
		return is_multisite() ? $this->all()['current_source_site'] : 0;
	}

	/**
	 * Precision of the current location on this site.
	 *
	 * @return Precision
	 */
	public function current_precision(): Precision {
		return Precision::from( $this->all()['current_precision'] );
	}

	/**
	 * Period of the current location in seconds.
	 *
	 * @return int
	 */
	public function current_ttl(): int {
		return $this->all()['current_ttl'] * HOUR_IN_SECONDS;
	}

	/**
	 * What the current location shows after its period: last or hide.
	 *
	 * @return string
	 */
	public function current_stale_mode(): string {
		return $this->all()['current_stale_mode'];
	}

	/**
	 * Post types that can be enabled.
	 *
	 * The one list for both the settings page and sanitize(), so what is
	 * offered and what may be stored can never differ. By default only public
	 * post types with an admin UI, without EXCLUDED_POST_TYPES: internal
	 * types such as wp_block, acf-field-group or bricks_template are not
	 * content with a location.
	 *
	 * @return string[] Names of registered post types.
	 */
	public static function available_post_types(): array {
		$post_types = array_values(
			array_diff(
				get_post_types(
					array(
						'public'  => true,
						'show_ui' => true,
					)
				),
				self::EXCLUDED_POST_TYPES
			)
		);

		/**
		 * Filters the post types offered on the settings page.
		 *
		 * Use it to add non-public post types or default exclusions such as
		 * bricks_template. Names of unregistered post types and attachment
		 * are removed afterwards.
		 *
		 * @since 0.1.0
		 *
		 * @param string[] $post_types Post type names.
		 */
		$filtered = apply_filters( 'hejlocation_available_post_types', $post_types );

		if ( ! is_array( $filtered ) ) {
			$filtered = $post_types;
		}

		$available = array();
		foreach ( $filtered as $post_type ) {
			// Attachments get their location from the photo itself in a later
			// stage; a second, editable location would contradict it. This is
			// checked after the filter, so it cannot be added back.
			if ( is_string( $post_type ) && 'attachment' !== $post_type && post_type_exists( $post_type ) ) {
				$available[] = $post_type;
			}
		}

		return array_values( array_unique( $available ) );
	}

	/**
	 * Sanitize callback of the Settings API.
	 *
	 * Not typed: the Settings API passes whatever was submitted.
	 *
	 * @param mixed $input Submitted value.
	 * @return SettingsArray
	 */
	public static function sanitize( $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$tab      = isset( $input[ self::TAB_KEY ] ) && is_string( $input[ self::TAB_KEY ] ) && isset( self::TAB_FIELDS[ $input[ self::TAB_KEY ] ] ) ? $input[ self::TAB_KEY ] : '';
		// Without a tab (code calling update_option()) the input is complete.
		$fields = '' === $tab ? array_keys( $defaults ) : self::TAB_FIELDS[ $tab ];

		unset( $input[ self::TAB_KEY ] );

		// Checkboxes are missing from the request when unchecked, so a missing
		// key means false/empty here, not "keep the default". Only for the
		// fields of the submitted form: the other tabs did not send theirs.
		foreach ( array( 'schema', 'glance', 'delete_data', 'current_enabled' ) as $key ) {
			if ( in_array( $key, $fields, true ) ) {
				$input[ $key ] = ! empty( $input[ $key ] );
			}
		}
		if ( in_array( 'post_types', $fields, true ) ) {
			$input['post_types'] = isset( $input['post_types'] ) && is_array( $input['post_types'] ) ? $input['post_types'] : array();
		}

		if ( '' !== $tab ) {
			$input = array_merge( ( new self() )->all(), array_intersect_key( $input, array_flip( $fields ) ) );
		}

		$clean = self::normalize( $input, $defaults );

		// Follow only a valid source, and never while other sites follow this
		// one: a chain would make the source of the source decide.
		$network = new Network();
		$site_id = get_current_blog_id();
		if ( 0 !== $clean['current_source_site'] && ( array() !== $network->followers( $site_id ) || ! $network->is_valid_source( $clean['current_source_site'], $site_id ) ) ) {
			$clean['current_source_site'] = 0;
		}

		// Only post types that exist right now may be stored. This runs on
		// save in the admin, where all post types are registered.
		$clean['post_types'] = array_values( array_intersect( $clean['post_types'], self::available_post_types() ) );

		return $clean;
	}

	/**
	 * Completes and whitelists a settings array.
	 *
	 * @param array<mixed> $values   Values to check.
	 * @param array        $defaults Fallbacks.
	 * @phpstan-param SettingsArray $defaults
	 * @return SettingsArray
	 */
	private static function normalize( array $values, array $defaults ): array {
		$precisions = array_map( static fn( Precision $p ): string => $p->value, Precision::cases() );

		$post_types = array();
		if ( isset( $values['post_types'] ) && is_array( $values['post_types'] ) ) {
			foreach ( $values['post_types'] as $post_type ) {
				if ( is_string( $post_type ) && '' !== sanitize_key( $post_type ) && 'attachment' !== $post_type ) {
					$post_types[] = sanitize_key( $post_type );
				}
			}
		}

		return array(
			'post_types'          => array_values( array_unique( $post_types ) ),
			'storage_precision'   => self::pick( $values['storage_precision'] ?? null, $precisions, $defaults['storage_precision'] ),
			'output_precision'    => self::pick( $values['output_precision'] ?? null, $precisions, $defaults['output_precision'] ),
			'name_format'         => self::pick( $values['name_format'] ?? null, self::NAME_FORMATS, $defaults['name_format'] ),
			'schema'              => isset( $values['schema'] ) ? (bool) $values['schema'] : $defaults['schema'],
			'glance'              => isset( $values['glance'] ) ? (bool) $values['glance'] : $defaults['glance'],
			'delete_data'         => isset( $values['delete_data'] ) ? (bool) $values['delete_data'] : $defaults['delete_data'],
			'current_enabled'     => isset( $values['current_enabled'] ) ? (bool) $values['current_enabled'] : $defaults['current_enabled'],
			'current_source_site' => isset( $values['current_source_site'] ) && is_numeric( $values['current_source_site'] ) ? max( 0, (int) $values['current_source_site'] ) : $defaults['current_source_site'],
			'current_precision'   => self::pick( $values['current_precision'] ?? null, $precisions, $defaults['current_precision'] ),
			'current_ttl'         => isset( $values['current_ttl'] ) && is_numeric( $values['current_ttl'] ) ? max( self::TTL_RANGE[0], min( self::TTL_RANGE[1], (int) $values['current_ttl'] ) ) : $defaults['current_ttl'],
			'current_stale_mode'  => self::pick( $values['current_stale_mode'] ?? null, self::STALE_MODES, $defaults['current_stale_mode'] ),
		);
	}

	/**
	 * Returns the value if it is in the whitelist, otherwise the fallback.
	 *
	 * @param mixed    $value     Value to check.
	 * @param string[] $allowed   Allowed values.
	 * @param string   $fallback  Fallback.
	 * @return string
	 */
	private static function pick( mixed $value, array $allowed, string $fallback ): string {
		return is_string( $value ) && in_array( $value, $allowed, true ) ? $value : $fallback;
	}
}
