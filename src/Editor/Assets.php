<?php
/**
 * Editor scripts.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Editor;

use HejChris\Location\Current\Freshness;
use HejChris\Location\Current\Store;
use HejChris\Location\Location\Location;
use HejChris\Location\Location\Precision;
use HejChris\Location\Meta\Meta_Registry;
use HejChris\Location\Places\Language;
use HejChris\Location\Places\Providers;
use HejChris\Location\Settings\Settings;
use HejChris\Location\Settings\Settings_Page;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the built scripts (build/, from src-js/ via wp-scripts) and
 * passes the configuration to them.
 *
 * Dependencies and version come from the generated *.asset.php files.
 */
final class Assets {

	/**
	 * Script and style handle prefix.
	 *
	 * @var string
	 */
	public const string HANDLE = 'hej-location-';

	/**
	 * GPS accuracy limits in metres for the suggested precision of a device
	 * location: at most this inaccurate for the level.
	 *
	 * @var array{exact: int, locality: int, region: int}
	 */
	public const array ACCURACY_THRESHOLDS = array(
		'exact'    => 100,
		'locality' => 5000,
		'region'   => 50000,
	);

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Creates the assets.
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
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor' ) );
	}

	/**
	 * Enqueues the panel in the block editor of enabled post types.
	 *
	 * @return void
	 */
	public function enqueue_block_editor(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		// Not in the site editor or the widget editor: only posts have a location.
		if ( ! $screen instanceof \WP_Screen || 'post' !== $screen->base || ! $this->settings->is_enabled( (string) $screen->post_type ) ) {
			return;
		}

		$this->enqueue( 'editor', array() );
	}

	/**
	 * Enqueues a built entry point with its configuration.
	 *
	 * @param string               $name  Entry point: editor or metabox.
	 * @param array<string, mixed> $extra Additional configuration.
	 * @return bool False if the entry point was not built.
	 */
	public function enqueue( string $name, array $extra ): bool {
		$asset_file = HEJ_LOCATION_PATH . 'build/' . $name . '.asset.php';

		if ( ! is_readable( $asset_file ) ) {
			return false;
		}

		$asset  = require $asset_file;
		$handle = self::HANDLE . $name;
		$deps   = is_array( $asset ) && isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? $asset['dependencies'] : array();
		$ver    = is_array( $asset ) && isset( $asset['version'] ) && is_string( $asset['version'] ) ? $asset['version'] : HEJ_LOCATION_VERSION;

		wp_enqueue_script( $handle, HEJ_LOCATION_URL . 'build/' . $name . '.js', $deps, $ver, array( 'in_footer' => true ) );
		wp_set_script_translations( $handle, 'hej-location', HEJ_LOCATION_PATH . 'languages' );
		// The entry point's own values win (the dashboard uses the source site's precisions).
		wp_add_inline_script( $handle, 'window.hejLocationConfig = ' . wp_json_encode( array_merge( $this->config(), $extra ) ) . ';', 'before' );

		if ( is_readable( HEJ_LOCATION_PATH . 'build/' . $name . '.css' ) ) {
			wp_enqueue_style( $handle, HEJ_LOCATION_URL . 'build/' . $name . '.css', array( 'wp-components' ), $ver );
			// wp-scripts writes a mirrored *-rtl.css next to it.
			wp_style_add_data( $handle, 'rtl', 'replace' );
		}

		return true;
	}

	/**
	 * Configuration shared by both entry points.
	 *
	 * @return array<string, mixed>
	 */
	public function config(): array {
		$precisions = array();
		foreach ( Precision::cases() as $precision ) {
			$precisions[] = array(
				'value'       => $precision->value,
				'label'       => $precision->label(),
				'description' => $precision->description(),
				'rank'        => $precision->rank(),
			);
		}

		return array(
			'storagePrecision' => $this->settings->storage_precision()->value,
			'defaultPrecision' => $this->settings->output_precision()->value,
			'precisions'       => $precisions,
			'thresholds'       => self::thresholds(),
			'limited'          => Providers::active()->is_limited(),
			'lang'             => Language::current(),
			'revKey'           => Meta_Registry::REV,
			'nullIsland'       => Location::NULL_ISLAND_TOLERANCE,
			// The hint links to the place database only for those who may load it.
			'settingsUrl'      => current_user_can( 'manage_options' ) ? Settings_Page::url( 'database' ) : '',
			'current'          => $this->current_config(),
		);
	}

	/**
	 * Configuration of the checkbox "Use as current location".
	 *
	 * Shown only while the current location is in use and the user may set
	 * it (on the source site when following).
	 *
	 * @return array{enabled: bool, publishWindow: int, photoWindow: int}
	 */
	private function current_config(): array {
		$store = new Store();

		return array(
			'enabled'       => $store->is_active() && $store->can_set( get_current_user_id() ),
			'publishWindow' => Freshness::publish_window(),
			'photoWindow'   => Freshness::photo_window(),
		);
	}

	/**
	 * Accuracy limits after the filter.
	 *
	 * @return array{exact: int, locality: int, region: int}
	 */
	public static function thresholds(): array {
		/**
		 * Filters the GPS accuracy limits (metres) for the suggested precision
		 * of a device location.
		 *
		 * @since 0.3.0
		 *
		 * @param array{exact: int, locality: int, region: int} $thresholds Limits per level.
		 */
		$filtered = apply_filters( 'hej_location/accuracy_thresholds', self::ACCURACY_THRESHOLDS );
		$result   = self::ACCURACY_THRESHOLDS;

		if ( is_array( $filtered ) ) {
			foreach ( array_keys( $result ) as $key ) {
				if ( isset( $filtered[ $key ] ) && is_numeric( $filtered[ $key ] ) && (int) $filtered[ $key ] > 0 ) {
					$result[ $key ] = (int) $filtered[ $key ];
				}
			}
		}

		// Coarser levels must allow at least as much inaccuracy as finer ones.
		$result['locality'] = max( $result['locality'], $result['exact'] );
		$result['region']   = max( $result['region'], $result['locality'] );

		return $result;
	}
}
