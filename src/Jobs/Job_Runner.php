<?php
/**
 * Job runner.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Jobs;

use RuntimeException;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Starts, steps and cancels a job and stores its state.
 *
 * State: option (site jobs) or site option (network jobs)
 * "hejlocation_job_{id}". A transient lock with expiry keeps two requests
 * from running a step of the same job at once; if a request dies, the lock
 * expires and the job can continue.
 *
 * @phpstan-type Job_State array{job: string, status: string, progress: float, message: string, error: string, data: array<string, mixed>, started_at: int, updated_at: int, started_by: array{user_id: int, site_id: int}}
 */
final class Job_Runner {

	/**
	 * Prefix of the state option.
	 *
	 * @var string
	 */
	public const string STATE_PREFIX = 'hejlocation_job_';

	/**
	 * Prefix of the lock transient.
	 *
	 * @var string
	 */
	public const string LOCK_PREFIX = 'hejlocation_job_lock_';

	/**
	 * Job is running (or was interrupted and can continue).
	 *
	 * @var string
	 */
	public const string RUNNING = 'running';

	/**
	 * Job finished.
	 *
	 * @var string
	 */
	public const string DONE = 'done';

	/**
	 * Job failed; see "error".
	 *
	 * @var string
	 */
	public const string FAILED = 'failed';

	/**
	 * Seconds until a lock of a dead request expires.
	 *
	 * @var int
	 */
	private const int LOCK_TTL = 120;

	/**
	 * Job.
	 *
	 * @var Job
	 */
	private Job $job;

	/**
	 * Creates a runner for a job.
	 *
	 * @param Job $job Job.
	 */
	public function __construct( Job $job ) {
		$this->job = $job;
	}

	/**
	 * Current state, null if the job never ran or was cancelled.
	 *
	 * @return array|null
	 * @phpstan-return Job_State|null
	 */
	public function status(): ?array {
		$state = $this->get( self::STATE_PREFIX . $this->job->id() );

		if ( ! is_array( $state ) || ! isset( $state['status'] ) ) {
			return null;
		}

		$by = isset( $state['started_by'] ) && is_array( $state['started_by'] ) ? $state['started_by'] : array();

		return array(
			'job'        => $this->job->id(),
			'status'     => in_array( $state['status'], array( self::RUNNING, self::DONE, self::FAILED ), true ) ? (string) $state['status'] : self::FAILED,
			'progress'   => isset( $state['progress'] ) ? (float) $state['progress'] : 0.0,
			'message'    => isset( $state['message'] ) ? (string) $state['message'] : '',
			'error'      => isset( $state['error'] ) ? (string) $state['error'] : '',
			'data'       => isset( $state['data'] ) && is_array( $state['data'] ) ? $state['data'] : array(),
			'started_at' => isset( $state['started_at'] ) ? (int) $state['started_at'] : 0,
			'updated_at' => isset( $state['updated_at'] ) ? (int) $state['updated_at'] : 0,
			'started_by' => array(
				'user_id' => isset( $by['user_id'] ) ? (int) $by['user_id'] : 0,
				'site_id' => isset( $by['site_id'] ) ? (int) $by['site_id'] : 0,
			),
		);
	}

	/**
	 * Whether the job is running.
	 *
	 * @return bool
	 */
	public function is_running(): bool {
		return self::RUNNING === ( $this->status()['status'] ?? '' );
	}

	/**
	 * Starts the job. Leftovers of a failed or finished run are removed.
	 *
	 * @param array<string, mixed> $args Job arguments.
	 * @return array
	 * @phpstan-return Job_State
	 *
	 * @throws RuntimeException If the job is running already or the arguments are invalid.
	 */
	public function start( array $args = array() ): array {
		$previous = $this->status();

		if ( null !== $previous && self::RUNNING === $previous['status'] ) {
			throw new RuntimeException( esc_html__( 'This task is already running.', 'hej-location' ) );
		}

		if ( null !== $previous ) {
			$this->job->cleanup( $previous['data'] );
		}

		$state = array(
			'job'        => $this->job->id(),
			'status'     => self::RUNNING,
			'progress'   => 0.0,
			'message'    => __( 'Starting …', 'hej-location' ),
			'error'      => '',
			'data'       => $this->job->start( $args ),
			'started_at' => time(),
			'updated_at' => time(),
			'started_by' => array(
				'user_id' => get_current_user_id(),
				'site_id' => get_current_blog_id(),
			),
		);

		$this->save( $state );

		return $state;
	}

