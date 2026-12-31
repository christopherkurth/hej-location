<?php
/**
 * Builds current locations.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Current;

use HejChris\HejLocation\Location\Location;
use HejChris\HejLocation\Location\Name_Origin;
use HejChris\HejLocation\Location\Precision;
use HejChris\HejLocation\Places\Providers;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a location (input or post) into a Current_Location.
 *
 * Rounds to the storage precision of the source site and looks up the
 * place ID once, so every site can later name it in its own language. If
 * the place database can only name a region or country, the stored level
 * becomes that coarse (Place::limit()): precision follows the answer.
 */
final class Builder {

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private Store $store;

	/**
	 * Creates the builder.
	 *
	 * @param Store $store Store.
	 */
	public function __construct( Store $store ) {
		$this->store = $store;
	}

	/**
	 * From input by hand, the dashboard or WP-CLI; the event is now.
	 *
	 * @param Location       $location Validated input (Location_Input).
	 * @param Current_Source $source   Manual or device.
	 * @param int            $user_id  User who sets it.
	 * @return Current_Location
	 */
	public function from_input( Location $location, Current_Source $source, int $user_id ): Current_Location {
		$now = time();

		return $this->build( $location, $source, 0, 0, $now, $now, $user_id );
	}

	/**
	 * From the public location of a post on the current site.
	 *
	 * @param WP_Post  $post     Post.
	 * @param Location $location Its location.
	 * @return Current_Location
	 */
	public function from_post( WP_Post $post, Location $location ): Current_Location {
		return $this->build( $location, Current_Source::POST, $post->ID, get_current_blog_id(), Freshness::event_at( $post, $location ), time(), (int) $post->post_author );
	}

	/**
	 * Builds the state.
	 *
	 * @param Location       $location Location.
	 * @param Current_Source $source   Source.
	 * @param int            $post_id  Post ID or 0.
	 * @param int            $site_id  Site of the post or 0.
	 * @param int            $event_at Event time.
	 * @param int            $set_at   Write time.
	 * @param int            $user_id  User.
	 * @return Current_Location
	 */
	private function build( Location $location, Current_Source $source, int $post_id, int $site_id, int $event_at, int $set_at, int $user_id ): Current_Location {
		$storage   = $this->store->source_settings()->storage_precision();
		$precision = Precision::coarser( $location->precision, $storage );
		$provider  = Providers::active();

		// Language '' (standard names): only the ID is kept, names are looked
		// up per site and language when shown.
		$place   = $provider->reverse( $location->latitude, $location->longitude, '', $precision );
		$country = $location->country_code;

		if ( null !== $place ) {
			$precision = $place->limit( $precision );
			$country   = '' !== $place->country_code ? $place->country_code : $country;
		}

		$manual = Name_Origin::MANUAL === $location->name_origin && '' !== trim( $location->address );

		return new Current_Location(
			latitude: $storage->round( $location->latitude ),
			longitude: $storage->round( $location->longitude ),
			precision: $precision,
			provider: null !== $place ? $place->provider : $provider->id(),
			place_id: null !== $place ? $place->id : '',
			country_code: $country,
			name: $manual ? $location->address : '',
			name_origin: $manual ? Name_Origin::MANUAL : Name_Origin::AUTO,
			source: $source,
			post_id: $post_id,
			post_site_id: $site_id,
			event_at: $event_at,
			set_at: $set_at,
			set_by: max( 0, $user_id ),
		);
	}
}
