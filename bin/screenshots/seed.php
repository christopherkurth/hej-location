<?php
/**
 * Demo content for the WordPress.org screenshots.
 *
 * Run on the temporary screenshot site only:
 *     wp --url=<screenshot site> eval-file bin/screenshots/seed.php --use-include
 *
 * Invented posts with placeholder images at public places around the world, a few private ones,
 * two pages with a dot map and the current location in Lisbon. Every object it makes carries the
 * meta _hejlocation_screenshot_seed, so a second run first removes the previous one.
 *
 * Refuses to run anywhere but on a site whose path is /screenshots/ (or in the Playground, where the
 * whole install is throwaway).
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

use HejChris\HejLocation\Current\Builder;
use HejChris\HejLocation\Current\Current_Source;
use HejChris\HejLocation\Current\Store;
use HejChris\HejLocation\Location\Location;
use HejChris\HejLocation\Location\Name_Origin;
use HejChris\HejLocation\Location\Precision;
use HejChris\HejLocation\Location\Repository;
use HejChris\HejLocation\Location\Source;
use HejChris\HejLocation\Names\Recalculate_Job;
use HejChris\HejLocation\Places\Formatter;
use HejChris\HejLocation\Places\Place_Type;
use HejChris\HejLocation\Places\Providers;
use HejChris\HejLocation\Settings\Settings;

if ( ! class_exists( 'WP_CLI' ) ) {
	exit;
}

$hejlocation_seed_playground = defined( 'HEJLOCATION_SCREENSHOTS_PLAYGROUND' );
$hejlocation_seed_path       = is_multisite() ? get_site()->path : '/';

if ( ! $hejlocation_seed_playground && '/screenshots/' !== $hejlocation_seed_path ) {
	WP_CLI::error( 'The seed runs only on the temporary site /screenshots/ (or in the Playground).' );
}

if ( ! class_exists( Repository::class ) ) {
	WP_CLI::error( 'HEJ Location is not active on this site.' );
}

const HEJLOCATION_SEED_META = '_hejlocation_screenshot_seed';

// Belt and braces for this process: no mail and no outgoing HTTP even without the guard.
add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );
add_filter(
	'pre_http_request',
	static function () {
		return new WP_Error( 'hejlocation_seed', 'No external requests while seeding.' );
	},
	PHP_INT_MAX
);
remove_action( 'do_pings', 'do_all_pings' );

// Site options: invisible to search engines, no pings, English.
update_option( 'blog_public', '0' );
update_option( 'default_pingback_flag', '0' );
update_option( 'default_ping_status', 'closed' );
update_option( 'default_comment_status', 'closed' );
update_option( 'ping_sites', '' );
update_option( 'WPLANG', '' );
update_option( 'blogname', 'Field Notes' );
update_option( 'blogdescription', 'Photos and notes from the road' );
update_option( 'permalink_structure', '/%postname%/' );
update_option( 'show_on_front', 'posts' );
// The new site inherits the network's German defaults.
update_option( 'date_format', 'F j, Y' );
update_option( 'time_format', 'g:i a' );
update_option( 'start_of_week', '1' );
wp_update_term(
	(int) get_option( 'default_category' ),
	'category',
	array(
		'name' => 'Travel',
		'slug' => 'travel',
	)
);

// Remove a previous run.
$hejlocation_seed_old = get_posts(
	array(
		'post_type'      => array( 'post', 'page', 'attachment' ),
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'meta_key'       => HEJLOCATION_SEED_META, // phpcs:ignore WordPress.DB.SlowDBQuery -- Dev script, a few dozen posts.
	)
);
foreach ( $hejlocation_seed_old as $hejlocation_seed_id ) {
	if ( 'attachment' === get_post_type( $hejlocation_seed_id ) ) {
		wp_delete_attachment( $hejlocation_seed_id, true );
	} else {
		wp_delete_post( $hejlocation_seed_id, true );
	}
}
// The default "Hello world!" and "Sample Page".
foreach ( array( 1, 2 ) as $hejlocation_seed_id ) {
	if ( null !== get_post( $hejlocation_seed_id ) && '' === get_post_meta( $hejlocation_seed_id, HEJLOCATION_SEED_META, true ) ) {
		wp_delete_post( $hejlocation_seed_id, true );
	}
}

// Plugin settings through the plugin's own sanitizer (complete input, no _tab).
update_option(
	Settings::OPTION,
	array(
		'post_types'          => array( 'post' ),
		'storage_precision'   => 'exact',
		'output_precision'    => 'locality',
		'name_format'         => 'locality_country',
		'schema'              => true,
		'glance'              => true,
		'delete_data'         => false,
		'current_enabled'     => true,
		'current_source_site' => 0,
		'current_precision'   => 'locality',
		'current_ttl'         => 24,
		'current_stale_mode'  => 'last',
	)
);

/*
 * Posts: query, country, title, precision, public, days ago, small offset from the place (exact
 * coordinates are never shown, but they should not sit on the city's centre point either).
 */
