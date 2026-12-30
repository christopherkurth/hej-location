<?php
/**
 * Place database overview.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Database;

use HejChris\HejLocation\Jobs\Job_Runner;
use HejChris\HejLocation\Jobs\Jobs;
use HejChris\HejLocation\Names\Recalculate_Job;

defined( 'ABSPATH' ) || exit;

/**
 * One view of the database state for REST, WP-CLI and the settings page.
 *
 * Job states are reduced to what a client needs: never local paths.
 */
final class Overview {

	/**
	 * The current state.
	 *
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		$status = Status::get();
		$info   = Data_Info::get();

		return array(
			'dataset'         => $status['dataset'] ?? Status::BASE,
			'data_date'       => $status['data_date'] ?? '',
			'places'          => $status['places'] ?? 0,
			'imported_at'     => $status['imported_at'] ?? 0,
			'imported_by'     => $status['imported_by'] ?? array(
				'user_id' => 0,
				'site_id' => 0,
				'via'     => '',
			),
			'size_mb'         => Schema::size(),
			'bundled_date'    => $info['geonames_date'],
			'new_names'       => Status::has_new_names(),
			'names_suggested' => Recalculate_Job::is_suggested(),
			'import'          => self::job( Import_Job::ID ),
			'names'           => self::job( Recalculate_Job::ID ),
		);
	}

	/**
	 * Public view of a job state.
	 *
	 * @param string $id Job ID.
	 * @return array{status: string, progress: float, message: string, error: string, dataset: string, fallback: string, updated_at: int}|null
	 */
	public static function job( string $id ): ?array {
		$runner = Jobs::runner( $id );
		$state  = null === $runner ? null : $runner->status();

		if ( null === $state ) {
			return null;
		}

		$dataset = isset( $state['data']['dataset'] ) && is_string( $state['data']['dataset'] ) ? $state['data']['dataset'] : '';

		return array(
			'status'     => $state['status'],
			'progress'   => round( $state['progress'], 3 ),
			'message'    => $state['message'],
			'error'      => $state['error'],
			'dataset'    => $dataset,
			// cities1000 is smaller: offered when cities500 failed.
			'fallback'   => Job_Runner::FAILED === $state['status'] && 'cities500' === $dataset ? 'cities1000' : '',
			'updated_at' => $state['updated_at'],
		);
	}
}
