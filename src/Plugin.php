<?php
/**
 * Plugin wiring.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation;

// Before the long use list: Plugin Check looks for this guard near the top.
defined( 'ABSPATH' ) || exit;

use HejChris\HejLocation\Admin\Build_Notice;
use HejChris\HejLocation\Admin\Database_Notice;
use HejChris\HejLocation\Admin\Database_Retry;
use HejChris\HejLocation\Admin\Database_Section;
use HejChris\HejLocation\Admin\Glance;
use HejChris\HejLocation\Admin\List_Filter;
use HejChris\HejLocation\Admin\List_Screen;
use HejChris\HejLocation\Admin\List_State;
use HejChris\HejLocation\Blocks\Blocks;
use HejChris\HejLocation\Bricks\Integration as Bricks_Integration;
use HejChris\HejLocation\Cleanup\Caches;
use HejChris\HejLocation\Cli\Adopt_Command;
use HejChris\HejLocation\Cli\Cleanup_Command;
use HejChris\HejLocation\Cli\Current_Command;
use HejChris\HejLocation\Cli\Db_Command;
use HejChris\HejLocation\Cli\Map_Command;
use HejChris\HejLocation\Cli\Names_Command;
use HejChris\HejLocation\Cli\Places_Command;
use HejChris\HejLocation\Current\Dashboard_Widget;
use HejChris\HejLocation\Current\Post_Listener;
use HejChris\HejLocation\Current\Renderer;
use HejChris\HejLocation\Current\Shortcode;
use HejChris\HejLocation\Current\Store;
use HejChris\HejLocation\Database\Engine;
use HejChris\HejLocation\Database\Upgrader;
use HejChris\HejLocation\Editor\Assets;
use HejChris\HejLocation\Editor\Meta_Box;
use HejChris\HejLocation\Integration\ActivityPub;
use HejChris\HejLocation\Integration\Microblog;
use HejChris\HejLocation\Integration\Seopress;
use HejChris\HejLocation\Location\Place_Parts;
use HejChris\HejLocation\Location\Post_Renderer;
use HejChris\HejLocation\Location\Public_Location;
use HejChris\HejLocation\Location\Repository;
use HejChris\HejLocation\Map\Invalidator;
use HejChris\HejLocation\Map\Points;
use HejChris\HejLocation\Map\Renderer as Map_Renderer;
use HejChris\HejLocation\Map\Shortcode as Map_Shortcode;
use HejChris\HejLocation\Media\Attachment_Gps;
use HejChris\HejLocation\Media\Gps_Notice;
use HejChris\HejLocation\Meta\Meta_Registry;
use HejChris\HejLocation\Meta\Renamed_Fields;
use HejChris\HejLocation\Privacy\Eraser;
use HejChris\HejLocation\Privacy\Exporter;
use HejChris\HejLocation\Privacy\Policy_Text;
use HejChris\HejLocation\Rest\Attachments_Controller;
use HejChris\HejLocation\Rest\Cleanup_Controller;
use HejChris\HejLocation\Rest\Current_Controller;
use HejChris\HejLocation\Rest\Database_Controller;
use HejChris\HejLocation\Rest\Location_Controller;
use HejChris\HejLocation\Rest\Map_Controller;
use HejChris\HejLocation\Rest\Places_Controller;
use HejChris\HejLocation\Rest\Post_Field;
use HejChris\HejLocation\Schema\Schema_Place;
use HejChris\HejLocation\Settings\Settings;
use HejChris\HejLocation\Settings\Settings_Page;
use HejChris\HejLocation\Stats\Statistics;
use HejChris\HejLocation\Widgets\Widgets;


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
	public const string VERSION_OPTION = 'hejlocation_version';

	/**
	 * Registers all hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		$settings = new Settings();

		add_action( 'init', array( $this, 'update_version' ) );

		( new Meta_Registry( $settings ) )->register();
		( new Upgrader() )->register();
		( new Database_Controller() )->register();
		( new Places_Controller() )->register();
		( new Cleanup_Controller() )->register();
		( new Location_Controller( $settings ) )->register();

		$store = new Store();
		( new Current_Controller() )->register();
		( new Post_Listener( $settings, $store ) )->register();
		$renderer = new Renderer();
		$renderer->register();
		( new Shortcode( $renderer ) )->register();

		( new Renamed_Fields() )->register();
		( new Invalidator() )->register();
		$map_renderer = new Map_Renderer( $settings );
		$map_renderer->register();
		( new Map_Shortcode( $map_renderer ) )->register();
		( new Map_Controller( $map_renderer ) )->register();

		// Output building blocks: they only call the renderers above.
		$repository = new Repository( $settings );
		$parts      = new Place_Parts( $settings, $repository );
		$parts->register();
		// One source for everything that leaves the site.
		$public_location = new Public_Location( $settings, $parts );
		$public_location->register();
		( new Post_Field( $settings, $public_location ) )->register();
		( new Seopress( new Schema_Place( $settings, $public_location ) ) )->register();
		( new ActivityPub( $settings, $public_location ) )->register();
		$post_renderer = new Post_Renderer( $settings, $parts, $public_location );
		$post_renderer->register();
		( new Blocks( $settings, $map_renderer, $renderer, $post_renderer ) )->register();
		( new Widgets( $settings, $map_renderer, $renderer ) )->register();
		( new Bricks_Integration() )->register();

		$gps = new Attachment_Gps();
		$gps->register();
		( new Attachments_Controller( $gps ) )->register();
		( new Microblog( $settings ) )->register();

		// Privacy tools call these outside the admin too (cron, REST).
		( new Exporter( $settings, $store ) )->register();
		( new Eraser( $store ) )->register();

		if ( is_admin() ) {
			$assets = new Assets( $settings );
			$assets->register();
			( new Meta_Box( $settings, $assets ) )->register();
			( new Dashboard_Widget( $assets, $store ) )->register();
			( new Gps_Notice( $gps ) )->register();
			( new Settings_Page( $settings, new Database_Section() ) )->register();
			( new Database_Notice() )->register();
			( new Database_Retry() )->register();
			( new Build_Notice() )->register();
			( new Glance( $settings ) )->register();
			( new Policy_Text() )->register();

			$list_screen = new List_Screen( $settings );
			( new List_State( $list_screen, $repository ) )->register();
			( new List_Filter( $list_screen ) )->register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			// Without the place database these commands have nothing to work on;
			// a clear error beats empty results or failed SQL.
			$place_database = array(
				'before_invoke' => static function (): void {
					if ( ! Engine::is_supported() ) {
						\WP_CLI::error( Engine::notice() );
					}
				},
			);
			\WP_CLI::add_command( 'hej-location db', Db_Command::class, $place_database );
			\WP_CLI::add_command( 'hej-location places', Places_Command::class, $place_database );
			\WP_CLI::add_command( 'hej-location names', Names_Command::class, $place_database );
			\WP_CLI::add_command( 'hej-location adopt', Adopt_Command::class );
			\WP_CLI::add_command( 'hej-location current', Current_Command::class );
			\WP_CLI::add_command( 'hej-location map', Map_Command::class );
			\WP_CLI::add_command( 'hej-location cleanup', Cleanup_Command::class );
		}
	}

	/**
	 * Stores the plugin version per site when it is missing or outdated.
	 *
	 * Runs on every site separately, so a network-activated plugin catches up
	 * on each site the first time it loads there.
	 *
	 * Also discards the map points, rendered maps and statistics of the
	 * previous version, once: they may hold what a corrected rule no longer
	 * shows (1.0.3: posts with contradicting geo_public rows). The revision
	 * reaches a persistent object cache too, where transients cannot be listed.
	 *
	 * @return void
	 */
	public function update_version(): void {
		if ( HEJLOCATION_VERSION !== get_option( self::VERSION_OPTION ) ) {
			Points::invalidate();
			Caches::delete_map_caches();
			Statistics::flush();
			update_option( self::VERSION_OPTION, HEJLOCATION_VERSION );
		}
	}
}
