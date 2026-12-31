<?php
/**
 * Bricks element: dot map.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Bricks;

use HejChris\HejLocation\Blocks\Blocks;
use HejChris\HejLocation\Map\Map_Data;
use HejChris\HejLocation\Map\Region;
use HejChris\HejLocation\Map\Renderer;
use HejChris\HejLocation\Places\Language;
use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The dot map in Bricks; the same options as the block.
 *
 * Colours go through Map\Colors like the block's: land, accent (the levels
 * are derived from it) and current location.
 */
final class Map_Element extends \Bricks\Element {

	/**
	 * Category.
	 *
	 * @var string
	 */
	public $category = Integration::CATEGORY;

	/**
	 * Name.
	 *
	 * @var string
	 */
	public $name = 'hej-location-map';

	/**
	 * Icon.
	 *
	 * @var string
	 */
	public $icon = 'ti-world';

	/**
	 * Builder runs this after rendering the element again.
	 *
	 * @var string[]
	 */
	public $scripts = array( 'hejlocationMapInit' );

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Dot map', 'hej-location' );
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	public function set_controls() {
		$this->controls['regionType'] = array(
			'tab'         => 'content',
			'label'       => __( 'Section', 'hej-location' ),
			'type'        => 'select',
			'options'     => array(
				'world'     => __( 'World', 'hej-location' ),
				'continent' => __( 'Continent', 'hej-location' ),
				'countries' => __( 'Countries', 'hej-location' ),
				'auto'      => __( 'Automatic (around all places)', 'hej-location' ),
			),
			'default'     => 'world',
			'inline'      => true,
			'clearable'   => false,
			'placeholder' => __( 'World', 'hej-location' ),
		);

		$continents = array();
		foreach ( array_keys( Region::continents() ) as $code ) {
			$continents[ $code ] = match ( $code ) {
				'EU'    => __( 'Europe', 'hej-location' ),
				'AS'    => __( 'Asia', 'hej-location' ),
				'AF'    => __( 'Africa', 'hej-location' ),
				'NA'    => __( 'North America', 'hej-location' ),
				'SA'    => __( 'South America', 'hej-location' ),
				'OC'    => __( 'Oceania', 'hej-location' ),
				default => $code,
			};
		}

		$this->controls['continent'] = array(
			'tab'      => 'content',
			'label'    => __( 'Continent', 'hej-location' ),
			'type'     => 'select',
			'options'  => $continents,
			'default'  => 'EU',
			'required' => array( 'regionType', '=', 'continent' ),
		);

		$this->controls['countries'] = array(
			'tab'         => 'content',
			'label'       => __( 'Countries', 'hej-location' ),
			'type'        => 'select',
			'options'     => $this->is_frontend ? array() : self::country_options(),
			'multiple'    => true,
			'searchable'  => true,
			'placeholder' => __( 'Search by name', 'hej-location' ),
			'required'    => array( 'regionType', '=', 'countries' ),
		);

		$this->controls['density'] = array(
			'tab'     => 'content',
			'label'   => __( 'Density', 'hej-location' ),
			'type'    => 'select',
			'options' => array(
				'coarse' => __( 'Coarse', 'hej-location' ),
				'normal' => __( 'Normal', 'hej-location' ),
				'fine'   => __( 'Fine', 'hej-location' ),
			),
			'default' => 'normal',
			'inline'  => true,
		);

		$types = array();
		foreach ( ( new Settings() )->enabled_post_types() as $type ) {
			$object         = get_post_type_object( $type );
			$types[ $type ] = null === $object ? $type : (string) $object->labels->name;
		}

		$this->controls['postTypes'] = array(
			'tab'         => 'content',
			'label'       => __( 'Content types', 'hej-location' ),
			'type'        => 'select',
			'options'     => $types,
			'multiple'    => true,
			'placeholder' => __( 'All enabled content types', 'hej-location' ),
		);

		$this->controls['label'] = array(
			'tab'         => 'content',
			'label'       => __( 'Label', 'hej-location' ),
			'type'        => 'text',
			'placeholder' => __( 'Map of post locations', 'hej-location' ),
		);

		$this->controls['legend'] = array(
			'tab'   => 'content',
			'label' => __( 'Show legend', 'hej-location' ),
			'type'  => 'checkbox',
		);

		// A select, not a checkbox: Bricks drops an unticked checkbox from the
		// settings, so "off" could not be told from an element saved before
		// the option. Empty means yes, also for those elements.
		$this->controls['borders'] = array(
			'tab'         => 'content',
			'label'       => __( 'Show country borders', 'hej-location' ),
			'type'        => 'select',
			'options'     => array(
				'yes' => __( 'Yes', 'hej-location' ),
				'no'  => __( 'No', 'hej-location' ),
			),
			'placeholder' => __( 'Yes', 'hej-location' ),
			'inline'      => true,
		);

		$this->controls['showCurrent'] = array(
			'tab'   => 'content',
			'label' => __( 'Show current location', 'hej-location' ),
			'type'  => 'checkbox',
		);

		$this->controls['landColor'] = array(
			'tab'   => 'content',
			'label' => __( 'Land', 'hej-location' ),
			'type'  => 'color',
		);

		$this->controls['accentColor'] = array(
			'tab'   => 'content',
			'label' => __( 'Accent (places)', 'hej-location' ),
			'type'  => 'color',
		);

		$this->controls['currentColor'] = array(
			'tab'   => 'content',
			'label' => __( 'Current location', 'hej-location' ),
			'type'  => 'color',
		);
	}

