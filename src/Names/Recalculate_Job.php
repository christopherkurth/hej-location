<?php
/**
 * Recalculate place names job.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Names;

use HejChris\HejLocation\Database\Status;
use HejChris\HejLocation\Jobs\Job;
use HejChris\HejLocation\Jobs\Step_Result;
use HejChris\HejLocation\Location\Place_Parts;
use HejChris\HejLocation\Location\Repository;
use HejChris\HejLocation\Meta\Meta_Registry;
use HejChris\HejLocation\Places\Formatter;
use HejChris\HejLocation\Places\Language;
use HejChris\HejLocation\Places\Providers;
use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Recalculates the automatic place names of all posts on the current site.
 *
 * Each name is looked up again by reverse search in the post's output
 * precision. Names typed by the author are never touched.
 */
final class Recalculate_Job implements Job {

	/**
	 * Job ID.
	 *
	 * @var string
	 */
	public const string ID = 'names_recalculate';

	/**
	 * Option with the database import time the names were last built from.
	 *
	 * @var string
	 */
	public const string DONE_OPTION = 'hejlocation_names_db_date';

	/**
	 * Posts per query.
	 *
	 * @var int
	 */
	private const int BATCH = 50;

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function scope(): string {
		return Job::SITE;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $args Unused.
	 * @return array<string, mixed>
	 */
	public function start( array $args ): array {
		return array(
			'offset'  => 0,
			'last_id' => 0,
			'total'   => self::count(),
			'updated' => 0,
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
		$settings   = new Settings();
		$repository = new Repository( $settings );
		$formatter  = new Formatter( $settings );
		$provider   = Providers::active();
		$parts      = new Place_Parts( $settings, $repository );
		$lang       = Language::current();
		$offset     = (int) $data['offset'];
		$last_id    = (int) ( $data['last_id'] ?? 0 );
		$total      = (int) $data['total'];
		$updated    = (int) $data['updated'];
		$done       = array() === $settings->enabled_post_types();

		while ( ! $done && microtime( true ) < $deadline ) {
			$ids = self::ids( $last_id, self::BATCH );

			if ( array() === $ids ) {
				$done = true;
				break;
			}

			foreach ( $ids as $post_id ) {
				$last_id = $post_id;
				++$offset;

				if ( ! $repository->can_overwrite_name( $post_id ) ) {
					// A typed name stays, but its parts follow the new data.
					$parts->refresh( $post_id );
					continue;
				}

				$location = $repository->get( $post_id );
				$place    = null === $location ? null : $provider->reverse( $location->latitude, $location->longitude, $lang, $location->precision );

				// The parts come from the same answer as the name, so they
				// always match it, also when the name stays the same.
				if ( null !== $place && null !== $location ) {
					$parts->store( $post_id, $location, $place );
				}

				// The precision follows a region or country answer, but not
				// while only the base data is loaded: that would coarsen every
				// post to its country for good.
				$limit = null === $place || null === $location || $provider->is_limited() ? null : $place->limit( $location->precision );

				if ( null !== $place && $repository->update_name( $post_id, $formatter->format( $place ), $place->country_code, $limit ) ) {
					++$updated;
				}
			}
		}

		$data['offset']  = $offset;
		$data['last_id'] = $last_id;
		$data['updated'] = $updated;

		if ( $done ) {
			update_option( self::DONE_OPTION, Status::get()['imported_at'] ?? 0, false );

			return new Step_Result(
				$data,
				true,
				1.0,
				sprintf(
					/* translators: 1: number of updated names, 2: number of posts checked */
					__( 'Done. %1$s of %2$s place names were recalculated.', 'hej-location' ),
					number_format_i18n( $updated ),
					number_format_i18n( $offset )
				)
			);
		}

		return new Step_Result(
			$data,
			false,
			$total > 0 ? $offset / $total : 0.0,
			sprintf(
				/* translators: 1: posts checked, 2: total posts */
				__( 'Recalculating place names … %1$s of %2$s posts', 'hej-location' ),
				number_format_i18n( $offset ),
				number_format_i18n( $total )
			)
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data Data.
	 * @return void
	 */
	public function cleanup( array $data ): void {
		// Nothing temporary: every written name is complete on its own.
	}

	/**
	 * Whether the site should be told to recalculate.
	 *
	 * True when the place database changed after the last run and the site
	 * has posts with a location.
	 *
	 * @return bool
	 */
	public static function is_suggested(): bool {
		$status = Status::get();

		if ( null === $status || ! Status::is_full() || array() === ( new Settings() )->enabled_post_types() ) {
			return false;
		}

		if ( (int) get_option( self::DONE_OPTION, 0 ) >= $status['imported_at'] ) {
			return false;
		}

		return array() !== self::ids( 0, 1 );
	}

	/**
	 * Post IDs with a HEJ Location location, after a given ID.
	 *
	 * A direct query instead of WP_Query: query filters (for example of
	 * multilingual plugins, which limit posts to one language) must not hide
	 * posts from a job that covers the whole site. Every status but trash,
	 * auto-draft and inherit, like WP_Query's "any". Ordered by ID with a
	 * cursor: the job never changes which posts match.
	 *
	 * @param int $after Last ID done.
	 * @param int $limit Posts per batch.
	 * @return int[]
	 */
	private static function ids( int $after, int $limit ): array {
		global $wpdb;

		$types = ( new Settings() )->enabled_post_types();

		if ( array() === $types ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from $wpdb and $placeholders (one %s per post type, filled by the spread arguments) only.
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin batch job; the result changes with every step.
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} AS p
				INNER JOIN {$wpdb->postmeta} AS marker ON marker.post_id = p.ID AND marker.meta_key = %s
				WHERE p.ID > %d AND p.post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) AND p.post_type IN ( {$placeholders} )
				ORDER BY p.ID ASC LIMIT %d",
				Meta_Registry::EXACT,
				$after,
				...array_merge( $types, array( $limit ) )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return array_map( 'intval', $ids );
	}

	/**
	 * Number of posts with a HEJ Location location (for the progress bar).
	 *
	 * @return int
	 */
	private static function count(): int {
		global $wpdb;

		$types = ( new Settings() )->enabled_post_types();

		if ( array() === $types ) {
			return 0;
		}

		$placeholders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from $wpdb and $placeholders (one %s per post type, filled by the spread arguments) only.
		$count = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Once per job start.
			$wpdb->prepare(
				"SELECT COUNT( DISTINCT p.ID ) FROM {$wpdb->posts} AS p
				INNER JOIN {$wpdb->postmeta} AS marker ON marker.post_id = p.ID AND marker.meta_key = %s
				WHERE p.post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) AND p.post_type IN ( {$placeholders} )",
				Meta_Registry::EXACT,
				...$types
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return (int) $count;
	}
}
