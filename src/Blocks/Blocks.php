<?php
/**
 * Blocks.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Blocks;

use HejChris\Location\Current\Renderer as Current_Renderer;
use HejChris\Location\Current\Store;
use HejChris\Location\Location\Post_Renderer;
use HejChris\Location\Map\Map_Data;
use HejChris\Location\Map\Region;
use HejChris\Location\Map\Renderer as Map_Renderer;
use HejChris\Location\Places\Language;
use HejChris\Location\Settings\Settings;
use WP_Block;

defined( 'ABSPATH' ) || exit;

/**
 * The blocks hej-location/map, /current and /post-location.
 *
 * Dynamic blocks: block.json in blocks/, the render callbacks only turn
 * attributes into the arguments of the existing renderers. The editor
 * preview uses ServerSideRender, so it runs through the same callbacks
 * and shows exactly what the front end shows (no private locations).
 *
 * Style and view script are the renderers' own handles, named in
 * block.json: WordPress loads them only where a block is rendered.
 */
final class Blocks {

	/**
	 * Handle of the editor script (build/blocks.js).
	 *
	 * @var string
	 */
	public const string EDITOR_HANDLE = 'hej-location-blocks';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Map renderer.
	 *
	 * @var Map_Renderer
	 */
	private Map_Renderer $map;

	/**
	 * Current location renderer.
	 *
	 * @var Current_Renderer
	 */
	private Current_Renderer $current;

	/**
	 * Post location renderer.
	 *
	 * @var Post_Renderer
	 */
	private Post_Renderer $post;

	/**
	 * Creates the blocks.
	 *
	 * @param Settings         $settings Settings.
	 * @param Map_Renderer     $map      Map renderer.
	 * @param Current_Renderer $current  Current location renderer.
	 * @param Post_Renderer    $post     Post location renderer.
	 */
	public function __construct( Settings $settings, Map_Renderer $map, Current_Renderer $current, Post_Renderer $post ) {
		$this->settings = $settings;
		$this->map      = $map;
		$this->current  = $current;
		$this->post     = $post;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// After the renderers registered their handles (init, 10).
		add_action( 'init', array( $this, 'register_blocks' ), 20 );
		add_action( 'enqueue_block_editor_assets', array( $this, 'editor_config' ) );
	}

	/**
	 * Registers the editor script and the blocks.
	 *
	 * @return void
	 */
	public function register_blocks(): void {
		$asset_file = HEJ_LOCATION_PATH . 'build/blocks.asset.php';

		if ( is_readable( $asset_file ) ) {
			$asset = require $asset_file;
			$deps  = is_array( $asset ) && isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? $asset['dependencies'] : array();
			$ver   = is_array( $asset ) && isset( $asset['version'] ) && is_string( $asset['version'] ) ? $asset['version'] : HEJ_LOCATION_VERSION;

			wp_register_script( self::EDITOR_HANDLE, HEJ_LOCATION_URL . 'build/blocks.js', $deps, $ver, array( 'in_footer' => true ) );
			wp_set_script_translations( self::EDITOR_HANDLE, 'hej-location', HEJ_LOCATION_PATH . 'languages' );
		}

		register_block_type( HEJ_LOCATION_PATH . 'blocks/map', array( 'render_callback' => array( $this, 'render_map' ) ) );
		register_block_type( HEJ_LOCATION_PATH . 'blocks/current', array( 'render_callback' => array( $this, 'render_current' ) ) );
		register_block_type( HEJ_LOCATION_PATH . 'blocks/post-location', array( 'render_callback' => array( $this, 'render_post_location' ) ) );
	}

