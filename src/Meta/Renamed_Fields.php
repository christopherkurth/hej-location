<?php
/**
 * Remembers meta fields that get another key.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Meta;

defined( 'ABSPATH' ) || exit;

/**
 * The custom fields box and XML-RPC can give an existing field another key.
 * WordPress then fires updated_post_meta with the new key only, so code that
 * watches geo_* would miss that a geo_* field is gone.
 */
final class Renamed_Fields {

	/**
	 * Old keys by meta ID, per site because a request can switch between sites.
	 *
	 * @var array<int, array<int, string>>
	 */
	private static array $old = array();

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'update_post_metadata_by_mid', array( $this, 'remember' ), PHP_INT_MAX, 4 );
	}

	/**
	 * Remembers the old key; the value passes through unchanged.
	 *
	 * Not typed: filter callback.
	 *
	 * @param mixed $check      Null to go on with the update.
	 * @param mixed $meta_id    Meta ID.
	 * @param mixed $meta_value New value.
	 * @param mixed $meta_key   New key, false to keep the old one.
	 * @return mixed
	 */
	public function remember( $check, $meta_id, $meta_value, $meta_key ) {
		unset( $meta_value );

		if ( ! is_numeric( $meta_id ) ) {
			return $check;
		}

		$site = get_current_blog_id();
		$meta = null === $check && is_string( $meta_key ) ? get_metadata_by_mid( 'post', (int) $meta_id ) : false;

		unset( self::$old[ $site ][ (int) $meta_id ] );

		if ( is_object( $meta ) && isset( $meta->meta_key ) && $meta->meta_key !== $meta_key ) {
			self::$old[ $site ][ (int) $meta_id ] = (string) $meta->meta_key;
		}

		return $check;
	}

	/**
	 * Whether a changed field is, or was before it was renamed, one of $keys.
	 *
	 * Takes the arguments of added_, updated_ and deleted_post_meta.
	 *
	 * @param mixed    $meta_ids Meta ID or meta IDs.
	 * @param mixed    $meta_key Key now.
	 * @param string[] $keys     Keys to look for.
	 * @return bool
	 */
	public static function touches( mixed $meta_ids, mixed $meta_key, array $keys ): bool {
		if ( is_string( $meta_key ) && in_array( $meta_key, $keys, true ) ) {
			return true;
		}

		$old = is_numeric( $meta_ids ) ? self::$old[ get_current_blog_id() ][ (int) $meta_ids ] ?? null : null;

		return null !== $old && in_array( $old, $keys, true );
	}
}
