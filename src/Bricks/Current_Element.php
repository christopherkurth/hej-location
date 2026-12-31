<?php
/**
 * Bricks element: current location.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Bricks;

use HejChris\HejLocation\Current\Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * The current location in Bricks, rendered by Current\Renderer and kept up
 * to date by current.js also behind a page cache.
 */
final class Current_Element extends \Bricks\Element {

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
	public $name = 'hej-location-current';

	/**
	 * Icon.
	 *
	 * @var string
	 */
	public $icon = 'ti-time';

	/**
	 * Builder runs this after rendering the element again.
	 *
	 * @var string[]
	 */
	public $scripts = array( 'hejlocationCurrentInit' );

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Current location', 'hej-location' );
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	public function set_controls() {
		$this->controls['prefix'] = array(
			'tab'         => 'content',
			'label'       => __( 'Prefix', 'hej-location' ),
			'type'        => 'text',
			'placeholder' => __( 'Currently in', 'hej-location' ),
		);

		$this->controls['stalePrefix'] = array(
			'tab'         => 'content',
			'label'       => __( 'Prefix after the period', 'hej-location' ),
			'type'        => 'text',
			'placeholder' => __( 'Last in', 'hej-location' ),
		);

		$this->controls['showTime'] = array(
			'tab'     => 'content',
			'label'   => __( 'Show time', 'hej-location' ),
			'type'    => 'select',
			'options' => array(
				'auto'   => __( 'Only after the period', 'hej-location' ),
				'always' => __( 'Always', 'hej-location' ),
				'never'  => __( 'Never', 'hej-location' ),
			),
			'default' => 'auto',
		);

		$this->controls['typography'] = array(
			'tab'   => 'content',
			'label' => __( 'Typography', 'hej-location' ),
			'type'  => 'typography',
			'css'   => array(
				array(
					'property' => 'font',
					'selector' => '',
				),
			),
		);
	}

	/**
	 * Script (also in the builder canvas).
	 *
	 * @return void
	 */
	public function enqueue_scripts() {
		wp_enqueue_script( Renderer::SCRIPT );
	}

	/**
	 * Renders the element through Current\Renderer.
	 *
	 * @return void
	 */
	public function render() {
		$settings = is_array( $this->settings ) ? $this->settings : array();
		$markup   = ( new Renderer() )->render(
			array(
				'prefix'       => $settings['prefix'] ?? '',
				'stale_prefix' => $settings['stalePrefix'] ?? '',
				'show_time'    => $settings['showTime'] ?? 'auto',
			)
		);

		if ( '' === $markup ) {
			$this->render_element_placeholder( array( 'title' => __( 'The current location is switched off on this site.', 'hej-location' ) ) );

			return;
		}

		echo '<div ' . $this->render_attributes( '_root' ) . '>' . $markup . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bricks escapes its attributes, the renderer its markup.
	}
}
