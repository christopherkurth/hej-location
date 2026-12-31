<?php
/**
 * Personal data erasure.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Privacy;

use HejChris\HejLocation\Current\Store;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Empties the current location of this site if the user set it.
 *
 * Only the current site, and only its own current location: a following
 * site keeps none. Post locations stay; they belong to the posts, which
 * core's erasure leaves in place too. The same goes for the user ID of who
 * last saved such a location: without it, a scheduled post would no longer
 * be checked for that user's rights (Current\Post_Listener).
 */
final class Eraser {

	/**
	 * Eraser ID.
	 *
	 * @var string
	 */
	public const string ID = 'hej-location';

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private Store $store;

	/**
	 * Creates the eraser.
	 *
	 * @param Store|null $store Store; a new instance if omitted.
	 */
	public function __construct( ?Store $store = null ) {
		$this->store = $store ?? new Store();
	}

	/**
	 * Registers the hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'add' ) );
	}

	/**
	 * Adds the eraser.
	 *
	 * Not typed: other plugins may pass anything through this filter.
	 *
	 * @param mixed $erasers Erasers.
	 * @return mixed
	 */
	public function add( $erasers ) {
		if ( ! is_array( $erasers ) ) {
			return $erasers;
		}

		$erasers[ self::ID ] = array(
			'eraser_friendly_name' => __( 'HEJ Location', 'hej-location' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Whether the eraser would empty the current location for this user.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public function would_erase( int $user_id ): bool {
		if ( $user_id <= 0 || $this->store->is_following() ) {
			return false;
		}

		$location = $this->store->get();

		return null !== $location && $location->set_by === $user_id;
	}

	/**
	 * Erase callback.
	 *
	 * Not typed: called by core with the request's values.
	 *
	 * @param mixed $email_address Email address of the request.
	 * @param mixed $page          Page (only one).
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public function erase( $email_address, $page = 1 ): array {
		unset( $page );

		$user    = is_string( $email_address ) ? get_user_by( 'email', $email_address ) : false;
		$removed = false;

		if ( $user instanceof WP_User && $this->would_erase( $user->ID ) ) {
			$this->store->clear();
			$removed = true;
		}

		$messages = array( __( 'Locations of posts belong to the posts and were kept.', 'hej-location' ) );
		$records  = $user instanceof WP_User ? Location_Records::count( $user->ID ) : 0;

		if ( $records > 0 ) {
			$messages[] = sprintf(
				/* translators: %s: number of posts */
				_n( '%s post keeps the user ID of who last saved or changed its location. It is needed to check who may set the current location, and it goes when the location or the post is deleted.', '%s posts keep the user ID of who last saved or changed their location. It is needed to check who may set the current location, and it goes when the location or the post is deleted.', $records, 'hej-location' ),
				number_format_i18n( $records )
			);
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => $records > 0,
			'messages'       => $messages,
			'done'           => true,
		);
	}
}