	/**
	 * Runs one step within the time budget.
	 *
	 * @return array
	 * @phpstan-return Job_State
	 *
	 * @throws RuntimeException If the job is not running or another step holds the lock.
	 */
	public function step(): array {
		$state = $this->status();

		if ( null === $state || self::RUNNING !== $state['status'] ) {
			throw new RuntimeException( esc_html__( 'This task is not running.', 'hej-location' ) );
		}

		$lock = self::LOCK_PREFIX . $this->job->id();

		if ( false !== $this->get_transient( $lock ) ) {
			throw new RuntimeException( esc_html__( 'Another step of this task is still running. Please wait a moment.', 'hej-location' ) );
		}

		$this->set_transient( $lock );

		$budget = self::time_budget();

		// Leave room above the budget for the last batch and the response.
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( $budget + 60 );
		}
		wp_raise_memory_limit( 'admin' );

		try {
			$result = $this->job->step( $state['data'], microtime( true ) + $budget );

			$state['data']     = $result->data;
			$state['progress'] = max( 0.0, min( 1.0, $result->progress ) );
			$state['message']  = $result->message;

			if ( $result->done ) {
				$state['status']   = self::DONE;
				$state['progress'] = 1.0;
			}
		} catch ( Throwable $e ) {
			$state['status'] = self::FAILED;
			$state['error']  = $e->getMessage();
			$this->job->cleanup( $state['data'] );
		} finally {
			$this->delete_transient( $lock );
		}

		$state['updated_at'] = time();
		$this->save( $state );

		return $state;
	}

	/**
	 * Cancels the job and removes its temporary data and state.
	 *
	 * @return void
	 */
	public function cancel(): void {
		$state = $this->status();

		if ( null !== $state ) {
			$this->job->cleanup( $state['data'] );
		}

		$this->delete( self::STATE_PREFIX . $this->job->id() );
		$this->delete_transient( self::LOCK_PREFIX . $this->job->id() );
	}

	/**
	 * Seconds per step.
	 *
	 * @return int
	 */
	public static function time_budget(): int {
		/**
		 * Filters the time budget of one job step in seconds.
		 *
		 * Keep it well below max_execution_time and proxy timeouts.
		 *
		 * @since 0.2.0
		 *
		 * @param int $seconds Seconds (1 to 60).
		 */
		$seconds = apply_filters( 'hejlocation_job_time_budget', 10 );

		return is_numeric( $seconds ) ? max( 1, min( 60, (int) $seconds ) ) : 10;
	}

	/**
	 * Stores the state.
	 *
	 * @param array<string, mixed> $state State.
	 * @return void
	 */
	private function save( array $state ): void {
		$key = self::STATE_PREFIX . $this->job->id();

		if ( Job::NETWORK === $this->job->scope() ) {
			update_site_option( $key, $state );
		} else {
			// Not autoloaded: only needed while the task runs.
			update_option( $key, $state, false );
		}
	}

	/**
	 * Reads an option in the job's scope.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	private function get( string $key ): mixed {
		return Job::NETWORK === $this->job->scope() ? get_site_option( $key ) : get_option( $key );
	}

	/**
	 * Deletes an option in the job's scope.
	 *
	 * @param string $key Key.
	 * @return void
	 */
	private function delete( string $key ): void {
		if ( Job::NETWORK === $this->job->scope() ) {
			delete_site_option( $key );
		} else {
			delete_option( $key );
		}
	}

	/**
	 * Reads a transient in the job's scope.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	private function get_transient( string $key ): mixed {
		return Job::NETWORK === $this->job->scope() ? get_site_transient( $key ) : get_transient( $key );
	}

	/**
	 * Sets the lock transient in the job's scope.
	 *
	 * @param string $key Key.
	 * @return void
	 */
	private function set_transient( string $key ): void {
		if ( Job::NETWORK === $this->job->scope() ) {
			set_site_transient( $key, time(), self::LOCK_TTL );
		} else {
			set_transient( $key, time(), self::LOCK_TTL );
		}
	}

	/**
	 * Deletes a transient in the job's scope.
	 *
	 * @param string $key Key.
	 * @return void
	 */
	private function delete_transient( string $key ): void {
		if ( Job::NETWORK === $this->job->scope() ) {
			delete_site_transient( $key );
		} else {
			delete_transient( $key );
		}
	}
}
