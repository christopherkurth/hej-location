<?php
/**
 * Bricks element: post location.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Bricks;

use HejChris\HejLocation\Location\Post_Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * Map marker and place name of the post (the loop post inside a query
 * loop), rendered by Location\Post_Renderer. Nothing for a private or
 * missing location.
 */
final class Post_Location_Element extends \Bricks\Element {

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
	public $name = 'hej-location-post-location';

	/**
	 * Icon.
	 *
	 * @var string
	 */
	public $icon = 'ti-location-pin';

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Post location', 'hej-location' );
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	public function set_controls() {
		$this->controls['showIcon'] = array(
			'tab'     => 'content',
			'label'   => __( 'Show map marker', 'hej-location' ),
			'type'    => 'checkbox',
			'default' => true,
		);

		$this->controls['format'] = array(
			'tab'         => 'content',
			'label'       => __( 'Format', 'hej-location' ),
			'type'        => 'select',
			'options'     => array(
				'setting'                 => __( 'As in the settings', 'hej-location' ),
				'locality_country'        => __( 'Place, Country', 'hej-location' ),
				'locality_region_country' => __( 'Place, Region, Country', 'hej-location' ),
			),
			'default'     => 'setting',
			'description' => __( 'A typed place name is always shown as typed.', 'hej-location' ),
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
	 * Stylesheet (also in the builder canvas).
	 *
	 * @return void
	 */
	public function enqueue_scripts() {
		wp_enqueue_style( Post_Renderer::HANDLE );
	}

	/**
	 * Renders the element through Location\Post_Renderer.
	 *
	 * @return void
	 */
	public function render() {
		$settings = is_array( $this->settings ) ? $this->settings : array();
		$markup   = ( new Post_Renderer() )->render(
			array(
				'post_id' => Integration::post_id( (int) $this->post_id ),
				'icon'    => ! empty( $settings['showIcon'] ),
				'format'  => $settings['format'] ?? 'setting',
			)
		);

		if ( '' === $markup ) {
			$this->render_element_placeholder( array( 'title' => __( 'No public location.', 'hej-location' ) ) );

			return;
		}

		echo '<div ' . $this->render_attributes( '_root' ) . '>' . $markup . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bricks escapes its attributes, the renderer its markup.
	}
}
