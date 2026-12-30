<?php
/**
 * Current location store.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Current;

use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The one place that reads and writes the current location.
 *
 * Resolves the follow model: on a following site every read and write goes
 * to the source site's option. The option holds the last state only, no
 * history: { rev: int, location: array|null }. The revision rises with every
 * write, so cached names of all sites go out of date at once.
 */
final class Store {

	/**
	 * Option name (per site with an own current location).
	 *
	 * @var string
	 */
	public const string OPTION = 'hejlocation_current';

	/**
	 * Default capability to set the current location.
	 *
	 * @var string
	 */
	public const string CAPABILITY = 'publish_posts';

	/**
	 * Source problem: the chosen source can no longer be followed.
	 *
	 * @var string
	 */
	public const string PROBLEM_INVALID = 'invalid';

	/**
	 * Source problem: the source has switched the current location off.
	 *
	 * @var string
	 */
	public const string PROBLEM_DISABLED = 'disabled';

	/**
	 * Network helper.
	 *
	 * @var Network
	 */
	private Network $network;

	/**
	 * Creates the store.
	 *
	 * @param Network|null $network Network helper; a new instance if omitted.
	 */
	public function __construct( ?Network $network = null ) {
		$this->network = $network ?? new Network();
	}

	/**
	 * Settings of the current site.
	 *
	 * Read on every call, not kept: the store may be used before and after a
	 * switch_to_blog().
	 *
	 * @return Settings
	 */
	public function settings(): Settings {
		return new Settings();
	}

	/**
	 * Site whose option holds the current location of this site.
	 *
	 * A source that can no longer be followed (plugin off there, or it follows
	 * another site itself) falls back to the own location; source_problem()
	 * tells why.
	 *
	 * @return int
	 */
	public function source_site_id(): int {
		$own    = get_current_blog_id();
		$source = $this->settings()->current_source_site();

		if ( $source <= 0 || $source === $own || ! $this->network->is_valid_source( $source, $own ) ) {
			return $own;
		}

		return $source;
	}

	/**
	 * Whether this site follows another one.
	 *
	 * @return bool
	 */
	public function is_following(): bool {
		return $this->source_site_id() !== get_current_blog_id();
	}

	/**
	 * Settings of the source site (the own ones without following).
	 *
	 * @return Settings
	 */
	public function source_settings(): Settings {
		return $this->is_following() ? Settings::for_site( $this->source_site_id() ) : $this->settings();
	}

	/**
	 * Why the chosen source is not used or shows nothing.
	 *
	 * @return string Empty, PROBLEM_INVALID or PROBLEM_DISABLED.
	 */
	public function source_problem(): string {
		$chosen = $this->settings()->current_source_site();

		if ( $chosen <= 0 ) {
			return '';
		}

		if ( ! $this->is_following() ) {
			return self::PROBLEM_INVALID;
		}

		return Settings::for_site( $this->source_site_id() )->current_enabled() ? '' : self::PROBLEM_DISABLED;
	}

	/**
	 * Whether the current location is in use here: switched on on this site
	 * and, when following, on the source too.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		if ( ! $this->settings()->current_enabled() ) {
			return false;
		}

		return ! $this->is_following() || Settings::for_site( $this->source_site_id() )->current_enabled();
	}

	/**
	 * The stored current location, whether in use or not.
	 *
	 * @return Current_Location|null
	 */
	public function get(): ?Current_Location {
		$state = $this->read();

		return Current_Location::from_array( $state['location'], $state['rev'] );
	}

	/**
	 * The current location if it is in use on this site.
	 *
	 * @return Current_Location|null
	 */
	public function current(): ?Current_Location {
		return $this->is_active() ? $this->get() : null;
	}

	/**
	 * Offers a new state under the rule "newest wins".
	 *
	 * It replaces the stored state only if it happened later, or if both come
	 * from the same post (a corrected location of that post).
	 *
	 * @param Current_Location $location Candidate.
	 * @return bool Whether it was stored.
	 */
	public function offer( Current_Location $location ): bool {
		$existing = $this->get();

		if ( null !== $existing
			&& ! $existing->is_from_post( $location->post_site_id, $location->post_id )
			&& $location->event_at <= $existing->event_at
		) {
			return false;
		}

		$this->set( $location );

		return true;
	}

