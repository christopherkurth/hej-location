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
 * @package HejChris\Location
 */

declare(strict_types=1);

use HejChris\Location\Current\Store;
use HejChris\Location\Location\Precision;
use HejChris\Location\Location\Repository;
use HejChris\Location\Meta\Meta_Registry;
use HejChris\Location\Privacy\Eraser;
use HejChris\Location\Privacy\Exporter;
use HejChris\Location\Settings\Settings;

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
require_once ABSPATH . WPINC . '/class-IXR.php';
require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';

add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );
add_filter( 'hej_location_current_capability', static fn(): string => 'manage_options', PHP_INT_MAX );
$hej_location_options = static fn( $value ): array => array_merge(
	is_array( $value ) ? $value : Settings::defaults(),
	array(
		'post_types'          => array( 'post' ),
		'current_enabled'     => true,
		'current_source_site' => 0,
	)
);
add_filter( 'option_' . Settings::OPTION, $hej_location_options );
add_filter( 'default_option_' . Settings::OPTION, $hej_location_options );
( new Meta_Registry( new Settings() ) )->register_meta();

$hej_location_failed = 0;
$hej_location_cases  = 0;
$hej_location_users  = array();
$hej_location_ids    = array();
$hej_location_secret = wp_generate_password( 24, false );
$hej_location_stored = get_option( Store::OPTION );

$hej_location_check = static function ( bool $ok, string $label ) use ( &$hej_location_failed, &$hej_location_cases ): void {
	++$hej_location_cases;
	$hej_location_failed += $ok ? 0 : 1;
	WP_CLI::log( ( $ok ? '  ok    ' : '  FAIL  ' ) . $label );
};

$hej_location_clean = static function () use ( &$hej_location_users, &$hej_location_ids, $hej_location_stored ): void {
	if ( array() === $hej_location_users ) {
		return;
	}
	wp_set_current_user( 0 );
	foreach ( $hej_location_ids as $id ) {
		wp_delete_post( $id, true );
	}
	foreach ( $hej_location_users as $id ) {
		if ( is_multisite() ) {
			wpmu_delete_user( $id );
		} else {
			wp_delete_user( $id );
		}
	}
	if ( false === $hej_location_stored ) {
		delete_option( Store::OPTION );
	} else {
		update_option( Store::OPTION, $hej_location_stored, false );
	}
	$hej_location_users = array();
	$hej_location_ids   = array();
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
			'user_pass'  => $hej_location_secret,
			'user_email' => $hej_location_login . '@example.invalid',
			'role'       => $hej_location_role,
		)
	);
}
$hej_location_may    = $hej_location_users['administrator'];
$hej_location_maynot = $hej_location_users['editor'];

/**
 * Creates a post as its author and empties the current location.
 *
 * @param string $status draft, publish or future.
 * @param int    $author Author.
 * @return int Post ID.
 */
