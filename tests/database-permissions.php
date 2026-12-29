<?php
/**
 * Checks who may change the place database and who may run site tasks.
 *
 * Expected on multisite: database/start, step, cancel and reset answer 403
 * to a site administrator and are allowed for a network administrator; on a
 * single site they are allowed for an administrator. database/status,
 * names/… and cleanup/… need manage_options everywhere. Users without it and
 * visitors get nothing. The tab shows the controls, and the settings page
 * the notice, only to those who may load the database.
 *
 * Changes nothing in the database: requests are only sent where they must be
 * refused; "allowed" is asked from the route's own permission check. Creates
 * two users and deletes them again. Run it on a multisite and a single site:
 * wp eval-file tests/database-permissions.php --use-include
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

use HejChris\Location\Admin\Database_Notice;
use HejChris\Location\Admin\Database_Section;
use HejChris\Location\Database\Engine;
use HejChris\Location\Settings\Settings_Page;

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/admin.php';

if ( ! Engine::is_supported() ) {
	WP_CLI::error( 'The place database is not supported here, so its routes do not exist.' );
}

add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );

$hej_location_failed = 0;
$hej_location_cases  = 0;
$hej_location_users  = array();

$hej_location_check = static function ( bool $ok, string $label ) use ( &$hej_location_failed, &$hej_location_cases ): void {
	++$hej_location_cases;
	$hej_location_failed += $ok ? 0 : 1;
	WP_CLI::log( ( $ok ? '  ok    ' : '  FAIL  ' ) . $label );
};

$hej_location_clean = static function () use ( &$hej_location_users ): void {
	wp_set_current_user( 0 );
	foreach ( $hej_location_users as $id ) {
		if ( is_multisite() ) {
			wpmu_delete_user( $id );
		} else {
			wp_delete_user( $id );
		}
	}
	$hej_location_users = array();
};
register_shutdown_function( $hej_location_clean );
// WordPress ends the script in its own shutdown function after an uncaught error, before ours.
set_exception_handler(
	static function ( Throwable $error ) use ( $hej_location_clean ): void {
		$hej_location_clean();
		throw $error;
	}
);

foreach ( array( 'administrator', 'editor' ) as $hej_location_role ) {
	$hej_location_login                       = 'hej_location_test_' . $hej_location_role . '_' . wp_rand( 1000, 9999 );
	$hej_location_users[ $hej_location_role ] = (int) wp_insert_user(
		array(
			'user_login' => $hej_location_login,
			'user_pass'  => wp_generate_password( 24 ),
			'user_email' => $hej_location_login . '@example.invalid',
			'role'       => $hej_location_role,
		)
	);
}

// The network administrator: an existing one, because creating one changes the network.
$hej_location_super = 0;
if ( is_multisite() ) {
	foreach ( get_super_admins() as $hej_location_login ) {
		$hej_location_super = (int) ( get_user_by( 'login', $hej_location_login )->ID ?? 0 );
		if ( $hej_location_super > 0 ) {
			break;
		}
	}
	if ( 0 === $hej_location_super ) {
		WP_CLI::error( 'No network administrator found.' );
	}
}

$hej_location_routes = rest_get_server()->get_routes( 'hej-location/v1' );
$hej_location_shared = array( '/database/start', '/database/step', '/database/cancel', '/database/reset' );
$hej_location_site   = array( '/database/status', '/names/start', '/names/step', '/names/cancel', '/cleanup/status', '/cleanup/caches', '/cleanup/duplicates/start', '/cleanup/duplicates/step', '/cleanup/duplicates/cancel', '/cleanup/null-island/start', '/cleanup/null-island/step', '/cleanup/null-island/cancel' );

/**
 * Answer of a route's permission check for the current user.
 *
 * @param string $path Path below the namespace.
 * @return bool
 */
$hej_location_allowed = static function ( string $path ) use ( $hej_location_routes ): bool {
	foreach ( $hej_location_routes as $route => $handlers ) {
		if ( 1 === preg_match( '@^' . $route . '$@i', '/hej-location/v1' . $path ) ) {
			return true === call_user_func( $handlers[0]['permission_callback'], new WP_REST_Request() );
		}
	}

	WP_CLI::error( "Route $path not found." );
};

