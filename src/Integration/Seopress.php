<?php
/**
 * Integration with SEOPress.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Integration;

use HejChris\HejLocation\Schema\Schema_Place;

defined( 'ABSPATH' ) || exit;

/**
 * Adds contentLocation to the Article schemas of SEOPress (checked with Free
 * 10.5.2 and PRO 10.5.1).
 *
 * SEOPress Free prints no Article schema; PRO does, in two ways:
 *
 * - automatic schemas (post type seopress_schemas, rules per post type):
 *   seopress_schemas_auto_article_json, which gets no post ID, so the
 *   queried post is used,
 * - manual schemas per post: seopress_pro_get_json_data_article with the
 *   context (context['post']).
 *
 * Only on single views of the queried post, only if the Article has no
 * contentLocation yet, and nothing if Schema_Place says null (setting
 * "schema" off, location not public). The hooks only run where SEOPress runs.
 */
final class Seopress {

	/**
	 * Place builder.
	 *
	 * @var Schema_Place
	 */
	private Schema_Place $schema;

	/**
	 * Creates the integration.
	 *
	 * @param Schema_Place $schema Place builder.
	 */
	public function __construct( Schema_Place $schema ) {
		$this->schema = $schema;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'seopress_schemas_auto_article_json', array( $this, 'automatic' ), 20 );
		add_filter( 'seopress_pro_get_json_data_article', array( $this, 'manual' ), 20, 2 );
	}

	/**
	 * Automatic Article schema.
	 *
	 * Not typed: filter callback.
	 *
	 * @param mixed $json Schema.
	 * @return mixed
	 */
	public function automatic( $json ) {
		return $this->add( $json, (int) get_queried_object_id() );
	}

	/**
	 * Manual Article schema of a post.
	 *
	 * Not typed: filter callback.
	 *
	 * @param mixed $data    Schema.
	 * @param mixed $context SEOPress context.
	 * @return mixed
	 */
	public function manual( $data, $context = null ) {
		$post    = is_array( $context ) ? ( $context['post'] ?? null ) : null;
		$post_id = $post instanceof \WP_Post ? $post->ID : 0;

		return $post_id > 0 && get_queried_object_id() === $post_id ? $this->add( $data, $post_id ) : $data;
	}

	/**
	 * Adds the Place to a schema.
	 *
	 * @param mixed $json    Schema.
	 * @param int   $post_id Post ID.
	 * @return mixed
	 */
	private function add( $json, int $post_id ) {
		if ( ! is_array( $json ) || isset( $json['contentLocation'] ) || $post_id <= 0 || ! is_singular() ) {
			return $json;
		}

		$place = $this->schema->for_post( $post_id );

		if ( null !== $place ) {
			$json['contentLocation'] = $place;
		}

		return $json;
	}
}
