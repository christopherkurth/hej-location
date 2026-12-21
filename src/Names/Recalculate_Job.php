<?php
/**
 * Recalculate place names job.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Names;

use HejChris\Location\Database\Status;
use HejChris\Location\Jobs\Job;
use HejChris\Location\Jobs\Step_Result;
use HejChris\Location\Location\Place_Parts;
use HejChris\Location\Location\Repository;
use HejChris\Location\Meta\Meta_Registry;
use HejChris\Location\Places\Formatter;
use HejChris\Location\Places\Language;
use HejChris\Location\Places\Providers;
use HejChris\Location\Settings\Settings;
use WP_Query;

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
	public const string DONE_OPTION = 'hej_location_names_db_date';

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
		$total = 0;

		if ( array() !== ( new Settings() )->enabled_post_types() ) {
			$query = new WP_Query( $this->query_args( 0, 1 ) + array( 'no_found_rows' => false ) );
			$total = (int) $query->found_posts;
		}

		return array(
			'offset'  => 0,
			'total'   => $total,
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
		$total      = (int) $data['total'];
		$updated    = (int) $data['updated'];
		$done       = array() === $settings->enabled_post_types();

		while ( ! $done && microtime( true ) < $deadline ) {
			$ids = ( new WP_Query( $this->query_args( $offset, self::BATCH ) ) )->posts;

			if ( array() === $ids ) {
				$done = true;
				break;
			}

			foreach ( $ids as $post_id ) {
				$post_id = (int) $post_id;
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

		$query = new WP_Query( ( new self() )->query_args( 0, 1 ) );

		return array() !== $query->posts;
	}

	/**
	 * Query for posts with a HEJ Location location.
	 *
	 * Status "any" includes drafts, pending, scheduled and private posts;
	 * WordPress leaves out trash and auto-drafts there. Ordered by ID with an
	 * offset: the job never changes which posts match, so the order is stable.
	 *
	 * @param int $offset Offset.
	 * @param int $number Posts per page.
	 * @return array<string, mixed>
	 */
	private function query_args( int $offset, int $number ): array {
		return array(
			'post_type'              => ( new Settings() )->enabled_post_types(),
			'post_status'            => 'any',
			'fields'                 => 'ids',
			'posts_per_page'         => $number,
			'offset'                 => $offset,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'suppress_filters'       => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Batch job in the admin; the marker key is the only way to find these posts.
				array(
					'key'     => Meta_Registry::EXACT,
					'compare' => 'EXISTS',
				),
			),
		);
	}
}
