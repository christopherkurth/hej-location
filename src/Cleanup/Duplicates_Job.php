<?php
/**
 * Cleanup: duplicated location meta.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Cleanup;

use HejChris\HejLocation\Jobs\Step_Result;
use HejChris\HejLocation\Meta\Meta_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Reduces location meta that exists more than once on a post to one row.
 *
 * Old imports and plugins that used add_post_meta() instead of
 * update_post_meta() left such rows; readers take the first one, so a second
 * row can hide what the first one says.
 *
 * - Equal values: the oldest row (lowest meta_id) stays, the rest goes.
 * - geo_public with different values: the restrictive value wins, the
 *   oldest row is set to 0 and the rest goes. Privacy first.
 * - Any other key with different values: nothing is changed, it is only
 *   reported ("conflict"); only a person can know which value is right.
 */
final class Duplicates_Job extends Cleanup_Job {

	/**
	 * Job ID.
	 *
	 * @var string
	 */
	public const string ID = 'cleanup_duplicates';

	/**
	 * Action: equal values, extra rows removed.
	 *
	 * @var string
	 */
	public const string DEDUPE = 'dedupe';

	/**
	 * Action: different geo_public values, set to 0.
	 *
	 * @var string
	 */
	public const string RESTRICT = 'restrict';

	/**
	 * Action: different values, reported only.
	 *
	 * @var string
	 */
	public const string CONFLICT = 'conflict';

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 */
	public function start( array $args ): array {
		return parent::start( $args ) + array(
			'conflicts' => 0,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data     Data.
	 * @param float                $deadline Deadline.
	 * @return Step_Result
	 */
	public function step( array $data, float $deadline ): Step_Result {
		global $wpdb;

		$types  = self::post_types( $data );
		$done   = null === $types;
		$cursor = is_array( $data['cursor'] ?? null ) ? $data['cursor'] : array( 0, '' );
		$last   = (int) ( $cursor[0] ?? 0 );
		$key    = (string) ( $cursor[1] ?? '' );
		$keys   = Meta_Registry::all_keys();

		while ( ! $done && microtime( true ) < $deadline ) {
			$condition    = self::type_condition( (array) $types );
			$placeholders = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
			// One query per batch over every key; ordered by post and key, so
			// the cursor (post, key) moves forward without gaps.
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $condition is prepared in type_condition(); $placeholders is one %s per key, filled by the spread arguments.
			$groups = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin batch job; the result changes with every step.
				$wpdb->prepare(
					"SELECT m.post_id, m.meta_key FROM {$wpdb->postmeta} AS m
					INNER JOIN {$wpdb->posts} AS p ON p.ID = m.post_id
					WHERE m.meta_key IN ( {$placeholders} ) AND {$condition}
						AND ( m.post_id > %d OR ( m.post_id = %d AND m.meta_key > %s ) )
					GROUP BY m.post_id, m.meta_key HAVING COUNT(*) > 1
					ORDER BY m.post_id ASC, m.meta_key ASC LIMIT %d",
					...array_merge( $keys, array( $last, $last, $key, self::BATCH ) )
				),
				ARRAY_A
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

			if ( ! is_array( $groups ) || array() === $groups ) {
				$done = true;
				break;
			}

			foreach ( $groups as $group ) {
				$last = (int) $group['post_id'];
				$key  = (string) $group['meta_key'];
				$data = $this->handle( $data, $last, $key );
			}
		}

		$data['cursor'] = array( $last, $key );

		if ( $done ) {
			return new Step_Result( $data, true, 1.0, self::summary( $data ) );
		}

		[ $data, $progress ] = self::progress( $data, $last );

		return new Step_Result(
			$data,
			false,
			$progress,
			/* translators: %s: number of duplicated fields found so far */
			sprintf( __( 'Checking meta fields … %s duplicates found so far', 'hej-location' ), number_format_i18n( (int) $data['found'] ) )
		);
	}

	/**
	 * Checks and, outside a dry run, reduces one duplicated field.
	 *
	 * @param array<string, mixed> $data    Data.
	 * @param int                  $post_id Post ID.
	 * @param string               $key     Meta key.
	 * @return array<string, mixed>
	 */
	private function handle( array $data, int $post_id, string $key ): array {
		global $wpdb;

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Needs the meta IDs, which the meta API does not return.
			$wpdb->prepare(
				"SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id ASC",
				$post_id,
				$key
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) || count( $rows ) < 2 ) {
			return $data;
		}

		$values = array_values( array_unique( array_map( static fn( array $row ): string => (string) $row['meta_value'], $rows ) ) );
		$action = match ( true ) {
			1 === count( $values )                  => self::DEDUPE,
			Meta_Registry::GEO_PUBLIC === $key      => self::RESTRICT,
			default                                 => self::CONFLICT,
		};

		$data = self::found(
			$data,
			array(
				'post_id' => $post_id,
				'key'     => $key,
				'rows'    => count( $rows ),
				// Short values only: the report is for reading, not a backup.
				'values'  => array_map( static fn( string $value ): string => mb_substr( $value, 0, 80 ), $values ),
				'action'  => $action,
			)
		);

		if ( self::CONFLICT === $action ) {
			$data['conflicts'] = (int) $data['conflicts'] + 1;
			return $data;
		}

		if ( $data['dry_run'] ) {
			return $data;
		}

		$keep = (int) $rows[0]['meta_id'];

		// By meta ID through the meta API: the meta cache and
		// Map\Invalidator (deleted_post_meta, updated_post_meta) follow.
		if ( self::RESTRICT === $action ) {
			update_metadata_by_mid( 'post', $keep, '0' );
		}
		foreach ( array_slice( $rows, 1 ) as $row ) {
			delete_metadata_by_mid( 'post', (int) $row['meta_id'] );
		}
		wp_cache_delete( $post_id, 'post_meta' );

		$data['changed'] = (int) $data['changed'] + 1;

		return $data;
	}

	/**
	 * Final message.
	 *
	 * @param array<string, mixed> $data Data.
	 * @return string
	 */
	private static function summary( array $data ): string {
		$found     = (int) $data['found'];
		$conflicts = (int) $data['conflicts'];

		if ( $data['dry_run'] ) {
			$text = sprintf(
				/* translators: %s: number of duplicated fields */
				_n( 'Dry run: %s duplicated field found. Nothing was changed.', 'Dry run: %s duplicated fields found. Nothing was changed.', $found, 'hej-location' ),
				number_format_i18n( $found )
			);
		} else {
			$text = sprintf(
				/* translators: %s: number of fields */
				_n( 'Done. %s duplicated field was reduced to one value.', 'Done. %s duplicated fields were reduced to one value.', (int) $data['changed'], 'hej-location' ),
				number_format_i18n( (int) $data['changed'] )
			);
		}

		if ( $conflicts > 0 ) {
			$text .= ' ' . sprintf(
				/* translators: %s: number of fields */
				_n( '%s field has different values and is left unchanged; please check it by hand.', '%s fields have different values and are left unchanged; please check them by hand.', $conflicts, 'hej-location' ),
				number_format_i18n( $conflicts )
			);
		}

		return $text;
	}
}
