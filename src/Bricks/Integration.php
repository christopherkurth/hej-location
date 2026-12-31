<?php
/**
 * Bricks Builder integration.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Bricks;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Bricks elements and dynamic tags, only while Bricks is the
 * active theme (or parent theme).
 *
 * Elements and tags only translate Bricks settings into the arguments of
 * the plugin's renderers; there is no second render logic here.
 */
final class Integration {

	/**
	 * Element category.
	 *
	 * @var string
	 */
	public const string CATEGORY = 'hej-location';

	/**
	 * Element names and classes.
	 *
	 * @var array<string, string>
	 */
	private const array ELEMENTS = array(
		'hej-location-map'           => Map_Element::class,
		'hej-location-current'       => Current_Element::class,
		'hej-location-post-location' => Post_Location_Element::class,
	);

	/**
	 * Registers the hooks.
	 *
	 * Bricks is a theme, loaded after the plugins: decide once the theme is
	 * set up.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'after_setup_theme', array( $this, 'maybe_register' ) );
	}

	/**
	 * Hooks into Bricks if it is there.
	 *
	 * @return void
	 */
	public function maybe_register(): void {
		if ( ! class_exists( '\Bricks\Elements' ) ) {
			return;
		}

		// Bricks loads its own elements on init 10.
		add_action( 'init', array( $this, 'register_elements' ), 11 );
		add_filter( 'bricks/builder/i18n', array( $this, 'category_label' ) );
		( new Dynamic_Tags() )->register();
	}

	/**
	 * Registers the elements.
	 *
	 * @return void
	 */
	public function register_elements(): void {
		foreach ( self::ELEMENTS as $name => $class ) {
			$file = HEJLOCATION_PATH . 'src/Bricks/' . substr( $class, (int) strrpos( $class, '\\' ) + 1 ) . '.php';

			\Bricks\Elements::register_element( $file, $name, $class );
		}
	}

	/**
	 * Label of the element category in the builder.
	 *
	 * @param mixed $i18n Builder strings.
	 * @return mixed
	 */
	public function category_label( $i18n ) {
		if ( is_array( $i18n ) ) {
			$i18n[ self::CATEGORY ] = 'HEJ Location';
		}

		return $i18n;
	}

	/**
	 * Post of an element or tag: the loop post inside a query loop.
	 *
	 * @param int $fallback Post ID outside a loop.
	 * @return int
	 */
	public static function post_id( int $fallback ): int {
		if ( class_exists( '\Bricks\Query' ) && \Bricks\Query::is_looping() && 'post' === \Bricks\Query::get_loop_object_type() ) {
			$id = \Bricks\Query::get_loop_object_id();

			if ( is_numeric( $id ) && (int) $id > 0 ) {
				return (int) $id;
			}
		}

		return $fallback > 0 ? $fallback : (int) get_the_ID();
	}

	/**
	 * CSS colour of a Bricks colour control (raw variable, rgb or hex).
	 *
	 * @param mixed $value Control value.
	 * @return string '' if none.
	 */
	public static function color( mixed $value ): string {
		if ( is_string( $value ) ) {
			return $value;
		}

		if ( ! is_array( $value ) ) {
			return '';
		}

		foreach ( array( 'raw', 'rgb', 'hsl', 'hex' ) as $key ) {
			if ( isset( $value[ $key ] ) && is_string( $value[ $key ] ) && '' !== $value[ $key ] ) {
				return $value[ $key ];
			}
		}

		return '';
	}
}