	/**
	 * Stores a state unconditionally (set by hand, dashboard, WP-CLI).
	 *
	 * @param Current_Location $location State.
	 * @return void
	 */
	public function set( Current_Location $location ): void {
		$revision = $this->read()['rev'] + 1;
		$location = $location->with_revision( $revision );

		$this->write(
			array(
				'rev'      => $revision,
				'location' => $location->to_array(),
			)
		);

		/**
		 * Fires after the current location was stored.
		 *
		 * @since 0.4.0
		 *
		 * @param Current_Location $location State.
		 * @param int              $site_id  Site whose option holds it (the source).
		 */
		do_action( 'hejlocation_current_updated', $location, $this->source_site_id() );
	}

	/**
	 * Empties the current location.
	 *
	 * @return void
	 */
	public function clear(): void {
		$state = $this->read();

		if ( null === $state['location'] ) {
			return;
		}

		// Keep the revision: a later state must never reuse an old cache key.
		$this->write(
			array(
				'rev'      => $state['rev'] + 1,
				'location' => null,
			)
		);

		/**
		 * Fires after the current location was emptied.
		 *
		 * @since 0.4.0
		 *
		 * @param int $site_id Site whose option held it (the source).
		 */
		do_action( 'hejlocation_current_cleared', $this->source_site_id() );
	}

	/**
	 * Empties the current location if it comes from this post.
	 *
	 * Works even while the current location is switched off, so nothing
	 * stays behind that is no longer public.
	 *
	 * @param int $site_id Site of the post.
	 * @param int $post_id Post ID.
	 * @return bool Whether it was emptied.
	 */
	public function clear_if_post( int $site_id, int $post_id ): bool {
		$existing = $this->get();

		if ( null === $existing || ! $existing->is_from_post( $site_id, $post_id ) ) {
			return false;
		}

		$this->clear();

		return true;
	}

	/**
	 * Capability needed to set the current location.
	 *
	 * @return string
	 */
	public static function capability(): string {
		/**
		 * Filters the capability needed to set the current location.
		 *
		 * Checked on the source site when following.
		 *
		 * @since 0.4.0
		 *
		 * @param string $capability Capability (default publish_posts).
		 */
		$capability = apply_filters( 'hejlocation_current_capability', self::CAPABILITY );

		return is_string( $capability ) && '' !== $capability ? $capability : self::CAPABILITY;
	}

	/**
	 * Whether a user may set the current location, checked on the source site.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public function can_set( int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}

		$capability = self::capability();
		$source     = $this->source_site_id();

		if ( get_current_blog_id() === $source ) {
			return user_can( $user_id, $capability );
		}

		// The roles of the source site count, not those of this site.
		switch_to_blog( $source );
		$allowed = user_can( $user_id, $capability );
		restore_current_blog();

		return $allowed;
	}

	/**
	 * Raw state of the source option.
	 *
	 * @return array{rev: int, location: array<mixed>|null}
	 */
	private function read(): array {
		$source = $this->source_site_id();
		$value  = get_current_blog_id() !== $source ? get_blog_option( $source, self::OPTION, array() ) : get_option( self::OPTION, array() );
		$value  = is_array( $value ) ? $value : array();

		return array(
			'rev'      => isset( $value['rev'] ) && is_numeric( $value['rev'] ) ? max( 0, (int) $value['rev'] ) : 0,
			'location' => isset( $value['location'] ) && is_array( $value['location'] ) ? $value['location'] : null,
		);
	}

	/**
	 * Writes the source option.
	 *
	 * Not autoloaded: most requests never need it.
	 *
	 * @param array{rev: int, location: array<mixed>|null} $state State.
	 * @return void
	 */
	private function write( array $state ): void {
		$source = $this->source_site_id();

		if ( get_current_blog_id() !== $source ) {
			switch_to_blog( $source );
			update_option( self::OPTION, $state, false );
			restore_current_blog();
			return;
		}

		update_option( self::OPTION, $state, false );
	}
}