$hejlocation_seed_posts = array(
	array( 'Lisbon', 'PT', 'Tram 28 at golden hour', 'locality', true, 2 ),
	array( 'Porto', 'PT', 'Port cellars along the Douro', 'locality', true, 9 ),
	array( 'Kyoto', 'JP', 'Moss gardens in the rain', 'locality', true, 16 ),
	array( 'Tokyo', 'JP', 'A night walk through Shimokitazawa', 'locality', true, 19 ),
	array( 'Reykjavik', 'IS', 'First snow on Esja', 'locality', true, 27 ),
	array( 'Cape Town', 'ZA', 'Table Mountain before breakfast', 'locality', true, 35 ),
	array( 'Vancouver', 'CA', 'Cycling the seawall', 'locality', true, 41 ),
	array( 'Buenos Aires', 'AR', 'Sunday tango in San Telmo', 'locality', true, 48 ),
	array( 'Berlin', 'DE', 'Flea market at Mauerpark', 'locality', true, 55 ),
	array( 'Berlin', 'DE', 'A lake day at Schlachtensee', 'locality', true, 62 ),
	array( 'Berlin', 'DE', 'Coffee and records in Kreuzberg', 'locality', true, 70 ),
	array( 'Paris', 'FR', 'Morning at Canal Saint-Martin', 'locality', true, 77 ),
	array( 'Rome', 'IT', 'Espresso standing up', 'locality', true, 84 ),
	array( 'Barcelona', 'ES', 'Tiles of the Eixample', 'locality', true, 90 ),
	array( 'Amsterdam', 'NL', 'Canal houses in the fog', 'locality', true, 97 ),
	array( 'Vienna', 'AT', 'Cake at a coffee house', 'locality', true, 103 ),
	array( 'Copenhagen', 'DK', 'Harbour bath in October', 'locality', true, 110 ),
	array( 'Istanbul', 'TR', 'Ferry across the Bosphorus', 'locality', true, 118 ),
	array( 'Marrakesh', 'MA', 'Spice stalls in the medina', 'locality', true, 126 ),
	array( 'New York City', 'US', 'Bagels and the High Line', 'locality', true, 133 ),
	array( 'Mexico City', 'MX', 'Tacos al pastor at midnight', 'locality', true, 141 ),
	array( 'Sydney', 'AU', 'Coastal walk from Bondi', 'locality', true, 150 ),
	array( 'Singapore', 'SG', 'Hawker centre favourites', 'locality', true, 158 ),
	array( 'Hanoi', 'VN', 'Egg coffee in the Old Quarter', 'locality', true, 166 ),
	array( 'Inverness', 'GB', 'Road trip through the Highlands', 'region', true, 174 ),
	array( 'Tromso', 'NO', 'Somewhere under the northern lights', 'country', true, 182 ),
	// Private: only editors see them (dashed ring on the admin map).
	array( 'Munich', 'DE', 'Notes from a quiet week', 'locality', false, 5 ),
	array( 'Krakow', 'PL', 'Draft thoughts on slow travel', 'locality', false, 23 ),
	array( 'Seoul', 'KR', 'A day of small errands', 'locality', false, 45 ),
);

$hejlocation_seed_text = array(
	'The light was better than the forecast promised, so I stayed out longer than planned.',
	'Small streets, good coffee and nobody in a hurry. A place to come back to.',
	'Most of the day was spent walking without a plan, which turned out to be the plan.',
	'A short stop that became a long one. Notes and a few photos below.',
);

/**
 * Makes a placeholder image (gradient, place name) and attaches it.
 *
 * @param string $label  Text on the image.
 * @param int    $index  Running number, picks the colours.
 * @param int    $post_id Post ID.
 * @return int Attachment ID, 0 on failure.
 */
