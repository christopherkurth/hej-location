<?php
/**
 * Shortcode [hejlocation_current].
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Current;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode for the current location.
 *
 * [hejlocation_current prefix="" stale_prefix="" show_time="auto|always|never"]
 *
 * The attribute show_time: auto shows the relative time only after the period, always
 * also before, never not at all.
 */
final class Shortcode {

	/**
	 * Shortcode tag.
	 *
	 * @var string
	 */
	public const string TAG = 'hejlocation_current';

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
				'prefix'       => '',
				'stale_prefix' => '',
				'show_time'    => 'auto',
			),
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);

		return $this->renderer->render( $atts );
	}
}