$hej_location_post = static function ( string $status, int $author ) use ( &$hej_location_ids ): int {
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
	$id                 = (int) wp_insert_post( $data );
	$hej_location_ids[] = $id;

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
$hej_location_save = static function ( int $user, int $id, array $more = array() ): int {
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
$hej_location_cron = static function ( int $id, int $visitor = 0 ): void {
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

$hej_location_store = new Store();
$hej_location_from  = static fn( int $id ): bool => true === $hej_location_store->get()?->is_from_post( get_current_blog_id(), $id );

WP_CLI::log( 'Acting user' );
$hej_location_id = $hej_location_post( 'publish', $hej_location_may );
$hej_location_check( 200 === $hej_location_save( $hej_location_may, $hej_location_id ) && $hej_location_from( $hej_location_id ), 'own post, permitted author: becomes current' );

$hej_location_id = $hej_location_post( 'publish', $hej_location_may );
$hej_location_check( 200 === $hej_location_save( $hej_location_maynot, $hej_location_id ) && ! $hej_location_from( $hej_location_id ), 'someone without permission saves the location: saved, but not current' );
$hej_location_check( 200 === $hej_location_save( $hej_location_maynot, $hej_location_id, array( 'use_current' => '1' ) ) && ! $hej_location_from( $hej_location_id ), 'someone without permission ticks "use as current location": not current' );

$hej_location_id = $hej_location_post( 'draft', $hej_location_may );
$hej_location_save( $hej_location_may, $hej_location_id );
wp_set_current_user( $hej_location_maynot );
wp_publish_post( $hej_location_id );
$hej_location_check( 'publish' === get_post_status( $hej_location_id ) && ! $hej_location_from( $hej_location_id ), 'someone without permission publishes the post: not current' );

$hej_location_id = $hej_location_post( 'publish', $hej_location_maynot );
$hej_location_save( $hej_location_may, $hej_location_id );
$hej_location_check( ! $hej_location_from( $hej_location_id ), 'author without permission: not current, whoever saves' );

WP_CLI::log( 'Scheduled posts' );
$hej_location_id = $hej_location_post( 'future', $hej_location_may );
$hej_location_save( $hej_location_may, $hej_location_id );
$hej_location_cron( $hej_location_id );
$hej_location_check( 'publish' === get_post_status( $hej_location_id ) && $hej_location_from( $hej_location_id ), 'permitted author: becomes current when cron publishes' );

$hej_location_id = $hej_location_post( 'future', $hej_location_may );
$hej_location_save( $hej_location_may, $hej_location_id );
$hej_location_cron( $hej_location_id, $hej_location_maynot );
$hej_location_check( $hej_location_from( $hej_location_id ), 'the login of the visitor who starts cron does not count' );

$hej_location_id = $hej_location_post( 'future', $hej_location_may );
$hej_location_save( $hej_location_maynot, $hej_location_id, array( 'use_current' => '1' ) );
$hej_location_cron( $hej_location_id );
$hej_location_check( 'publish' === get_post_status( $hej_location_id ) && ! $hej_location_from( $hej_location_id ), 'location saved without permission: not current when cron publishes' );

$hej_location_id = $hej_location_post( 'draft', $hej_location_may );
$hej_location_save( $hej_location_may, $hej_location_id );
wp_set_current_user( $hej_location_maynot );
$hej_location_gmt = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
wp_update_post(
	array(
		'ID'            => $hej_location_id,
		'post_status'   => 'future',
		'post_date_gmt' => $hej_location_gmt,
		'post_date'     => get_date_from_gmt( $hej_location_gmt ),
		'edit_date'     => true,
	)
);
$hej_location_check( 'future' === get_post_status( $hej_location_id ), 'someone without permission schedules a post with a location' );
$hej_location_cron( $hej_location_id );
$hej_location_check( 'publish' === get_post_status( $hej_location_id ) && ! $hej_location_from( $hej_location_id ), '… not current when cron publishes' );

$hej_location_id = $hej_location_post( 'future', $hej_location_may );
$hej_location_save( $hej_location_may, $hej_location_id );
delete_post_meta( $hej_location_id, '_hej_location_set_by' );
$hej_location_cron( $hej_location_id );
$hej_location_check( $hej_location_from( $hej_location_id ), 'post from before 1.0.3 without a record: the author counts' );

WP_CLI::log( 'geo_* changed without saving the location' );

// wp_die() throws, so the test goes on after an AJAX handler.
$hej_location_throw = static function (): void {
	throw new RuntimeException( 'done' );
};
$hej_location_die   = static fn(): Closure => $hej_location_throw;

/**
 * Changes a custom field as the custom fields box does: by AJAX, without
 * saving the post.
 *
 * @param int                  $user User.
 * @param string               $action add-meta or delete-meta.
 * @param array<string, mixed> $data Form fields.
 * @return void
 */
$hej_location_box    = static function ( int $user, string $action, array $data ) use ( $hej_location_die ): void {
	wp_set_current_user( $user );
	$nonce    = 'add-meta' === $action ? array( '_ajax_nonce-add-meta' => wp_create_nonce( 'add-meta' ) ) : array( '_ajax_nonce' => wp_create_nonce( 'delete-meta_' . $data['id'] ) );
	$fields   = wp_slash( $data + $nonce );
	$_POST    = $fields;
	$_REQUEST = $fields;
	add_filter( 'wp_doing_ajax', '__return_true' );
	add_filter( 'wp_die_ajax_handler', $hej_location_die );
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
	remove_filter( 'wp_die_ajax_handler', $hej_location_die );
	remove_filter( 'wp_doing_ajax', '__return_true' );
	$_POST    = array();
	$_REQUEST = array();
};
$hej_location_mid    = static function ( int $id, string $key ): int {
	global $wpdb;

	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT MIN( meta_id ) FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $id, $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The meta API does not return IDs.
};
$hej_location_edit   = static function ( int $user, int $id, string $key, string $value, string $new_key = '' ) use ( $hej_location_box, $hej_location_mid ): void {
	$mid = $hej_location_mid( $id, $key );
	$hej_location_box(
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
$hej_location_xmlrpc = static function ( int $user, int $id, array $fields ) use ( $hej_location_secret ): void {
	add_filter( 'xmlrpc_enabled', '__return_true', PHP_INT_MAX );
	( new wp_xmlrpc_server() )->wp_editPost( array( get_current_blog_id(), get_userdata( $user )->user_login, $hej_location_secret, $id, array( 'custom_fields' => $fields ) ) );
};
$hej_location_ways   = array(
	'place name changed in the custom fields box' => array(
		static fn( int $id, int $user ) => $hej_location_edit( $user, $id, 'geo_address', 'Berlin, Germany' ),
		static fn( int $id ): bool => 'Berlin, Germany' === get_post_meta( $id, 'geo_address', true ),
	),
	'latitude changed in the custom fields box'   => array(
		static fn( int $id, int $user ) => $hej_location_edit( $user, $id, 'geo_latitude', '52.5' ),
		static fn( int $id ): bool => '52.5' === get_post_meta( $id, 'geo_latitude', true ),
	),
	'field added in the custom fields box'        => array(
		static fn( int $id, int $user ) => $hej_location_box(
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
		static fn( int $id, int $user ) => $hej_location_box( $user, 'delete-meta', array( 'id' => $hej_location_mid( $id, 'geo_address' ) ) ),
		static fn( int $id ): bool => ! metadata_exists( 'post', $id, 'geo_address' ),
	),
	'field renamed in the custom fields box'      => array(
		static fn( int $id, int $user ) => $hej_location_edit( $user, $id, 'geo_address', 'Berlin, Germany', 'other_field' ),
		static fn( int $id ): bool => ! metadata_exists( 'post', $id, 'geo_address' ) && metadata_exists( 'post', $id, 'other_field' ),
	),
	'place name changed through XML-RPC'          => array(
		static fn( int $id, int $user ) => $hej_location_xmlrpc(
			$user,
			$id,
			array(
				array(
					'id'    => $hej_location_mid( $id, 'geo_address' ),
					'key'   => 'geo_address',
					'value' => 'Berlin, Germany',
				),
			)
		),
		static fn( int $id ): bool => 'Berlin, Germany' === get_post_meta( $id, 'geo_address', true ),
	),
);
foreach ( $hej_location_ways as $hej_location_label => list( $hej_location_change, $hej_location_changed ) ) {
	$hej_location_id = $hej_location_post( 'future', $hej_location_may );
	$hej_location_save( $hej_location_may, $hej_location_id );
	$hej_location_change( $hej_location_id, $hej_location_maynot );
	$hej_location_did = $hej_location_changed( $hej_location_id );
	$hej_location_cron( $hej_location_id );
	$hej_location_check( $hej_location_did && 'publish' === get_post_status( $hej_location_id ) && ! $hej_location_from( $hej_location_id ), "$hej_location_label without permission: changed, but not current when cron publishes" );
}

$hej_location_id = $hej_location_post( 'future', $hej_location_may );
$hej_location_save( $hej_location_may, $hej_location_id, array( 'public' => false ) );
$hej_location_edit( $hej_location_maynot, $hej_location_id, 'geo_public', '1' );
$hej_location_did = '1' === get_post_meta( $hej_location_id, 'geo_public', true );
$hej_location_cron( $hej_location_id );
$hej_location_check( $hej_location_did && ! $hej_location_from( $hej_location_id ), 'private location made public without permission: not current when cron publishes' );

$hej_location_id = $hej_location_post( 'future', $hej_location_may );
$hej_location_save( $hej_location_may, $hej_location_id );
$hej_location_edit( $hej_location_may, $hej_location_id, 'geo_address', 'Berlin, Germany' );
$hej_location_cron( $hej_location_id );
$hej_location_check( $hej_location_from( $hej_location_id ), 'place name changed by someone permitted: becomes current' );

$hej_location_id = $hej_location_post( 'future', $hej_location_may );
$hej_location_save( $hej_location_may, $hej_location_id );
$hej_location_edit( $hej_location_maynot, $hej_location_id, 'geo_address', 'Berlin, Germany' );
$hej_location_edit( $hej_location_may, $hej_location_id, 'geo_address', 'Porto, Portugal' );
$hej_location_check( get_post_meta( $hej_location_id, '_hej_location_set_by', true ) === (string) $hej_location_maynot, 'someone permitted does not replace the record by changing a field' );
$hej_location_save( $hej_location_may, $hej_location_id );
$hej_location_cron( $hej_location_id );
$hej_location_check( $hej_location_from( $hej_location_id ), '… but by saving the location: becomes current' );

$hej_location_id = $hej_location_post( 'future', $hej_location_may );
$hej_location_save( $hej_location_may, $hej_location_id );
wp_set_current_user( $hej_location_maynot );
add_filter( 'wp_doing_cron', '__return_true' );
update_post_meta( $hej_location_id, 'geo_address', 'Berlin, Germany' );
remove_filter( 'wp_doing_cron', '__return_true' );
wp_set_current_user( 0 );
update_post_meta( $hej_location_id, 'geo_latitude', '52.5' );
$hej_location_check( get_post_meta( $hej_location_id, '_hej_location_set_by', true ) === (string) $hej_location_may, 'writes by cron or without a user leave the record alone' );

$hej_location_id = $hej_location_post( 'future', $hej_location_may );
$hej_location_save( $hej_location_may, $hej_location_id, array( 'name_origin' => 'auto' ) );
wp_set_current_user( $hej_location_maynot );
$hej_location_did = ( new Repository( new Settings() ) )->update_name( $hej_location_id, 'Lisboa, Portugal', 'PT', Precision::REGION );
$hej_location_check( $hej_location_did && get_post_meta( $hej_location_id, '_hej_location_set_by', true ) === (string) $hej_location_may, 'recalculating the automatic name leaves the record alone' );

$hej_location_id = $hej_location_post( 'publish', $hej_location_may );
wp_set_current_user( $hej_location_maynot );
update_post_meta( $hej_location_id, 'geo_latitude', '52.5' );
update_post_meta( $hej_location_id, 'geo_public', 1 );
$hej_location_check( '52.5' === get_post_meta( $hej_location_id, 'geo_latitude', true ) && ! metadata_exists( 'post', $hej_location_id, '_hej_location_set_by' ), 'geo_* on a post without a location (HEJ Microblog): written, nothing recorded' );

$hej_location_id = $hej_location_post( 'publish', $hej_location_may );
update_post_meta( $hej_location_id, 'geo_address', 'Porto, Portugal' );
$hej_location_save( $hej_location_may, $hej_location_id );
delete_post_meta( $hej_location_id, '_hej_location_set_by' );
wp_set_current_user( $hej_location_maynot );
wp_delete_post( $hej_location_id, true );
$hej_location_check( 0 === $hej_location_mid( $hej_location_id, '_hej_location_set_by' ), 'deleting a post leaves no record behind' );

WP_CLI::log( 'Record' );
$hej_location_id = $hej_location_post( 'draft', $hej_location_may );
$hej_location_save( $hej_location_maynot, $hej_location_id );
$hej_location_check( get_post_meta( $hej_location_id, '_hej_location_set_by', true ) === (string) $hej_location_maynot, 'holds who saved the location' );
$hej_location_exp = (string) wp_json_encode( ( new Exporter( new Settings() ) )->export( get_userdata( $hej_location_maynot )->user_email ) );
$hej_location_check( str_contains( $hej_location_exp, 'hej-location-records' ), 'is named in the personal data export' );
$hej_location_era = ( new Eraser() )->erase( get_userdata( $hej_location_maynot )->user_email );
$hej_location_check( $hej_location_era['items_retained'] && 2 === count( $hej_location_era['messages'] ) && metadata_exists( 'post', $hej_location_id, '_hej_location_set_by' ), 'stays on erasure, with a message' );
wp_set_current_user( $hej_location_may );
$hej_location_get = (string) wp_json_encode( rest_do_request( new WP_REST_Request( 'GET', "/wp/v2/posts/$hej_location_id" ) )->get_data() );
$hej_location_check( ! str_contains( $hej_location_get, 'set_by' ), 'is not in the REST API' );
$hej_location_open = array_filter( array( '_hej_location_set_by', '_hej_location_use_current', '_hej_location_exact', '_hej_location_precision' ), static fn( string $key ): bool => current_user_can( 'add_post_meta', $hej_location_id, $key ) || current_user_can( 'edit_post_meta', $hej_location_id, $key ) || current_user_can( 'delete_post_meta', $hej_location_id, $key ) );
$hej_location_check( array() === $hej_location_open, 'and the other own fields cannot be written as custom fields (XML-RPC)' . ( array() === $hej_location_open ? '' : ' – open: ' . implode( ', ', $hej_location_open ) ) );
$hej_location_check( current_user_can( 'edit_post_meta', $hej_location_id, '_hej_location_rev' ), 'the change counter of the block editor stays writable' );
rest_do_request( new WP_REST_Request( 'DELETE', "/hej-location/v1/posts/$hej_location_id/location" ) );
$hej_location_check( ! metadata_exists( 'post', $hej_location_id, '_hej_location_set_by' ), 'goes with the location' );

WP_CLI::log( 'Emptying, by someone without permission' );
$hej_location_empty = array(
	'location made private'        => static fn( int $id ) => $hej_location_save( $hej_location_maynot, $id, array( 'public' => false ) ),
	'location deleted'             => static fn( int $id ) => rest_do_request( new WP_REST_Request( 'DELETE', "/hej-location/v1/posts/$id/location" ) ),
	'choice unticked'              => static fn( int $id ) => $hej_location_save( $hej_location_maynot, $id, array( 'use_current' => '0' ) ),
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
foreach ( $hej_location_empty as $hej_location_label => $hej_location_action ) {
	$hej_location_id = $hej_location_post( 'publish', $hej_location_may );
	$hej_location_save( $hej_location_may, $hej_location_id );
	$hej_location_was = $hej_location_from( $hej_location_id );
	wp_set_current_user( $hej_location_maynot );
	$hej_location_action( $hej_location_id );
	$hej_location_check( $hej_location_was && null === $hej_location_store->get(), $hej_location_label . ': the current location is empty' );
}

$hej_location_clean();

if ( $hej_location_failed > 0 ) {
	WP_CLI::error( "$hej_location_failed of $hej_location_cases checks failed." );
}

WP_CLI::success( "All $hej_location_cases checks passed." );