function hejlocation_seed_image( string $label, int $index, int $post_id ): int {
	$palette           = array(
		array( 0x1f4e79, 0x5aa9e6 ),
		array( 0x7a2e3a, 0xf0a27a ),
		array( 0x23423a, 0x8cc7a1 ),
		array( 0x3d2c5c, 0xb6a1e0 ),
		array( 0x5c4a1f, 0xf2cf7a ),
		array( 0x1e3a3a, 0x6fd0c9 ),
	);
	list( $from, $to ) = $palette[ $index % count( $palette ) ];

	$width  = 1200;
	$height = 800;
	$image  = imagecreatetruecolor( $width, $height );

	if ( false === $image ) {
		return 0;
	}

	for ( $y = 0; $y < $height; $y++ ) {
		$t = $y / ( $height - 1 );
		$r = (int) round( ( ( $from >> 16 ) & 255 ) * ( 1 - $t ) + ( ( $to >> 16 ) & 255 ) * $t );
		$g = (int) round( ( ( $from >> 8 ) & 255 ) * ( 1 - $t ) + ( ( $to >> 8 ) & 255 ) * $t );
		$b = (int) round( ( $from & 255 ) * ( 1 - $t ) + ( $to & 255 ) * $t );
		imageline( $image, 0, $y, $width, $y, (int) imagecolorallocate( $image, $r, $g, $b ) );
	}

	$white = (int) imagecolorallocatealpha( $image, 255, 255, 255, 20 );
	$font  = '/System/Library/Fonts/Supplemental/Arial Bold.ttf';

	if ( is_readable( $font ) ) {
		$box = imagettfbbox( 64, 0, $font, $label );
		$x   = false === $box ? 80 : (int) ( ( $width - ( $box[2] - $box[0] ) ) / 2 );
		imagettftext( $image, 64, 0, $x, (int) ( $height / 2 + 24 ), $white, $font, $label );
	} else {
		imagestring( $image, 5, 80, (int) ( $height / 2 ), $label, $white );
	}

	$upload = wp_upload_dir();
	$file   = trailingslashit( $upload['path'] ) . 'placeholder-' . sanitize_title( $label ) . '-' . $index . '.jpg';
	imagejpeg( $image, $file, 82 );

	$id = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/jpeg',
			'post_title'     => $label,
			'post_status'    => 'inherit',
		),
		$file,
		$post_id
	);

	if ( ! is_int( $id ) || 0 === $id ) {
		return 0;
	}

	require_once ABSPATH . 'wp-admin/includes/image.php';
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	update_post_meta( $id, HEJLOCATION_SEED_META, '1' );

	return $id;
}

$hejlocation_seed_repo      = new Repository();
$hejlocation_seed_formatter = new Formatter();
$hejlocation_seed_provider  = Providers::active();
$hejlocation_seed_lisbon    = null;

