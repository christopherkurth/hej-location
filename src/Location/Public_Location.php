<?php
/**
 * The public location of a post, for every output that leaves the site.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Location;

use HejChris\HejLocation\Meta\Meta_Registry;
use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Decides what of a post's location is public and returns it as one package.
 *
 * The one source for REST (wp/v2 field hejlocation), microformats, Schema.org
 * and ActivityPub. None of them reads location meta itself, so the rules live
 * here only:
 *
 * - a HEJ Location location (_hejlocation_exact) on an enabled post type,
 *   geo_public = 1 (Visibility), status publish, no password; otherwise null,
 * - name and parts as in the block "Post location" (geo_address as stored or
 *   typed; parts from Place_Parts, never finer than the output precision),
 * - coordinates only at the output precision (geo_*), never from
 *   _hejlocation_exact; geo_* is exact only if the output precision "exact"
 *   was chosen. None at all at precision country.
 *
 * The password check reads post_password, not post_password_required(): the
 * latter depends on the visitor's cookie, and a federated or indexed copy
 * must not depend on who triggered it.
 *
 * Cached per request (static, so every instance shares it), cleared on every
 * change of a location. Only get_post_meta() is used, so lists read from the
 * meta cache WordPress primed for the query.
 *
 * @phpstan-type Package array{name: string|null, place: string|null, region: string|null, country: string|null, country_code: string|null, precision: string, latitude: float|null, longitude: float|null}
 */
final class Public_Location {

	/**
	 * Fields of the package, in output order.
	 *
	 * @var string[]
	 */
	public const array FIELDS = array( 'name', 'place', 'region', 'country', 'country_code', 'precision', 'latitude', 'longitude' );

	/**
	 * Packages of this request, keyed by "site:post".
	 *
	 * @var array<string, Package|null>
	 */
	private static array $cache = array();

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
	 * Place parts.
	 *
	 * @var Place_Parts
	 */
	private Place_Parts $parts;

	/**
	 * Creates the source.
	 *
	 * @param Settings|null    $settings Settings; a new instance if omitted.
	 * @param Place_Parts|null $parts    Place parts; a new instance if omitted.
	 */
	public function __construct( ?Settings $settings = null, ?Place_Parts $parts = null ) {
		$this->settings   = $settings ?? new Settings();
		$this->repository = new Repository( $this->settings );
		$this->parts      = $parts ?? new Place_Parts( $this->settings, $this->repository );
	}

	/**
	 * Registers the hooks that clear the cache.
	 *
	 * @return void
	 */
	public function register(): void {
		foreach ( array( 'hejlocation_location_saved', 'hejlocation_location_deleted', 'hejlocation_name_updated', 'save_post', 'clean_post_cache' ) as $hook ) {
			add_action( $hook, array( self::class, 'forget' ) );
		}
	}

	/**
	 * Drops the cached package of a post.
	 *
	 * Not typed: action callback.
	 *
	 * @param mixed $post_id Post ID.
	 * @return void
	 */
	public static function forget( $post_id ): void {
		if ( is_numeric( $post_id ) ) {
			unset( self::$cache[ get_current_blog_id() . ':' . (int) $post_id ] );
		}
	}

	/**
	 * Drops all cached packages (tests, site switches in long runs).
	 *
	 * @return void
	 */
	public static function flush(): void {
		self::$cache = array();
	}

	/**
	 * The public location of a post.
	 *
	 * @param int $post_id Post ID.
	 * @return Package|null Null if nothing about the location is public.
	 */
	public function for_post( int $post_id ): ?array {
		$key = get_current_blog_id() . ':' . $post_id;

		if ( ! array_key_exists( $key, self::$cache ) ) {
			self::$cache[ $key ] = $this->build( $post_id );
		}

		return self::$cache[ $key ];
	}

