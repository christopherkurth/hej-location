<?php
/**
 * Entries in the dashboard widget "At a Glance".
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Admin;

use HejChris\HejLocation\Location\Visibility;
use HejChris\HejLocation\Settings\Settings;
use HejChris\HejLocation\Settings\Settings_Page;
use HejChris\HejLocation\Stats\Statistics;

defined( 'ABSPATH' ) || exit;

/**
 * Adds "8 posts with a location" and "4 countries" to core's "At a Glance".
 *
 * Only sums, never a place name: every user with edit_posts sees the widget.
 * Private locations count only for users who may edit the posts of others
 * (Visibility::can_list_private()). Linked to the tab Statistics only
 * for users who may open it.
 */
final class Glance {

	/**
	 * Class of the entries; core styles glance items by such a class.
	 *
	 * @var string
	 */
	private const string CLASS_NAME = 'hej-location-count';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Creates the entries.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'dashboard_glance_items', array( $this, 'items' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Whether the entries are shown to the current user.
	 *
	 * @return bool
	 */
	private function is_shown(): bool {
		return (bool) $this->settings->get( 'glance' ) && current_user_can( 'edit_posts' ) && array() !== $this->settings->enabled_post_types();
	}

	/**
	 * Adds the entries.
	 *
	 * Not typed: other plugins may pass anything through this filter.
	 *
	 * @param mixed $items Glance items (HTML strings).
	 * @return mixed
	 */
	public function items( $items ) {
		if ( ! is_array( $items ) || ! $this->is_shown() ) {
			return $items;
		}

		// Private locations of others only count for those who may edit their
		// posts: a difference between the figure and the public posts would
		// tell everyone else that there are some.
		$types      = $this->settings->enabled_post_types();
		$with       = array_values( array_filter( $types, array( Visibility::class, 'can_list_private' ) ) );
		$statistics = new Statistics( $this->settings );
		$located    = $statistics->located( $with );
		$countries  = $statistics->country_count( count( $with ) === count( $types ) );
		$link       = current_user_can( Settings_Page::CAPABILITY ) ? Settings_Page::url( 'stats' ) : '';

		$items[] = self::item(
			/* translators: %s: number of posts with a location */
			sprintf( _n( '%s post with a location', '%s posts with a location', $located, 'hej-location' ), number_format_i18n( $located ) ),
			$link,
			'is-posts'
		);

		if ( $countries > 0 ) {
			$items[] = self::item(
				/* translators: %s: number of countries */
				sprintf( _n( '%s country', '%s countries', $countries, 'hej-location' ), number_format_i18n( $countries ) ),
				$link,
				'is-countries'
			);
		}

		return $items;
	}

	/**
	 * One entry, as core builds them: a link, or a span without one.
	 *
	 * @param string $text     Text.
	 * @param string $link     Address ('' for none).
	 * @param string $modifier Extra class.
	 * @return string
	 */
	private static function item( string $text, string $link, string $modifier ): string {
		$class = self::CLASS_NAME . ' ' . $modifier;

		if ( '' === $link ) {
			return sprintf( '<span class="%1$s">%2$s</span>', esc_attr( $class ), esc_html( $text ) );
		}

		return sprintf( '<a class="%1$s" href="%2$s">%3$s</a>', esc_attr( $class ), esc_url( $link ), esc_html( $text ) );
	}

	/**
	 * Icons like core's entries: a Dashicon before the text.
	 *
	 * Not typed: other code may call the hook with anything.
	 *
	 * @param mixed $hook_suffix Hook suffix of the current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		if ( 'index.php' !== $hook_suffix || ! $this->is_shown() ) {
			return;
		}

		// Core draws its icons with #dashboard_right_now li a:before and
		// li > span:before; only the glyph is ours (location, globe).
		wp_add_inline_style(
			'dashboard',
			'#dashboard_right_now .hej-location-count.is-posts:before{content:"\f230"}'
			. '#dashboard_right_now .hej-location-count.is-countries:before{content:"\f319"}'
		);
	}
}
