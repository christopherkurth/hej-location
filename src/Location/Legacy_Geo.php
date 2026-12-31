<?php
/**
 * Geodata written by other code.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Location;

use HejChris\HejLocation\Meta\Meta_Registry;
use HejChris\HejLocation\Places\Formatter;
use HejChris\HejLocation\Places\Language;
use HejChris\HejLocation\Places\Providers;
use HejChris\HejLocation\Settings\Settings;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Finds geo_* fields without a HEJ Location location and adopts them.
 *
 * Other code (HEJ Microblog, Simple Location) may have written Geodata
 * before HEJ Location was enabled. Such posts have geo_* but no
 * _hejlocation_exact. The rules here are the one definition used by the
 * editor (REST "legacy" block) and by "wp hej-location adopt":
 *
 * - coordinates are taken as exact (the storage precision still rounds them),
 * - source adopted,
 * - name origin auto if geo_address is empty, else manual (a typed name is kept),
 * - output precision: the default of the settings,
 * - public only if geo_public is 1; missing or contradicting rows mean private (Visibility).
 *
 * Coordinates 0/0 (Location::is_null_island()) are reported as invalid
 * and never adopted; their geo_* stay untouched.
 */
final class Legacy_Geo {

	/**
	 * Marker in find(): the coordinates are 0/0.
	 *
	 * @var string
	 */
	public const string NULL_ISLAND = 'null_island';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Repository.
	 *
	 * @var Repository
	 */
	private Repository $repository;

	/**
	 * Creates the helper.
	 *
	 * @param Settings|null   $settings   Settings; a new instance if omitted.
	 * @param Repository|null $repository Repository; a new instance if omitted.
	 */
	public function __construct( ?Settings $settings = null, ?Repository $repository = null ) {
		$this->settings   = $settings ?? new Settings();
		$this->repository = $repository ?? new Repository( $this->settings );
	}

	/**
	 * The foreign Geodata of a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array{lat: float, lng: float, address: string, public: bool, invalid: string}|null Null if the post has
	 *     a HEJ Location location or no readable coordinates. "invalid" is '' or 'null_island' (0/0, not adoptable).
	 */
	public function find( int $post_id ): ?array {
		if ( $post_id <= 0 || metadata_exists( 'post', $post_id, Meta_Registry::EXACT ) ) {
			return null;
		}

		$lat = Meta_Registry::coordinate( get_post_meta( $post_id, Meta_Registry::GEO_LATITUDE, true ), 90.0 );
		$lng = Meta_Registry::coordinate( get_post_meta( $post_id, Meta_Registry::GEO_LONGITUDE, true ), 180.0 );

		if ( null === $lat || null === $lng ) {
			return null;
		}

		return array(
			'lat'     => $lat,
			'lng'     => $lng,
			'address' => sanitize_text_field( (string) get_post_meta( $post_id, Meta_Registry::GEO_ADDRESS, true ) ),
			'public'  => Visibility::is_public( $post_id ),
			'invalid' => Location::is_null_island( $lat, $lng ) ? self::NULL_ISLAND : '',
		);
	}

	/**
	 * Location built from foreign Geodata by the rules above.
	 *
	 * @param array{lat: float, lng: float, address: string, public: bool, invalid: string} $legacy Result of find().
	 * @return Location|null Null if the data cannot form a location.
	 */
	public function to_location( array $legacy ): ?Location {
		if ( '' !== $legacy['invalid'] ) {
			return null;
		}

		try {
			return new Location(
				latitude: $legacy['lat'],
				longitude: $legacy['lng'],
				address: $legacy['address'],
				precision: $this->settings->output_precision(),
				name_origin: '' === $legacy['address'] ? Name_Origin::AUTO : Name_Origin::MANUAL,
				source: Source::ADOPTED,
				is_public: $legacy['public'],
			);
		} catch ( InvalidArgumentException ) {
			return null;
		}
	}

	/**
	 * Location to adopt for a post, with the country and, for an automatic
	 * name, the place name from the reverse search.
	 *
	 * The editor does the same in the browser; this is for WP-CLI.
	 *
	 * @param int $post_id Post ID.
	 * @return Location|null Null if there is nothing to adopt.
	 */
	public function prepare( int $post_id ): ?Location {
		$legacy   = $this->find( $post_id );
		$location = null === $legacy ? null : $this->to_location( $legacy );

		if ( null === $location || ! $this->repository->supports_post( $post_id ) ) {
			return null;
		}

		$place = Providers::active()->reverse( $location->latitude, $location->longitude, Language::current(), $location->precision );

		if ( null === $place ) {
			return $location;
		}

		return new Location(
			latitude: $location->latitude,
			longitude: $location->longitude,
			address: Name_Origin::AUTO === $location->name_origin ? ( new Formatter( $this->settings ) )->format( $place ) : $location->address,
			country_code: $place->country_code,
			// Only a region or country found: the precision follows the answer.
			// The coordinates stay as they are.
			precision: $place->limit( $location->precision ),
			name_origin: $location->name_origin,
			source: $location->source,
			is_public: $location->is_public,
		);
	}

	/**
	 * Adopts the foreign Geodata of a post.
	 *
	 * @param int $post_id Post ID.
	 * @return Location|null The saved location, null if there was nothing to adopt.
	 */
	public function adopt( int $post_id ): ?Location {
		$location = $this->prepare( $post_id );

		if ( null !== $location ) {
			$this->repository->save( $post_id, $location );
		}

		return $location;
	}
}
