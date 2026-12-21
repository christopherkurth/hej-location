<?php
/**
 * Location repository.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Location;

use HejChris\Location\Meta\Meta_Registry;
use HejChris\Location\Settings\Settings;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, writes and deletes the location of a post.
 *
 * The only place that knows how a Location maps to meta fields. Works only
 * for enabled post types; for any other post it does nothing and returns
 * null or false, so callers need no extra check.
 *
 * Precision rules:
 * - _hej_location_exact is rounded to the storage precision (setting).
 * - geo_* are rounded to the output precision of the post, which is never
 *   finer than the storage precision (the coarser level wins).
 */
final class Repository {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Creates the repository.
	 *
	 * @param Settings|null $settings Settings; a new instance if omitted.
	 */
	public function __construct( ?Settings $settings = null ) {
		$this->settings = $settings ?? new Settings();
	}

	/**
	 * Returns the location of a post.
	 *
	 * @param int $post_id Post ID.
	 * @return Location|null Null without a location, for disabled post types or invalid data.
	 */
	public function get( int $post_id ): ?Location {
		if ( ! $this->supports( $post_id ) ) {
			return null;
		}

		$exact = get_post_meta( $post_id, Meta_Registry::EXACT, true );

		if ( ! is_array( $exact ) || ! isset( $exact['lat'], $exact['lng'] ) ) {
			return null;
		}

		$precision   = Precision::tryFrom( (string) get_post_meta( $post_id, Meta_Registry::PRECISION, true ) ) ?? $this->settings->output_precision();
		$name_origin = Name_Origin::tryFrom( (string) get_post_meta( $post_id, Meta_Registry::NAME_ORIGIN, true ) ) ?? Name_Origin::MANUAL;
		$source      = Source::tryFrom( (string) get_post_meta( $post_id, Meta_Registry::SOURCE, true ) ) ?? Source::MANUAL;

		// Privacy first: only an explicit 1 makes a location public. A missing
		// or unreadable geo_public means private.
		$is_public = '1' === (string) get_post_meta( $post_id, Meta_Registry::GEO_PUBLIC, true );

		$captured_at = strtotime( (string) get_post_meta( $post_id, Meta_Registry::CAPTURED_AT, true ) );

		try {
			return new Location(
				latitude: (float) $exact['lat'],
				longitude: (float) $exact['lng'],
				address: (string) get_post_meta( $post_id, Meta_Registry::GEO_ADDRESS, true ),
				country_code: (string) get_post_meta( $post_id, Meta_Registry::COUNTRY, true ),
				precision: $precision,
				name_origin: $name_origin,
				source: $source,
				is_public: $is_public,
				captured_at: false === $captured_at ? null : $captured_at,
			);
		} catch ( InvalidArgumentException ) {
			// Stored data was changed outside this plugin. Treat it as no
			// location instead of breaking the page.
			return null;
		}
	}

	/**
	 * Saves the location of a post.
	 *
	 * @param int      $post_id  Post ID.
	 * @param Location $location Location.
	 * @return void
	 */
	public function save( int $post_id, Location $location ): void {
		if ( ! $this->supports( $post_id ) ) {
			return;
		}

		$storage = $this->settings->storage_precision();
		$output  = Precision::coarser( $location->precision, $storage );

		update_post_meta(
			$post_id,
			Meta_Registry::EXACT,
			array(
				'lat' => $storage->round( $location->latitude ),
				'lng' => $storage->round( $location->longitude ),
			)
		);
		update_post_meta( $post_id, Meta_Registry::GEO_LATITUDE, (string) $output->round( $location->latitude ) );
		update_post_meta( $post_id, Meta_Registry::GEO_LONGITUDE, (string) $output->round( $location->longitude ) );
		update_post_meta( $post_id, Meta_Registry::GEO_ADDRESS, $location->address );
		update_post_meta( $post_id, Meta_Registry::GEO_PUBLIC, $location->is_public ? 1 : 0 );
		update_post_meta( $post_id, Meta_Registry::COUNTRY, $location->country_code );
		update_post_meta( $post_id, Meta_Registry::PRECISION, $output->value );
		update_post_meta( $post_id, Meta_Registry::NAME_ORIGIN, $location->name_origin->value );
		update_post_meta( $post_id, Meta_Registry::SOURCE, $location->source->value );

		if ( null === $location->captured_at ) {
			delete_post_meta( $post_id, Meta_Registry::CAPTURED_AT );
		} else {
			update_post_meta( $post_id, Meta_Registry::CAPTURED_AT, gmdate( 'Y-m-d\TH:i:s\Z', $location->captured_at ) );
		}

		/**
		 * Fires after a location was saved.
		 *
		 * @since 0.1.0
		 *
		 * @param int      $post_id  Post ID.
		 * @param Location $location Location as passed to save(), before rounding.
		 */
		do_action( 'hej_location/location_saved', $post_id, $location );
	}

