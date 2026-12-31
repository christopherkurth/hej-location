<?php
/**
 * Keeps the map data fresh.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Map;

use HejChris\HejLocation\Meta\Meta_Registry;
use HejChris\HejLocation\Meta\Renamed_Fields;
use HejChris\HejLocation\Settings\Settings;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Raises the map revision when anything changes that a map shows.
 *
 * Besides the plugin's own actions it watches the meta fields directly, so
 * other code that writes geo_* (HEJ Microblog, imports) invalidates too.
 * Points::invalidate() writes the option once per request, however many
 * hooks fire.
 */
final class Invalidator {

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'hejlocation_location_saved', array( $this, 'invalidate' ) );
		add_action( 'hejlocation_location_deleted', array( $this, 'invalidate' ) );
		add_action( 'hejlocation_name_updated', array( $this, 'invalidate' ) );
		add_action( 'added_post_meta', array( $this, 'on_meta' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'on_meta' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'on_meta' ), 10, 3 );
		add_action( 'transition_post_status', array( $this, 'on_transition' ), 10, 3 );
		add_action( 'post_updated', array( $this, 'on_updated' ), 10, 3 );
		add_action( 'before_delete_post', array( $this, 'on_delete' ) );
		add_action( 'update_option_' . Settings::OPTION, array( $this, 'invalidate' ) );
		add_action( 'add_option_' . Settings::OPTION, array( $this, 'invalidate' ) );
	}

	/**
	 * Raises the revision.
	 *
	 * Not typed: action callback with any arguments.
	 *
	 * @return void
	 */
	public function invalidate(): void {
		Points::invalidate();
	}

	/**
	 * A meta field changed.
	 *
	 * Not typed: action callback.
	 *
	 * @param mixed $meta_ids  Meta IDs.
	 * @param mixed $object_id Post ID.
	 * @param mixed $meta_key  Meta key.
	 * @return void
	 */
	public function on_meta( $meta_ids, $object_id, $meta_key ): void {
		unset( $object_id );

		$keys = array( Meta_Registry::EXACT, Meta_Registry::PRECISION, Meta_Registry::COUNTRY, ...Meta_Registry::geo_keys() );

		if ( Renamed_Fields::touches( $meta_ids, $meta_key, $keys ) ) {
			Points::invalidate();
		}
	}

	/**
	 * A post was published or left publication (also: trash, untrash).
	 *
	 * Not typed: action callback.
	 *
	 * @param mixed $new_status New status.
	 * @param mixed $old_status Old status.
	 * @param mixed $post       Post.
	 * @return void
	 */
	public function on_transition( $new_status, $old_status, $post ): void {
		unset( $post );

		if ( $new_status !== $old_status && ( 'publish' === $new_status || 'publish' === $old_status ) ) {
			Points::invalidate();
		}
	}

	/**
	 * A published post got or lost a password, or changed its post type.
	 *
	 * Not typed: action callback.
	 *
	 * @param mixed $post_id     Post ID.
	 * @param mixed $post_after  Post after.
	 * @param mixed $post_before Post before.
	 * @return void
	 */
	public function on_updated( $post_id, $post_after, $post_before ): void {
		unset( $post_id );

		if ( ! $post_after instanceof WP_Post || ! $post_before instanceof WP_Post ) {
			return;
		}

		if ( ( 'publish' === $post_after->post_status || 'publish' === $post_before->post_status )
			&& ( $post_after->post_password !== $post_before->post_password || $post_after->post_type !== $post_before->post_type ) ) {
			Points::invalidate();
		}
	}

	/**
	 * A published post is deleted without the trash.
	 *
	 * Not typed: action callback.
	 *
	 * @param mixed $post_id Post ID.
	 * @return void
	 */
	public function on_delete( $post_id ): void {
		if ( is_numeric( $post_id ) && 'publish' === get_post_status( (int) $post_id ) ) {
			Points::invalidate();
		}
	}
}
