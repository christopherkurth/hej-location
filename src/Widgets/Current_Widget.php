<?php
/**
 * Classic widget: current location.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Widgets;

use HejChris\HejLocation\Current\Renderer;
use WP_Widget;

defined( 'ABSPATH' ) || exit;

/**
 * The current location as a classic widget, rendered by Current\Renderer.
 */
final class Current_Widget extends WP_Widget {

	/**
	 * Widget ID base.
	 *
	 * @var string
	 */
	public const string ID = 'hejlocation_current';

	/**
	 * Renderer.
	 *
	 * @var Renderer
	 */
	private Renderer $renderer;

	/**
	 * Creates the widget.
	 *
	 * @param Renderer $renderer Renderer.
	 */
	public function __construct( Renderer $renderer ) {
		$this->renderer = $renderer;

		parent::__construct(
			self::ID,
			__( 'HEJ Location: Current location', 'hej-location' ),
			array(
				'description'           => __( 'Where you are right now.', 'hej-location' ),
				'show_instance_in_rest' => true,
			)
		);
	}

	/**
	 * Outputs the widget; nothing at all while there is nothing to show.
	 *
	 * @param mixed $args     Sidebar arguments.
	 * @param mixed $instance Settings.
	 * @return void
	 */
	public function widget( $args, $instance ): void {
		$args     = is_array( $args ) ? $args : array();
		$instance = self::clean( is_array( $instance ) ? $instance : array() );
		$markup   = $this->renderer->render( $instance );

		if ( '' === $markup ) {
			return;
		}

		Widget_Fields::open( $args, $instance['title'] );
		echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by Current\Renderer.
		Widget_Fields::close( $args );
	}

	/**
	 * Settings form.
	 *
	 * @param mixed $instance Settings.
	 * @return string
	 */
	public function form( $instance ): string {
		$instance = self::clean( is_array( $instance ) ? $instance : array() );

		Widget_Fields::text( $this, 'title', __( 'Title:', 'hej-location' ), $instance['title'] );
		Widget_Fields::text( $this, 'prefix', __( 'Prefix (empty: "Currently in"):', 'hej-location' ), $instance['prefix'] );
		Widget_Fields::text( $this, 'stale_prefix', __( 'Prefix after the period (empty: "Last in"):', 'hej-location' ), $instance['stale_prefix'] );
		Widget_Fields::select(
			$this,
			'show_time',
			__( 'Show time:', 'hej-location' ),
			$instance['show_time'],
			array(
				'auto'   => __( 'Only after the period', 'hej-location' ),
				'always' => __( 'Always', 'hej-location' ),
				'never'  => __( 'Never', 'hej-location' ),
			)
		);

		return '';
	}

	/**
	 * Sanitizes the settings.
	 *
	 * @param mixed $new_instance New settings.
	 * @param mixed $old_instance Old settings.
	 * @return array<string, string>
	 */
	public function update( $new_instance, $old_instance ): array {
		unset( $old_instance );

		return self::clean( is_array( $new_instance ) ? $new_instance : array() );
	}

	/**
	 * Normalized settings, through the renderer's own whitelist.
	 *
	 * @param array<mixed> $instance Raw settings.
	 * @return array{title: string, prefix: string, stale_prefix: string, show_time: string}
	 */
	private static function clean( array $instance ): array {
		$atts = Renderer::atts( $instance );

		return array(
			'title'        => isset( $instance['title'] ) && is_string( $instance['title'] ) ? sanitize_text_field( $instance['title'] ) : '',
			'prefix'       => $atts['prefix'],
			'stale_prefix' => $atts['stale_prefix'],
			'show_time'    => $atts['show_time'],
		);
	}
}
