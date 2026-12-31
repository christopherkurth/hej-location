<?php
/**
 * Checks who can make a post location the current location.
 *
 * Expected: the post author, the logged-in user and whoever last saved the
 * location (or changed the choice, or scheduled the post without the right
 * to) must all be allowed to set the current location. Posts without a
 * record need only the author. Emptying it works for everyone who may edit
 * the post, and nobody can write the record or the location through the meta
 * functions XML-RPC uses. Whoever changes geo_* of a post with a location
 * without the right to set the current location is recorded too.
 *
 * For this run the capability is manage_options, so an administrator may set
 * the current location and an editor, who may edit every post, may not.
 * Creates two users and some posts of the type "post" and deletes them
 * again; the stored current location is put back. It publishes posts, so run
 * it only on a site without publishing automations:
 * wp eval-file tests/current-permissions.php --use-include
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

use HejChris\HejLocation\Current\Store;
use HejChris\HejLocation\Location\Precision;
use HejChris\HejLocation\Location\Repository;
use HejChris\HejLocation\Meta\Meta_Registry;
use HejChris\HejLocation\Privacy\Eraser;
use HejChris\HejLocation\Privacy\Exporter;
use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
require_once ABSPATH . WPINC . '/class-IXR.php';
require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';

add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );
add_filter( 'hejlocation_current_capability', static fn(): string => 'manage_options', PHP_INT_MAX );
$hejlocation_options = static fn( $value ): array => array_merge(
	is_array( $value ) ? $value : Settings::defaults(),
	array(
		'post_types'          => array( 'post' ),
		'current_enabled'     => true,
		'current_source_site' => 0,
	)
);
add_filter( 'option_' . Settings::OPTION, $hejlocation_options );
add_filter( 'default_option_' . Settings::OPTION, $hejlocation_options );
( new Meta_Registry( new Settings() ) )->register_meta();

$hejlocation_failed = 0;
$hejlocation_cases  = 0;
$hejlocation_users  = array();
$hejlocation_ids    = array();
$hejlocation_secret = wp_generate_password( 24, false );
$hejlocation_stored = get_option( Store::OPTION );

$hejlocation_check = static function ( bool $ok, string $label ) use ( &$hejlocation_failed, &$hejlocation_cases ): void {
	++$hejlocation_cases;
	$hejlocation_failed += $ok ? 0 : 1;
	WP_CLI::log( ( $ok ? '  ok    ' : '  FAIL  ' ) . $label );
};

$hejlocation_clean = static function () use ( &$hejlocation_users, &$hejlocation_ids, $hejlocation_stored ): void {
	if ( array() === $hejlocation_users ) {
		return;
	}
	wp_set_current_user( 0 );
	foreach ( $hejlocation_ids as $id ) {
		wp_delete_post( $id, true );
	}
	foreach ( $hejlocation_users as $id ) {
		if ( is_multisite() ) {
			wpmu_delete_user( $id );
		} else {
			wp_delete_user( $id );
		}
	}
	if ( false === $hejlocation_stored ) {
		delete_option( Store::OPTION );
	} else {
		update_option( Store::OPTION, $hejlocation_stored, false );
	}
	$hejlocation_users = array();
	$hejlocation_ids   = array();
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
			'user_pass'  => $hejlocation_secret,
			'user_email' => $hejlocation_login . '@example.invalid',
			'role'       => $hejlocation_role,
		)
	);
}
$hejlocation_may    = $hejlocation_users['administrator'];
$hejlocation_maynot = $hejlocation_users['editor'];

/**
 * Creates a post as its author and empties the current location.
 *
 * @param string $status draft, publish or future.
 * @param int    $author Author.
 * @return int Post ID.
 */