foreach ( $hejlocation_seed_posts as $hejlocation_seed_i => $hejlocation_seed_row ) {
	list( $hejlocation_seed_query, $hejlocation_seed_cc, $hejlocation_seed_title, $hejlocation_seed_precision, $hejlocation_seed_public, $hejlocation_seed_days ) = $hejlocation_seed_row;

	// The first town of the expected country ("Lisbon" also finds the district).
	$hejlocation_seed_place = null;
	foreach ( $hejlocation_seed_provider->search( $hejlocation_seed_query, 'en', 10 ) as $hejlocation_seed_candidate ) {
		if ( $hejlocation_seed_cc === $hejlocation_seed_candidate->country_code && Place_Type::LOCALITY === $hejlocation_seed_candidate->type ) {
			$hejlocation_seed_place = $hejlocation_seed_candidate;
			break;
		}
	}

	if ( null === $hejlocation_seed_place ) {
		WP_CLI::warning( "No place for {$hejlocation_seed_query} ({$hejlocation_seed_cc}), skipped." );
		continue;
	}

	$hejlocation_seed_date = gmdate( 'Y-m-d H:i:s', time() - $hejlocation_seed_days * DAY_IN_SECONDS - ( $hejlocation_seed_i * 3517 ) % 36000 );
	$hejlocation_seed_body = $hejlocation_seed_text[ $hejlocation_seed_i % count( $hejlocation_seed_text ) ];

	$hejlocation_seed_post = wp_insert_post(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'post_title'     => $hejlocation_seed_title,
			'post_content'   => "<!-- wp:paragraph -->\n<p>{$hejlocation_seed_body}</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:hej-location/post-location /-->",
			'post_date_gmt'  => $hejlocation_seed_date,
			'post_date'      => get_date_from_gmt( $hejlocation_seed_date ),
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
			'meta_input'     => array( HEJLOCATION_SEED_META => '1' ),
		),
		true
	);

	if ( is_wp_error( $hejlocation_seed_post ) ) {
		WP_CLI::warning( $hejlocation_seed_post->get_error_message() );
		continue;
	}

	$hejlocation_seed_image = hejlocation_seed_image( $hejlocation_seed_place->name, $hejlocation_seed_i, $hejlocation_seed_post );
	if ( $hejlocation_seed_image > 0 ) {
		set_post_thumbnail( $hejlocation_seed_post, $hejlocation_seed_image );
	}

	// Berlin three times, a little apart, so the names show different districts; the rest sits on
	// the town itself and gets its name.
	$hejlocation_seed_shift = 'Berlin' === $hejlocation_seed_query ? 1 : 0;
	$hejlocation_seed_lat   = $hejlocation_seed_place->latitude + $hejlocation_seed_shift * ( ( $hejlocation_seed_i * 37 ) % 21 - 10 ) / 1000;
	$hejlocation_seed_lng   = $hejlocation_seed_place->longitude + $hejlocation_seed_shift * ( ( $hejlocation_seed_i * 53 ) % 21 - 10 ) / 1000;
	$hejlocation_seed_pre   = Precision::from( $hejlocation_seed_precision );

	// The name as the plugin makes it: reverse search at the output precision.
	$hejlocation_seed_named = $hejlocation_seed_provider->reverse( $hejlocation_seed_lat, $hejlocation_seed_lng, 'en', $hejlocation_seed_pre ) ?? $hejlocation_seed_place;

	$hejlocation_seed_location = new Location(
		latitude: $hejlocation_seed_lat,
		longitude: $hejlocation_seed_lng,
		address: $hejlocation_seed_formatter->format( $hejlocation_seed_named ),
		country_code: $hejlocation_seed_named->country_code,
		precision: Precision::coarser( $hejlocation_seed_pre, $hejlocation_seed_named->limit( $hejlocation_seed_pre ) ),
		name_origin: Name_Origin::AUTO,
		source: 0 === $hejlocation_seed_i % 3 ? Source::PHOTO : Source::MANUAL,
		is_public: $hejlocation_seed_public,
		captured_at: strtotime( $hejlocation_seed_date . ' UTC' ),
	);

	// Older posts must not take over the current location set below.
	$hejlocation_seed_repo->set_use_current( $hejlocation_seed_post, '0' );
	$hejlocation_seed_repo->save( $hejlocation_seed_post, $hejlocation_seed_location );

	if ( 'Lisbon' === $hejlocation_seed_query ) {
		$hejlocation_seed_lisbon = $hejlocation_seed_location;
	}

	WP_CLI::log( sprintf( '%-38s %s%s', $hejlocation_seed_title, $hejlocation_seed_location->address, $hejlocation_seed_public ? '' : ' (private)' ) );
}

// Two posts without a location, so the list filter has something to filter.
foreach ( array( 'Packing light, one more time', 'Books for the next long train ride' ) as $hejlocation_seed_i => $hejlocation_seed_title ) {
	wp_insert_post(
		array(
			'post_type'     => 'post',
			'post_status'   => 'publish',
			'post_title'    => $hejlocation_seed_title,
			'post_content'  => "<!-- wp:paragraph -->\n<p>A short note without a place.</p>\n<!-- /wp:paragraph -->",
			'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - ( 12 + 20 * $hejlocation_seed_i ) * DAY_IN_SECONDS ),
			'meta_input'    => array( HEJLOCATION_SEED_META => '1' ),
		)
	);
}

// Pages with the dot map.
$hejlocation_seed_pages = array(
	'map'    => array( 'Map', '{"legend":true,"borders":true,"showCurrent":true,"align":"wide"}' ),
	'europe' => array( 'Europe', '{"regionType":"continent","continent":"EU","legend":true,"borders":true,"showCurrent":true}' ),
);
foreach ( $hejlocation_seed_pages as $hejlocation_seed_slug => $hejlocation_seed_page ) {
	wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_name'    => $hejlocation_seed_slug,
			'post_title'   => $hejlocation_seed_page[0],
			'post_content' => "<!-- wp:hej-location/map {$hejlocation_seed_page[1]} /-->",
			'meta_input'   => array( HEJLOCATION_SEED_META => '1' ),
		)
	);
}

// Current location: Lisbon, set now, at locality level.
if ( null !== $hejlocation_seed_lisbon ) {
	$hejlocation_seed_store = new Store();
	if ( $hejlocation_seed_store->is_active() ) {
		$hejlocation_seed_store->set( ( new Builder( $hejlocation_seed_store ) )->from_input( $hejlocation_seed_lisbon, Current_Source::MANUAL, get_current_user_id() ) );
		WP_CLI::log( 'Current location: Lisbon' );
	} else {
		WP_CLI::warning( 'Current location is not active.' );
	}
}

// The names above come straight from the current place database: nothing to recalculate.
update_option( Recalculate_Job::DONE_OPTION, time() );

flush_rewrite_rules( false );

WP_CLI::success( 'Seeded.' );
