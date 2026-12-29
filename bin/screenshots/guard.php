<?php
/**
 * Guard for the temporary screenshot site (Plan B on a multisite).
 *
 * Copied to wp-content/mu-plugins/ by bin/screenshots/run.sh for the duration of a run and removed
 * afterwards. Acts only on the site at the path /screenshots/, or in a WP-CLI process that defines
 * HEJ_LOCATION_SCREENSHOTS_GUARD (site creation, which runs in the main site's context).
 *
 * Nothing may leave the machine: no mail, no HTTP to other hosts, no pings, no search engine
 * visibility, and no network-activated plugins (SEOPress instant indexing, ActivityPub & co.).
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$hej_location_guard_site = is_multisite() && isset( $GLOBALS['current_blog'] ) && '/screenshots/' === $GLOBALS['current_blog']->path;

if ( ! $hej_location_guard_site && ! defined( 'HEJ_LOCATION_SCREENSHOTS_GUARD' ) ) {
	return;
}

// No mail at all, whoever the recipient is.
add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );

// HTTP only to this machine (loopback, cron spawn); everything else fails.
add_filter(
	'pre_http_request',
	static function ( $response, $args, $url ) {
		$host = is_string( $url ) ? (string) wp_parse_url( $url, PHP_URL_HOST ) : '';

		if ( in_array( $host, array( 'wpmu-ckx.local', 'localhost', '127.0.0.1' ), true ) ) {
			return $response;
		}

		return new WP_Error( 'hej_location_screenshots_guard', 'External requests are blocked on the screenshot site.' );
	},
	PHP_INT_MAX,
	3
);

// No pings, trackbacks or update services, and no XML-RPC.
remove_action( 'do_pings', 'do_all_pings' );
add_filter( 'xmlrpc_enabled', '__return_false' );
add_filter( 'pre_option_ping_sites', '__return_empty_string' );
add_filter( 'pre_option_default_pingback_flag', '__return_zero' );
add_filter(
	'pre_option_default_ping_status',
	static function (): string {
		return 'closed';
	}
);

if ( ! $hej_location_guard_site ) {
	return;
}

// Search engines stay away whatever the stored option says.
add_filter( 'pre_option_blog_public', '__return_zero' );

// The temporary admin of this site manages the place database, as on a single site: the screenshot of
// that tab shows its controls. Checked here, so the user gets no rights on the rest of the network.
add_filter(
	'user_has_cap',
	static function ( $allcaps ) {
		if ( is_array( $allcaps ) && ! empty( $allcaps['manage_options'] ) ) {
			$allcaps['manage_network_options'] = true;
		}

		return $allcaps;
	},
	PHP_INT_MAX
);

// Network-activated plugins (SEOPress with instant indexing, …) do not load on this site.
// mu-plugins load before network plugins, so this filter is in place when they are read.
add_filter( 'site_option_active_sitewide_plugins', '__return_empty_array', PHP_INT_MAX );
