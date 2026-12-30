<?php
/**
 * REST routes of the cleanup tools.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Rest;

use HejChris\HejLocation\Cleanup\Caches;
use HejChris\HejLocation\Cleanup\Duplicates_Job;
use HejChris\HejLocation\Cleanup\Null_Island_Job;
use HejChris\HejLocation\Jobs\Job_Runner;
use HejChris\HejLocation\Jobs\Jobs;
use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST routes hej-location/v1/cleanup/… (manage_options).
 *
 * - GET  cleanup/status
 * - POST cleanup/<null-island|duplicates>/start { dry_run, token }
 * - POST cleanup/<null-island|duplicates>/step|cancel
 * - POST cleanup/caches { dry_run }
 *
 * A real run (dry_run false) needs the token of the finished dry run before
 * it: the user confirms exactly what was listed. Changed data in between
 * gives a new token and a new dry run. All post types only via WP-CLI.
 */
final class Cleanup_Controller {

	/**
	 * Tasks by their name in the route.
	 *
	 * @var array<string, string>
	 */
	public const array TASKS = array(
		'null-island' => Null_Island_Job::ID,
		'duplicates'  => Duplicates_Job::ID,
	);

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
		$permission = array( $this, 'can_manage' );
		$task       = '(?P<task>' . implode( '|', array_map( static fn( string $t ): string => preg_quote( $t, '#' ), array_keys( self::TASKS ) ) ) . ')';

