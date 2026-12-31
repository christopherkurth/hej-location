<?php
/**
 * Classic widget: dot map.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Widgets;

use HejChris\HejLocation\Blocks\Blocks;
use HejChris\HejLocation\Map\Grid;
use HejChris\HejLocation\Map\Region;
use HejChris\HejLocation\Map\Renderer;
use HejChris\HejLocation\Settings\Settings;
use WP_Widget;

defined( 'ABSPATH' ) || exit;

/**
 * The dot map as a classic widget, rendered by Map\Renderer.
 *
 * The same options as the block, without colour pickers: classic themes
 * set the CSS variables (--hej-location-map-land, -accent, …) instead.
 *
 * @phpstan-type Instance array{title: string, region_type: string, continent: string, countries: string, density: string, post_types: string[], show_current: bool, legend: bool, borders: bool, label: string}
 */
final class Map_Widget extends WP_Widget {

	/**
	 * Widget ID base.
	 *
	 * @var string
	 */
	public const string ID = 'hejlocation_map';

	/**
	 * Region types, as in the block.
	 *
	 * @var string[]
	 */
	private const array REGION_TYPES = array( 'world', 'continent', 'countries', 'auto' );

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Renderer.
	 *
	 * @var Renderer
	 */
	private Renderer $renderer;

	/**
	 * Creates the widget.
	 *
	 * @param Settings $settings Settings.
	 * @param Renderer $renderer Renderer.
	 */
	public function __construct( Settings $settings, Renderer $renderer ) {
		$this->settings = $settings;
		$this->renderer = $renderer;

		parent::__construct(
			self::ID,
			__( 'HEJ Location: Dot map', 'hej-location' ),
			array(
				'description'           => __( 'Map of the public post locations as dots.', 'hej-location' ),
				'show_instance_in_rest' => true,
			)
		);
	}

	/**
	 * Outputs the widget; nothing at all without map data.
	 *
	 * @param mixed $args     Sidebar arguments.
	 * @param mixed $instance Settings.
	 * @return void
	 */
	public function widget( $args, $instance ): void {
		$args     = is_array( $args ) ? $args : array();
		$instance = $this->clean( is_array( $instance ) ? $instance : array() );
		$markup   = $this->renderer->render(
			Blocks::map_args(
				array(
					'regionType'  => $instance['region_type'],
					'continent'   => $instance['continent'],
					'countries'   => $instance['countries'],
					'density'     => $instance['density'],
					'postTypes'   => $instance['post_types'],
					'showCurrent' => $instance['show_current'],
					'legend'      => $instance['legend'],
					'borders'     => $instance['borders'],
					'label'       => $instance['label'],
				)
			)
		);

		if ( '' === $markup ) {
			return;
		}

		Widget_Fields::open( $args, $instance['title'] );
		echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by Map\Renderer.
		Widget_Fields::close( $args );
	}

	/**
	 * Settings form.
	 *
	 * @param mixed $instance Settings.
	 * @return string
	 */
	public function form( $instance ): string {
		$instance = $this->clean( is_array( $instance ) ? $instance : array() );

		Widget_Fields::text( $this, 'title', __( 'Title:', 'hej-location' ), $instance['title'] );
		Widget_Fields::select(
			$this,
			'region_type',
			__( 'Section:', 'hej-location' ),
			$instance['region_type'],
			array(
				'world'     => __( 'World', 'hej-location' ),
				'continent' => __( 'Continent', 'hej-location' ),
				'countries' => __( 'Countries', 'hej-location' ),
				'auto'      => __( 'Automatic (around all places)', 'hej-location' ),
			)
		);

		$continents = array();
		foreach ( array_keys( Region::continents() ) as $code ) {
			$continents[ $code ] = self::continent_name( $code );
		}
		Widget_Fields::select( $this, 'continent', __( 'Continent (for "Continent"):', 'hej-location' ), $instance['continent'], $continents );
		Widget_Fields::text(
			$this,
			'countries',
			__( 'Countries (for "Countries"):', 'hej-location' ),
			$instance['countries'],
			/* translators: %d: most countries of one map */
			sprintf( __( 'ISO codes separated by commas, e.g. DE,AT,CH; up to %d.', 'hej-location' ), Region::MAX_COUNTRIES )
		);
		Widget_Fields::select(
			$this,
			'density',
			__( 'Density:', 'hej-location' ),
			$instance['density'],
			array(
				'coarse' => __( 'Coarse', 'hej-location' ),
				'normal' => __( 'Normal', 'hej-location' ),
				'fine'   => __( 'Fine', 'hej-location' ),
			)
		);
		Widget_Fields::text( $this, 'label', __( 'Label for screen readers (empty: "Map of post locations"):', 'hej-location' ), $instance['label'] );

		echo '<p>';
		Widget_Fields::checkbox( $this, 'legend', 'legend', __( 'Show legend', 'hej-location' ), $instance['legend'] );
		// Sent also when unchecked, so a saved "off" differs from a widget saved before the option.
		printf( '<input type="hidden" name="%s" value="0">', esc_attr( $this->get_field_name( 'borders' ) ) );
		Widget_Fields::checkbox( $this, 'borders', 'borders', __( 'Show country borders', 'hej-location' ), $instance['borders'] );
		Widget_Fields::checkbox( $this, 'show_current', 'show_current', __( 'Show current location', 'hej-location' ), $instance['show_current'] );
		echo '</p>';

		$types = $this->settings->enabled_post_types();
		if ( count( $types ) > 1 ) {
			echo '<fieldset><legend>' . esc_html__( 'Content types (none: all enabled):', 'hej-location' ) . '</legend><p>';
			foreach ( $types as $type ) {
				$object = get_post_type_object( $type );
				Widget_Fields::checkbox( $this, 'post_types[]', 'post_types-' . $type, null === $object ? $type : (string) $object->labels->name, in_array( $type, $instance['post_types'], true ), $type );
			}
			echo '</p></fieldset>';
		}

		return '';
	}

