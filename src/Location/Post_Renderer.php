<?php
/**
 * Renders the location of a post.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Location;

use HejChris\HejLocation\Places\Formatter;
use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Map marker and place name of a post: the one renderer for the block,
 * the Bricks element and the dynamic tags.
 *
 * Nothing at all (not even an empty container) without a location, for a
 * private one, or while the post needs its password. The name is shown at
 * the output precision only: geo_address, or another format built from
 * Place_Parts, which never names anything finer.
 *
 * Markup: <span class="hej-location-post"> with the icon (aria-hidden), a
 * visually hidden "Location:" and the name in .hej-location-post__name.
 *
 * Microformats: if Public_Location has a package (published, no password),
 * the name span is a "p-location h-adr" with the visible p-name and hidden
 * <data> elements for p-locality, p-region, p-country-name, p-latitude and
 * p-longitude, each only if the package has it. h-adr rather than h-geo:
 * IndieWeb readers (XRay) and Micropub take an h-adr location with names and
 * coordinates, so a place at region or country level still has a name where
 * an h-geo would be empty. The visually hidden "Location:" stays outside, so
 * it is not part of the name. Without a package (a draft preview) the name
 * is shown without microformats.
 *
 * @phpstan-type Args array{post_id: int, icon: bool, format: string, class: string}
 */
final class Post_Renderer {

	/**
	 * Style handle.
	 *
	 * @var string
	 */
	public const string HANDLE = 'hejlocation-post';

	/**
	 * Values of the argument format.
	 *
	 * @var string[]
	 */
	public const array FORMATS = array( 'setting', 'locality_country', 'locality_region_country' );

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Repository.
	 *
	 * @var Repository
	 */
	private Repository $repository;

	/**
	 * Place parts.
	 *
	 * @var Place_Parts
	 */
	private Place_Parts $parts;

	/**
	 * Public location (for the microformats).
	 *
	 * @var Public_Location
	 */
	private Public_Location $public_location;

	/**
	 * Creates the renderer.
	 *
	 * @param Settings|null        $settings        Settings; a new instance if omitted.
	 * @param Place_Parts|null     $parts           Place parts; a new instance if omitted.
	 * @param Public_Location|null $public_location Public location; a new instance if omitted.
	 */
	public function __construct( ?Settings $settings = null, ?Place_Parts $parts = null, ?Public_Location $public_location = null ) {
		$this->settings        = $settings ?? new Settings();
		$this->repository      = new Repository( $this->settings );
		$this->parts           = $parts ?? new Place_Parts( $this->settings, $this->repository );
		$this->public_location = $public_location ?? new Public_Location( $this->settings, $this->parts );
	}

	/**
	 * Registers the stylesheet (enqueued only where something is rendered).
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_assets' ) );
	}

	/**
	 * Registers the stylesheet.
	 *
	 * @return void
	 */
	public function register_assets(): void {
		wp_register_style( self::HANDLE, HEJLOCATION_URL . 'assets/css/post-location.css', array(), HEJLOCATION_VERSION );
	}

	/**
	 * Normalized arguments.
	 *
	 * @param array<mixed> $raw Raw arguments.
	 * @return Args
	 */
	public static function args( array $raw ): array {
		$format = isset( $raw['format'] ) && is_string( $raw['format'] ) && in_array( $raw['format'], self::FORMATS, true ) ? $raw['format'] : 'setting';
		$class  = isset( $raw['class'] ) && is_string( $raw['class'] ) ? implode( ' ', array_filter( array_map( 'sanitize_html_class', (array) preg_split( '/\s+/', $raw['class'] ) ) ) ) : '';

		return array(
			'post_id' => isset( $raw['post_id'] ) && is_numeric( $raw['post_id'] ) ? max( 0, (int) $raw['post_id'] ) : 0,
			'icon'    => filter_var( $raw['icon'] ?? true, FILTER_VALIDATE_BOOLEAN ),
			'format'  => $format,
			'class'   => $class,
		);
	}

	/**
	 * The location of a post, if it may be shown at all.
	 *
	 * @param int $post_id Post ID.
	 * @return Location|null
	 */
	public function visible( int $post_id ): ?Location {
		if ( $post_id <= 0 || post_password_required( $post_id ) ) {
			return null;
		}

		$location = $this->repository->get( $post_id );

		return null !== $location && $location->is_public ? $location : null;
	}

