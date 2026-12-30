<?php
/**
 * Bricks symbols for PHPStan only. Never loaded: Bricks is a theme the
 * plugin integrates with, not a dependency.
 *
 * @package HejChris\HejLocation
 */

namespace Bricks;

/**
 * Element base class.
 */
abstract class Element {

	/**
	 * Category.
	 *
	 * @var string
	 */
	public $category;

	/**
	 * Name.
	 *
	 * @var string
	 */
	public $name;

	/**
	 * Icon class.
	 *
	 * @var string
	 */
	public $icon;

	/**
	 * Builder scripts.
	 *
	 * @var string[]
	 */
	public $scripts = array();

	/**
	 * Controls.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public $controls = array();

	/**
	 * Element settings.
	 *
	 * @var array<string, mixed>
	 */
	public $settings = array();

	/**
	 * Post ID.
	 *
	 * @var int
	 */
	public $post_id = 0;

	/**
	 * Whether rendered on the front end.
	 *
	 * @var bool
	 */
	public $is_frontend = true;

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function get_label() {
		return '';
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	public function set_controls() {}

	/**
	 * Assets.
	 *
	 * @return void
	 */
	public function enqueue_scripts() {}

	/**
	 * Renders.
	 *
	 * @return void
	 */
	public function render() {}

	/**
	 * Attributes as a string.
	 *
	 * @param string $key                   Key.
	 * @param bool   $add_custom_attributes Whether to add custom attributes.
	 * @param bool   $as_array              Whether to return an array.
	 * @return string
	 */
	public function render_attributes( $key, $add_custom_attributes = false, $as_array = false ) {
		return '';
	}

	/**
	 * Builder placeholder.
	 *
	 * @param array<string, mixed> $data Data.
	 * @param string               $type Type.
	 * @return void
	 */
	final public function render_element_placeholder( $data = array(), $type = 'info' ) {}
}

/**
 * Element registry.
 */
class Elements {

	/**
	 * Registered elements.
	 *
	 * @var array<string, array<string, string>>
	 */
	public static $elements = array();

	/**
	 * Registers an element.
	 *
	 * @param string $file               File.
	 * @param string $element_name       Name.
	 * @param string $element_class_name Class.
	 * @return void
	 */
	public static function register_element( $file, $element_name = '', $element_class_name = '' ) {}
}

/**
 * Query loops.
 */
class Query {

	/**
	 * Whether a loop runs.
	 *
	 * @param string $element_id Element ID.
	 * @param string $query_id   Query ID.
	 * @return bool
	 */
	public static function is_looping( $element_id = '', $query_id = '' ) {
		return false;
	}

	/**
	 * Object type of the loop.
	 *
	 * @param string $query_id Query ID.
	 * @return string
	 */
	public static function get_loop_object_type( $query_id = '' ) {
		return '';
	}

	/**
	 * Object ID of the loop.
	 *
	 * @param string $query_id Query ID.
	 * @return int|string
	 */
	public static function get_loop_object_id( $query_id = '' ) {
		return 0;
	}
}
