<?php
/**
 * Bricks dynamic tags.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Bricks;

use HejChris\HejLocation\Current\Public_State;
use HejChris\HejLocation\Location\Post_Renderer;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Dynamic tags {hej_location}, {hej_location_place}, {hej_location_region},
 * {hej_location_country}, {hej_location_country_code} and
 * {hej_location_current}.
 *
 * Only public locations; anything else is an empty string, so the Bricks
 * condition "is empty" works. In a query loop Bricks hands over the loop
 * post. {hej_location} takes an optional format: {hej_location:locality_region_country}.
 *
 * {hej_location_current} is the name as the public answer has it, rendered
 * with the page: unlike the element "Current location" it is not updated
 * behind a page cache.
 */
final class Dynamic_Tags {

	/**
	 * Group in the builder.
	 *
	 * @var string
	 */
	private const string GROUP = 'HEJ Location';

	/**
	 * Post location renderer.
	 *
	 * @var Post_Renderer
	 */
	private Post_Renderer $post;

	/**
	 * Creates the tags.
	 *
	 * @param Post_Renderer|null $post Post location renderer; a new instance if omitted.
	 */
	public function __construct( ?Post_Renderer $post = null ) {
		$this->post = $post ?? new Post_Renderer();
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'bricks/dynamic_tags_list', array( $this, 'add_tags' ) );
		add_filter( 'bricks/dynamic_data/render_tag', array( $this, 'render_tag' ), 10, 3 );
		add_filter( 'bricks/dynamic_data/render_content', array( $this, 'render_content' ), 10, 3 );
		add_filter( 'bricks/frontend/render_data', array( $this, 'render_content' ), 10, 2 );
	}

	/**
	 * Tag names and labels.
	 *
	 * @return array<string, string>
	 */
	public static function tags(): array {
		return array(
			'hej_location'              => __( 'Location (place name)', 'hej-location' ),
			'hej_location_place'        => __( 'Location: place', 'hej-location' ),
			'hej_location_region'       => __( 'Location: region', 'hej-location' ),
			'hej_location_country'      => __( 'Location: country', 'hej-location' ),
			'hej_location_country_code' => __( 'Location: country code', 'hej-location' ),
			'hej_location_current'      => __( 'Current location', 'hej-location' ),
		);
	}

	/**
	 * Adds the tags to the builder list.
	 *
	 * @param mixed $tags Tags.
	 * @return mixed
	 */
	public function add_tags( $tags ) {
		if ( ! is_array( $tags ) ) {
			return $tags;
		}

		foreach ( self::tags() as $name => $label ) {
			$tags[] = array(
				'name'  => '{' . $name . '}',
				'label' => $label,
				'group' => self::GROUP,
			);
		}

		return $tags;
	}

	/**
	 * Value of one tag (Bricks passes it without braces).
	 *
	 * @param mixed $tag     Tag.
	 * @param mixed $post    Post (the loop post inside a query loop).
	 * @param mixed $context Context.
	 * @return mixed The value for our tags, else the tag unchanged.
	 */
	public function render_tag( $tag, $post = null, $context = 'text' ) {
		unset( $context );

		if ( ! is_string( $tag ) ) {
			return $tag;
		}

		$parsed = self::parse( trim( $tag, " \t{}" ) );

		return null === $parsed ? $tag : $this->value( $parsed[0], $parsed[1], self::post_id( $post ) );
	}

	/**
	 * Replaces the tags in a text.
	 *
	 * @param mixed $content Content.
	 * @param mixed $post    Post.
	 * @param mixed $context Context.
	 * @return mixed
	 */
	public function render_content( $content, $post = null, $context = 'text' ) {
		unset( $context );

		if ( ! is_string( $content ) || ! str_contains( $content, '{hej_location' ) ) {
			return $content;
		}

		$post_id = self::post_id( $post );

		$result = preg_replace_callback(
			'/\{(hej_location[a-z_]*(?::[a-z_]+)?)\}/',
			function ( array $found ) use ( $post_id ): string {
				$parsed = self::parse( $found[1] );

				return null === $parsed ? $found[0] : $this->value( $parsed[0], $parsed[1], $post_id );
			},
			$content
		);

		return is_string( $result ) ? $result : $content;
	}

	/**
	 * Value of a tag for a post.
	 *
	 * @param string $name    Tag name.
	 * @param string $arg     Argument (format of {hej_location}).
	 * @param int    $post_id Post ID.
	 * @return string '' if not public or unknown.
	 */
	public function value( string $name, string $arg, int $post_id ): string {
		return match ( $name ) {
			'hej_location'              => $this->post->name( $post_id, in_array( $arg, Post_Renderer::FORMATS, true ) ? $arg : 'setting' ),
			'hej_location_place'        => $this->post->part( $post_id, 'place' ),
			'hej_location_region'       => $this->post->part( $post_id, 'region' ),
			'hej_location_country'      => $this->post->part( $post_id, 'country' ),
			'hej_location_country_code' => $this->post->part( $post_id, 'country_code' ),
			'hej_location_current'      => ( new Public_State() )->build()['current']['name'] ?? '',
			default                     => '',
		};
	}

	/**
	 * Name and argument of one of our tags.
	 *
	 * @param string $tag Tag without braces.
	 * @return array{0: string, 1: string}|null Null for other tags.
	 */
	private static function parse( string $tag ): ?array {
		$parts = explode( ':', $tag, 2 );

		return isset( self::tags()[ $parts[0] ] ) ? array( $parts[0], $parts[1] ?? '' ) : null;
	}

	/**
	 * Post ID from what Bricks passes.
	 *
	 * @param mixed $post Post or ID.
	 * @return int
	 */
	private static function post_id( mixed $post ): int {
		if ( $post instanceof WP_Post ) {
			return $post->ID;
		}

		return Integration::post_id( is_numeric( $post ) ? (int) $post : 0 );
	}
}
