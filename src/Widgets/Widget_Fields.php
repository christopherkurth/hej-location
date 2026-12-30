<?php
/**
 * Form fields and wrappers of the classic widgets.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Widgets;

use WP_Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Small helpers shared by the widgets, so both forms look and escape alike.
 */
final class Widget_Fields {

	/**
	 * Opens a widget: before_widget and the title.
	 *
	 * The sidebar arguments are markup of the theme and are printed as
	 * WordPress core prints them.
	 *
	 * @param array<mixed> $args  Sidebar arguments.
	 * @param string       $title Title.
	 * @return void
	 */
	public static function open( array $args, string $title ): void {
		echo is_string( $args['before_widget'] ?? null ) ? $args['before_widget'] : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Theme markup, as in core widgets.

		if ( '' !== $title ) {
			/** This filter is documented in wp-includes/widgets/class-wp-widget-pages.php */
			$title = apply_filters( 'widget_title', $title );
			echo is_string( $args['before_title'] ?? null ) ? $args['before_title'] : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Theme markup, as in core widgets.
			echo esc_html( is_string( $title ) ? $title : '' );
			echo is_string( $args['after_title'] ?? null ) ? $args['after_title'] : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Theme markup, as in core widgets.
		}
	}

	/**
	 * Closes a widget: after_widget.
	 *
	 * @param array<mixed> $args Sidebar arguments.
	 * @return void
	 */
	public static function close( array $args ): void {
		echo is_string( $args['after_widget'] ?? null ) ? $args['after_widget'] : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Theme markup, as in core widgets.
	}

	/**
	 * Text field.
	 *
	 * @param WP_Widget $widget Widget.
	 * @param string    $name   Field name.
	 * @param string    $label  Label.
	 * @param string    $value  Value.
	 * @param string    $help   Help text below the field.
	 * @return void
	 */
	public static function text( WP_Widget $widget, string $name, string $label, string $value, string $help = '' ): void {
		printf(
			'<p><label for="%1$s">%2$s</label><input class="widefat" type="text" id="%1$s" name="%3$s" value="%4$s"%6$s>%5$s</p>',
			esc_attr( $widget->get_field_id( $name ) ),
			esc_html( $label ),
			esc_attr( $widget->get_field_name( $name ) ),
			esc_attr( $value ),
			'' !== $help ? '<small id="' . esc_attr( $widget->get_field_id( $name ) ) . '-help">' . esc_html( $help ) . '</small>' : '',
			'' !== $help ? ' aria-describedby="' . esc_attr( $widget->get_field_id( $name ) ) . '-help"' : ''
		);
	}

	/**
	 * Select field.
	 *
	 * @param WP_Widget             $widget  Widget.
	 * @param string                $name    Field name.
	 * @param string                $label   Label.
	 * @param string                $value   Value.
	 * @param array<string, string> $options Value => label.
	 * @return void
	 */
	public static function select( WP_Widget $widget, string $name, string $label, string $value, array $options ): void {
		printf(
			'<p><label for="%1$s">%2$s</label><select class="widefat" id="%1$s" name="%3$s">',
			esc_attr( $widget->get_field_id( $name ) ),
			esc_html( $label ),
			esc_attr( $widget->get_field_name( $name ) )
		);
		foreach ( $options as $option => $text ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $option ), selected( $value, $option, false ), esc_html( $text ) );
		}
		echo '</select></p>';
	}

	/**
	 * Checkbox.
	 *
	 * @param WP_Widget $widget  Widget.
	 * @param string    $name    Field name (may end in [] for a list).
	 * @param string    $id      Field ID suffix.
	 * @param string    $label   Label.
	 * @param bool      $checked Whether it is checked.
	 * @param string    $value   Submitted value.
	 * @return void
	 */
	public static function checkbox( WP_Widget $widget, string $name, string $id, string $label, bool $checked, string $value = '1' ): void {
		printf(
			'<input type="checkbox" class="checkbox" id="%1$s" name="%2$s" value="%3$s"%4$s> <label for="%1$s">%5$s</label><br>',
			esc_attr( $widget->get_field_id( $id ) ),
			esc_attr( $widget->get_field_name( $name ) ),
			esc_attr( $value ),
			checked( $checked, true, false ),
			esc_html( $label )
		);
	}
}
