<?php
/**
 * Shortcode [hejlocation_map].
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Map;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode for the dot map.
 *
 * [hejlocation_map region="world|continent:EU|country:DE,AT,CH|auto"
 *   post_types="post,hej_micro" density="normal|fine|coarse"
 *   show_current="0|1" label="…" legend="0|1" borders="1|0"
 *   land="…" accent="…" current_color="…"]
 *
 * Every attribute is checked against a whitelist in Renderer::args().
 */
final class Shortcode {

	/**
	 * Shortcode tag.
	 *
	 * @var string
	 */
	public const string TAG = 'hejlocation_map';

	/**
	 * Renderer.
	 *
	 * @var Renderer
	 */
	private Renderer $renderer;

	/**
	 * Creates the shortcode.
	 *
	 * @param Renderer $renderer Renderer.
	 */
	public function __construct( Renderer $renderer ) {
		$this->renderer = $renderer;
	}

	/**
	 * Registers the shortcode.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'add' ) );
	}

	/**
	 * Adds the shortcode.
	 *
	 * @return void
	 */
	public function add(): void {
		add_shortcode( self::TAG, array( $this, 'render' ) );
	}

	/**
	 * Shortcode callback.
	 *
	 * Not typed: WordPress passes '' without attributes.
	 *
	 * @param mixed $atts Attributes.
	 * @return string
	 */
	public function render( $atts ): string {
		$atts = shortcode_atts(
			array(
				'region'        => 'world',
				'post_types'    => '',
				'density'       => 'normal',
				'show_current'  => '0',
				'label'         => '',
				'legend'        => '0',
				'borders'       => '1',
				'land'          => '',
				'accent'        => '',
				'current_color' => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);

		return $this->renderer->render( $atts );
	}
}
