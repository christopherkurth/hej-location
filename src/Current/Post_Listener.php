<?php
/**
 * Takes the current location from posts.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Current;

use HejChris\Location\Location\Location;
use HejChris\Location\Location\Repository;
use HejChris\Location\Settings\Settings;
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
		add_action( 'hej_location_location_saved', array( $this, 'on_saved' ), 10, 2 );
		add_action( 'hej_location_location_deleted', array( $this, 'on_removed' ) );
		add_action( 'hej_location_use_current_changed', array( $this, 'on_choice' ), 10, 2 );
		add_action( 'wp_trash_post', array( $this, 'on_removed' ) );
		add_action( 'before_delete_post', array( $this, 'on_removed' ) );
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

		if ( 'publish' === $new_status ) {
			$this->evaluate( $post );
		} elseif ( 'publish' === $old_status ) {
			$this->store->clear_if_post( get_current_blog_id(), $post->ID );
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

		// The author, not whoever is logged in: cron publishes scheduled posts
		// without a user, and an editor publishing someone else's post does
		// not make it their location.
		if ( ! $this->store->can_set( (int) $post->post_author ) ) {
			return false;
		}

		return $this->store->offer( ( new Builder( $this->store ) )->from_post( $post, $location ) );
	}
}