	/**
	 * Place name of a post in a format, or '' if it is not shown.
	 *
	 * A typed name is shown as typed in every format: it was chosen on
	 * purpose and is already limited to the output precision by the editor.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $format  setting, locality_country or locality_region_country.
	 * @return string
	 */
	public function name( int $post_id, string $format = 'setting' ): string {
		$location = $this->visible( $post_id );

		if ( null === $location ) {
			return '';
		}

		$address = trim( $location->address );

		if ( 'setting' === $format || Name_Origin::MANUAL === $location->name_origin ) {
			return $address;
		}

		$place = $this->parts->place( $post_id );

		return null === $place ? $address : ( new Formatter( $this->settings ) )->format( $place, $format );
	}

	/**
	 * A single public part of the place.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $part    place, region, country or country_code.
	 * @return string '' if not public or unknown.
	 */
	public function part( int $post_id, string $part ): string {
		if ( null === $this->visible( $post_id ) ) {
			return '';
		}

		$parts = $this->parts->get( $post_id );

		return null === $parts ? '' : (string) ( $parts[ $part ] ?? '' );
	}

	/**
	 * Markup.
	 *
	 * @param array<mixed> $raw Raw arguments (post_id defaults to the current post).
	 * @return string Empty if nothing is shown.
	 */
	public function render( array $raw = array() ): string {
		$args    = self::args( $raw );
		$post_id = $args['post_id'] > 0 ? $args['post_id'] : (int) get_the_ID();
		$name    = $this->name( $post_id, $args['format'] );

		if ( '' === $name ) {
			return '';
		}

		wp_enqueue_style( self::HANDLE );

		$icon = $args['icon']
			? '<svg class="hej-location-post__icon" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"><path d="M6.75 10.37C6.75 7.4705 9.10051 5.12 12 5.12C14.8995 5.12 17.25 7.4705 17.25 10.37C17.25 13.2695 14 17 12 19.25C10 17 6.75 13.2695 6.75 10.37Z" fill="none" stroke="currentColor" stroke-width="1.5"/><path d="M12 12A1.5 1.5 0 1 0 12 9A1.5 1.5 0 0 0 12 12Z" fill="currentColor"/></svg>'
			: '';

		$markup = sprintf(
			'<span class="%1$s">%2$s<span class="hej-location-visually-hidden">%3$s </span>%4$s</span>',
			esc_attr( trim( 'hej-location-post ' . $args['class'] ) ),
			$icon,
			/* translators: Read by screen readers before the place name of a post. */
			esc_html__( 'Location:', 'hej-location' ),
			self::name_markup( $name, $this->public_location->for_post( $post_id ) )
		);

		/**
		 * Filters the markup of a post's location.
		 *
		 * @since 0.6.0
		 *
		 * @param string $markup  Markup.
		 * @param int    $post_id Post ID.
		 * @param array  $args    Normalized arguments (icon, format, class).
		 */
		$filtered = apply_filters( 'hejlocation_post_location_html', $markup, $post_id, $args );

		return is_string( $filtered ) ? $filtered : $markup;
	}

	/**
	 * The name span, as an h-adr if there is a public package.
	 *
	 * @param string                    $name    Visible name.
	 * @param array<string, mixed>|null $package Public_Location package.
	 * @return string
	 */
	private static function name_markup( string $name, ?array $package ): string {
		if ( null === $package ) {
			return '<span class="hej-location-post__name">' . esc_html( $name ) . '</span>';
		}

		$data = '';

		foreach ( array(
			'place'     => 'p-locality',
			'region'    => 'p-region',
			'country'   => 'p-country-name',
			'latitude'  => 'p-latitude',
			'longitude' => 'p-longitude',
		) as $field => $class ) {
			$value = $package[ $field ] ?? null;

			if ( is_float( $value ) ) {
				$value = self::number( $value );
			}

			if ( is_string( $value ) && '' !== $value ) {
				$data .= sprintf( '<data class="%1$s" value="%2$s"></data>', $class, esc_attr( $value ) );
			}
		}

		return '<span class="hej-location-post__name p-location h-adr"><span class="p-name">' . esc_html( $name ) . '</span>' . $data . '</span>';
	}

	/**
	 * A coordinate as plain decimal text (never 1.0E-5).
	 *
	 * @param float $value Coordinate.
	 * @return string
	 */
	private static function number( float $value ): string {
		$text = rtrim( rtrim( number_format( $value, 6, '.', '' ), '0' ), '.' );

		return '-0' === $text ? '0' : $text;
	}
}
