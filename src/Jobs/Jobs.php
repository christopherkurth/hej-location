<?php
/**
 * Job registry.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Jobs;

use HejChris\HejLocation\Cleanup\Duplicates_Job;
use HejChris\HejLocation\Cleanup\Null_Island_Job;
use HejChris\HejLocation\Database\Import_Job;
use HejChris\HejLocation\Names\Recalculate_Job;

defined( 'ABSPATH' ) || exit;

/**
 * Knows all jobs by ID.
 */
final class Jobs {

	/**
	 * All jobs, keyed by ID.
	 *
	 * @return array<string, Job>
	 */
	public static function all(): array {
		$jobs = array(
			Import_Job::ID      => new Import_Job(),
			Recalculate_Job::ID => new Recalculate_Job(),
			Null_Island_Job::ID => new Null_Island_Job(),
			Duplicates_Job::ID  => new Duplicates_Job(),
		);

		/**
		 * Filters the registered batch jobs.
		 *
		 * @since 0.2.0
		 *
		 * @param array<string, Job> $jobs Jobs keyed by ID.
		 */
		$filtered = apply_filters( 'hejlocation_jobs', $jobs );

		if ( ! is_array( $filtered ) ) {
			return $jobs;
		}

		$valid = array();
		foreach ( $filtered as $job ) {
			if ( $job instanceof Job && 1 === preg_match( '/^[a-z0-9_]+$/', $job->id() ) ) {
				$valid[ $job->id() ] = $job;
			}
		}

		return $valid;
	}

	/**
	 * Runner for a job.
	 *
	 * @param string $id Job ID.
	 * @return Job_Runner|null
	 */
	public static function runner( string $id ): ?Job_Runner {
		$jobs = self::all();

		return isset( $jobs[ $id ] ) ? new Job_Runner( $jobs[ $id ] ) : null;
	}
}