$hejlocation_post = static function ( string $status, int $author ) use ( &$hejlocation_ids ): int {
	wp_set_current_user( $author );
	delete_option( Store::OPTION );
	$data = array(
		'post_title'  => 'HEJ Location test',
		'post_status' => $status,
		'post_author' => $author,
	);
	if ( 'future' === $status ) {
		$data['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
		$data['post_date']     = get_date_from_gmt( $data['post_date_gmt'] );
	}
	$id                = (int) wp_insert_post( $data );
	$hejlocation_ids[] = $id;

	return $id;
};

/**
 * Saves a location through REST, as the block editor does.
 *
 * @param int                  $user User.
 * @param int                  $id   Post ID.
 * @param array<string, mixed> $more More parameters.
 * @return int HTTP status.
 */
$hejlocation_save = static function ( int $user, int $id, array $more = array() ): int {
	wp_set_current_user( $user );
	$request = new WP_REST_Request( 'PUT', "/hej-location/v1/posts/$id/location" );
	$request->set_body_params(
		$more + array(
			'lat'         => 38.72,
			'lng'         => -9.14,
			'precision'   => 'locality',
			'address'     => 'Lisbon, Portugal',
			'name_origin' => 'manual',
			'source'      => 'manual',
			'public'      => true,
		)
	);

	return rest_do_request( $request )->get_status();
};

/**
 * Publishes a scheduled post as cron does, with its time just reached.
 *
 * @param int $id      Post ID.
 * @param int $visitor User whose request started cron.
 * @return void
 */
$hejlocation_cron = static function ( int $id, int $visitor = 0 ): void {
	global $wpdb;

	$gmt = gmdate( 'Y-m-d H:i:s', time() - 5 );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- wp_update_post() would publish the post itself, with the current user.
	$wpdb->update(
		$wpdb->posts,
		array(
			'post_date'     => get_date_from_gmt( $gmt ),
			'post_date_gmt' => $gmt,
		),
		array( 'ID' => $id )
	);
	clean_post_cache( $id );
	wp_set_current_user( $visitor );
	add_filter( 'wp_doing_cron', '__return_true' );
	check_and_publish_future_post( $id );
	remove_filter( 'wp_doing_cron', '__return_true' );
};

$hejlocation_store = new Store();
$hejlocation_from  = static fn( int $id ): bool => true === $hejlocation_store->get()?->is_from_post( get_current_blog_id(), $id );

WP_CLI::log( 'Acting user' );
$hejlocation_id = $hejlocation_post( 'publish', $hejlocation_may );
$hejlocation_check( 200 === $hejlocation_save( $hejlocation_may, $hejlocation_id ) && $hejlocation_from( $hejlocation_id ), 'own post, permitted author: becomes current' );

$hejlocation_id = $hejlocation_post( 'publish', $hejlocation_may );
$hejlocation_check( 200 === $hejlocation_save( $hejlocation_maynot, $hejlocation_id ) && ! $hejlocation_from( $hejlocation_id ), 'someone without permission saves the location: saved, but not current' );
$hejlocation_check( 200 === $hejlocation_save( $hejlocation_maynot, $hejlocation_id, array( 'use_current' => '1' ) ) && ! $hejlocation_from( $hejlocation_id ), 'someone without permission ticks "use as current location": not current' );

$hejlocation_id = $hejlocation_post( 'draft', $hejlocation_may );
$hejlocation_save( $hejlocation_may, $hejlocation_id );
wp_set_current_user( $hejlocation_maynot );
wp_publish_post( $hejlocation_id );
$hejlocation_check( 'publish' === get_post_status( $hejlocation_id ) && ! $hejlocation_from( $hejlocation_id ), 'someone without permission publishes the post: not current' );

$hejlocation_id = $hejlocation_post( 'publish', $hejlocation_maynot );
$hejlocation_save( $hejlocation_may, $hejlocation_id );
$hejlocation_check( ! $hejlocation_from( $hejlocation_id ), 'author without permission: not current, whoever saves' );

WP_CLI::log( 'Scheduled posts' );
$hejlocation_id = $hejlocation_post( 'future', $hejlocation_may );
$hejlocation_save( $hejlocation_may, $hejlocation_id );
$hejlocation_cron( $hejlocation_id );
$hejlocation_check( 'publish' === get_post_status( $hejlocation_id ) && $hejlocation_from( $hejlocation_id ), 'permitted author: becomes current when cron publishes' );

$hejlocation_id = $hejlocation_post( 'future', $hejlocation_may );
$hejlocation_save( $hejlocation_may, $hejlocation_id );
$hejlocation_cron( $hejlocation_id, $hejlocation_maynot );
$hejlocation_check( $hejlocation_from( $hejlocation_id ), 'the login of the visitor who starts cron does not count' );

$hejlocation_id = $hejlocation_post( 'future', $hejlocation_may );
$hejlocation_save( $hejlocation_maynot, $hejlocation_id, array( 'use_current' => '1' ) );
$hejlocation_cron( $hejlocation_id );
$hejlocation_check( 'publish' === get_post_status( $hejlocation_id ) && ! $hejlocation_from( $hejlocation_id ), 'location saved without permission: not current when cron publishes' );

$hejlocation_id = $hejlocation_post( 'draft', $hejlocation_may );
$hejlocation_save( $hejlocation_may, $hejlocation_id );
wp_set_current_user( $hejlocation_maynot );
$hejlocation_gmt = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
wp_update_post(
	array(
		'ID'            => $hejlocation_id,
		'post_status'   => 'future',
		'post_date_gmt' => $hejlocation_gmt,
		'post_date'     => get_date_from_gmt( $hejlocation_gmt ),
		'edit_date'     => true,
	)
);
$hejlocation_check( 'future' === get_post_status( $hejlocation_id ), 'someone without permission schedules a post with a location' );
$hejlocation_cron( $hejlocation_id );
$hejlocation_check( 'publish' === get_post_status( $hejlocation_id ) && ! $hejlocation_from( $hejlocation_id ), '… not current when cron publishes' );

$hejlocation_id = $hejlocation_post( 'future', $hejlocation_may );
$hejlocation_save( $hejlocation_may, $hejlocation_id );
delete_post_meta( $hejlocation_id, '_hejlocation_set_by' );
$hejlocation_cron( $hejlocation_id );
$hejlocation_check( $hejlocation_from( $hejlocation_id ), 'post from before 1.0.3 without a record: the author counts' );

WP_CLI::log( 'geo_* changed without saving the location' );

// wp_die() throws, so the test goes on after an AJAX handler.
$hejlocation_throw = static function (): void {
	throw new RuntimeException( 'done' );
};
$hejlocation_die   = static fn(): Closure => $hejlocation_throw;

/**
 * Changes a custom field as the custom fields box does: by AJAX, without
 * saving the post.
 *
 * @param int                  $user User.
 * @param string               $action add-meta or delete-meta.
 * @param array<string, mixed> $data Form fields.
 * @return void
 */
$hejlocation_box    = static function ( int $user, string $action, array $data ) use ( $hejlocation_die ): void {
	wp_set_current_user( $user );
	$nonce    = 'add-meta' === $action ? array( '_ajax_nonce-add-meta' => wp_create_nonce( 'add-meta' ) ) : array( '_ajax_nonce' => wp_create_nonce( 'delete-meta_' . $data['id'] ) );
	$fields   = wp_slash( $data + $nonce );
	$_POST    = $fields;
	$_REQUEST = $fields;
	add_filter( 'wp_doing_ajax', '__return_true' );
	add_filter( 'wp_die_ajax_handler', $hejlocation_die );
	ob_start();
	try {
		if ( 'add-meta' === $action ) {
			wp_ajax_add_meta();
		} else {
			wp_ajax_delete_meta();
		}
	} catch ( RuntimeException $e ) {
		unset( $e );
	}
	ob_end_clean();
	remove_filter( 'wp_die_ajax_handler', $hejlocation_die );
	remove_filter( 'wp_doing_ajax', '__return_true' );
	$_POST    = array();
	$_REQUEST = array();
};
$hejlocation_mid    = static function ( int $id, string $key ): int {
	global $wpdb;

	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT MIN( meta_id ) FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $id, $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The meta API does not return IDs.
};
$hejlocation_edit   = static function ( int $user, int $id, string $key, string $value, string $new_key = '' ) use ( $hejlocation_box, $hejlocation_mid ): void {
	$mid = $hejlocation_mid( $id, $key );
	$hejlocation_box(
		$user,
		'add-meta',
		array(
			'post_id' => $id,
			'meta'    => array(
				$mid => array(
					'key'   => '' === $new_key ? $key : $new_key,
					'value' => $value,
				),
			),
		)
	);
};
$hejlocation_xmlrpc = static function ( int $user, int $id, array $fields ) use ( $hejlocation_secret ): void {
	add_filter( 'xmlrpc_enabled', '__return_true', PHP_INT_MAX );
	( new wp_xmlrpc_server() )->wp_editPost( array( get_current_blog_id(), get_userdata( $user )->user_login, $hejlocation_secret, $id, array( 'custom_fields' => $fields ) ) );
};
$hejlocation_ways   = array(
	'place name changed in the custom fields box' => array(
		static fn( int $id, int $user ) => $hejlocation_edit( $user, $id, 'geo_address', 'Berlin, Germany' ),
		static fn( int $id ): bool => 'Berlin, Germany' === get_post_meta( $id, 'geo_address', true ),
	),
	'latitude changed in the custom fields box'   => array(
		static fn( int $id, int $user ) => $hejlocation_edit( $user, $id, 'geo_latitude', '52.5' ),
		static fn( int $id ): bool => '52.5' === get_post_meta( $id, 'geo_latitude', true ),
	),
	'field added in the custom fields box'        => array(
		static fn( int $id, int $user ) => $hejlocation_box(
			$user,
			'add-meta',
			array(
				'post_id'      => $id,
				'metakeyinput' => 'geo_address',
				'metavalue'    => 'Berlin, Germany',
			)
		),
		static fn( int $id ): bool => 2 === count( get_post_meta( $id, 'geo_address', false ) ),
	),
	'field deleted in the custom fields box'      => array(
		static fn( int $id, int $user ) => $hejlocation_box( $user, 'delete-meta', array( 'id' => $hejlocation_mid( $id, 'geo_address' ) ) ),
		static fn( int $id ): bool => ! metadata_exists( 'post', $id, 'geo_address' ),
	),
	'field renamed in the custom fields box'      => array(
		static fn( int $id, int $user ) => $hejlocation_edit( $user, $id, 'geo_address', 'Berlin, Germany', 'other_field' ),
		static fn( int $id ): bool => ! metadata_exists( 'post', $id, 'geo_address' ) && metadata_exists( 'post', $id, 'other_field' ),
	),
	'place name changed through XML-RPC'          => array(
		static fn( int $id, int $user ) => $hejlocation_xmlrpc(
			$user,
			$id,
			array(
				array(
					'id'    => $hejlocation_mid( $id, 'geo_address' ),
					'key'   => 'geo_address',
					'value' => 'Berlin, Germany',
				),
			)
		),
		static fn( int $id ): bool => 'Berlin, Germany' === get_post_meta( $id, 'geo_address', true ),
	),
);
foreach ( $hejlocation_ways as $hejlocation_label => list( $hejlocation_change, $hejlocation_changed ) ) {
	$hejlocation_id = $hejlocation_post( 'future', $hejlocation_may );
	$hejlocation_save( $hejlocation_may, $hejlocation_id );
	$hejlocation_change( $hejlocation_id, $hejlocation_maynot );
	$hejlocation_did = $hejlocation_changed( $hejlocation_id );
	$hejlocation_cron( $hejlocation_id );
	$hejlocation_check( $hejlocation_did && 'publish' === get_post_status( $hejlocation_id ) && ! $hejlocation_from( $hejlocation_id ), "$hejlocation_label without permission: changed, but not current when cron publishes" );
}

$hejlocation_id = $hejlocation_post( 'future', $hejlocation_may );
$hejlocation_save( $hejlocation_may, $hejlocation_id, array( 'public' => false ) );
$hejlocation_edit( $hejlocation_maynot, $hejlocation_id, 'geo_public', '1' );
$hejlocation_did = '1' === get_post_meta( $hejlocation_id, 'geo_public', true );
$hejlocation_cron( $hejlocation_id );
$hejlocation_check( $hejlocation_did && ! $hejlocation_from( $hejlocation_id ), 'private location made public without permission: not current when cron publishes' );

$hejlocation_id = $hejlocation_post( 'future', $hejlocation_may );
$hejlocation_save( $hejlocation_may, $hejlocation_id );
$hejlocation_edit( $hejlocation_may, $hejlocation_id, 'geo_address', 'Berlin, Germany' );
$hejlocation_cron( $hejlocation_id );
$hejlocation_check( $hejlocation_from( $hejlocation_id ), 'place name changed by someone permitted: becomes current' );

$hejlocation_id = $hejlocation_post( 'future', $hejlocation_may );
$hejlocation_save( $hejlocation_may, $hejlocation_id );
$hejlocation_edit( $hejlocation_maynot, $hejlocation_id, 'geo_address', 'Berlin, Germany' );
$hejlocation_edit( $hejlocation_may, $hejlocation_id, 'geo_address', 'Porto, Portugal' );
$hejlocation_check( get_post_meta( $hejlocation_id, '_hejlocation_set_by', true ) === (string) $hejlocation_maynot, 'someone permitted does not replace the record by changing a field' );
$hejlocation_save( $hejlocation_may, $hejlocation_id );
$hejlocation_cron( $hejlocation_id );
$hejlocation_check( $hejlocation_from( $hejlocation_id ), '… but by saving the location: becomes current' );

$hejlocation_id = $hejlocation_post( 'future', $hejlocation_may );
$hejlocation_save( $hejlocation_may, $hejlocation_id );
wp_set_current_user( $hejlocation_maynot );
add_filter( 'wp_doing_cron', '__return_true' );
update_post_meta( $hejlocation_id, 'geo_address', 'Berlin, Germany' );
remove_filter( 'wp_doing_cron', '__return_true' );
wp_set_current_user( 0 );
update_post_meta( $hejlocation_id, 'geo_latitude', '52.5' );
$hejlocation_check( get_post_meta( $hejlocation_id, '_hejlocation_set_by', true ) === (string) $hejlocation_may, 'writes by cron or without a user leave the record alone' );

$hejlocation_id = $hejlocation_post( 'future', $hejlocation_may );
$hejlocation_save( $hejlocation_may, $hejlocation_id, array( 'name_origin' => 'auto' ) );
wp_set_current_user( $hejlocation_maynot );
$hejlocation_did = ( new Repository( new Settings() ) )->update_name( $hejlocation_id, 'Lisboa, Portugal', 'PT', Precision::REGION );
$hejlocation_check( $hejlocation_did && get_post_meta( $hejlocation_id, '_hejlocation_set_by', true ) === (string) $hejlocation_may, 'recalculating the automatic name leaves the record alone' );

$hejlocation_id = $hejlocation_post( 'publish', $hejlocation_may );
wp_set_current_user( $hejlocation_maynot );
update_post_meta( $hejlocation_id, 'geo_latitude', '52.5' );
update_post_meta( $hejlocation_id, 'geo_public', 1 );
$hejlocation_check( '52.5' === get_post_meta( $hejlocation_id, 'geo_latitude', true ) && ! metadata_exists( 'post', $hejlocation_id, '_hejlocation_set_by' ), 'geo_* on a post without a location (HEJ Microblog): written, nothing recorded' );

$hejlocation_id = $hejlocation_post( 'publish', $hejlocation_may );
update_post_meta( $hejlocation_id, 'geo_address', 'Porto, Portugal' );
$hejlocation_save( $hejlocation_may, $hejlocation_id );
delete_post_meta( $hejlocation_id, '_hejlocation_set_by' );
wp_set_current_user( $hejlocation_maynot );
wp_delete_post( $hejlocation_id, true );
$hejlocation_check( 0 === $hejlocation_mid( $hejlocation_id, '_hejlocation_set_by' ), 'deleting a post leaves no record behind' );

WP_CLI::log( 'Record' );
$hejlocation_id = $hejlocation_post( 'draft', $hejlocation_may );
$hejlocation_save( $hejlocation_maynot, $hejlocation_id );
$hejlocation_check( get_post_meta( $hejlocation_id, '_hejlocation_set_by', true ) === (string) $hejlocation_maynot, 'holds who saved the location' );
$hejlocation_exp = (string) wp_json_encode( ( new Exporter( new Settings() ) )->export( get_userdata( $hejlocation_maynot )->user_email ) );
$hejlocation_check( str_contains( $hejlocation_exp, 'hej-location-records' ), 'is named in the personal data export' );
$hejlocation_era = ( new Eraser() )->erase( get_userdata( $hejlocation_maynot )->user_email );
$hejlocation_check( $hejlocation_era['items_retained'] && 2 === count( $hejlocation_era['messages'] ) && metadata_exists( 'post', $hejlocation_id, '_hejlocation_set_by' ), 'stays on erasure, with a message' );
wp_set_current_user( $hejlocation_may );
$hejlocation_get = (string) wp_json_encode( rest_do_request( new WP_REST_Request( 'GET', "/wp/v2/posts/$hejlocation_id" ) )->get_data() );
$hejlocation_check( ! str_contains( $hejlocation_get, 'set_by' ), 'is not in the REST API' );
$hejlocation_open = array_filter( array( '_hejlocation_set_by', '_hejlocation_use_current', '_hejlocation_exact', '_hejlocation_precision' ), static fn( string $key ): bool => current_user_can( 'add_post_meta', $hejlocation_id, $key ) || current_user_can( 'edit_post_meta', $hejlocation_id, $key ) || current_user_can( 'delete_post_meta', $hejlocation_id, $key ) );
$hejlocation_check( array() === $hejlocation_open, 'and the other own fields cannot be written as custom fields (XML-RPC)' . ( array() === $hejlocation_open ? '' : ' – open: ' . implode( ', ', $hejlocation_open ) ) );
$hejlocation_check( current_user_can( 'edit_post_meta', $hejlocation_id, '_hejlocation_rev' ), 'the change counter of the block editor stays writable' );
rest_do_request( new WP_REST_Request( 'DELETE', "/hej-location/v1/posts/$hejlocation_id/location" ) );
$hejlocation_check( ! metadata_exists( 'post', $hejlocation_id, '_hejlocation_set_by' ), 'goes with the location' );

WP_CLI::log( 'Emptying, by someone without permission' );
$hejlocation_empty = array(
	'location made private'        => static fn( int $id ) => $hejlocation_save( $hejlocation_maynot, $id, array( 'public' => false ) ),
	'location deleted'             => static fn( int $id ) => rest_do_request( new WP_REST_Request( 'DELETE', "/hej-location/v1/posts/$id/location" ) ),
	'choice unticked'              => static fn( int $id ) => $hejlocation_save( $hejlocation_maynot, $id, array( 'use_current' => '0' ) ),
	'post made private'            => static fn( int $id ) => wp_update_post(
		array(
			'ID'          => $id,
			'post_status' => 'private',
		)
	),
	'post protected by a password' => static fn( int $id ) => wp_update_post(
		array(
			'ID'            => $id,
			'post_password' => 'secret',
		)
	),
	'post moved to the trash'      => static fn( int $id ) => wp_trash_post( $id ),
	'post deleted'                 => static fn( int $id ) => wp_delete_post( $id, true ),
);
foreach ( $hejlocation_empty as $hejlocation_label => $hejlocation_action ) {
	$hejlocation_id = $hejlocation_post( 'publish', $hejlocation_may );
	$hejlocation_save( $hejlocation_may, $hejlocation_id );
	$hejlocation_was = $hejlocation_from( $hejlocation_id );
	wp_set_current_user( $hejlocation_maynot );
	$hejlocation_action( $hejlocation_id );
	$hejlocation_check( $hejlocation_was && null === $hejlocation_store->get(), $hejlocation_label . ': the current location is empty' );
}

$hejlocation_clean();

if ( $hejlocation_failed > 0 ) {
	WP_CLI::error( "$hejlocation_failed of $hejlocation_cases checks failed." );
}

WP_CLI::success( "All $hejlocation_cases checks passed." );
