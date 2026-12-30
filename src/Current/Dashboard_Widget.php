<?php
/**
 * Dashboard widget "Update location".
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Current;

use HejChris\HejLocation\Editor\Assets;
use HejChris\HejLocation\Places\Language;
use HejChris\HejLocation\Settings\Settings_Page;

defined( 'ABSPATH' ) || exit;

/**
 * Sets the current location from the dashboard, also on a phone.
 *
 * Only for users with the capability (on the source site when following),
 * and only while the current location is switched on here. If the source
 * has switched it off, the widget says so instead of showing nothing. The
 * React app
 * (build/dashboard.js) uses the same components as the editor panel and
 * talks to hej-location/v1/current, which writes into the source site.
 */
final class Dashboard_Widget {

	/**
	 * Widget ID and container ID prefix.
	 *
	 * @var string
	 */
	public const string ID = 'hejlocation_current';

	/**
	 * Assets.
	 *
	 * @var Assets
	 */
	private Assets $assets;

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private Store $store;

	/**
	 * Creates the widget.
	 *
	 * @param Assets $assets Assets.
	 * @param Store  $store  Store.
	 */
	public function __construct( Assets $assets, Store $store ) {
		$this->assets = $assets;
		$this->store  = $store;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_dashboard_setup', array( $this, 'add' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Whether the current user gets the widget.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return $this->store->settings()->current_enabled() && $this->store->can_set( get_current_user_id() );
	}

	/**
	 * Settings tab of the current location, for users who may change it.
	 *
	 * @return string Empty without the capability.
	 */
	private function settings_url(): string {
		return current_user_can( Settings_Page::CAPABILITY ) ? Settings_Page::url( 'current' ) : '';
	}

	/**
	 * Adds the widget.
	 *
	 * @return void
	 */
	public function add(): void {
		if ( ! $this->is_available() ) {
			return;
		}

		$title = __( 'Update location', 'hej-location' );

		wp_add_dashboard_widget( self::ID, $title, array( $this, 'render' ) );
		$this->add_settings_link( $title );
	}

	/**
	 * Adds "Settings" to the widget header, as core does with "Configure".
	 *
	 * Appended to the meta box title after registering, not passed in the
	 * title: wp_add_dashboard_widget() keeps the title it gets as the name
	 * in Screen Options, which must stay plain text. Core stops clicks on
	 * links in the header (postbox.js), so the link does not fold the box.
	 *
	 * @param string $title Widget title, for the accessible name of the link.
	 * @return void
	 */
	private function add_settings_link( string $title ): void {
		global $wp_meta_boxes;

		$url = $this->settings_url();

		if ( '' === $url || ! is_array( $wp_meta_boxes ) || ! is_array( $wp_meta_boxes['dashboard'] ?? null ) ) {
			return;
		}

		$link = sprintf(
			' <span class="postbox-title-action"><a href="%1$s" class="edit-box">%2$s<span class="screen-reader-text"> %3$s</span></a></span>',
			esc_url( $url ),
			esc_html__( 'Settings', 'hej-location' ),
			/* translators: %s: widget title. Read by screen readers after "Settings". */
			esc_html( sprintf( __( 'for “%s”', 'hej-location' ), $title ) )
		);

		foreach ( $wp_meta_boxes['dashboard'] as $context => $priorities ) {
			foreach ( (array) $priorities as $priority => $boxes ) {
				if ( isset( $boxes[ self::ID ]['title'] ) && is_string( $boxes[ self::ID ]['title'] ) ) {
					$wp_meta_boxes['dashboard'][ $context ][ $priority ][ self::ID ]['title'] .= $link; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Same as core's "Configure" link: the header has no other hook.
				}
			}
		}
	}

	/**
	 * Enqueues the app on the dashboard.
	 *
	 * Not typed: action callback.
	 *
	 * @param mixed $hook_suffix Admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		if ( 'index.php' !== $hook_suffix || ! $this->is_available() || ! $this->store->is_active() ) {
			return;
		}

		$source = $this->store->source_settings();

		$this->assets->enqueue(
			'dashboard',
			array(
				// Levels as the source site stores them: it keeps the location.
				'storagePrecision' => $source->storage_precision()->value,
				'defaultPrecision' => $source->current_precision()->value,
				'lang'             => Language::current(),
				'initialCurrent'   => ( new Editor_State() )->build(),
			)
		);
	}

	/**
	 * Container with the state as text for the moment before the app runs.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! $this->store->is_active() ) {
			$this->render_source_off();
			return;
		}

		$details = ( new Public_State( $this->store ) )->details();
		?>
		<div id="hej-location-current-root" class="hej-location-current-widget">
			<p>
				<?php
				echo esc_html(
					null === $details
						? __( 'No current location is set.', 'hej-location' )
						: sprintf(
							/* translators: %s: place name, e.g. "Jena, Germany" */
							__( 'Current location: %s', 'hej-location' ),
							$details['name']
						)
				);
				?>
			</p>
			<p class="hide-if-js"><?php esc_html_e( 'The current location can only be updated with JavaScript enabled.', 'hej-location' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Hint while the followed site has switched the current location off.
	 *
	 * @return void
	 */
	private function render_source_off(): void {
		$name = ( new Network() )->site_label( $this->store->source_site_id() );
		?>
		<div class="hej-location-current-widget">
			<p class="hej-location-current-widget__hint">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: site name */
						__( 'This site follows the current location of %s, which has switched it off. Nothing is shown until it is switched on there again.', 'hej-location' ),
						$name
					)
				);
				?>
			</p>
		</div>
		<?php
	}
}
