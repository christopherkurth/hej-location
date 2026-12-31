<?php
/**
 * Renders the current location.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Current;

use HejChris\HejLocation\Rest\Database_Controller;

defined( 'ABSPATH' ) || exit;

/**
 * Markup of the current location, correct even behind a page cache.
 *
 * The page carries the state at render time. assets/js/current.js fetches
 * the live state from hej-location/v1/current and updates text and state;
 * without JavaScript the rendered state stays. While the current location
 * is in use, the container is always there (hidden when empty or hidden
 * after its period), so a cached page can still show a later state.
 *
 * Text templates use {place} and {time}; PHP and JavaScript fill them the
 * same way, so the filter hejlocation_current_text works for both.
 */
final class Renderer {

	/**
	 * Script handle of the front-end updater.
	 *
	 * @var string
	 */
	public const string SCRIPT = 'hejlocation-current';

	/**
	 * Values of the attribute show_time.
	 *
	 * @var string[]
	 */
	public const array SHOW_TIME = array( 'auto', 'always', 'never' );

	/**
	 * Public state.
	 *
	 * @var Public_State
	 */
	private Public_State $state;

	/**
	 * Creates the renderer.
	 *
	 * @param Public_State|null $state Public state; a new instance if omitted.
	 */
	public function __construct( ?Public_State $state = null ) {
		$this->state = $state ?? new Public_State();
	}

	/**
	 * Registers the front-end script (enqueued only where something is rendered).
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_script' ) );
	}

	/**
	 * Registers the script.
	 *
	 * @return void
	 */
	public function register_script(): void {
		wp_register_script(
			self::SCRIPT,
			HEJLOCATION_URL . 'assets/js/current.js',
			array(),
			HEJLOCATION_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Normalized attributes.
	 *
	 * @param array<mixed> $atts Raw attributes.
	 * @return array{prefix: string, stale_prefix: string, show_time: string}
	 */
	public static function atts( array $atts ): array {
		$text = static fn( string $key ): string => isset( $atts[ $key ] ) && is_scalar( $atts[ $key ] ) ? sanitize_text_field( (string) $atts[ $key ] ) : '';
		$show = $text( 'show_time' );

		return array(
			'prefix'       => $text( 'prefix' ),
			'stale_prefix' => $text( 'stale_prefix' ),
			'show_time'    => in_array( $show, self::SHOW_TIME, true ) ? $show : 'auto',
		);
	}

	/**
	 * Text templates for "current" and "stale".
	 *
	 * @param array{prefix: string, stale_prefix: string, show_time: string} $atts Attributes.
	 * @return array{current: string, stale: string}
	 */
	public static function templates( array $atts ): array {
		$time = ' · {time}';

		$current = '' !== $atts['prefix']
			? $atts['prefix'] . ' {place}'
			/* translators: Current location. Keep {place} as it is: it becomes the place name, e.g. "Jena, Germany". */
			: __( 'Currently in {place}', 'hej-location' );
		$stale = '' !== $atts['stale_prefix']
			? $atts['stale_prefix'] . ' {place}'
			/* translators: Current location after its period. Keep {place} as it is: it becomes the place name. */
			: __( 'Last in {place}', 'hej-location' );

		if ( 'always' === $atts['show_time'] ) {
			$current .= $time;
		}

		if ( 'never' !== $atts['show_time'] ) {
			$stale .= $time;
		}

		$templates = array(
			'current' => $current,
			'stale'   => $stale,
		);

		foreach ( $templates as $state => $template ) {
			/**
			 * Filters a text template of the current location.
			 *
			 * {place} becomes the place name, {time} the relative time ("2 days
			 * ago"). Used on the server and by the front-end script alike.
			 *
			 * @since 0.4.0
			 *
			 * @param string $template Template.
			 * @param string $state    current or stale.
			 * @param array  $atts     Attributes (prefix, stale_prefix, show_time).
			 */
			$filtered = apply_filters( 'hejlocation_current_text', $template, $state, $atts );

			$templates[ $state ] = is_string( $filtered ) && str_contains( $filtered, '{place}' ) ? $filtered : $template;
		}

		return $templates;
	}

	/**
	 * Markup of the current location.
	 *
	 * @param array<mixed> $raw_atts Attributes.
	 * @return string Empty while the current location is not in use.
	 */
	public function render( array $raw_atts = array() ): string {
		$store = $this->state->store();

		if ( ! $store->is_active() ) {
			return '';
		}

		$atts      = self::atts( $raw_atts );
		$templates = self::templates( $atts );
		$public    = $this->state->build();
		$current   = $public['current'];
		$mode      = $public['mode'] ?? 'last';
		$state     = null === $current ? 'empty' : ( $current['stale'] ? 'stale' : 'current' );
		$text      = '';
		$title     = '';

		if ( null !== $current ) {
			$event = (int) strtotime( $current['event_at'] );
			$text  = strtr(
				$templates[ $current['stale'] ? 'stale' : 'current' ],
				array(
					'{place}' => $current['name'],
					'{time}'  => Relative_Time::format( $event ),
				)
			);
			$title = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $event );
		}

		wp_enqueue_script( self::SCRIPT );

		return sprintf(
			'<span class="hej-location-current is-%1$s" data-hej-location-current data-endpoint="%2$s" data-mode="%3$s" data-locale="%4$s" data-timezone="%5$s" data-format-current="%6$s" data-format-stale="%7$s" data-time-one="%8$s"%9$s><span class="hej-location-current__text"%10$s>%11$s</span></span>',
			esc_attr( $state ),
			esc_url( rest_url( Database_Controller::REST_NAMESPACE . '/current' ) ),
			esc_attr( $mode ),
			esc_attr( str_replace( '_', '-', get_locale() ) ),
			esc_attr( wp_timezone_string() ),
			esc_attr( $templates['current'] ),
			esc_attr( $templates['stale'] ),
			esc_attr( (string) wp_json_encode( Relative_Time::singles() ) ),
			'empty' === $state ? ' hidden' : '',
			'' !== $title ? ' title="' . esc_attr( (string) $title ) . '"' : '',
			esc_html( $text )
		);
	}
}
