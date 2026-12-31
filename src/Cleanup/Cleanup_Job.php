<?php
/**
 * Common parts of the cleanup jobs.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Cleanup;

use HejChris\HejLocation\Jobs\Job;
use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A cleanup of the current site that always knows a dry run.
 *
 * Data: dry_run, all_types, a cursor of the job, found (all matches), items
 * (the first LIST_LIMIT for the report), changed, and token: a hash over
 * every match, in order. A real run in the admin may only start with the
 * token of the dry run before it (Rest\Cleanup_Controller), so the user
 * confirms exactly what was listed.
 */
abstract class Cleanup_Job implements Job {

	/**
	 * Entries kept for the report; the count is always complete.
	 *
	 * @var int
	 */
	public const int LIST_LIMIT = 500;

	/**
	 * Posts or meta groups per query.
	 *
	 * @var int
	 */
	protected const int BATCH = 200;

	/**
	 * {@inheritDoc}
	 */
	public function scope(): string {
		return Job::SITE;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $args dry_run (default true), all_post_types (default false).
	 * @return array<string, mixed>
	 */
	public function start( array $args ): array {
		return array(
			// A dry run unless explicitly asked otherwise.
			'dry_run'   => ! isset( $args['dry_run'] ) || false !== $args['dry_run'],
			'all_types' => ! empty( $args['all_post_types'] ),
			'cursor'    => array( 0, '' ),
			'found'     => 0,
			'changed'   => 0,
			'items'     => array(),
			'token'     => '',
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data Data.
	 * @return void
	 */
	public function cleanup( array $data ): void {
		// Nothing temporary: every change is complete on its own.
	}

	/**
	 * Post types the job looks at; empty for all of them.
	 *
	 * @param array<string, mixed> $data Data.
	 * @return string[]|null Null when no post type is enabled (nothing to do).
	 */
	protected static function post_types( array $data ): ?array {
		if ( ! empty( $data['all_types'] ) ) {
			return array();
		}

		$types = ( new Settings() )->enabled_post_types();

		return array() === $types ? null : $types;
	}

	/**
	 * SQL condition on p.post_type, prepared.
	 *
	 * @param string[] $types Post types; empty for all (revisions are never meant).
	 * @return string
	 */
	protected static function type_condition( array $types ): string {
		global $wpdb;

		if ( array() === $types ) {
			return "p.post_type <> 'revision'";
		}

		$placeholders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );

		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One %s per post type, filled by the spread arguments.
		return (string) $wpdb->prepare( "p.post_type IN ( {$placeholders} )", ...$types );
	}

	/**
	 * Progress from the post ID reached, against the highest ID at start.
	 *
	 * @param array<string, mixed> $data Data (max_id is added on first use).
	 * @param int                  $last Last post ID done.
	 * @return array{0: array<string, mixed>, 1: float} Data and progress.
	 */
	protected static function progress( array $data, int $last ): array {
		global $wpdb;

		if ( ! isset( $data['max_id'] ) ) {
			$data['max_id'] = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Once per job run, for the progress bar.
		}

		$max = max( 1, (int) $data['max_id'] );

		return array( $data, min( 0.99, $last / $max ) );
	}

	/**
	 * Records a match.
	 *
	 * @param array<string, mixed> $data Data.
	 * @param array<string, mixed> $item Report entry.
	 * @return array<string, mixed>
	 */
	protected static function found( array $data, array $item ): array {
		$data['found'] = (int) $data['found'] + 1;
		$data['token'] = md5( (string) $data['token'] . '|' . (string) wp_json_encode( $item ) );

		if ( count( (array) $data['items'] ) < self::LIST_LIMIT ) {
			$data['items'][] = $item;
		}

		return $data;
	}
}
