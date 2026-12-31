<?php
/**
 * Checks that every output reads geo_public and duplicated meta rows alike.
 *
 * Expected: public only with a geo_public row 1 and no other value, on the
 * map, in the statistics, REST (wp/v2 field and the editor's "legacy"
 * block), ActivityPub (own and foreign Geodata) and the list filter. Of
 * duplicated coordinates, names and precisions only the first row shows, and
 * the post counts once. Posts with an unreadable _hejlocation_exact are not
 * on the map, and exact coordinates reach neither its cache nor its filter.
 * Map caches of the previous version are discarded once.
 *
 * Creates posts of the type "post" (enabled for this run only) and deletes
 * them again. It publishes them, so run it only on a site without publishing
 * automations: wp eval-file tests/visibility.php --use-include
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

use HejChris\HejLocation\Admin\List_Filter;
use HejChris\HejLocation\Admin\List_Screen;
use HejChris\HejLocation\Location\Legacy_Geo;
use HejChris\HejLocation\Location\Public_Location;
use HejChris\HejLocation\Location\Repository;
use HejChris\HejLocation\Map\Points;
use HejChris\HejLocation\Map\Renderer;
use HejChris\HejLocation\Plugin;
use HejChris\HejLocation\Settings\Settings;
use HejChris\HejLocation\Stats\Statistics;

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

add_filter( 'hejlocation_post_types', static fn(): array => array( 'post' ), PHP_INT_MAX );
add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );

$hejlocation_failed = 0;
$hejlocation_cases  = 0;
$hejlocation_ids    = array();

$hejlocation_check = static function ( bool $ok, string $label ) use ( &$hejlocation_failed, &$hejlocation_cases ): void {
	++$hejlocation_cases;
	$hejlocation_failed += $ok ? 0 : 1;
	WP_CLI::log( ( $ok ? '  ok    ' : '  FAIL  ' ) . $label );
};

// Deletes the posts whatever happens, also after a fatal error.
$hejlocation_clean = static function () use ( &$hejlocation_ids ): void {
	foreach ( $hejlocation_ids as $id ) {
		wp_delete_post( $id, true );
	}
	$hejlocation_ids = array();
};
register_shutdown_function( $hejlocation_clean );
// WordPress ends the script in its own shutdown function after an uncaught error, before ours.
set_exception_handler(
	static function ( Throwable $error ) use ( $hejlocation_clean ): void {
		$hejlocation_clean();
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
$hejlocation_post = static function ( string $name, array $meta ) use ( &$hejlocation_ids ): int {
	$id = (int) wp_insert_post(
		array(
			'post_title'  => 'HEJ Location test ' . $name,
			'post_status' => 'publish',
			'post_type'   => 'post',
		)
	);

	$hejlocation_ids[ $name ] = $id;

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
$hejlocation_raw = static function ( int $id, string $key, mixed $value ): void {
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
$hejlocation_lat  = -47.0;
$hejlocation_base = static function ( array $visibility, array $more = array() ) use ( &$hejlocation_lat ): array {
	$hejlocation_lat -= 0.01;

	return array_merge(
		array(
			'_hejlocation_exact'     => array(
				array(
					'lat' => $hejlocation_lat + 0.001234,
					'lng' => -130.123456,
				),
			),
			'geo_latitude'           => array( (string) round( $hejlocation_lat, 2 ) ),
			'geo_longitude'          => array( '-130.12' ),
			'geo_address'            => array( 'Testplace ' . round( $hejlocation_lat, 2 ) ),
			'geo_public'             => $visibility,
			'_hejlocation_precision' => array( 'locality' ),
		),
		$more
	);
};

// Name => geo_public rows and whether that is public.
$hejlocation_visibilities = array(
	'1'       => array( array( 1 ), true ),
	'0'       => array( array( 0 ), false ),
	'missing' => array( array(), false ),
	'1, 1'    => array( array( 1, 1 ), true ),
	'1, 0'    => array( array( 1, 0 ), false ),
	'0, 1'    => array( array( 0, 1 ), false ),
	'1, 1, 0' => array( array( 1, 1, 0 ), false ),
);

$hejlocation_expected = array();
foreach ( $hejlocation_visibilities as $hejlocation_name => [ $hejlocation_rows, $hejlocation_public ] ) {
	$hejlocation_id                          = $hejlocation_post( 'own ' . $hejlocation_name, $hejlocation_base( $hejlocation_rows ) );
	$hejlocation_expected[ $hejlocation_id ] = array( 'geo_public ' . $hejlocation_name, $hejlocation_public );
}

// Values the database collation takes for 1, but PHP does not, and NULL.
foreach ( array(
	'"1 "' => '1 ',
	'NULL' => null,
) as $hejlocation_name => $hejlocation_value ) {
	$hejlocation_id = $hejlocation_post( 'raw ' . $hejlocation_name, $hejlocation_base( array( 1 ) ) );
	$hejlocation_raw( $hejlocation_id, 'geo_public', $hejlocation_value );
	$hejlocation_expected[ $hejlocation_id ] = array( 'geo_public 1, ' . $hejlocation_name, false );
}

// What the map filter receives.
$hejlocation_seen = array();
add_filter(
	'hejlocation_map_points',
	static function ( $rows ) use ( &$hejlocation_seen ) {
		$hejlocation_seen = $rows;

		return $rows;
	}
);

$hejlocation_settings = new Settings();
$hejlocation_place    = static fn( int $id ): string => (string) get_post_meta( $id, 'geo_address', true );
$hejlocation_find     = static fn( array $rows, string $address ): array => array_values( array_filter( $rows, static fn( array $row ): bool => $row['address'] === $address ) );

/**
 * IDs of the test posts the list shows for a filter value.
 *
 * @param string $filter Filter value.
 * @return int[]
 */