	/**
	 * Style and script (also in the builder canvas).
	 *
	 * @return void
	 */
	public function enqueue_scripts() {
		wp_enqueue_style( Renderer::HANDLE );
		wp_enqueue_script( Renderer::HANDLE );
	}

	/**
	 * Renders the element through Map\Renderer.
	 *
	 * @return void
	 */
	public function render() {
		$settings = is_array( $this->settings ) ? $this->settings : array();
		$markup   = ( new Renderer() )->render(
			Blocks::map_args(
				array(
					'regionType'   => $settings['regionType'] ?? 'world',
					'continent'    => $settings['continent'] ?? 'EU',
					'countries'    => $settings['countries'] ?? array(),
					'density'      => $settings['density'] ?? 'normal',
					'postTypes'    => $settings['postTypes'] ?? array(),
					'showCurrent'  => ! empty( $settings['showCurrent'] ),
					'legend'       => ! empty( $settings['legend'] ),
					'borders'      => 'no' !== ( $settings['borders'] ?? 'yes' ),
					'label'        => $settings['label'] ?? '',
					'landColor'    => Integration::color( $settings['landColor'] ?? null ),
					'accentColor'  => Integration::color( $settings['accentColor'] ?? null ),
					'currentColor' => Integration::color( $settings['currentColor'] ?? null ),
				)
			)
		);

		if ( '' === $markup ) {
			$this->render_element_placeholder( array( 'title' => __( 'The map data is missing.', 'hej-location' ) ) );

			return;
		}

		echo '<div ' . $this->render_attributes( '_root' ) . '>' . $markup . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bricks escapes its attributes, the renderer its markup.
	}

	/**
	 * Countries in the site language for the select.
	 *
	 * @return array<string, string>
	 */
	private static function country_options(): array {
		if ( ! Map_Data::is_available() ) {
			return array();
		}

		$lang    = Language::current();
		$options = array();
		foreach ( Map_Data::countries() as $country ) {
			if ( '' !== $country['iso'] ) {
				$options[ $country['iso'] ] = Map_Data::country_name( $country['iso'], $lang );
			}
		}
		uasort( $options, static fn( string $a, string $b ): int => strcasecmp( remove_accents( $a ), remove_accents( $b ) ) );

		return $options;
	}
}
