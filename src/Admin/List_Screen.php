<?php
/**
 * Post list screen check.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Admin;

use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Tells whether the current request is the post list (edit.php) of an enabled post type.
 *
 * Shared by the location state and the location filter, so both appear on
 * exactly the same screens.
 */
final class List_Screen {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Creates the check.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Post type of the current list screen, if it is enabled.
	 *
	 * Also true for Quick Edit (admin-ajax.php): core sets the list screen
	 * there before it renders the row again.
	 *
	 * @return string|null Null outside an enabled post list.
	 */
	public function post_type(): ?string {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return null;
		}

		$screen = get_current_screen();

		if ( ! $screen instanceof \WP_Screen || 'edit' !== $screen->base || '' === $screen->post_type ) {
			return null;
		}

		return $this->settings->is_enabled( $screen->post_type ) ? $screen->post_type : null;
	}
}
