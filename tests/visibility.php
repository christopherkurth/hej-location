<?php
/**
 * Checks that every output reads geo_public and duplicated meta rows alike.
 *
 * Expected: public only with a geo_public row 1 and no other value, on the
 * map, in the statistics, REST (wp/v2 field and the editor's "legacy"
 * block), ActivityPub (own and foreign Geodata) and the list filter. Of
 * duplicated coordinates, names and precisions only the first row shows, and
 * the post counts once. Posts with an unreadable _hej_location_exact are not
 * on the map, and exact coordinates reach neither its cache nor its filter.
 * Map caches of the previous version are discarded once.
 *
 * Creates posts of the type "post" (enabled for this run only) and deletes
 * them again. It publishes them, so run it only on a site without publishing
 * automations: wp eval-file tests/visibility.php --use-include
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

use HejChris\Location\Admin\List_Filter;
use HejChris\Location\Admin\List_Screen;
use HejChris\Location\Location\Legacy_Geo;
use HejChris\Location\Location\Public_Location;
use HejChris\Location\Location\Repository;
use HejChris\Location\Map\Points;
use HejChris\Location\Map\Renderer;
use HejChris\Location\Plugin;
use HejChris\Location\Settings\Settings;
use HejChris\Location\Stats\Statistics;

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/admin.php';

wp_set_current_user(
	(int) ( get_users(
		array(
			'role'   => 'administrator',
			'fields' => 'ID',
			'number' => 1,
		)
	)[0] ?? 0 )
);

add_filter( 'hej_location_post_types', static fn(): array => array( 'post' ), PHP_INT_MAX );
add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );

$hej_location_failed = 0;
$hej_location_cases  = 0;
$hej_location_ids    = array();

$hej_location_check = static function ( bool $ok, string $label ) use ( &$hej_location_failed, &$hej_location_cases ): void {
	++$hej_location_cases;
	$hej_location_failed += $ok ? 0 : 1;
	WP_CLI::log( ( $ok ? '  ok    ' : '  FAIL  ' ) . $label );
};

// Deletes the posts whatever happens, also after a fatal error.
$hej_location_clean = static function () use ( &$hej_location_ids ): void {
	foreach ( $hej_location_ids as $id ) {
		wp_delete_post( $id, true );
	}
	$hej_location_ids = array();
};
register_shutdown_function( $hej_location_clean );
// WordPress ends the script in its own shutdown function after an uncaught error, before ours.
set_exception_handler(
	static function ( Throwable $error ) use ( $hej_location_clean ): void {
		$hej_location_clean();
		throw $error;
	}
);

/**
 * Creates a published post with meta rows, one row per value.
 *
 * @param string                      $name Name.
 * @param array<string, array<mixed>> $meta Rows by key, in the order of their meta_id.
 * @return int Post ID.
 */
$hej_location_post = static function ( string $name, array $meta ) use ( &$hej_location_ids ): int {
	$id = (int) wp_insert_post(
		array(
			'post_title'  => 'HEJ Location test ' . $name,
			'post_status' => 'publish',
			'post_type'   => 'post',
		)
	);

	$hej_location_ids[ $name ] = $id;

	foreach ( $meta as $key => $rows ) {
		foreach ( $rows as $value ) {
			add_post_meta( $id, $key, $value );
		}
	}

	return $id;
};

/**
 * Writes a raw meta value past every sanitize callback.
 *
 * @param int    $id    Post ID.
 * @param string $key   Meta key.
 * @param mixed  $value Raw database value.
 * @return void
 */
$hej_location_raw = static function ( int $id, string $key, mixed $value ): void {
	global $wpdb;

	// phpcs:disable WordPress.DB.SlowDBQuery, WordPress.DB.DirectDatabaseQuery -- A broken value cannot be written through the meta API.
	$wpdb->insert(
		$wpdb->postmeta,
		array(
			'post_id'    => $id,
			'meta_key'   => $key,
			'meta_value' => $value,
		)
	);
	// phpcs:enable WordPress.DB.SlowDBQuery, WordPress.DB.DirectDatabaseQuery
	wp_cache_delete( $id, 'post_meta' );
	Points::invalidate();
};