$hejlocation_list = static function ( string $filter ) use ( &$hejlocation_ids, $hejlocation_settings ): array {
	set_current_screen( 'edit-post' );
	// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Plays the post list; the filter only acts on its main query.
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
$hejlocation_points     = ( new Points( $hejlocation_settings ) )->rows();
$hejlocation_stats      = ( new Statistics( $hejlocation_settings ) )->data();
$hejlocation_in_public  = $hejlocation_list( 'public' );
$hejlocation_in_private = $hejlocation_list( 'private' );
Public_Location::flush();

foreach ( $hejlocation_expected as $hejlocation_id => [ $hejlocation_name, $hejlocation_public ] ) {
	$hejlocation_address = $hejlocation_place( $hejlocation_id );
	$hejlocation_stat    = $hejlocation_find( $hejlocation_stats['rows'], $hejlocation_address );
	$hejlocation_rest    = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $hejlocation_id ) )->get_data();
	$hejlocation_pub     = apply_filters(
		'activitypub_post_location', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Filter of the ActivityPub plugin.
		array(
			'type'      => 'Place',
			'latitude'  => 1,
			'longitude' => 1,
		),
		get_post( $hejlocation_id )
	);

	$hejlocation_answers = array(
		'repository'   => true === ( new Repository( $hejlocation_settings ) )->get( $hejlocation_id )?->is_public,
		'map'          => array() !== $hejlocation_find( $hejlocation_points, $hejlocation_address ),
		'statistics'   => 1 === count( $hejlocation_stat ) && 0 === $hejlocation_stat[0]['private'],
		'REST'         => null !== $hejlocation_rest['hejlocation'],
		'ActivityPub'  => null !== $hejlocation_pub,
		'list public'  => in_array( $hejlocation_id, $hejlocation_in_public, true ),
		'list private' => ! in_array( $hejlocation_id, $hejlocation_in_private, true ),
	);
	$hejlocation_wrong   = array_keys( array_filter( $hejlocation_answers, static fn( bool $answer ): bool => $answer !== $hejlocation_public ) );

	$hejlocation_check( array() === $hejlocation_wrong, $hejlocation_name . ' is ' . ( $hejlocation_public ? 'public' : 'private' ) . ( array() === $hejlocation_wrong ? '' : ' – wrong: ' . implode( ', ', $hejlocation_wrong ) ) );
}