/**
 * Status of a request that must be refused; sent only if the check refuses it.
 *
 * @param string $path Path below the namespace.
 * @return int 0 if the check would allow it.
 */
$hej_location_refused = static function ( string $path ) use ( $hej_location_allowed ): int {
	return $hej_location_allowed( $path ) ? 0 : rest_do_request( new WP_REST_Request( str_ends_with( $path, '/status' ) ? 'GET' : 'POST', '/hej-location/v1' . $path ) )->get_status();
};

// Who => user, may change the shared database, may run the tasks of the site, status when refused.
$hej_location_people = array(
	'visitor' => array( 0, false, false, 401 ),
	'editor'  => array( $hej_location_users['editor'], false, false, 403 ),
	is_multisite() ? 'site administrator' : 'administrator' => array( $hej_location_users['administrator'], ! is_multisite(), true, 403 ),
);
if ( is_multisite() ) {
	$hej_location_people['network administrator'] = array( $hej_location_super, true, true, 403 );
}

WP_CLI::log( is_multisite() ? 'Multisite' : 'Single site' );
foreach ( $hej_location_people as $hej_location_who => [ $hej_location_user, $hej_location_may_shared, $hej_location_may_site, $hej_location_status ] ) {
	wp_set_current_user( $hej_location_user );

	foreach ( array(
		array( 'database/start, step, cancel, reset', $hej_location_shared, $hej_location_may_shared ),
		array( 'database/status, names/…, cleanup/…', $hej_location_site, $hej_location_may_site ),
	) as [ $hej_location_label, $hej_location_paths, $hej_location_may ] ) {
		$hej_location_wrong = array_filter( $hej_location_paths, static fn( string $path ): bool => $hej_location_may ? ! $hej_location_allowed( $path ) : $hej_location_status !== $hej_location_refused( $path ) );
		$hej_location_check( array() === $hej_location_wrong, "$hej_location_who: $hej_location_label " . ( $hej_location_may ? 'allowed' : (string) $hej_location_status ) . ( array() === $hej_location_wrong ? '' : ' – wrong: ' . implode( ', ', $hej_location_wrong ) ) );
	}

	if ( ! $hej_location_may_site ) {
		continue;
	}

	ob_start();
	( new Database_Section() )->render();
	$hej_location_html    = (string) ob_get_clean();
	$hej_location_actions = preg_match_all( '/data-hej-action="([a-z-]+)"/', $hej_location_html, $hej_location_m ) ? array_values( array_unique( $hej_location_m[1] ) ) : array();
	sort( $hej_location_actions );
	$hej_location_want = $hej_location_may_shared ? array( 'cancel', 'names', 'names-cancel', 'reset', 'resume', 'start' ) : array( 'names', 'names-cancel' );
	$hej_location_check( $hej_location_want === $hej_location_actions && str_contains( $hej_location_html, 'data-hej-field="dataset"' ), "$hej_location_who: tab shows the state and the buttons " . implode( ', ', $hej_location_want ) );

	// The notice, with base data only (faked, the stored status stays).
	$hej_location_status_filter = static fn( $value ) => is_array( $value ) ? array_merge( $value, array( 'dataset' => 'base' ) ) : $value;
	add_filter( 'site_option_hej_location_db', $hej_location_status_filter );
	add_filter( 'pre_site_transient_hej_location_db_upgrade_lock', '__return_true' );
	foreach ( array(
		'settings_page_' . Settings_Page::SLUG => $hej_location_may_shared,
		'dashboard'                            => false,
	) as $hej_location_screen => $hej_location_shown ) {
		set_current_screen( $hej_location_screen );
		ob_start();
		( new Database_Notice() )->render();
		$hej_location_check( ( '' !== (string) ob_get_clean() ) === $hej_location_shown, "$hej_location_who: " . ( $hej_location_shown ? 'notice' : 'no notice' ) . " on $hej_location_screen" );
	}
	remove_filter( 'site_option_hej_location_db', $hej_location_status_filter );
	remove_filter( 'pre_site_transient_hej_location_db_upgrade_lock', '__return_true' );
}

$hej_location_clean();

if ( $hej_location_failed > 0 ) {
	WP_CLI::error( "$hej_location_failed of $hej_location_cases checks failed." );
}

WP_CLI::success( "All $hej_location_cases checks passed." );
