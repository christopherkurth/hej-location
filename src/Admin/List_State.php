<?php
/**
 * Location icon in the post list.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Admin;

use HejChris\HejLocation\Location\Location;
use HejChris\HejLocation\Location\Repository;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Shows a map marker behind the post title in the post list.
 *
 * Filled for a public location, outline for a private one, nothing without
 * a location. A post state instead of a column: the list stays as wide as it
 * was, and the marker sits where drafts and sticky posts are marked too.
 *
 * Costs no query per row: WP_Query primes the meta cache of all listed posts
 * (update_post_meta_cache), and Repository::get() only reads that cache.
 */
final class List_State {

	/**
	 * Key in the post states array.
	 *
	 * @var string
	 */
	public const string KEY = 'hejlocation';

	/**
	 * Style handle.
	 *
	 * @var string
	 */
	public const string STYLE = 'hejlocation-list';

	/**
	 * Outline of the map marker, same shape as the editor icon (src-js/lib/icons.js).
	 *
	 * @var string
	 */
	private const string MARKER_PATH = 'M6.75 10.37C6.75 7.4705 9.10051 5.12 12 5.12C14.8995 5.12 17.25 7.4705 17.25 10.37C17.25 13.2695 14 17 12 19.25C10 17 6.75 13.2695 6.75 10.37Z';

	/**
	 * Dot inside the map marker.
	 *
	 * @var string
	 */
	private const string DOT_PATH = 'M12 12A1.5 1.5 0 1 0 12 9A1.5 1.5 0 0 0 12 12Z';

	/**
	 * Screen check.
	 *
	 * @var List_Screen
	 */
	private List_Screen $screen;

	/**
	 * Repository.
	 *
	 * @var Repository
	 */
	private Repository $repository;

	/**
	 * Creates the state.
	 *
	 * @param List_Screen $screen     Screen check.
	 * @param Repository  $repository Repository.
	 */
	public function __construct( List_Screen $screen, Repository $repository ) {
		$this->screen     = $screen;
		$this->repository = $repository;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// Late, so the marker comes after the states of core and other plugins.
		add_filter( 'display_post_states', array( $this, 'add' ), 99, 2 );
		add_filter( 'post_states_html', array( $this, 'tidy' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Adds the marker to the post states.
	 *
	 * Not typed: filter callback.
	 *
	 * @param mixed $post_states Post states.
	 * @param mixed $post        Post.
	 * @return mixed
	 */
	public function add( $post_states, $post ) {
		if ( ! is_array( $post_states ) || ! $post instanceof WP_Post || null === $this->screen->post_type() ) {
			return $post_states;
		}

		$location = $this->repository->get( $post->ID );

		// A private place name is for those who may edit the post; others
		// (e.g. contributors browsing all posts) only see public locations.
		if ( null === $location || ( ! $location->is_public && ! current_user_can( 'edit_post', $post->ID ) ) ) {
			return $post_states;
		}

		$post_states[ self::KEY ] = $this->markup( $location );

		return $post_states;
	}

	/**
	 * Puts the marker right after the title or the other states.
	 *
	 * Core writes " — " before the states and ", " between them. Before an
	 * icon both read like stray punctuation ("Title — ⌖", "Draft, ⌖"), so the
	 * marker is joined with a plain space instead. Only the exact core markup
	 * is touched; if another filter changed it, it stays as it is.
	 * The filter exists since WordPress 6.9; earlier versions keep the dash.
	 *
	 * Not typed: filter callback.
	 *
	 * @param mixed $html        Post states HTML.
	 * @param mixed $post_states Post states.
	 * @param mixed $post        Post (unused).
	 * @return mixed
	 */
	public function tidy( $html, $post_states, $post ) {
		unset( $post );

		if ( ! is_string( $html ) || ! is_array( $post_states ) || ! isset( $post_states[ self::KEY ] ) || ! is_string( $post_states[ self::KEY ] ) ) {
			return $html;
		}

		$keys = array_keys( $post_states );

		if ( self::KEY !== end( $keys ) ) {
			return $html;
		}

		$marker = "<span class='post-state'>" . $post_states[ self::KEY ] . '</span>';

		if ( 1 === count( $post_states ) ) {
			$search  = ' &mdash; ' . $marker;
			$replace = ' ' . $marker;
		} else {
			$search  = wp_get_list_item_separator() . '</span>' . $marker;
			$replace = '</span> ' . $marker;
		}

		if ( ! str_ends_with( $html, $search ) ) {
			return $html;
		}

		return substr( $html, 0, -strlen( $search ) ) . $replace;
	}

	/**
	 * Loads the small list style on enabled post lists.
	 *
	 * Not typed: action callback.
	 *
	 * @param mixed $hook_suffix Admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		if ( 'edit.php' !== $hook_suffix || null === $this->screen->post_type() ) {
			return;
		}

		wp_enqueue_style( self::STYLE, HEJLOCATION_URL . 'assets/css/list.css', array(), HEJLOCATION_VERSION );
	}

	/**
	 * Marker markup with its accessible text.
	 *
	 * The icon is hidden from screen readers, which read the visually hidden
	 * text instead; the title attribute is the tooltip for mouse users.
	 *
	 * @param Location $location Location.
	 * @return string
	 */
	private function markup( Location $location ): string {
		$address = trim( $location->address );

		if ( '' === $address ) {
			$label = $location->is_public ? __( 'Location (public)', 'hej-location' ) : __( 'Location (private)', 'hej-location' );
			$title = $label;
		} elseif ( $location->is_public ) {
			/* translators: %s: place name, e.g. "Jena, Thuringia, Germany". */
			$label = sprintf( __( 'Location (public): %s', 'hej-location' ), $address );
			/* translators: %s: place name, e.g. "Jena, Thuringia, Germany". */
			$title = sprintf( __( '%s (public)', 'hej-location' ), $address );
		} else {
			/* translators: %s: place name, e.g. "Jena, Thuringia, Germany". */
			$label = sprintf( __( 'Location (private): %s', 'hej-location' ), $address );
			/* translators: %s: place name, e.g. "Jena, Thuringia, Germany". */
			$title = sprintf( __( '%s (private)', 'hej-location' ), $address );
		}

		return sprintf(
			// The title sits on the hidden icon, so screen readers do not read the text twice.
			'<span class="hej-location-state %1$s"><span class="hej-location-state__icon" aria-hidden="true" title="%2$s">%3$s</span><span class="screen-reader-text">%4$s</span></span>',
			$location->is_public ? 'is-public' : 'is-private',
			esc_attr( $title ),
			$this->icon( $location->is_public ),
			esc_html( $label )
		);
	}

	/**
	 * Map marker SVG.
	 *
	 * Public: the marker filled, the dot cut out (evenodd). Private: the
	 * outline with a filled dot, exactly like the editor icon.
	 *
	 * @param bool $is_public Whether the location is public.
	 * @return string
	 */
	private function icon( bool $is_public ): string {
		$paths = $is_public
			? '<path fill="currentColor" fill-rule="evenodd" d="' . self::MARKER_PATH . self::DOT_PATH . '"/>'
			: '<path d="' . self::MARKER_PATH . '"/><path fill="currentColor" stroke="none" d="' . self::DOT_PATH . '"/>';

		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.5" focusable="false">' . $paths . '</svg>';
	}
}
