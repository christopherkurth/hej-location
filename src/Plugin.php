<?php
/**
 * Plugin wiring.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location;

use HejChris\Location\Meta\Meta_Registry;
use HejChris\Location\Settings\Settings;
use HejChris\Location\Settings\Settings_Page;

defined( 'ABSPATH' ) || exit;

/**
 * Connects all parts to their WordPress hooks.
 *
 * Holds no logic of its own; each part registers its hooks itself.
 */
final class Plugin {

	/**
	 * Option with the data version of this site, base for later migrations.
	 *
	 * @var string
	 */
	public const string VERSION_OPTION = 'hej_location_version';

	/**
	 * Registers all hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		$settings = new Settings();

		// Translations on init, not earlier: since WordPress 6.7 loading them
		// before init triggers a "_load_textdomain_just_in_time" notice.
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'init', array( $this, 'update_version' ) );

		( new Meta_Registry( $settings ) )->register();

		if ( is_admin() ) {
			( new Settings_Page( $settings ) )->register();
		}
	}

	/**
	 * Loads the bundled translations.
	 *
	 * @return void
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'hej-location', false, dirname( plugin_basename( HEJ_LOCATION_FILE ) ) . '/languages' );
	}

	/**
	 * Stores the plugin version per site when it is missing or outdated.
	 *
	 * Runs on every site separately, so a network-activated plugin catches up
	 * on each site the first time it loads there.
	 *
	 * @return void
	 */
	public function update_version(): void {
		if ( HEJ_LOCATION_VERSION !== get_option( self::VERSION_OPTION ) ) {
			update_option( self::VERSION_OPTION, HEJ_LOCATION_VERSION );
		}
	}
}