		register_rest_route(
			Database_Controller::REST_NAMESPACE,
			'/cleanup/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'status' ),
				'permission_callback' => $permission,
			)
		);

		register_rest_route(
			Database_Controller::REST_NAMESPACE,
			'/cleanup/' . $task . '/start',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'start' ),
				'permission_callback' => $permission,
				'args'                => array(
					'dry_run' => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'token'   => array(
						'type'    => 'string',
						'default' => '',
						'pattern' => '^[0-9a-f]{0,32}$',
					),
				),
			)
		);

		foreach ( array( 'step', 'cancel' ) as $action ) {
			register_rest_route(
				Database_Controller::REST_NAMESPACE,
				'/cleanup/' . $task . '/' . $action,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, $action ),
					'permission_callback' => $permission,
				)
			);
		}

		register_rest_route(
			Database_Controller::REST_NAMESPACE,
			'/cleanup/caches',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'caches' ),
				'permission_callback' => $permission,
				'args'                => array(
					'dry_run' => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
			)
		);
	}

	/**
	 * Permission check of every route.
	 *
	 * @return bool
	 */
	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * GET cleanup/status.
	 *
	 * @return WP_REST_Response
	 */
	public function status(): WP_REST_Response {
		$tasks = array();

		foreach ( self::TASKS as $task => $job ) {
			$runner         = Jobs::runner( $job );
			$tasks[ $task ] = self::summary( null === $runner ? null : $runner->status() );
		}

		return new WP_REST_Response( $tasks + array( 'caches' => Caches::count() ) );
	}

	/**
	 * POST cleanup/<task>/start.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function start( WP_REST_Request $request ) {
		$dry_run = (bool) $request->get_param( 'dry_run' );
		$token   = (string) $request->get_param( 'token' );

		return $this->run(
			$request,
			static function ( Job_Runner $runner ) use ( $dry_run, $token ): void {
				if ( ! $dry_run ) {
					$previous = $runner->status();

					if ( null === $previous || Job_Runner::DONE !== $previous['status'] || empty( $previous['data']['dry_run'] ) || ! empty( $previous['data']['all_types'] ) || '' === $token || ! hash_equals( (string) ( $previous['data']['token'] ?? '' ), $token ) ) {
						throw new RuntimeException( esc_html__( 'Please run the check again first: the data has changed or was not checked.', 'hej-location' ) );
					}
				}

				$runner->start( array( 'dry_run' => $dry_run ) );
			}
		);
	}

	/**
	 * POST cleanup/<task>/step.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function step( WP_REST_Request $request ) {
		return $this->run( $request, static fn( Job_Runner $runner ) => $runner->step() );
	}

	/**
	 * POST cleanup/<task>/cancel.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function cancel( WP_REST_Request $request ) {
		return $this->run( $request, static fn( Job_Runner $runner ) => $runner->cancel() );
	}

	/**
	 * POST cleanup/caches.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function caches( WP_REST_Request $request ): WP_REST_Response {
		$dry_run = (bool) $request->get_param( 'dry_run' );
		$counts  = $dry_run ? Caches::count() : Caches::flush();

		return new WP_REST_Response(
			array(
				'dry_run' => $dry_run,
				'counts'  => $counts,
				'message' => self::caches_message( $counts, $dry_run ),
			)
		);
	}

	/**
	 * Text of a cache check or flush.
	 *
	 * @param array{maps: int, parts: int} $counts  Counts.
	 * @param bool                         $dry_run Whether only counted.
	 * @return string
	 */
	public static function caches_message( array $counts, bool $dry_run ): string {
		$maps = sprintf(
			/* translators: %s: number of cached maps */
			_n( '%s cached map', '%s cached maps', $counts['maps'], 'hej-location' ),
			number_format_i18n( $counts['maps'] )
		);
		$parts = sprintf(
			/* translators: %s: number of posts */
			_n( 'place parts of %s post', 'place parts of %s posts', $counts['parts'], 'hej-location' ),
			number_format_i18n( $counts['parts'] )
		);

		if ( $dry_run ) {
			/* translators: 1: number of cached maps with its noun, 2: place parts with the number of posts */
			return sprintf( __( 'Dry run: %1$s and %2$s would be reset, plus the map points, statistics and the name of the current location. Everything is rebuilt when it is needed next.', 'hej-location' ), $maps, $parts );
		}

		/* translators: 1: number of cached maps with its noun, 2: place parts with the number of posts */
		return sprintf( __( 'Done. %1$s and %2$s were reset, as well as the map points, statistics and the name of the current location.', 'hej-location' ), $maps, $parts );
	}

	/**
	 * Runs a runner action and answers with the task's state.
	 *
	 * @param WP_REST_Request $request Request (task).
	 * @param callable        $action  Receives the Job_Runner.
	 * @return WP_REST_Response|WP_Error
	 */
	private function run( WP_REST_Request $request, callable $action ) {
		$task   = (string) $request->get_param( 'task' );
		$runner = isset( self::TASKS[ $task ] ) ? Jobs::runner( self::TASKS[ $task ] ) : null;

		if ( null === $runner ) {
			return new WP_Error( 'hejlocation_no_job', __( 'Unknown task.', 'hej-location' ), array( 'status' => 404 ) );
		}

		try {
			$action( $runner );
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'hejlocation_job', wp_specialchars_decode( $e->getMessage(), ENT_QUOTES ), array( 'status' => 409 ) );
		}

		return new WP_REST_Response( self::summary( $runner->status() ) );
	}

	/**
	 * What the admin needs of a job state.
	 *
	 * @param array<string, mixed>|null $state Job state.
	 * @return array<string, mixed>|null
	 */
	public static function summary( ?array $state ): ?array {
		if ( null === $state ) {
			return null;
		}

		$data = is_array( $state['data'] ?? null ) ? $state['data'] : array();

		return array(
			'status'   => (string) $state['status'],
			'progress' => (float) $state['progress'],
			'message'  => (string) $state['message'],
			'error'    => (string) $state['error'],
			'dry_run'  => ! empty( $data['dry_run'] ),
			'found'    => (int) ( $data['found'] ?? 0 ),
			'changed'  => (int) ( $data['changed'] ?? 0 ),
			'items'    => is_array( $data['items'] ?? null ) ? $data['items'] : array(),
			'token'    => (string) ( $data['token'] ?? '' ),
		);
	}
}