// Places in the south Pacific, a latitude per case, so real posts never mix in.
$hej_location_lat  = -47.0;
$hej_location_base = static function ( array $visibility, array $more = array() ) use ( &$hej_location_lat ): array {
	$hej_location_lat -= 0.01;

	return array_merge(
		array(
			'_hej_location_exact'     => array(
				array(
					'lat' => $hej_location_lat + 0.001234,
					'lng' => -130.123456,
				),
			),
			'geo_latitude'            => array( (string) round( $hej_location_lat, 2 ) ),
			'geo_longitude'           => array( '-130.12' ),
			'geo_address'             => array( 'Testplace ' . round( $hej_location_lat, 2 ) ),
			'geo_public'              => $visibility,
			'_hej_location_precision' => array( 'locality' ),
		),
		$more
	);
};

// Name => geo_public rows and whether that is public.
$hej_location_visibilities = array(
	'1'       => array( array( 1 ), true ),
	'0'       => array( array( 0 ), false ),
	'missing' => array( array(), false ),
	'1, 1'    => array( array( 1, 1 ), true ),
	'1, 0'    => array( array( 1, 0 ), false ),
	'0, 1'    => array( array( 0, 1 ), false ),
	'1, 1, 0' => array( array( 1, 1, 0 ), false ),
);

$hej_location_expected = array();
foreach ( $hej_location_visibilities as $hej_location_name => [ $hej_location_rows, $hej_location_public ] ) {
	$hej_location_id                           = $hej_location_post( 'own ' . $hej_location_name, $hej_location_base( $hej_location_rows ) );
	$hej_location_expected[ $hej_location_id ] = array( 'geo_public ' . $hej_location_name, $hej_location_public );
}

// Values the database collation takes for 1, but PHP does not, and NULL.
foreach ( array(
	'"1 "' => '1 ',
	'NULL' => null,
) as $hej_location_name => $hej_location_value ) {
	$hej_location_id = $hej_location_post( 'raw ' . $hej_location_name, $hej_location_base( array( 1 ) ) );
	$hej_location_raw( $hej_location_id, 'geo_public', $hej_location_value );
	$hej_location_expected[ $hej_location_id ] = array( 'geo_public 1, ' . $hej_location_name, false );
}

// What the map filter receives.
$hej_location_seen = array();
add_filter(
	'hej_location_map_points',
	static function ( $rows ) use ( &$hej_location_seen ) {
		$hej_location_seen = $rows;

		return $rows;
	}
);

$hej_location_settings = new Settings();
$hej_location_place    = static fn( int $id ): string => (string) get_post_meta( $id, 'geo_address', true );
$hej_location_find     = static fn( array $rows, string $address ): array => array_values( array_filter( $rows, static fn( array $row ): bool => $row['address'] === $address ) );

/**
 * IDs of the test posts the list shows for a filter value.
 *
 * @param string $filter Filter value.
 * @return int[]
 */
