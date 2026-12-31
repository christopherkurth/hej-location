<?php
/**
 * WP-CLI: wp hej-location cleanup.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Cli;

use HejChris\HejLocation\Cleanup\Caches;
use HejChris\HejLocation\Cleanup\Duplicates_Job;
use HejChris\HejLocation\Cleanup\Null_Island_Job;
use HejChris\HejLocation\Jobs\Job_Runner;
use HejChris\HejLocation\Jobs\Jobs;
use HejChris\HejLocation\Rest\Cleanup_Controller;
use RuntimeException;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Cleans up location data and caches of the current site (--url).
 */
final class Cleanup_Command {

	/**
	 * Cleans up invalid 0/0 Geodata, duplicated meta fields or the caches.
	 *
	 * Always runs a dry run first and lists what it found. Without --dry-run
	 * it then asks before it changes anything (skip the question with --yes).
	 *
	 * ## OPTIONS
	 *
	 * <task>
	 * : What to clean up.
	 * ---
	 * options:
	 *   - null-island
	 *   - duplicates
	 *   - caches
	 *   - all
	 * ---
	 *
	 * [--dry-run]
	 * : Only list; change nothing.
	 *
	 * [--all-post-types]
	 * : Look at every post type instead of the enabled ones (null-island, duplicates).
	 *
	 * [--yes]
	 * : Do not ask before changing data.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hej-location cleanup all --dry-run --url=https://example.com/
	 *     wp hej-location cleanup null-island --all-post-types
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$task    = $args[0] ?? '';
		$dry_run = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$all     = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'all-post-types', false );
		$yes     = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'yes', false );
		$tasks   = 'all' === $task ? array( 'null-island', 'duplicates', 'caches' ) : array( $task );

		foreach ( $tasks as $one ) {
			WP_CLI::log( '== ' . $one );

			if ( 'caches' === $one ) {
				$this->caches( $dry_run, $yes );
				continue;
			}

			$job = 'null-island' === $one ? Null_Island_Job::ID : Duplicates_Job::ID;
			$this->job( $job, $one, $dry_run, $all, $yes );
		}
	}

	/**
	 * Runs one job: dry run, report, then (if wanted) the real run.
	 *
	 * @param string $job     Job ID.
	 * @param string $task    Task name.
	 * @param bool   $dry_run Only list.
	 * @param bool   $all     All post types.
	 * @param bool   $yes     Do not ask.
	 * @return void
	 */
	private function job( string $job, string $task, bool $dry_run, bool $all, bool $yes ): void {
		$state = $this->run( $job, true, $all );
		$this->report( $task, $state );

		$summary = Cleanup_Controller::summary( $state );
		$items   = null === $summary ? array() : $summary['items'];
		$todo    = 'duplicates' === $task
			? count( array_filter( (array) $items, static fn( $item ): bool => is_array( $item ) && Duplicates_Job::CONFLICT !== ( $item['action'] ?? '' ) ) )
			: (int) ( $summary['found'] ?? 0 );

		if ( $dry_run || 0 === $todo ) {
			return;
		}

		if ( ! $yes ) {
			WP_CLI::confirm( 'Change the data as listed? This cannot be undone.' );
		}

		$state = $this->run( $job, false, $all );
		WP_CLI::success( wp_specialchars_decode( (string) $state['message'], ENT_QUOTES ) );
	}

	/**
	 * Starts a job and steps it to the end.
	 *
	 * @param string $job     Job ID.
	 * @param bool   $dry_run Dry run.
	 * @param bool   $all     All post types.
	 * @return array<string, mixed> Final state.
	 */
	private function run( string $job, bool $dry_run, bool $all ): array {
		$runner = Jobs::runner( $job );

		if ( null === $runner ) {
			WP_CLI::error( 'The job is not registered.' );
		}

		try {
			// A run left over from the browser would block a new start.
			if ( $runner->is_running() ) {
				$runner->cancel();
			}
			$runner->start(
				array(
					'dry_run'        => $dry_run,
					'all_post_types' => $all,
				)
			);
			$state = Db_Command::run_to_end( $runner, $dry_run ? 'Checking' : 'Cleaning up' );
		} catch ( RuntimeException $e ) {
			WP_CLI::error( wp_specialchars_decode( $e->getMessage(), ENT_QUOTES ) );
		}

		if ( Job_Runner::DONE !== $state['status'] ) {
			WP_CLI::error( wp_specialchars_decode( (string) $state['error'], ENT_QUOTES ) );
		}

		return $state;
	}

	/**
	 * Prints the findings of a dry run.
	 *
	 * @param string               $task  Task name.
	 * @param array<string, mixed> $state Job state.
	 * @return void
	 */
	private function report( string $task, array $state ): void {
		$summary = Cleanup_Controller::summary( $state );
		$items   = null === $summary ? array() : (array) $summary['items'];

		if ( array() !== $items ) {
			$rows = array();
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$rows[] = 'duplicates' === $task
					? array(
						'post_id' => $item['post_id'] ?? 0,
						'key'     => $item['key'] ?? '',
						'rows'    => $item['rows'] ?? 0,
						'values'  => implode( ' | ', (array) ( $item['values'] ?? array() ) ),
						'action'  => $item['action'] ?? '',
					)
					: array(
						'post_id' => $item['post_id'] ?? 0,
						'type'    => $item['type'] ?? '',
						'title'   => $item['title'] ?? '',
					);
			}
			WP_CLI\Utils\format_items( 'table', $rows, array_keys( $rows[0] ?? array( 'post_id' => 0 ) ) );
		}

		WP_CLI::log( wp_specialchars_decode( (string) $state['message'], ENT_QUOTES ) );
	}

	/**
	 * Counts or resets the caches.
	 *
	 * @param bool $dry_run Only count.
	 * @param bool $yes     Do not ask.
	 * @return void
	 */
	private function caches( bool $dry_run, bool $yes ): void {
		WP_CLI::log( wp_specialchars_decode( Cleanup_Controller::caches_message( Caches::count(), true ), ENT_QUOTES ) );

		if ( $dry_run ) {
			return;
		}

		if ( ! $yes ) {
			WP_CLI::confirm( 'Reset the caches now?' );
		}

		WP_CLI::success( wp_specialchars_decode( Cleanup_Controller::caches_message( Caches::flush(), false ), ENT_QUOTES ) );
	}
}