WP_CLI::log( 'Foreign Geodata (no _hejlocation_exact)' );
foreach ( $hejlocation_visibilities as $hejlocation_name => [ $hejlocation_rows, $hejlocation_public ] ) {
	$hejlocation_meta = $hejlocation_base( $hejlocation_rows );
	unset( $hejlocation_meta['_hejlocation_exact'] );
	$hejlocation_id       = $hejlocation_post( 'foreign ' . $hejlocation_name, $hejlocation_meta );
	$hejlocation_place_in = array(
		'type'      => 'Place',
		'latitude'  => -47.5,
		'longitude' => -130.12,
	);
	$hejlocation_out      = apply_filters( 'activitypub_post_location', $hejlocation_place_in, get_post( $hejlocation_id ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Filter of the ActivityPub plugin.
	$hejlocation_found    = ( new Legacy_Geo( $hejlocation_settings ) )->find( $hejlocation_id );
	$hejlocation_check( ( null !== $hejlocation_out ) === $hejlocation_public && null !== $hejlocation_found && $hejlocation_found['public'] === $hejlocation_public, "geo_public $hejlocation_name: ActivityPub and adoption " . ( $hejlocation_public ? 'public' : 'private' ) );
}

WP_CLI::log( 'Duplicated rows' );
$hejlocation_dup = $hejlocation_post(
	'duplicates',
	$hejlocation_base(
		array( 1 ),
		array(
			'geo_latitude'           => array( '-48.5', '-48.9' ),
			'geo_longitude'          => array( '-131.5', '-131.9' ),
			'geo_address'            => array( 'Testplace first', 'Testplace second' ),
			'_hejlocation_precision' => array( 'region', 'exact' ),
			'_hejlocation_country'   => array( 'NZ', 'FR' ),
		)
	)
);
Public_Location::flush();
$hejlocation_package = ( new Public_Location( $hejlocation_settings ) )->for_post( $hejlocation_dup );
$hejlocation_near    = static fn( array $rows ): array => array_values( array_filter( $rows, static fn( array $row ): bool => $row['lat'] <= -48.4 && $row['lat'] >= -49.0 && $row['lng'] < -131.0 && $row['lng'] > -132.0 ) );
$hejlocation_same    = static fn( array $row ): bool => null !== $hejlocation_package
	&& array( $row['lat'], $row['lng'], $row['address'], $row['precision'], $row['country'], $row['count'] )
	=== array( $hejlocation_package['latitude'], $hejlocation_package['longitude'], $hejlocation_package['name'], $hejlocation_package['precision'], 'NZ', 1 );
$hejlocation_points  = $hejlocation_near( ( new Points( $hejlocation_settings ) )->rows() );
$hejlocation_check( 1 === count( $hejlocation_points ) && $hejlocation_same( $hejlocation_points[0] ), 'map: one point with the first row of each field, as Public_Location' );
$hejlocation_stat = $hejlocation_near( ( new Statistics( $hejlocation_settings ) )->data()['rows'] );
$hejlocation_check( 1 === count( $hejlocation_stat ) && $hejlocation_same( $hejlocation_stat[0] ), 'statistics: the post counts once, with the first rows' );

WP_CLI::log( 'Unreadable and exact coordinates' );
$hejlocation_broken     = array(
	'empty array'           => 'a:0:{}',
	'text'                  => 'nowhere',
	'truncated'             => 'a:2:{s:3:"lat";d:-47.1;s:3:"lng"',
	'latitude out of range' => 'a:2:{s:3:"lat";d:91.5;s:3:"lng";d:-130.1;}',
	'longitude missing'     => 'a:1:{s:3:"lat";d:-47.1;}',
);
$hejlocation_ids_broken = array();
foreach ( $hejlocation_broken as $hejlocation_name => $hejlocation_value ) {
	$hejlocation_meta = $hejlocation_base( array( 1 ) );
	unset( $hejlocation_meta['_hejlocation_exact'] );
	$hejlocation_id = $hejlocation_post( 'broken ' . $hejlocation_name, $hejlocation_meta );
	$hejlocation_raw( $hejlocation_id, '_hejlocation_exact', $hejlocation_value );
	$hejlocation_ids_broken[ $hejlocation_name ] = $hejlocation_id;
}
// Forms the repository reads and the map must keep.
$hejlocation_readable     = array(
	'floats'          => 'a:2:{s:3:"lat";d:-47.123456;s:3:"lng";d:-130.123456;}',
	'whole numbers'   => 'a:2:{s:3:"lat";i:-47;s:3:"lng";i:-130;}',
	'strings'         => 'a:2:{s:3:"lat";s:6:"-47.12";s:3:"lng";s:7:"-130.12";}',
	'small exponents' => 'a:2:{s:3:"lat";d:-1.0E-5;s:3:"lng";d:-130.1;}',
	'limits'          => 'a:2:{s:3:"lat";d:-90;s:3:"lng";d:180;}',
);
$hejlocation_ids_readable = array();
foreach ( $hejlocation_readable as $hejlocation_name => $hejlocation_value ) {
	$hejlocation_meta = $hejlocation_base( array( 1 ) );
	unset( $hejlocation_meta['_hejlocation_exact'] );
	$hejlocation_id = $hejlocation_post( 'readable ' . $hejlocation_name, $hejlocation_meta );
	$hejlocation_raw( $hejlocation_id, '_hejlocation_exact', $hejlocation_value );
	$hejlocation_ids_readable[ $hejlocation_name ] = $hejlocation_id;
}
$hejlocation_country = $hejlocation_post( 'broken country', $hejlocation_base( array( 1 ) ) );
$hejlocation_raw( $hejlocation_country, '_hejlocation_country', 'Atlantis' );
$hejlocation_ids_broken['malformed country'] = $hejlocation_country;

$hejlocation_points = ( new Points( $hejlocation_settings ) )->rows();
foreach ( $hejlocation_ids_broken + $hejlocation_ids_readable as $hejlocation_name => $hejlocation_id ) {
	$hejlocation_reads = null !== ( new Repository( $hejlocation_settings ) )->get( $hejlocation_id );
	$hejlocation_shown = array() !== $hejlocation_find( $hejlocation_points, $hejlocation_place( $hejlocation_id ) );
	$hejlocation_check( $hejlocation_reads === $hejlocation_shown && isset( $hejlocation_ids_readable[ $hejlocation_name ] ) === $hejlocation_reads, "$hejlocation_name: " . ( $hejlocation_reads ? 'on the map' : 'not on the map' ) . ', as in the repository' );
}

$hejlocation_shape = array( 'type', 'lat', 'lng', 'address', 'precision', 'country', 'count' );
foreach ( array(
	'filter' => $hejlocation_seen,
	'cache'  => (array) ( get_transient( Points::CACHE )['rows'] ?? array() ),
) as $hejlocation_name => $hejlocation_rows ) {
	$hejlocation_text = (string) wp_json_encode( $hejlocation_rows );
	$hejlocation_bad  = array_filter( $hejlocation_rows, static fn( array $row ): bool => array_keys( $row ) !== $hejlocation_shape );
	// 1234 and 123456 are the digits only the exact test coordinates have.
	$hejlocation_check( array() !== $hejlocation_rows && array() === $hejlocation_bad && ! str_contains( $hejlocation_text, '1234' ), "$hejlocation_name of the map: known fields and geo_* only, no exact coordinates" );
}

$hejlocation_id  = $hejlocation_post( 'renamed field', $hejlocation_base( array( 1 ) ) );
$hejlocation_was = array() !== $hejlocation_find( ( new Points( $hejlocation_settings ) )->rows(), $hejlocation_place( $hejlocation_id ) );
$hejlocation_mid = ( static function ( int $id ): int {
	global $wpdb;

	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = 'geo_public'", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The meta API does not return IDs.
} )( $hejlocation_id );
update_metadata_by_mid( 'post', $hejlocation_mid, '1', 'other_field' );
$hejlocation_check( $hejlocation_was && array() === $hejlocation_find( ( new Points( $hejlocation_settings ) )->rows(), $hejlocation_place( $hejlocation_id ) ), 'geo_public renamed to another field: gone from the map at once' );

WP_CLI::log( 'Update from an older version' );
$hejlocation_version = get_option( Plugin::VERSION_OPTION );
$hejlocation_fake    = array(
	'rev'  => Points::revision(),
	'rows' => array(),
);
set_transient( Points::CACHE, $hejlocation_fake, HOUR_IN_SECONDS );
set_transient( Renderer::CACHE_PREFIX . md5( 'test' ), array( 'svg' => 'old' ), HOUR_IN_SECONDS );
update_option( Plugin::VERSION_OPTION, '1.0.2' );
$hejlocation_before = Points::revision();
( new Plugin() )->update_version();
$hejlocation_check( Points::revision() > $hejlocation_before && false === get_transient( Points::CACHE ) && false === get_transient( Renderer::CACHE_PREFIX . md5( 'test' ) ), 'points and rendered maps are discarded' );
$hejlocation_before = Points::revision();
( new Points( $hejlocation_settings ) )->rows();
( new Plugin() )->update_version();
$hejlocation_check( Points::revision() === $hejlocation_before && Points::is_cached(), 'the second request keeps the new ones' );
delete_transient( Renderer::CACHE_PREFIX . md5( 'test' ) );
update_option( Plugin::VERSION_OPTION, $hejlocation_version );

$hejlocation_clean();
Points::invalidate();
Statistics::flush();

if ( $hejlocation_failed > 0 ) {
	WP_CLI::error( "$hejlocation_failed of $hejlocation_cases checks failed." );
}

WP_CLI::success( "All $hejlocation_cases checks passed." );
