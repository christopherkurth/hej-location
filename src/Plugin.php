<?php
/**
 * Plugin wiring.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location;

// Before the long use list: Plugin Check looks for this guard near the top.
defined( 'ABSPATH' ) || exit;

use HejChris\Location\Admin\Build_Notice;
use HejChris\Location\Admin\Database_Notice;
use HejChris\Location\Admin\Database_Section;
use HejChris\Location\Admin\Glance;
use HejChris\Location\Admin\List_Filter;
use HejChris\Location\Admin\List_Screen;
use HejChris\Location\Admin\List_State;
use HejChris\Location\Blocks\Blocks;
use HejChris\Location\Bricks\Integration as Bricks_Integration;
use HejChris\Location\Cleanup\Caches;
use HejChris\Location\Cli\Adopt_Command;
use HejChris\Location\Cli\Cleanup_Command;
use HejChris\Location\Cli\Current_Command;
use HejChris\Location\Cli\Db_Command;
use HejChris\Location\Cli\Map_Command;
use HejChris\Location\Cli\Names_Command;
use HejChris\Location\Cli\Places_Command;
use HejChris\Location\Current\Dashboard_Widget;
use HejChris\Location\Current\Post_Listener;
use HejChris\Location\Current\Renderer;
use HejChris\Location\Current\Shortcode;
use HejChris\Location\Current\Store;
use HejChris\Location\Database\Engine;
use HejChris\Location\Database\Upgrader;
use HejChris\Location\Editor\Assets;
use HejChris\Location\Editor\Meta_Box;
use HejChris\Location\Integration\ActivityPub;
use HejChris\Location\Integration\Microblog;
use HejChris\Location\Integration\Seopress;
use HejChris\Location\Location\Place_Parts;
use HejChris\Location\Location\Post_Renderer;
use HejChris\Location\Location\Public_Location;
use HejChris\Location\Location\Repository;
use HejChris\Location\Map\Invalidator;
use HejChris\Location\Map\Points;
use HejChris\Location\Map\Renderer as Map_Renderer;
use HejChris\Location\Map\Shortcode as Map_Shortcode;
use HejChris\Location\Media\Attachment_Gps;
use HejChris\Location\Media\Gps_Notice;
use HejChris\Location\Meta\Meta_Registry;
use HejChris\Location\Meta\Renamed_Fields;
use HejChris\Location\Privacy\Eraser;
use HejChris\Location\Privacy\Exporter;
use HejChris\Location\Privacy\Policy_Text;
use HejChris\Location\Rest\Attachments_Controller;
use HejChris\Location\Rest\Cleanup_Controller;
use HejChris\Location\Rest\Current_Controller;
use HejChris\Location\Rest\Database_Controller;
use HejChris\Location\Rest\Location_Controller;
use HejChris\Location\Rest\Map_Controller;
use HejChris\Location\Rest\Places_Controller;
use HejChris\Location\Rest\Post_Field;
use HejChris\Location\Schema\Schema_Place;
use HejChris\Location\Settings\Settings;
use HejChris\Location\Settings\Settings_Page;
use HejChris\Location\Stats\Statistics;
use HejChris\Location\Widgets\Widgets;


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
		if ( HEJ_LOCATION_VERSION !== get_option( self::VERSION_OPTION ) ) {
			Points::invalidate();
			Caches::delete_map_caches();
			Statistics::flush();
			update_option( self::VERSION_OPTION, HEJ_LOCATION_VERSION );
		}
	}
}
