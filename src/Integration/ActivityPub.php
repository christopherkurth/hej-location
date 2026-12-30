<?php
/**
 * Integration with the ActivityPub plugin.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Integration;

use HejChris\HejLocation\Location\Location;
use HejChris\HejLocation\Location\Public_Location;
use HejChris\HejLocation\Location\Visibility;
use HejChris\HejLocation\Meta\Meta_Registry;
use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Sets the "location" of federated posts (checked with ActivityPub 9.6.0).
 *
 * ActivityPub builds a Place from geo_* itself (Transformer\Post::
 * get_location()) and passes it through activitypub_post_location. Its rules
 * are looser than ours: a missing geo_public counts as public, coordinates
 * are sent at precision country, geo_address goes out unchecked. So, late
 * (after HEJ Microblog at 10), for the post types enabled in HEJ Location:
 *
 * - with a HEJ Location location: replaced by Public_Location's package,
 *   { type: Place, name, latitude, longitude }, coordinates only where the
 *   package has them; null if nothing is public,
 * - with foreign geo_* only (no _hejlocation_exact): ActivityPub's Place is
 *   kept only if geo_public is public (Visibility), the post is published without a
 *   password and its coordinates are valid and not 0/0; else null.
 *
 * Other post types stay untouched. Only metadata: the content is never
 * changed, and nothing here decides whether or when a post is sent.
 */
final class ActivityPub {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Public location.
	 *
	 * @var Public_Location
	 */
	private Public_Location $public_location;

	/**
	 * Creates the integration.
	 *
	 * @param Settings        $settings        Settings.
	 * @param Public_Location $public_location Public location.
	 */
	public function __construct( Settings $settings, Public_Location $public_location ) {
		$this->settings        = $settings;
		$this->public_location = $public_location;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'activitypub_post_location', array( $this, 'location' ), 20, 2 );
	}

	/**
	 * The Place of a post.
	 *
	 * Not typed: filter callback.
	 *
	 * @param mixed $place Place built by ActivityPub (or an earlier filter).
	 * @param mixed $post  Post.
	 * @return mixed
	 */
	public function location( $place, $post = null ) {
		if ( ! $post instanceof \WP_Post || ! $this->settings->is_enabled( $post->post_type ) ) {
			return $place;
		}

		if ( ! metadata_exists( 'post', $post->ID, Meta_Registry::EXACT ) ) {
			return $this->foreign( $place, $post );
		}

		$package = $this->public_location->for_post( $post->ID );

		if ( null === $package ) {
			return null;
		}

		$own = array( 'type' => 'Place' );

		if ( null !== $package['name'] ) {
			$own['name'] = $package['name'];
		}

		if ( null !== $package['latitude'] && null !== $package['longitude'] ) {
			$own['latitude']  = $package['latitude'];
			$own['longitude'] = $package['longitude'];
		}

		return count( $own ) > 1 ? $own : null;
	}

	/**
	 * ActivityPub's Place of a post with foreign Geodata, if it may go out.
	 *
	 * @param mixed    $place Place.
	 * @param \WP_Post $post  Post.
	 * @return mixed
	 */
	private function foreign( $place, \WP_Post $post ) {
		if ( ! is_array( $place ) || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return null;
		}

		// The same rule as for own locations: ActivityPub itself only refuses an explicit 0.
		if ( ! Visibility::is_public( $post->ID ) ) {
			return null;
		}

		$lat = Meta_Registry::coordinate( $place['latitude'] ?? null, 90.0 );
		$lng = Meta_Registry::coordinate( $place['longitude'] ?? null, 180.0 );

		if ( null === $lat || null === $lng || Location::is_null_island( $lat, $lng ) ) {
			return null;
		}

		return $place;
	}
}