	/**
	 * Deletes the location of a post.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function delete( int $post_id ): void {
		if ( ! $this->supports( $post_id ) ) {
			return;
		}

		foreach ( Meta_Registry::all_keys() as $key ) {
			delete_post_meta( $post_id, $key );
		}

		/**
		 * Fires after a location was deleted.
		 *
		 * @since 0.1.0
		 *
		 * @param int $post_id Post ID.
		 */
		do_action( 'hej_location/location_deleted', $post_id );
	}

	/**
	 * Whether the location of a post may become the current location.
	 *
	 * @param int $post_id Post ID.
	 * @return string '' automatic, '1' yes, '0' no.
	 */
	public function use_current( int $post_id ): string {
		if ( ! $this->supports( $post_id ) || ! metadata_exists( 'post', $post_id, Meta_Registry::USE_CURRENT ) ) {
			return '';
		}

		return Meta_Registry::sanitize_use_current( get_post_meta( $post_id, Meta_Registry::USE_CURRENT, true ) );
	}

	/**
	 * Stores the choice whether the location may become the current location.
	 *
	 * Call it before save(): hej_location/location_saved then sees the new
	 * choice.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $value   '' automatic, '1' yes, '0' no; anything else is ignored.
	 * @return void
	 */
	public function set_use_current( int $post_id, string $value ): void {
		if ( ! $this->supports( $post_id ) || ! in_array( $value, array( '', '0', '1' ), true ) || $this->use_current( $post_id ) === $value ) {
			return;
		}

		if ( '' === $value ) {
			delete_post_meta( $post_id, Meta_Registry::USE_CURRENT );
		} else {
			update_post_meta( $post_id, Meta_Registry::USE_CURRENT, $value );
		}

		/**
		 * Fires after the choice "use as current location" of a post changed.
		 *
		 * @since 0.4.0
		 *
		 * @param int    $post_id Post ID.
		 * @param string $value   '' automatic, '1' yes, '0' no.
		 */
		do_action( 'hej_location/use_current_changed', $post_id, $value );
	}

	/**
	 * Whether a post has a location.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public function has_location( int $post_id ): bool {
		return $this->supports( $post_id ) && metadata_exists( 'post', $post_id, Meta_Registry::EXACT );
	}

	/**
	 * Whether the place name may be recalculated.
	 *
	 * @param int $post_id Post ID.
	 * @return bool True only for an automatic name.
	 */
	public function can_overwrite_name( int $post_id ): bool {
		$location = $this->get( $post_id );

		return null !== $location && Name_Origin::AUTO === $location->name_origin;
	}

	/**
	 * Replaces the automatic place name and country of a post.
	 *
	 * Leaves the exact coordinates and visibility alone. Does nothing for a
	 * name the author typed (see can_overwrite_name()).
	 *
	 * With $precision, the output precision becomes at least that coarse
	 * (never finer), and geo_latitude/geo_longitude are rounded again: a name
	 * that is only a region or country must not come with finer coordinates.
	 *
	 * @param int            $post_id      Post ID.
	 * @param string         $address      New place name.
	 * @param string         $country_code ISO 3166-1 alpha-2 code, empty allowed.
	 * @param Precision|null $precision    Coarsest precision the new name backs up.
	 * @return bool Whether the name was written.
	 */
	public function update_name( int $post_id, string $address, string $country_code, ?Precision $precision = null ): bool {
		$country_code = strtoupper( trim( $country_code ) );

		if ( ! $this->can_overwrite_name( $post_id ) || ( '' !== $country_code && 1 !== preg_match( '/^[A-Z]{2}$/', $country_code ) ) ) {
			return false;
		}

		update_post_meta( $post_id, Meta_Registry::GEO_ADDRESS, $address );
		update_post_meta( $post_id, Meta_Registry::COUNTRY, $country_code );

		$location = null === $precision ? null : $this->get( $post_id );

		if ( null !== $location && null !== $precision ) {
			$output = Precision::coarser( $location->precision, $precision );

			if ( $output !== $location->precision ) {
				update_post_meta( $post_id, Meta_Registry::PRECISION, $output->value );
				update_post_meta( $post_id, Meta_Registry::GEO_LATITUDE, (string) $output->round( $location->latitude ) );
				update_post_meta( $post_id, Meta_Registry::GEO_LONGITUDE, (string) $output->round( $location->longitude ) );
			}
		}

		/**
		 * Fires after an automatic place name was recalculated.
		 *
		 * @since 0.2.0
		 *
		 * @param int    $post_id      Post ID.
		 * @param string $address      New place name.
		 * @param string $country_code Country code.
		 */
		do_action( 'hej_location/name_updated', $post_id, $address, $country_code );

		return true;
	}

	/**
	 * Whether the post exists and its post type is enabled.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public function supports_post( int $post_id ): bool {
		return $this->supports( $post_id );
	}

	/**
	 * Whether the post exists and its post type is enabled.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private function supports( int $post_id ): bool {
		$post_type = $post_id > 0 ? get_post_type( $post_id ) : false;

		return is_string( $post_type ) && $this->settings->is_enabled( $post_type );
	}
}
