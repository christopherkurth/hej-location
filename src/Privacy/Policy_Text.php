<?php
/**
 * Suggested text for the privacy policy.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Privacy;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a suggestion to Settings → Privacy → Policy Guide.
 *
 * Only a suggestion: the site owner decides what goes into the policy. The
 * text is translated, so the guide shows it in the admin language.
 */
final class Policy_Text {

	/**
	 * Registers the hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'add' ) );
	}

	/**
	 * Adds the text.
	 *
	 * @return void
	 */
	public function add(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		wp_add_privacy_policy_content( 'HEJ Location', wp_kses_post( wpautop( self::text(), false ) ) );
	}

	/**
	 * The suggested text.
	 *
	 * @return string
	 */
	public static function text(): string {
		$paragraphs = array(
			'<strong class="privacy-policy-tutorial">' . __( 'Suggested text:', 'hej-location' ) . '</strong> '
				. __( 'Posts on this website can have a location. When an author adds one, its coordinates are stored with the post and used inside the website, for example to look up the place name.', 'hej-location' ),
			__( 'A location is only shown when the author marks it as public, and then only at the precision chosen for it: by default the town, or a coarser level such as the region or the country. Exact coordinates are only published if the precision "Exact" is chosen for a public location. For a public location, the place name and the coordinates at that precision appear on the post, on maps of this website, in its REST API, as structured data for search engines (Schema.org, microformats) and, if this website takes part in the Fediverse, in the copy of the post sent there (ActivityPub). Private locations are never published.', 'hej-location' ),
			__( 'With each location, this website stores which user last saved or changed it. This is used to check who may set the current location and is never published.', 'hej-location' ),
			__( 'Locations can be taken from the GPS data of uploaded photos. The original image files may keep this data; it is only read when an author chooses to use it.', 'hej-location' ),
			__( 'If the current location is switched on, this website shows where the author was last, at the level set in its settings and only for a limited period. It stores which user set it and when.', 'hej-location' ),
			__( 'Place names come from a local copy of GeoNames. When an administrator agrees to download the full place database, the server of this website connects once to download.geonames.org; GeoNames then receives the IP address of the server, not that of visitors. Maps are drawn on this server without any external service.', 'hej-location' ),
		);

		return implode( "\n\n", $paragraphs );
	}
}
