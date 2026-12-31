<?php
/**
 * WP-CLI: wp hej-location names.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Cli;

use HejChris\HejLocation\Jobs\Job_Runner;
use HejChris\HejLocation\Jobs\Jobs;
use HejChris\HejLocation\Names\Recalculate_Job;
use RuntimeException;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Manages automatic place names of the current site.
 */
final class Names_Command {

	/**
	 * Recalculates all automatic place names of the site (--url).
	 *
	 * Names typed by the author stay unchanged.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hej-location names recalculate --url=https://example.com/
	 *
	 * @return void
	 */
	public function recalculate(): void {
		$runner = Jobs::runner( Recalculate_Job::ID );

		if ( null === $runner ) {
			WP_CLI::error( 'The job is not registered.' );
		}

		try {
			// A run left over from the browser would block a new start.
			if ( $runner->is_running() ) {
				$runner->cancel();
			}
			$runner->start();
			$state = Db_Command::run_to_end( $runner, 'Recalculating place names' );
		} catch ( RuntimeException $e ) {
			WP_CLI::error( wp_specialchars_decode( $e->getMessage(), ENT_QUOTES ) );
		}

		if ( Job_Runner::DONE !== $state['status'] ) {
			WP_CLI::error( wp_specialchars_decode( (string) $state['error'], ENT_QUOTES ) );
		}

		WP_CLI::success( (string) $state['message'] );
	}
}
