<?php
/**
 * Site settings.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Settings;

use HejChris\Location\Location\Precision;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, defaults and sanitizes the option hej_location_settings.
 *
 * One option per site. Every reader goes through get(), so a missing or
 * partial option always falls back to the defaults.
 */
final class Settings {

	/**
	 * Option name (per site).
	 *
	 * @var string
	 */
	public const string OPTION = 'hej_location_settings';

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
	 * before the filter hej_location/available_post_types, so a site can add
	 * them back (unlike attachment, which is always removed).
	 *
	 * - bricks_template: Bricks Builder templates (registered as public so
	 *   templates can be previewed on the front end).
	 *
	 * @var string[]
	 */
	public const array EXCLUDED_POST_TYPES = array( 'bricks_template' );

	/**
	 * Default values.
	 *
	 * @return array{post_types: string[], storage_precision: string, output_precision: string, name_format: string, schema: bool, delete_data: bool}
	 */
	public static function defaults(): array {
		$defaults = array(
			'post_types'        => array(),
			'storage_precision' => Precision::EXACT->value,
			'output_precision'  => Precision::LOCALITY->value,
			'name_format'       => 'locality_country',
			'schema'            => true,
			'delete_data'       => false,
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
		$filtered = apply_filters( 'hej_location/default_settings', $defaults );

		return is_array( $filtered ) ? self::normalize( $filtered, $defaults ) : $defaults;
	}

	/**
	 * Returns all settings, completed with the defaults.
	 *
	 * @return array{post_types: string[], storage_precision: string, output_precision: string, name_format: string, schema: bool, delete_data: bool}
	 */
	public function all(): array {
		$defaults = self::defaults();
		$stored   = get_option( self::OPTION, array() );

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
		$filtered = apply_filters( 'hej_location/post_types', $post_types );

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
		$filtered = apply_filters( 'hej_location/available_post_types', $post_types );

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
	 * @return array{post_types: string[], storage_precision: string, output_precision: string, name_format: string, schema: bool, delete_data: bool}
	 */
	public static function sanitize( $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();

		// Checkboxes are missing from the request when unchecked, so a missing
		// key means false/empty here, not "keep the default".
		$input['post_types']  = isset( $input['post_types'] ) && is_array( $input['post_types'] ) ? $input['post_types'] : array();
		$input['schema']      = ! empty( $input['schema'] );
		$input['delete_data'] = ! empty( $input['delete_data'] );

		$clean = self::normalize( $input, $defaults );

		// Only post types that exist right now may be stored. This runs on
		// save in the admin, where all post types are registered.
		$clean['post_types'] = array_values( array_intersect( $clean['post_types'], self::available_post_types() ) );

		return $clean;
	}

	/**
	 * Completes and whitelists a settings array.
	 *
	 * @param array<mixed>                                                                                                                           $values   Values to check.
	 * @param array{post_types: string[], storage_precision: string, output_precision: string, name_format: string, schema: bool, delete_data: bool} $defaults Fallbacks.
	 * @return array{post_types: string[], storage_precision: string, output_precision: string, name_format: string, schema: bool, delete_data: bool}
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
			'post_types'        => array_values( array_unique( $post_types ) ),
			'storage_precision' => self::pick( $values['storage_precision'] ?? null, $precisions, $defaults['storage_precision'] ),
			'output_precision'  => self::pick( $values['output_precision'] ?? null, $precisions, $defaults['output_precision'] ),
			'name_format'       => self::pick( $values['name_format'] ?? null, self::NAME_FORMATS, $defaults['name_format'] ),
			'schema'            => isset( $values['schema'] ) ? (bool) $values['schema'] : $defaults['schema'],
			'delete_data'       => isset( $values['delete_data'] ) ? (bool) $values['delete_data'] : $defaults['delete_data'],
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