	/**
	 * Builds and filters the package.
	 *
	 * @param int $post_id Post ID.
	 * @return Package|null
	 */
	private function build( int $post_id ): ?array {
		$package = $this->unfiltered( $post_id );

		if ( null === $package ) {
			return null;
		}

		/**
		 * Filters the public location of a post.
		 *
		 * May only reduce: return null to publish nothing, or set fields to
		 * null. Any other change is discarded, so a filter can never add a
		 * finer coordinate or another place than the rules allow.
		 *
		 * @since 0.7.0
		 *
		 * @param array $package Package (name, place, region, country, country_code, precision, latitude, longitude).
		 * @param int   $post_id Post ID.
		 */
		$filtered = apply_filters( 'hejlocation_public_location', $package, $post_id );

		return self::reduce( $package, $filtered );
	}

	/**
	 * The package by the rules, before the filter.
	 *
	 * @param int $post_id Post ID.
	 * @return Package|null
	 */
	private function unfiltered( int $post_id ): ?array {
		$post = $post_id > 0 ? get_post( $post_id ) : null;

		// get_post_status() rather than the field: it resolves inherit and
		// is the documented place to filter the status.
		if ( null === $post || 'publish' !== get_post_status( $post ) || '' !== $post->post_password ) {
			return null;
		}

		$location = $this->repository->get( $post_id );

		if ( null === $location || ! $location->is_public ) {
			return null;
		}

		$parts     = $this->parts->get( $post_id );
		$latitude  = null;
		$longitude = null;

		// At country level a coordinate would still point at one spot of the
		// country, more than the level promises.
		if ( Precision::COUNTRY !== $location->precision ) {
			$latitude  = Meta_Registry::coordinate( get_post_meta( $post_id, Meta_Registry::GEO_LATITUDE, true ), 90.0 );
			$longitude = Meta_Registry::coordinate( get_post_meta( $post_id, Meta_Registry::GEO_LONGITUDE, true ), 180.0 );

			if ( null === $latitude || null === $longitude || Location::is_null_island( $latitude, $longitude ) ) {
				$latitude  = null;
				$longitude = null;
			}
		}

		$package = array(
			'name'         => self::text( $location->address ),
			'place'        => self::text( $parts['place'] ?? '' ),
			'region'       => self::text( $parts['region'] ?? '' ),
			'country'      => self::text( $parts['country'] ?? '' ),
			'country_code' => self::text( '' !== ( $parts['country_code'] ?? '' ) ? $parts['country_code'] : $location->country_code ),
			'precision'    => $location->precision->value,
			'latitude'     => $latitude,
			'longitude'    => $longitude,
		);

		return self::is_empty( $package ) ? null : $package;
	}

	/**
	 * Applies a filter result that may only reduce the package.
	 *
	 * @param array $package  Package by the rules.
	 * @param mixed $filtered Filter result.
	 * @phpstan-param Package $package
	 * @return Package|null
	 */
	private static function reduce( array $package, mixed $filtered ): ?array {
		if ( ! is_array( $filtered ) ) {
			// Null, false or anything unreadable: publish nothing.
			return null;
		}

		foreach ( self::FIELDS as $field ) {
			// Only an explicit null removes a field; a missing key or any
			// other value keeps the original. precision describes the rest
			// and stays.
			if ( 'precision' !== $field && array_key_exists( $field, $filtered ) && null === $filtered[ $field ] ) {
				$package[ $field ] = null;
			}
		}

		// Half a coordinate pair means nothing.
		if ( null === $package['latitude'] || null === $package['longitude'] ) {
			$package['latitude']  = null;
			$package['longitude'] = null;
		}

		return self::is_empty( $package ) ? null : $package;
	}

	/**
	 * Whether a package says nothing besides its precision.
	 *
	 * @param array $package Package.
	 * @phpstan-param Package $package
	 * @return bool
	 */
	private static function is_empty( array $package ): bool {
		foreach ( self::FIELDS as $field ) {
			if ( 'precision' !== $field && null !== $package[ $field ] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Trimmed text or null if empty.
	 *
	 * @param string $value Text.
	 * @return string|null
	 */
	private static function text( string $value ): ?string {
		$value = trim( $value );

		return '' === $value ? null : $value;
	}
}