$hej_location_list = static function ( string $filter ) use ( &$hej_location_ids, $hej_location_settings ): array {
	set_current_screen( 'edit-post' );
	// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Plays the post list; the filter only acts on its main query.
	$GLOBALS['pagenow']       = 'edit.php';
	$_GET[ List_Filter::VAR ] = $filter;
	$list                     = new List_Filter( new List_Screen( $hej_location_settings ) );
	$query                    = new WP_Query();
	$GLOBALS['wp_the_query']  = $query;
	// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
	$list->register();
	$query->query(
		array(
			'post_type'      => 'post',
			'post__in'       => array_values( $hej_location_ids ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	remove_action( 'pre_get_posts', array( $list, 'apply' ) );
	if ( method_exists( $list, 'where' ) ) {
		remove_filter( 'posts_where', array( $list, 'where' ), 10 );
	}
	unset( $_GET[ List_Filter::VAR ] );

	return array_map( 'intval', $query->posts );
};

WP_CLI::log( 'Visibility' );
$hej_location_points     = ( new Points( $hej_location_settings ) )->rows();
$hej_location_stats      = ( new Statistics( $hej_location_settings ) )->data();
$hej_location_in_public  = $hej_location_list( 'public' );
$hej_location_in_private = $hej_location_list( 'private' );
Public_Location::flush();

foreach ( $hej_location_expected as $hej_location_id => [ $hej_location_name, $hej_location_public ] ) {
	$hej_location_address = $hej_location_place( $hej_location_id );
	$hej_location_stat    = $hej_location_find( $hej_location_stats['rows'], $hej_location_address );
	$hej_location_rest    = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $hej_location_id ) )->get_data();
	$hej_location_pub     = apply_filters(
		'activitypub_post_location', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Filter of the ActivityPub plugin.
		array(
			'type'      => 'Place',
			'latitude'  => 1,
			'longitude' => 1,
		),
		get_post( $hej_location_id )
	);

	$hej_location_answers = array(
		'repository'   => true === ( new Repository( $hej_location_settings ) )->get( $hej_location_id )?->is_public,
		'map'          => array() !== $hej_location_find( $hej_location_points, $hej_location_address ),
		'statistics'   => 1 === count( $hej_location_stat ) && 0 === $hej_location_stat[0]['private'],
		'REST'         => null !== $hej_location_rest['hej_location'],
		'ActivityPub'  => null !== $hej_location_pub,
		'list public'  => in_array( $hej_location_id, $hej_location_in_public, true ),
		'list private' => ! in_array( $hej_location_id, $hej_location_in_private, true ),
	);
	$hej_location_wrong   = array_keys( array_filter( $hej_location_answers, static fn( bool $answer ): bool => $answer !== $hej_location_public ) );

	$hej_location_check( array() === $hej_location_wrong, $hej_location_name . ' is ' . ( $hej_location_public ? 'public' : 'private' ) . ( array() === $hej_location_wrong ? '' : ' – wrong: ' . implode( ', ', $hej_location_wrong ) ) );
}

WP_CLI::log( 'Foreign Geodata (no _hej_location_exact)' );
foreach ( $hej_location_visibilities as $hej_location_name => [ $hej_location_rows, $hej_location_public ] ) {
	$hej_location_meta = $hej_location_base( $hej_location_rows );
	unset( $hej_location_meta['_hej_location_exact'] );
	$hej_location_id       = $hej_location_post( 'foreign ' . $hej_location_name, $hej_location_meta );
	$hej_location_place_in = array(
		'type'      => 'Place',
		'latitude'  => -47.5,
		'longitude' => -130.12,
	);
	$hej_location_out      = apply_filters( 'activitypub_post_location', $hej_location_place_in, get_post( $hej_location_id ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Filter of the ActivityPub plugin.
	$hej_location_found    = ( new Legacy_Geo( $hej_location_settings ) )->find( $hej_location_id );
	$hej_location_check( ( null !== $hej_location_out ) === $hej_location_public && null !== $hej_location_found && $hej_location_found['public'] === $hej_location_public, "geo_public $hej_location_name: ActivityPub and adoption " . ( $hej_location_public ? 'public' : 'private' ) );
}

WP_CLI::log( 'Duplicated rows' );
$hej_location_dup = $hej_location_post(
	'duplicates',
	$hej_location_base(
		array( 1 ),
		array(
			'geo_latitude'            => array( '-48.5', '-48.9' ),
			'geo_longitude'           => array( '-131.5', '-131.9' ),
			'geo_address'             => array( 'Testplace first', 'Testplace second' ),
			'_hej_location_precision' => array( 'region', 'exact' ),
			'_hej_location_country'   => array( 'NZ', 'FR' ),
		)
	)
);
Public_Location::flush();
$hej_location_package = ( new Public_Location( $hej_location_settings ) )->for_post( $hej_location_dup );
$hej_location_near    = static fn( array $rows ): array => array_values( array_filter( $rows, static fn( array $row ): bool => $row['lat'] <= -48.4 && $row['lat'] >= -49.0 && $row['lng'] < -131.0 && $row['lng'] > -132.0 ) );
$hej_location_same    = static fn( array $row ): bool => null !== $hej_location_package
	&& array( $row['lat'], $row['lng'], $row['address'], $row['precision'], $row['country'], $row['count'] )
	=== array( $hej_location_package['latitude'], $hej_location_package['longitude'], $hej_location_package['name'], $hej_location_package['precision'], 'NZ', 1 );
$hej_location_points  = $hej_location_near( ( new Points( $hej_location_settings ) )->rows() );
$hej_location_check( 1 === count( $hej_location_points ) && $hej_location_same( $hej_location_points[0] ), 'map: one point with the first row of each field, as Public_Location' );
$hej_location_stat = $hej_location_near( ( new Statistics( $hej_location_settings ) )->data()['rows'] );
$hej_location_check( 1 === count( $hej_location_stat ) && $hej_location_same( $hej_location_stat[0] ), 'statistics: the post counts once, with the first rows' );

WP_CLI::log( 'Unreadable and exact coordinates' );
$hej_location_broken     = array(
	'empty array'           => 'a:0:{}',
	'text'                  => 'nowhere',
	'truncated'             => 'a:2:{s:3:"lat";d:-47.1;s:3:"lng"',
	'latitude out of range' => 'a:2:{s:3:"lat";d:91.5;s:3:"lng";d:-130.1;}',
	'longitude missing'     => 'a:1:{s:3:"lat";d:-47.1;}',
);
$hej_location_ids_broken = array();
foreach ( $hej_location_broken as $hej_location_name => $hej_location_value ) {
	$hej_location_meta = $hej_location_base( array( 1 ) );
	unset( $hej_location_meta['_hej_location_exact'] );
	$hej_location_id = $hej_location_post( 'broken ' . $hej_location_name, $hej_location_meta );
	$hej_location_raw( $hej_location_id, '_hej_location_exact', $hej_location_value );
	$hej_location_ids_broken[ $hej_location_name ] = $hej_location_id;
}
// Forms the repository reads and the map must keep.
$hej_location_readable     = array(
	'floats'          => 'a:2:{s:3:"lat";d:-47.123456;s:3:"lng";d:-130.123456;}',
	'whole numbers'   => 'a:2:{s:3:"lat";i:-47;s:3:"lng";i:-130;}',
	'strings'         => 'a:2:{s:3:"lat";s:6:"-47.12";s:3:"lng";s:7:"-130.12";}',
	'small exponents' => 'a:2:{s:3:"lat";d:-1.0E-5;s:3:"lng";d:-130.1;}',
	'limits'          => 'a:2:{s:3:"lat";d:-90;s:3:"lng";d:180;}',
);
$hej_location_ids_readable = array();
foreach ( $hej_location_readable as $hej_location_name => $hej_location_value ) {
	$hej_location_meta = $hej_location_base( array( 1 ) );
	unset( $hej_location_meta['_hej_location_exact'] );
	$hej_location_id = $hej_location_post( 'readable ' . $hej_location_name, $hej_location_meta );
	$hej_location_raw( $hej_location_id, '_hej_location_exact', $hej_location_value );
	$hej_location_ids_readable[ $hej_location_name ] = $hej_location_id;
}
$hej_location_country = $hej_location_post( 'broken country', $hej_location_base( array( 1 ) ) );
$hej_location_raw( $hej_location_country, '_hej_location_country', 'Atlantis' );
$hej_location_ids_broken['malformed country'] = $hej_location_country;

$hej_location_points = ( new Points( $hej_location_settings ) )->rows();
foreach ( $hej_location_ids_broken + $hej_location_ids_readable as $hej_location_name => $hej_location_id ) {
	$hej_location_reads = null !== ( new Repository( $hej_location_settings ) )->get( $hej_location_id );
	$hej_location_shown = array() !== $hej_location_find( $hej_location_points, $hej_location_place( $hej_location_id ) );
	$hej_location_check( $hej_location_reads === $hej_location_shown && isset( $hej_location_ids_readable[ $hej_location_name ] ) === $hej_location_reads, "$hej_location_name: " . ( $hej_location_reads ? 'on the map' : 'not on the map' ) . ', as in the repository' );
}

$hej_location_shape = array( 'type', 'lat', 'lng', 'address', 'precision', 'country', 'count' );
foreach ( array(
	'filter' => $hej_location_seen,
	'cache'  => (array) ( get_transient( Points::CACHE )['rows'] ?? array() ),
) as $hej_location_name => $hej_location_rows ) {
	$hej_location_text = (string) wp_json_encode( $hej_location_rows );
	$hej_location_bad  = array_filter( $hej_location_rows, static fn( array $row ): bool => array_keys( $row ) !== $hej_location_shape );
	// 1234 and 123456 are the digits only the exact test coordinates have.
	$hej_location_check( array() !== $hej_location_rows && array() === $hej_location_bad && ! str_contains( $hej_location_text, '1234' ), "$hej_location_name of the map: known fields and geo_* only, no exact coordinates" );
}

$hej_location_id  = $hej_location_post( 'renamed field', $hej_location_base( array( 1 ) ) );
$hej_location_was = array() !== $hej_location_find( ( new Points( $hej_location_settings ) )->rows(), $hej_location_place( $hej_location_id ) );
$hej_location_mid = ( static function ( int $id ): int {
	global $wpdb;

	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = 'geo_public'", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The meta API does not return IDs.
} )( $hej_location_id );
update_metadata_by_mid( 'post', $hej_location_mid, '1', 'other_field' );
$hej_location_check( $hej_location_was && array() === $hej_location_find( ( new Points( $hej_location_settings ) )->rows(), $hej_location_place( $hej_location_id ) ), 'geo_public renamed to another field: gone from the map at once' );

WP_CLI::log( 'Update from an older version' );
$hej_location_version = get_option( Plugin::VERSION_OPTION );
$hej_location_fake    = array(
	'rev'  => Points::revision(),
	'rows' => array(),
);
set_transient( Points::CACHE, $hej_location_fake, HOUR_IN_SECONDS );
set_transient( Renderer::CACHE_PREFIX . md5( 'test' ), array( 'svg' => 'old' ), HOUR_IN_SECONDS );
update_option( Plugin::VERSION_OPTION, '1.0.2' );
$hej_location_before = Points::revision();
( new Plugin() )->update_version();
$hej_location_check( Points::revision() > $hej_location_before && false === get_transient( Points::CACHE ) && false === get_transient( Renderer::CACHE_PREFIX . md5( 'test' ) ), 'points and rendered maps are discarded' );
$hej_location_before = Points::revision();
( new Points( $hej_location_settings ) )->rows();
( new Plugin() )->update_version();
$hej_location_check( Points::revision() === $hej_location_before && Points::is_cached(), 'the second request keeps the new ones' );
delete_transient( Renderer::CACHE_PREFIX . md5( 'test' ) );
update_option( Plugin::VERSION_OPTION, $hej_location_version );

$hej_location_clean();
Points::invalidate();
Statistics::flush();

if ( $hej_location_failed > 0 ) {
	WP_CLI::error( "$hej_location_failed of $hej_location_cases checks failed." );
}

WP_CLI::success( "All $hej_location_cases checks passed." );
