<?php
/**
 * Editor scripts.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Editor;

use HejChris\HejLocation\Current\Freshness;
use HejChris\HejLocation\Current\Store;
use HejChris\HejLocation\Database\Access;
use HejChris\HejLocation\Location\Location;
use HejChris\HejLocation\Location\Precision;
use HejChris\HejLocation\Meta\Meta_Registry;
use HejChris\HejLocation\Places\Language;
use HejChris\HejLocation\Places\Providers;
use HejChris\HejLocation\Settings\Settings;
use HejChris\HejLocation\Settings\Settings_Page;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the built scripts (build/, from src-js/ via wp-scripts) and
 * passes the configuration to them.
 *
 * Dependencies and version come from the generated *.asset.php files
 * (Build); an entry point that was not built is skipped.
 */
final class Assets {

	/**
	 * Script and style handle prefix.
	 *
	 * @var string
	 */
	public const string HANDLE = 'hejlocation-';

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
	 * @param string               $name  Entry point: editor, metabox or dashboard.
	 * @param array<string, mixed> $extra Additional configuration.
	 * @return bool False if the entry point was not built.
	 */
	public function enqueue( string $name, array $extra ): bool {
		$asset = Build::asset( $name );

		if ( null === $asset ) {
			return false;
		}

		$handle = self::HANDLE . $name;
		$ver    = $asset['version'];

		wp_enqueue_script( $handle, Build::url( $name . '.js' ), $asset['dependencies'], $ver, array( 'in_footer' => true ) );
		wp_set_script_translations( $handle, 'hej-location', HEJLOCATION_PATH . 'languages' );
		// The entry point's own values win (the dashboard uses the source site's precisions).
		wp_add_inline_script( $handle, 'window.hejlocationConfig = ' . wp_json_encode( array_merge( $this->config(), $extra ) ) . ';', 'before' );

		if ( is_readable( Build::path( $name . '.css' ) ) ) {
			wp_enqueue_style( $handle, Build::url( $name . '.css' ), array( 'wp-components' ), $ver );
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
			'settingsUrl'      => Access::can_manage() ? Settings_Page::url( 'database' ) : '',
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
		$filtered = apply_filters( 'hejlocation_accuracy_thresholds', self::ACCURACY_THRESHOLDS );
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
