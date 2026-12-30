<?php
/**
 * WP-CLI: wp hej-location db.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Cli;

use HejChris\HejLocation\Database\Base_Importer;
use HejChris\HejLocation\Database\Import_Job;
use HejChris\HejLocation\Database\Overview;
use HejChris\HejLocation\Database\Upgrader;
use HejChris\HejLocation\Jobs\Job_Runner;
use HejChris\HejLocation\Jobs\Jobs;
use RuntimeException;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Manages the place database shared by all sites.
 */
final class Db_Command {

	/**
	 * Shows what is loaded in the place database.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function status( array $args, array $assoc_args ): void {
		Upgrader::maybe_upgrade();

		$overview = Overview::get();
		$by       = $overview['imported_by'];
		$user     = get_userdata( (int) $by['user_id'] );
		$job      = $overview['import'];

		$rows = array(
			'dataset'     => $overview['dataset'],
			'data_date'   => $overview['data_date'],
			'places'      => $overview['places'],
			'imported_at' => $overview['imported_at'] > 0 ? wp_date( 'Y-m-d H:i:s', (int) $overview['imported_at'] ) : '',
			'imported_by' => ( false === $user ? 'WP-CLI' : $user->user_login ) . ' (site ' . (int) $by['site_id'] . ')',
			'size'        => self::size_text( $overview['size_mb'] ),
			'import_job'  => null === $job ? '' : $job['status'] . ' ' . round( 100 * $job['progress'] ) . '%' . ( '' !== $job['error'] ? ': ' . $job['error'] : '' ),
			'new_names'   => $overview['new_names'] ? 'yes' : 'no',
		);

		$format = $assoc_args['format'] ?? 'table';

		if ( 'table' === $format ) {
			$items = array();
			foreach ( $rows as $field => $value ) {
				$items[] = array(
					'Field' => $field,
					'Value' => (string) $value,
				);
			}
			WP_CLI\Utils\format_items( 'table', $items, array( 'Field', 'Value' ) );
		} else {
			WP_CLI\Utils\format_items( $format, array( $rows ), array_keys( $rows ) );
		}

		if ( $overview['new_names'] ) {
			WP_CLI::warning( __( 'New place names available – update the place database.', 'hej-location' ) );
		}
	}

	/**
	 * Loads the full place database (GeoNames cities500 or cities1000).
	 *
	 * Downloads one file from download.geonames.org (CC BY 4.0) unless
	 * --file is given. The data is used by all sites of the network.
	 *
	 * ## OPTIONS
	 *
	 * [--dataset=<dataset>]
	 * : Which dataset.
	 * ---
	 * default: cities500
	 * options:
	 *   - cities500
	 *   - cities1000
	 * ---
	 *
	 * [--file=<path>]
	 * : Local cities500/cities1000 ZIP or TXT file instead of the download.
	 *
	 * [--resume]
	 * : Continue an interrupted import instead of starting again.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hej-location db import --dataset=cities500
	 *     wp hej-location db import --file=/tmp/cities500.zip
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function import( array $args, array $assoc_args ): void {
		Upgrader::maybe_upgrade();

		$runner = Jobs::runner( Import_Job::ID );
		if ( null === $runner ) {
			WP_CLI::error( 'The import job is not registered.' );
		}

		$dataset = $assoc_args['dataset'] ?? 'cities500';
		if ( ! isset( Import_Job::DATASETS[ $dataset ] ) ) {
			WP_CLI::error( 'Unknown dataset.' );
		}

		$start = microtime( true );

		try {
			if ( isset( $assoc_args['resume'] ) ) {
				if ( ! $runner->is_running() ) {
					WP_CLI::error( 'There is no interrupted import to resume.' );
				}
			} else {
				$runner->start(
					array(
						'dataset' => $dataset,
						'file'    => $assoc_args['file'] ?? '',
					)
				);
			}

			$state = self::run_to_end( $runner, 'Importing places' );
		} catch ( RuntimeException $e ) {
			WP_CLI::error( wp_specialchars_decode( $e->getMessage(), ENT_QUOTES ) );
		}

		if ( Job_Runner::DONE !== $state['status'] ) {
			WP_CLI::error( wp_specialchars_decode( $state['error'], ENT_QUOTES ) );
		}

		WP_CLI::success( sprintf( '%s (%.1f s)', $state['message'], microtime( true ) - $start ) );
	}

	/**
	 * Cancels a running import and removes its temporary data.
	 *
	 * @return void
	 */
	public function cancel(): void {
		Jobs::runner( Import_Job::ID )?->cancel();
		WP_CLI::success( 'Import cancelled.' );
	}

	/**
	 * Resets the place database to the bundled base data.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function reset( array $args, array $assoc_args ): void {
		if ( Jobs::runner( Import_Job::ID )?->is_running() ) {
			WP_CLI::error( 'An import is running. Run "wp hej-location db cancel" first.' );
		}

		WP_CLI::confirm( 'Replace the place database of all sites with the base data?', $assoc_args );

		$importer = new Base_Importer();

		if ( ! $importer->import_and_swap() ) {
			WP_CLI::error( trim( 'The base data could not be loaded. The previous place database stays active. ' . $importer->error() ) );
		}

		WP_CLI::success( 'The place database contains the base data only.' );
	}

	/**
	 * Table size as "94.3 MB (places 58.2 MB, names 36.1 MB)".
	 *
	 * @param mixed $size Schema::size() result.
	 * @return string
	 */
	private static function size_text( mixed $size ): string {
		if ( ! is_array( $size ) ) {
			return '';
		}

		return sprintf( '%.1f MB (places %.1f MB, names %.1f MB)', $size['total'] ?? 0, $size['places'] ?? 0, $size['names'] ?? 0 );
	}

	/**
	 * Steps a job until it is done or failed, with a progress bar.
	 *
	 * @param Job_Runner $runner Runner.
	 * @param string     $label  Progress bar label.
	 * @return array<string, mixed> Final state.
	 *
	 * @throws RuntimeException If a step cannot run.
	 */
	public static function run_to_end( Job_Runner $runner, string $label ): array {
		$bar   = WP_CLI\Utils\make_progress_bar( $label, 1000 );
		$ticks = 0;

		do {
			$state = $runner->step();
			$now   = (int) round( 1000 * $state['progress'] );

			if ( $now > $ticks ) {
				$bar->tick( $now - $ticks );
				$ticks = $now;
			}

			WP_CLI::debug( $state['message'], 'hej-location' );
		} while ( Job_Runner::RUNNING === $state['status'] );

		$bar->finish();

		return $state;
	}
}