	/**
	 * Passes countries, post types and continents to the editor script.
	 *
	 * Only in the editor: the country list needs the map data, which no
	 * front-end request should load for nothing.
	 *
	 * @return void
	 */
	public function editor_config(): void {
		if ( ! wp_script_is( self::EDITOR_HANDLE, 'registered' ) ) {
			return;
		}

		$lang      = Language::current();
		$countries = array();
		if ( Map_Data::is_available() ) {
			foreach ( Map_Data::countries() as $country ) {
				if ( '' !== $country['iso'] ) {
					$countries[] = array(
						'code' => $country['iso'],
						'name' => Map_Data::country_name( $country['iso'], $lang ),
					);
				}
			}
			usort( $countries, static fn( array $a, array $b ): int => strcasecmp( remove_accents( $a['name'] ), remove_accents( $b['name'] ) ) );
		}

		$post_types = array();
		foreach ( $this->settings->enabled_post_types() as $type ) {
			$object       = get_post_type_object( $type );
			$post_types[] = array(
				'slug'  => $type,
				'label' => null === $object ? $type : (string) $object->labels->name,
			);
		}

		$config = array(
			'countries'      => $countries,
			'maxCountries'   => Region::MAX_COUNTRIES,
			'continents'     => array_keys( Region::continents() ),
			'postTypes'      => $post_types,
			'currentEnabled' => ( new Store() )->is_active(),
		);

		wp_add_inline_script( self::EDITOR_HANDLE, 'window.hejLocationBlocks = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * Renders hej-location/map.
	 *
	 * @param mixed $attributes Block attributes.
	 * @return string
	 */
	public function render_map( $attributes ): string {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$markup     = $this->map->render( self::map_args( $attributes ) );

		return '' === $markup ? '' : '<div ' . get_block_wrapper_attributes( array( 'class' => 'hej-location-map-block' ) ) . '>' . $markup . '</div>';
	}

	/**
	 * Renders hej-location/current.
	 *
	 * @param mixed $attributes Block attributes.
	 * @return string
	 */
	public function render_current( $attributes ): string {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$markup     = $this->current->render(
			array(
				'prefix'       => $attributes['prefix'] ?? '',
				'stale_prefix' => $attributes['stalePrefix'] ?? '',
				'show_time'    => $attributes['showTime'] ?? 'auto',
			)
		);

		return '' === $markup ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $markup . '</div>';
	}

	/**
	 * Renders hej-location/post-location.
	 *
	 * @param mixed $attributes Block attributes.
	 * @param mixed $content    Inner content (none).
	 * @param mixed $block      Block instance, with the post context.
	 * @return string
	 */
	public function render_post_location( $attributes, $content = '', $block = null ): string {
		unset( $content );

		$attributes = is_array( $attributes ) ? $attributes : array();
		// In a query loop and in templates the post comes from the context.
		$post_id = $block instanceof WP_Block && isset( $block->context['postId'] ) && is_numeric( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
		$markup  = $this->post->render(
			array(
				'post_id' => $post_id,
				'icon'    => $attributes['showIcon'] ?? true,
				'format'  => $attributes['format'] ?? 'setting',
			)
		);

		return '' === $markup ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $markup . '</div>';
	}

	/**
	 * Map renderer arguments from block attributes (also used by Bricks).
	 *
	 * @param array<mixed> $attributes Attributes: regionType, continent, countries, density, postTypes,
	 *                                 showCurrent, legend, label, landColor, accentColor, currentColor.
	 * @return array<string, mixed>
	 */
	public static function map_args( array $attributes ): array {
		$countries = $attributes['countries'] ?? array();
		$countries = is_string( $countries ) ? explode( ',', $countries ) : ( is_array( $countries ) ? $countries : array() );
		$countries = array_filter( array_map( static fn( mixed $c ): string => is_string( $c ) ? strtoupper( trim( $c ) ) : '', $countries ) );
		$continent = isset( $attributes['continent'] ) && is_string( $attributes['continent'] ) ? strtoupper( $attributes['continent'] ) : 'EU';

		$region = match ( $attributes['regionType'] ?? 'world' ) {
			'continent' => 'continent:' . $continent,
			'countries' => array() === $countries ? 'world' : 'country:' . implode( ',', array_slice( array_unique( $countries ), 0, Region::MAX_COUNTRIES ) ),
			'auto'      => 'auto',
			default     => 'world',
		};

		return array(
			'region'        => $region,
			'post_types'    => $attributes['postTypes'] ?? array(),
			'density'       => $attributes['density'] ?? 'normal',
			'show_current'  => $attributes['showCurrent'] ?? false,
			'legend'        => $attributes['legend'] ?? false,
			'label'         => $attributes['label'] ?? '',
			'land'          => $attributes['landColor'] ?? '',
			'accent'        => $attributes['accentColor'] ?? '',
			'current_color' => $attributes['currentColor'] ?? '',
		);
	}
}
