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
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

use HejChris\HejLocation\Admin\Database_Notice;
use HejChris\HejLocation\Admin\Database_Section;
use HejChris\HejLocation\Database\Engine;
use HejChris\HejLocation\Settings\Settings_Page;

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/admin.php';

if ( ! Engine::is_supported() ) {
	WP_CLI::error( 'The place database is not supported here, so its routes do not exist.' );
}

add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );

$hejlocation_failed = 0;
$hejlocation_cases  = 0;
$hejlocation_users  = array();

$hejlocation_check = static function ( bool $ok, string $label ) use ( &$hejlocation_failed, &$hejlocation_cases ): void {
	++$hejlocation_cases;
	$hejlocation_failed += $ok ? 0 : 1;
	WP_CLI::log( ( $ok ? '  ok    ' : '  FAIL  ' ) . $label );
};

$hejlocation_clean = static function () use ( &$hejlocation_users ): void {
	wp_set_current_user( 0 );
	foreach ( $hejlocation_users as $id ) {
		if ( is_multisite() ) {
			wpmu_delete_user( $id );
		} else {
			wp_delete_user( $id );
		}
	}
	$hejlocation_users = array();
};
register_shutdown_function( $hejlocation_clean );
// WordPress ends the script in its own shutdown function after an uncaught error, before ours.
set_exception_handler(
	static function ( Throwable $error ) use ( $hejlocation_clean ): void {
		$hejlocation_clean();
		throw $error;
	}
);

foreach ( array( 'administrator', 'editor' ) as $hejlocation_role ) {
	$hejlocation_login                      = 'hejlocation_test_' . $hejlocation_role . '_' . wp_rand( 1000, 9999 );
	$hejlocation_users[ $hejlocation_role ] = (int) wp_insert_user(
		array(
			'user_login' => $hejlocation_login,
			'user_pass'  => wp_generate_password( 24 ),
			'user_email' => $hejlocation_login . '@example.invalid',
			'role'       => $hejlocation_role,
		)
	);
}

// The network administrator: an existing one, because creating one changes the network.
$hejlocation_super = 0;
if ( is_multisite() ) {
	foreach ( get_super_admins() as $hejlocation_login ) {
		$hejlocation_super = (int) ( get_user_by( 'login', $hejlocation_login )->ID ?? 0 );
		if ( $hejlocation_super > 0 ) {
			break;
		}
	}
	if ( 0 === $hejlocation_super ) {
		WP_CLI::error( 'No network administrator found.' );
	}
}

$hejlocation_routes = rest_get_server()->get_routes( 'hej-location/v1' );
$hejlocation_shared = array( '/database/start', '/database/step', '/database/cancel', '/database/reset' );
$hejlocation_site   = array( '/database/status', '/names/start', '/names/step', '/names/cancel', '/cleanup/status', '/cleanup/caches', '/cleanup/duplicates/start', '/cleanup/duplicates/step', '/cleanup/duplicates/cancel', '/cleanup/null-island/start', '/cleanup/null-island/step', '/cleanup/null-island/cancel' );

/**
 * Answer of a route's permission check for the current user.
 *
 * @param string $path Path below the namespace.
 * @return bool
 */
$hejlocation_allowed = static function ( string $path ) use ( $hejlocation_routes ): bool {
	foreach ( $hejlocation_routes as $route => $handlers ) {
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
$hejlocation_refused = static function ( string $path ) use ( $hejlocation_allowed ): int {
	return $hejlocation_allowed( $path ) ? 0 : rest_do_request( new WP_REST_Request( str_ends_with( $path, '/status' ) ? 'GET' : 'POST', '/hej-location/v1' . $path ) )->get_status();
};

// Who => user, may change the shared database, may run the tasks of the site, status when refused.
$hejlocation_people = array(
	'visitor' => array( 0, false, false, 401 ),
	'editor'  => array( $hejlocation_users['editor'], false, false, 403 ),
	is_multisite() ? 'site administrator' : 'administrator' => array( $hejlocation_users['administrator'], ! is_multisite(), true, 403 ),
);
if ( is_multisite() ) {
	$hejlocation_people['network administrator'] = array( $hejlocation_super, true, true, 403 );
}

WP_CLI::log( is_multisite() ? 'Multisite' : 'Single site' );
foreach ( $hejlocation_people as $hejlocation_who => [ $hejlocation_user, $hejlocation_may_shared, $hejlocation_may_site, $hejlocation_status ] ) {
	wp_set_current_user( $hejlocation_user );

	foreach ( array(
		array( 'database/start, step, cancel, reset', $hejlocation_shared, $hejlocation_may_shared ),
		array( 'database/status, names/…, cleanup/…', $hejlocation_site, $hejlocation_may_site ),
	) as [ $hejlocation_label, $hejlocation_paths, $hejlocation_may ] ) {
		$hejlocation_wrong = array_filter( $hejlocation_paths, static fn( string $path ): bool => $hejlocation_may ? ! $hejlocation_allowed( $path ) : $hejlocation_status !== $hejlocation_refused( $path ) );
		$hejlocation_check( array() === $hejlocation_wrong, "$hejlocation_who: $hejlocation_label " . ( $hejlocation_may ? 'allowed' : (string) $hejlocation_status ) . ( array() === $hejlocation_wrong ? '' : ' – wrong: ' . implode( ', ', $hejlocation_wrong ) ) );
	}

	if ( ! $hejlocation_may_site ) {
		continue;
	}

	ob_start();
	( new Database_Section() )->render();
	$hejlocation_html    = (string) ob_get_clean();
	$hejlocation_actions = preg_match_all( '/data-hej-action="([a-z-]+)"/', $hejlocation_html, $hejlocation_m ) ? array_values( array_unique( $hejlocation_m[1] ) ) : array();
	sort( $hejlocation_actions );
	$hejlocation_want = $hejlocation_may_shared ? array( 'cancel', 'names', 'names-cancel', 'reset', 'resume', 'start' ) : array( 'names', 'names-cancel' );
	$hejlocation_check( $hejlocation_want === $hejlocation_actions && str_contains( $hejlocation_html, 'data-hej-field="dataset"' ), "$hejlocation_who: tab shows the state and the buttons " . implode( ', ', $hejlocation_want ) );

	// The notice, with base data only (faked, the stored status stays).
	$hejlocation_status_filter = static fn( $value ) => is_array( $value ) ? array_merge( $value, array( 'dataset' => 'base' ) ) : $value;
	add_filter( 'site_option_hejlocation_db', $hejlocation_status_filter );
	add_filter( 'pre_site_transient_hejlocation_db_upgrade_lock', '__return_true' );
	foreach ( array(
		'settings_page_' . Settings_Page::SLUG => $hejlocation_may_shared,
		'dashboard'                            => false,
	) as $hejlocation_screen => $hejlocation_shown ) {
		set_current_screen( $hejlocation_screen );
		ob_start();
		( new Database_Notice() )->render();
		$hejlocation_check( ( '' !== (string) ob_get_clean() ) === $hejlocation_shown, "$hejlocation_who: " . ( $hejlocation_shown ? 'notice' : 'no notice' ) . " on $hejlocation_screen" );
	}
	remove_filter( 'site_option_hejlocation_db', $hejlocation_status_filter );
	remove_filter( 'pre_site_transient_hejlocation_db_upgrade_lock', '__return_true' );
}

$hejlocation_clean();

if ( $hejlocation_failed > 0 ) {
	WP_CLI::error( "$hejlocation_failed of $hejlocation_cases checks failed." );
}

WP_CLI::success( "All $hejlocation_cases checks passed." );
