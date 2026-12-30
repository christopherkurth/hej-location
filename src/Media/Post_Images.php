<?php
/**
 * Images of a saved post.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Media;

defined( 'ABSPATH' ) || exit;

/**
 * Attachment IDs of the featured image and the images in the saved content.
 *
 * For the classic editor, which has no block list to read in the browser.
 * The block editor collects the IDs from its blocks itself.
 */
final class Post_Images {

	/**
	 * Most IDs returned, as many as the GPS endpoint accepts.
	 *
	 * @var int
	 */
	public const int MAX = 50;

	/**
	 * IDs in order: featured image first, then in content order.
	 *
	 * @param int $post_id Post ID.
	 * @return int[]
	 */
	public function ids( int $post_id ): array {
		$ids     = array( (int) get_post_thumbnail_id( $post_id ) );
		$content = (string) get_post_field( 'post_content', $post_id, 'raw' );

		// Classic editor and image blocks: class="wp-image-123".
		if ( preg_match_all( '/\bwp-image-(\d+)\b/', $content, $matches ) ) {
			$ids = array_merge( $ids, array_map( 'intval', $matches[1] ) );
		}

		// Block attributes ("id" of image blocks, "ids" of old gallery blocks).
		if ( has_blocks( $content ) ) {
			$ids = array_merge( $ids, $this->block_ids( parse_blocks( $content ) ) );
		}

		// Gallery shortcodes with an ids attribute.
		if ( preg_match_all( '/\[gallery[^\]]*\bids=["\']?([\d,\s]+)/', $content, $matches ) ) {
			foreach ( $matches[1] as $list ) {
				$ids = array_merge( $ids, array_map( 'intval', explode( ',', $list ) ) );
			}
		}

		return array_slice( array_values( array_unique( array_filter( $ids ) ) ), 0, self::MAX );
	}

	/**
	 * IDs from image and gallery blocks, including inner blocks.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @return int[]
	 */
	private function block_ids( array $blocks ): array {
		$ids = array();

		foreach ( $blocks as $block ) {
			$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

			if ( 'core/image' === ( $block['blockName'] ?? '' ) && isset( $attrs['id'] ) && is_numeric( $attrs['id'] ) ) {
				$ids[] = (int) $attrs['id'];
			}

			if ( 'core/gallery' === ( $block['blockName'] ?? '' ) && isset( $attrs['ids'] ) && is_array( $attrs['ids'] ) ) {
				$ids = array_merge( $ids, array_map( 'intval', array_filter( $attrs['ids'], 'is_numeric' ) ) );
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$ids = array_merge( $ids, $this->block_ids( $block['innerBlocks'] ) );
			}
		}

		return $ids;
	}
}
