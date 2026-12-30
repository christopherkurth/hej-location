<?php
/**
 * REST endpoints for the place database.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Rest;

use HejChris\HejLocation\Admin\Database_Section;
use HejChris\HejLocation\Database\Access;
use HejChris\HejLocation\Database\Base_Importer;
use HejChris\HejLocation\Database\Engine;
use HejChris\HejLocation\Database\Import_Job;
use HejChris\HejLocation\Database\Overview;
use HejChris\HejLocation\Jobs\Jobs;
use HejChris\HejLocation\Names\Recalculate_Job;
use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST routes hej-location/v1/database/… and hej-location/v1/names/…
 *
 * The routes database/start, step, cancel and reset change data all sites of a network
 * share, so they need Database\Access::capability(). database/status only
 * reads and names/… only changes posts of the current site: manage_options.
 * The nonce is checked by core's REST cookie authentication (wp_rest).
 */
final class Database_Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	public const string REST_NAMESPACE = 'hej-location/v1';

	/**
	 * Registers the hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// Without the place database there is nothing to show or import, so
		// the routes do not exist at all (checked here, not on plugins_loaded,
		// so the filter of Engine::is_supported() is in place).
		if ( ! Engine::is_supported() ) {
			return;
		}

		$permission = array( $this, 'can_manage' );
		$shared     = array( $this, 'can_manage_database' );

		register_rest_route(
			self::REST_NAMESPACE,
			'/database/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'status' ),
				'permission_callback' => $permission,
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/database/start',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'start_import' ),
				'permission_callback' => $shared,
				'args'                => array(
					'dataset' => array(
						'type'     => 'string',
						'enum'     => array_keys( Import_Job::DATASETS ),
						'default'  => 'cities500',
						'required' => false,
					),
				),
			)
		);

		foreach ( array( 'step', 'cancel' ) as $action ) {
			register_rest_route(
				self::REST_NAMESPACE,
				'/database/' . $action,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'import_' . $action ),
					'permission_callback' => $shared,
				)
			);
		}

		register_rest_route(
			self::REST_NAMESPACE,
			'/database/reset',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'reset' ),
				'permission_callback' => $shared,
			)
		);

		foreach ( array( 'start', 'step', 'cancel' ) as $action ) {
			register_rest_route(
				self::REST_NAMESPACE,
				'/names/' . $action,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'names_' . $action ),
					'permission_callback' => $permission,
				)
			);
		}
	}

	/**
	 * Permission for the status and for the names of the current site.
	 *
	 * @return bool
	 */
	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Permission for every change of the shared place database.
	 *
	 * @return bool
	 */
	public function can_manage_database(): bool {
		return Access::can_manage();
	}

	/**
	 * GET database/status.
	 *
	 * @return WP_REST_Response
	 */
	public function status(): WP_REST_Response {
		$overview = Overview::get();

		// The settings page updates its table from this after an import.
		return new WP_REST_Response( $overview + array( 'display' => Database_Section::display( $overview ) ) );
	}

	/**
	 * POST database/start.
	 *
	 * Only the dataset is taken from the request; the download URL comes
	 * from Import_Job::DATASETS and no local file can be named here.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function start_import( WP_REST_Request $request ) {
		$dataset = (string) $request->get_param( 'dataset' );

		return $this->run( Import_Job::ID, static fn( $runner ) => $runner->start( array( 'dataset' => $dataset ) ) );
	}

	/**
	 * POST database/step.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_step() {
		return $this->run( Import_Job::ID, static fn( $runner ) => $runner->step() );
	}

	/**
	 * POST database/cancel.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_cancel() {
		return $this->run( Import_Job::ID, static fn( $runner ) => $runner->cancel() );
	}

	/**
	 * POST database/reset: back to the base data.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function reset() {
		$runner = Jobs::runner( Import_Job::ID );

		if ( null !== $runner && $runner->is_running() ) {
			return new WP_Error( 'hejlocation_busy', __( 'An import is running. Cancel it first.', 'hej-location' ), array( 'status' => 409 ) );
		}

		$importer = new Base_Importer();

		if ( ! $importer->import_and_swap() ) {
			return new WP_Error( 'hejlocation_reset_failed', trim( __( 'The base data could not be loaded. The previous place database stays active.', 'hej-location' ) . ' ' . $importer->error() ), array( 'status' => 500 ) );
		}

		return $this->status();
	}

	/**
	 * POST names/start.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function names_start() {
		return $this->run( Recalculate_Job::ID, static fn( $runner ) => $runner->start() );
	}

	/**
	 * POST names/step.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function names_step() {
		return $this->run( Recalculate_Job::ID, static fn( $runner ) => $runner->step() );
	}

	/**
	 * POST names/cancel.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function names_cancel() {
		return $this->run( Recalculate_Job::ID, static fn( $runner ) => $runner->cancel() );
	}

	/**
	 * Runs a runner action and answers with the overview.
	 *
	 * @param string   $job_id Job ID.
	 * @param callable $action Receives the Job_Runner.
	 * @return WP_REST_Response|WP_Error
	 */
	private function run( string $job_id, callable $action ) {
		$runner = Jobs::runner( $job_id );

		if ( null === $runner ) {
			return new WP_Error( 'hejlocation_no_job', __( 'Unknown task.', 'hej-location' ), array( 'status' => 404 ) );
		}

		try {
			$action( $runner );
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'hejlocation_job', wp_specialchars_decode( $e->getMessage(), ENT_QUOTES ), array( 'status' => 409 ) );
		}

		return $this->status();
	}
}