	/**
	 * Sanitizes the settings.
	 *
	 * @param mixed $new_instance New settings.
	 * @param mixed $old_instance Old settings.
	 * @return array<string, mixed>
	 */
	public function update( $new_instance, $old_instance ): array {
		unset( $old_instance );

		return $this->clean( is_array( $new_instance ) ? $new_instance : array() );
	}

	/**
	 * Name of a continent code.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	private static function continent_name( string $code ): string {
		return match ( $code ) {
			'EU'    => __( 'Europe', 'hej-location' ),
			'AS'    => __( 'Asia', 'hej-location' ),
			'AF'    => __( 'Africa', 'hej-location' ),
			'NA'    => __( 'North America', 'hej-location' ),
			'SA'    => __( 'South America', 'hej-location' ),
			'OC'    => __( 'Oceania', 'hej-location' ),
			default => $code,
		};
	}

	/**
	 * Normalized settings: every value against a whitelist.
	 *
	 * @param array<mixed> $instance Raw settings.
	 * @return Instance
	 */
	private function clean( array $instance ): array {
		$text = static fn( string $key ): string => isset( $instance[ $key ] ) && is_string( $instance[ $key ] ) ? sanitize_text_field( $instance[ $key ] ) : '';

		$region_type = in_array( $instance['region_type'] ?? '', self::REGION_TYPES, true ) ? (string) $instance['region_type'] : 'world';
		$continent   = strtoupper( $text( 'continent' ) );
		$continent   = isset( Region::continents()[ $continent ] ) ? $continent : 'EU';
		$density     = isset( Grid::DENSITIES[ $instance['density'] ?? '' ] ) ? (string) $instance['density'] : 'normal';

		// Only codes the map knows survive; the order of input stays.
		$countries = array();
		foreach ( explode( ',', strtoupper( $text( 'countries' ) ) ) as $code ) {
			$code = trim( $code );
			if ( 1 === preg_match( '/^[A-Z]{2}$/', $code ) && null !== Region::parse( 'country:' . $code ) ) {
				$countries[ $code ] = true;
			}
		}

		$types = is_array( $instance['post_types'] ?? null ) ? $instance['post_types'] : array();
		$types = array_values( array_intersect( $this->settings->enabled_post_types(), array_map( static fn( mixed $t ): string => is_string( $t ) ? sanitize_key( $t ) : '', $types ) ) );

		return array(
			'title'        => $text( 'title' ),
			'region_type'  => $region_type,
			'continent'    => $continent,
			'countries'    => implode( ',', array_slice( array_keys( $countries ), 0, Region::MAX_COUNTRIES ) ),
			'density'      => $density,
			'post_types'   => $types,
			'show_current' => ! empty( $instance['show_current'] ),
			'legend'       => ! empty( $instance['legend'] ),
			// Missing in widgets saved before 0.9.0: on, as everywhere.
			'borders'      => ! array_key_exists( 'borders', $instance ) || ! empty( $instance['borders'] ),
			'label'        => $text( 'label' ),
		);
	}
}
