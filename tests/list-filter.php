<?php
/**
 * Checks who can use the location filter of the post list, and the figures in "At a Glance".
 *
 * Expected: contributors and authors get neither the select nor a filtered
 * list, also not with the value typed into the address; editors and
 * administrators get both. "At a Glance" counts private locations only for
 * users who may edit the posts of others, and the list marks a private
 * location only for users who may edit the post.
 *
 * Creates four users and posts of the type "post" (enabled for this run only)
 * and deletes them again. It publishes posts, so run it only on a site without
 * publishing automations: wp eval-file tests/list-filter.php --use-include
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

use HejChris\HejLocation\Admin\Glance;
use HejChris\HejLocation\Admin\List_Filter;
use HejChris\HejLocation\Admin\List_Screen;
use HejChris\HejLocation\Admin\List_State;
use HejChris\HejLocation\Location\Location;
use HejChris\HejLocation\Location\Repository;
use HejChris\HejLocation\Map\Points;
use HejChris\HejLocation\Settings\Settings;
use HejChris\HejLocation\Stats\Statistics;

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/admin.php';

add_filter( 'hejlocation_post_types', static fn(): array => array( 'post' ), PHP_INT_MAX );
add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );

$hejlocation_failed = 0;
$hejlocation_cases  = 0;
$hejlocation_ids    = array();
$hejlocation_users  = array();

$hejlocation_check = static function ( bool $ok, string $label ) use ( &$hejlocation_failed, &$hejlocation_cases ): void {
	++$hejlocation_cases;
	$hejlocation_failed += $ok ? 0 : 1;
	WP_CLI::log( ( $ok ? '  ok    ' : '  FAIL  ' ) . $label );
};

$hejlocation_clean = static function () use ( &$hejlocation_ids, &$hejlocation_users ): void {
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
	$hejlocation_ids   = array();
	$hejlocation_users = array();
	Points::invalidate();
	Statistics::flush();
};
register_shutdown_function( $hejlocation_clean );
// WordPress ends the script in its own shutdown function after an uncaught error, before ours.
set_exception_handler(
	static function ( Throwable $error ) use ( $hejlocation_clean ): void {
		$hejlocation_clean();
		throw $error;
	}
);

foreach ( array( 'contributor', 'author', 'editor', 'administrator' ) as $hejlocation_role ) {
	$hejlocation_users[ $hejlocation_role ] = (int) wp_insert_user(
		array(
			'user_login' => 'hejlocation_' . $hejlocation_role . '_' . wp_rand( 1000, 9999 ),
			'user_pass'  => wp_generate_password(),
			'role'       => $hejlocation_role,
		)
	);
}

$hejlocation_settings   = new Settings();
$hejlocation_repository = new Repository( $hejlocation_settings );
Statistics::flush();
$hejlocation_figures = ( new Statistics( $hejlocation_settings ) )->data();
$hejlocation_public  = $hejlocation_figures['types']['post']['public'];

// All posts belong to the administrator, so everyone else looks at posts of others.
foreach ( array(
	'public'  => true,
	'private' => false,
	'without' => null,
) as $hejlocation_name => $hejlocation_visible ) {
	$hejlocation_ids[ $hejlocation_name ] = (int) wp_insert_post(
		array(
			'post_title'  => 'HEJ Location test ' . $hejlocation_name,
			'post_status' => 'publish',
			'post_author' => $hejlocation_users['administrator'],
		)
	);
	if ( null !== $hejlocation_visible ) {
		$hejlocation_repository->save( $hejlocation_ids[ $hejlocation_name ], new Location( -47.5, -130.5, 'Test place', '', is_public: $hejlocation_visible ) );
	}
}

/**
 * The post list as edit.php queries it.
 *
 * @param string $filter Value in the address.
 * @return array{0: string[], 1: string} Names of the test posts found, markup of the select.
 */
