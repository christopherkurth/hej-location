<?php
/**
 * Takes the current location from posts.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Current;

use HejChris\HejLocation\Location\Location;
use HejChris\HejLocation\Location\Repository;
use HejChris\HejLocation\Meta\Meta_Registry;
use HejChris\HejLocation\Meta\Renamed_Fields;
use HejChris\HejLocation\Settings\Settings;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Offers fresh or ticked public post locations as the current location, and
 * empties it when its source post loses its public location.
 *
 * Several triggers on purpose: the block editor writes the location after
 * the post was saved (and after transition_post_status), the classic meta
 * box on save_post (also after it), and a scheduled post is published by
 * cron without either. Checking again is harmless: "newest wins" decides.
 */
final class Post_Listener {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private Store $store;

	/**
	 * Posts being deleted in this request.
	 *
	 * @var array<string, true>
	 */
	private array $deleting = array();

	/**
	 * Creates the listener.
	 *
	 * @param Settings $settings Settings.
	 * @param Store    $store    Store.
	 */
	public function __construct( Settings $settings, Store $store ) {
		$this->settings = $settings;
		$this->store    = $store;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'transition_post_status', array( $this, 'on_transition' ), 20, 3 );
		add_action( 'post_updated', array( $this, 'on_updated' ), 10, 3 );
		add_action( 'hejlocation_location_saved', array( $this, 'on_saved' ), 10, 2 );
		add_action( 'hejlocation_location_deleted', array( $this, 'on_removed' ) );
		add_action( 'hejlocation_use_current_changed', array( $this, 'on_choice' ), 10, 2 );
		add_action( 'wp_trash_post', array( $this, 'on_removed' ) );
		add_action( 'before_delete_post', array( $this, 'on_removed' ) );
		add_action( 'before_delete_post', array( $this, 'on_delete' ) );
		add_action( 'added_post_meta', array( $this, 'on_meta' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'on_meta' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'on_meta' ), 10, 3 );
	}

	/**
	 * Post status changed.
	 *
	 * Not typed: action callback.
	 *
	 * @param mixed $new_status New status.
	 * @param mixed $old_status Old status.
	 * @param mixed $post       Post.
	 * @return void
	 */
	public function on_transition( $new_status, $old_status, $post ): void {
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		if ( 'future' === $new_status ) {
			$this->on_scheduled( $post );
		}

		if ( 'publish' === $new_status ) {
			$this->evaluate( $post );
		} elseif ( 'publish' === $old_status ) {
			$this->store->clear_if_post( get_current_blog_id(), $post->ID );
		}
	}

	/**
	 * A post was scheduled: cron will publish it without a user.
	 *
	 * A user who may not set the current location is recorded, as if they had
	 * published it right now. Otherwise they could schedule an older post of
	 * someone who may, and its location would become the current one.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	private function on_scheduled( WP_Post $post ): void {
		$this->record_unpermitted( $post->ID );
	}

	/**
	 * A geo_* field was added, changed, renamed or deleted.
	 *
	 * These fields are open to everyone who may edit the post, for example in
	 * the custom fields box, which saves by AJAX without saving the post. The
	 * place name and visibility come from them, so a change by someone who may
	 * not set the current location counts like saving the location.
	 *
	 * Not typed: action callback.
	 *
	 * @param mixed $meta_ids  Meta ID or meta IDs.
	 * @param mixed $object_id Post ID.
	 * @param mixed $meta_key  Meta key.
	 * @return void
	 */
	public function on_meta( $meta_ids, $object_id, $meta_key ): void {
		if ( ! is_numeric( $object_id ) || ! Renamed_Fields::touches( $meta_ids, $meta_key, Meta_Registry::geo_keys() ) ) {
			return;
		}

		// While the post is deleted, a new record would stay behind.
		if ( ! Repository::is_updating_name() && ! isset( $this->deleting[ get_current_blog_id() . ':' . (int) $object_id ] ) ) {
			$this->record_unpermitted( (int) $object_id );
		}
	}

	/**
	 * A post is about to be deleted, and its meta fields with it.
	 *
	 * Not typed: action callback.
	 *
	 * @param mixed $post_id Post ID.
	 * @return void
	 */
	public function on_delete( $post_id ): void {
		if ( is_numeric( $post_id ) ) {
			$this->deleting[ get_current_blog_id() . ':' . (int) $post_id ] = true;
		}
	}

	/**
	 * Records the logged-in user if they may not set the current location.
	 *
	 * Someone who may is not recorded: that would replace the record of
	 * someone who may not. Only saving the location or the choice does that.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private function record_unpermitted( int $post_id ): void {
		$repository = new Repository( $this->settings );

		if ( is_user_logged_in() && ! wp_doing_cron() && $repository->has_location( $post_id ) && ! $this->store->can_set( get_current_user_id() ) ) {
			$repository->record_user( $post_id );
		}
	}

	/**
	 * A post was updated: a password set later hides it like unpublishing.
	 *
	 * The status stays publish, so transition_post_status sees nothing; only
	 * the comparison of old and new password tells.
	 *
	 * Not typed: action callback.
	 *
	 * @param mixed $post_id     Post ID.
	 * @param mixed $post_after  Post after the update.
	 * @param mixed $post_before Post before the update.
	 * @return void
	 */
	public function on_updated( $post_id, $post_after, $post_before ): void {
		if ( ! is_numeric( $post_id ) || ! $post_after instanceof WP_Post || ! $post_before instanceof WP_Post ) {
			return;
		}

		if ( '' !== $post_after->post_password && $post_after->post_password !== $post_before->post_password ) {
			$this->store->clear_if_post( get_current_blog_id(), (int) $post_id );
		}
	}

	/**
	 * A post location was saved.
	 *
	 * Not typed: action callback.
	 *
	 * @param mixed $post_id  Post ID.
	 * @param mixed $location Location.
	 * @return void
	 */
	public function on_saved( $post_id, $location ): void {
		$post = is_numeric( $post_id ) ? get_post( (int) $post_id ) : null;

		if ( ! $post instanceof WP_Post || ! $location instanceof Location ) {
			return;
		}

		if ( ! $location->is_public ) {
			$this->store->clear_if_post( get_current_blog_id(), $post->ID );
			return;
		}

		$this->evaluate( $post );
	}

	/**
	 * A post or its location is gone (deleted location, trash, delete).
	 *
	 * Not typed: action callback.
	 *
	 * @param mixed $post_id Post ID.
	 * @return void
	 */
	public function on_removed( $post_id ): void {
		if ( is_numeric( $post_id ) ) {
			$this->store->clear_if_post( get_current_blog_id(), (int) $post_id );
		}
	}

	/**
	 * The author changed "use as current location".
	 *
	 * Unticked on the post the current location comes from: empty it, the
	 * author said this place should not be shown as current.
	 *
	 * Not typed: action callback.
	 *
	 * @param mixed $post_id Post ID.
	 * @param mixed $value   '' automatic, '1' yes, '0' no.
	 * @return void
	 */
	public function on_choice( $post_id, $value ): void {
		$post = is_numeric( $post_id ) ? get_post( (int) $post_id ) : null;

		if ( ! $post instanceof WP_Post ) {
			return;
		}

		if ( '0' === $value ) {
			$this->store->clear_if_post( get_current_blog_id(), $post->ID );
			return;
		}

		$this->evaluate( $post );
	}

	/**
	 * Offers the post location if it qualifies.
	 *
	 * @param WP_Post $post Post.
	 * @return bool Whether it became the current location.
	 */
	public function evaluate( WP_Post $post ): bool {
		if ( 'publish' !== $post->post_status || '' !== $post->post_password || ! $this->settings->is_enabled( $post->post_type ) || ! $this->store->is_active() ) {
			return false;
		}

		$repository = new Repository( $this->settings );
		$location   = $repository->get( $post->ID );

		if ( null === $location || ! $location->is_public ) {
			return false;
		}

		$choice = $repository->use_current( $post->ID );

		if ( '0' === $choice || ( '' === $choice && ! Freshness::is_fresh( $post, $location ) ) ) {
			return false;
		}

		if ( ! $this->is_permitted( $post, $repository ) ) {
			return false;
		}

		return $this->store->offer( ( new Builder( $this->store ) )->from_post( $post, $location ) );
	}

	/**
	 * Whether everyone involved may set the current location.
	 *
	 * - The post author: it is shown as their location.
	 * - The logged-in user: editing someone else's post must not give more
	 *   rights than the dashboard widget. Not in cron, where a login is only
	 *   that of the visitor whose request happened to start it.
	 * - Who is recorded: last saved the location or the choice, or scheduled the
	 *   post or changed its geo_* fields without the right to. Covers posts
	 *   that cron publishes without a user. Older posts have no record; for
	 *   them the author counts.
	 *
	 * Emptying the current location never asks this: whoever may edit the post
	 * may also hide it.
	 *
	 * @param WP_Post    $post       Post.
	 * @param Repository $repository Repository.
	 * @return bool
	 */
	private function is_permitted( WP_Post $post, Repository $repository ): bool {
		$users = array( (int) $post->post_author, ...$repository->recorded_users( $post->ID ) );

		if ( is_user_logged_in() && ! wp_doing_cron() ) {
			$users[] = get_current_user_id();
		}

		foreach ( array_unique( $users ) as $user_id ) {
			if ( ! $this->store->can_set( $user_id ) ) {
				return false;
			}
		}

		return true;
	}
}
