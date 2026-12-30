<?php
/**
 * Classic widgets.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Widgets;

use HejChris\HejLocation\Current\Renderer as Current_Renderer;
use HejChris\HejLocation\Map\Renderer as Map_Renderer;
use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the classic widgets for themes with classic widget areas.
 *
 * The block widget editor offers the blocks instead, so the widgets are
 * hidden from its "Legacy Widget" block.
 */
final class Widgets {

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
	 * Creates the registrar.
	 *
	 * @param Settings         $settings Settings.
	 * @param Map_Renderer     $map      Map renderer.
	 * @param Current_Renderer $current  Current location renderer.
	 */
	public function __construct( Settings $settings, Map_Renderer $map, Current_Renderer $current ) {
		$this->settings = $settings;
		$this->map      = $map;
		$this->current  = $current;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'widgets_init', array( $this, 'register_widgets' ) );
		add_filter( 'widget_types_to_hide_from_legacy_widget_block', array( $this, 'hide_from_block_editor' ) );
	}

	/**
	 * Registers the widgets.
	 *
	 * @return void
	 */
	public function register_widgets(): void {
		register_widget( new Map_Widget( $this->settings, $this->map ) );
		register_widget( new Current_Widget( $this->current ) );
	}

	/**
	 * Hides the widgets from the Legacy Widget block: the blocks do the same.
	 *
	 * @param mixed $types Widget IDs.
	 * @return mixed
	 */
	public function hide_from_block_editor( $types ) {
		if ( ! is_array( $types ) ) {
			return $types;
		}

		$types[] = Map_Widget::ID;
		$types[] = Current_Widget::ID;

		return $types;
	}
}