$hejlocation_list = static function ( string $filter ) use ( $hejlocation_settings, &$hejlocation_ids ): array {
	set_current_screen( 'edit-post' );
	// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- The filter only acts on the main query of edit.php.
	$GLOBALS['pagenow']       = 'edit.php';
	$_GET[ List_Filter::VAR ] = $filter;
	$list                     = new List_Filter( new List_Screen( $hejlocation_settings ) );
	$query                    = new WP_Query();
	$GLOBALS['wp_the_query']  = $query;
	// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
	$list->register();
	$query->query(
		array(
			'post_type'      => 'post',
			'post__in'       => array_values( $hejlocation_ids ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
		)
	);
	ob_start();
	$list->render( 'post', 'top' );
	$html = (string) ob_get_clean();

	remove_action( 'restrict_manage_posts', array( $list, 'render' ) );
	remove_action( 'pre_get_posts', array( $list, 'apply' ) );
	remove_filter( 'posts_where', array( $list, 'where' ) );
	unset( $_GET[ List_Filter::VAR ] );

	return array( array_keys( array_intersect( $hejlocation_ids, array_map( 'intval', $query->posts ) ) ), $html );
};

$hejlocation_expect = array(
	''        => array( 'public', 'private', 'without' ),
	'with'    => array( 'public', 'private' ),
	'public'  => array( 'public' ),
	'private' => array( 'private' ),
	'without' => array( 'without' ),
);

foreach ( $hejlocation_users as $hejlocation_role => $hejlocation_user ) {
	WP_CLI::log( ucfirst( $hejlocation_role ) );
	wp_set_current_user( $hejlocation_user );
	$hejlocation_may = in_array( $hejlocation_role, array( 'editor', 'administrator' ), true );

	foreach ( $hejlocation_expect as $hejlocation_filter => $hejlocation_names ) {
		[ $hejlocation_found, $hejlocation_html ] = $hejlocation_list( $hejlocation_filter );
		$hejlocation_check(
			( $hejlocation_may ? $hejlocation_names : $hejlocation_expect[''] ) === $hejlocation_found,
			sprintf( 'filter "%s": %s', $hejlocation_filter, implode( ', ', $hejlocation_found ) )
		);
	}
	$hejlocation_check( str_contains( $hejlocation_html, '<select' ) === $hejlocation_may, $hejlocation_may ? 'the select is there' : 'no select' );

	// The same user as the owner of nothing: figures of everyone's posts.
	$hejlocation_items = implode( ' ', (array) ( new Glance( $hejlocation_settings ) )->items( array() ) );
	Statistics::flush();
	$hejlocation_data  = ( new Statistics( $hejlocation_settings ) )->data()['types']['post'];
	$hejlocation_count = $hejlocation_may ? $hejlocation_data['located'] : $hejlocation_data['public'];
	$hejlocation_check(
		1 === preg_match( '/>\s*' . preg_quote( number_format_i18n( $hejlocation_count ), '/' ) . '\D/', $hejlocation_items ),
		sprintf( '"At a Glance" counts %d (public %d, all %d)', $hejlocation_count, $hejlocation_data['public'], $hejlocation_data['located'] )
	);

	set_current_screen( 'edit-post' );
	$hejlocation_state = new List_State( new List_Screen( $hejlocation_settings ), $hejlocation_repository );
	$hejlocation_marks = array();
	foreach ( $hejlocation_ids as $hejlocation_name => $hejlocation_id ) {
		if ( array() !== $hejlocation_state->add( array(), get_post( $hejlocation_id ) ) ) {
			$hejlocation_marks[] = $hejlocation_name;
		}
	}
	$hejlocation_check( ( $hejlocation_may ? array( 'public', 'private' ) : array( 'public' ) ) === $hejlocation_marks, 'marked in the list: ' . implode( ', ', $hejlocation_marks ) );
}

$hejlocation_clean();
$hejlocation_check( ( new Statistics( $hejlocation_settings ) )->data()['types']['post']['public'] === $hejlocation_public, 'the test posts are gone' );

if ( $hejlocation_failed > 0 ) {
	WP_CLI::error( "$hejlocation_failed of $hejlocation_cases checks failed." );
}

WP_CLI::success( "All $hejlocation_cases checks passed." );
