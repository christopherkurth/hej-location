<?php
/**
 * Job interface.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Jobs;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * A batch task that runs in steps, each within a time budget.
 *
 * The job itself keeps no state between steps: everything it needs to
 * continue is in the data array, which Job_Runner stores. So a run can stop
 * after any step (closed browser tab, timeout) and continue later.
 */
interface Job {

	/**
	 * Job runs once for the whole network (state as site option).
	 *
	 * @var string
	 */
	public const string NETWORK = 'network';

	/**
	 * Job runs per site (state as option).
	 *
	 * @var string
	 */
	public const string SITE = 'site';

	/**
	 * Unique ID, [a-z0-9_]+.
	 *
	 * @return string
	 */
	public function id(): string;

	/**
	 * Scope: self::NETWORK or self::SITE.
	 *
	 * @return string
	 */
	public function scope(): string;

	/**
	 * Validates the arguments and returns the initial data.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException If the arguments are invalid.
	 */
	public function start( array $args ): array;

	/**
	 * Does as much work as fits before the deadline.
	 *
	 * @param array<string, mixed> $data     Data of the previous step.
	 * @param float                $deadline microtime( true ) to stop at.
	 * @return Step_Result
	 *
	 * @throws RuntimeException On failure; the runner stores the message.
	 */
	public function step( array $data, float $deadline ): Step_Result;

	/**
	 * Removes temporary data after a cancel or a failure.
	 *
	 * @param array<string, mixed> $data Data of the last step.
	 * @return void
	 */
	public function cleanup( array $data ): void;
}
