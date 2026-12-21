<?php
/**
 * Place database upgrade routine.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Installs the tables and the base data when needed.
 *
 * Runs only in the admin, cron, WP-CLI and REST requests, never on the
 * front end: a visitor must not wait for an import. Code that needs the
 * data (the provider, CLI) calls maybe_upgrade() itself.
 */
final class Upgrader {

	/**
	 * Lock against two requests importing at the same time.
	 *
	 * @var string
	 */
	private const string LOCK = 'hej_location_db_upgrade_lock';

	/**
	 * Registers the hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'on_init' ), 30 );

		// REST_REQUEST is only defined after init (on parse_request), so
		// REST requests are caught here instead.
		add_action( 'rest_api_init', array( self::class, 'maybe_upgrade' ) );
	}

	/**
	 * Upgrades on init in admin, cron and WP-CLI requests.
	 *
	 * @return void
	 */
	public function on_init(): void {
		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			self::maybe_upgrade();
		}
	}

	/**
	 * Whether anything needs to be done. Cheap: two site options.
	 *
	 * @return bool
	 */
	public static function is_needed(): bool {
		if ( Schema::VERSION !== get_site_option( Schema::VERSION_OPTION ) ) {
			return true;
		}

		$status = Status::get();

		// A new base file with a plugin update replaces the base data, but
		// only while nothing more is loaded: the full dataset contains the
		// base data and is updated on request only (it needs a download).
		return null === $status || ( Status::BASE === $status['dataset'] && Data_Info::get()['base_hash'] !== $status['data_hash'] );
	}

	/**
	 * Installs or updates the schema and the base data if needed.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( ! self::is_needed() || false !== get_site_transient( self::LOCK ) ) {
			return;
		}

		set_site_transient( self::LOCK, time(), 5 * MINUTE_IN_SECONDS );

		if ( Schema::VERSION !== get_site_option( Schema::VERSION_OPTION ) ) {
			Schema::install();
		}

		$status = Status::get();
		if ( null === $status || ( Status::BASE === $status['dataset'] && Data_Info::get()['base_hash'] !== $status['data_hash'] ) || 0 === Schema::count_places() ) {
			( new Base_Importer() )->import_and_swap();
		}

		delete_site_transient( self::LOCK );
	}
}
