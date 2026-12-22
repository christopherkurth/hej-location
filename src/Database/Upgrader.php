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
		// No tables and no import on an engine the place database cannot use.
		if ( ! Engine::is_supported() ) {
			return false;
		}

		if ( Schema::VERSION !== get_site_option( Schema::VERSION_OPTION ) ) {
			return true;
		}

		$status = Status::get();

		// A new base file with a plugin update replaces the base data, but
		// only while nothing more is loaded: the full dataset contains the
		// base data and is updated on request only (it needs a download).
		return null === $status || self::base_outdated( $status );
	}

	/**
	 * Installs or updates the schema and the base data if needed.
	 *
	 * The base data is imported only
	 * - when the places table is missing or empty, or
	 * - when the status says "base" explicitly and its hash differs from the
	 *   bundled file, and the table holds no more than base data.
	 *
	 * A missing or invalid status alone never imports: it is rebuilt from the
	 * tables (Status::reconstruct()). A loaded full version is never replaced
	 * by the base data automatically. Nothing at all happens on SQLite
	 * (Engine::is_supported()).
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

		$places = Schema::exists() ? Schema::count_places() : 0;
		$status = Status::get();

		if ( 0 === $places ) {
			( new Base_Importer() )->import_and_swap();
		} elseif ( null === $status ) {
			Status::reconstruct( $places );
		} elseif ( self::base_outdated( $status ) ) {
			if ( $places <= Status::base_limit() ) {
				( new Base_Importer() )->import_and_swap();
			} else {
				// "base" in the status, but far more places in the table:
				// the status is wrong, not the data.
				Status::reconstruct( $places );
			}
		}

		delete_site_transient( self::LOCK );
	}

	/**
	 * Whether the status says base data whose hash differs from the bundled file.
	 *
	 * @param array<string, mixed> $status Status::get() result.
	 * @return bool
	 */
	private static function base_outdated( array $status ): bool {
		return Status::BASE === $status['dataset'] && ! Data_Info::is_current( Data_Info::BASE_FILE, (string) $status['data_hash'] );
	}
}
