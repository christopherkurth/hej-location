<?php
/**
 * Job step result.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Jobs;

defined( 'ABSPATH' ) || exit;

/**
 * What one step of a job returns.
 */
final readonly class Step_Result {

	/**
	 * Creates a result.
	 *
	 * @param array<string, mixed> $data     Data for the next step.
	 * @param bool                 $done     Whether the job is finished.
	 * @param float                $progress Progress from 0 to 1.
	 * @param string               $message  Translated status text.
	 */
	public function __construct(
		public array $data,
		public bool $done,
		public float $progress,
		public string $message,
	) {
	}
}
