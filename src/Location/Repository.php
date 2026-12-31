<?php
/**
 * Location repository.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Location;

use HejChris\HejLocation\Meta\Meta_Registry;
use HejChris\HejLocation\Settings\Settings;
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
 * - _hejlocation_exact is rounded to the storage precision (setting).
 * - geo_* are rounded to the output precision of the post, which is never
 *   finer than the storage precision (the coarser level wins).
 */
final class Repository {

	/**
	 * Whether update_name() is writing, see is_updating_name().
	 *
	 * @var bool
	 */
	private static bool $updating_name = false;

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
				is_public: Visibility::is_public( $post_id ),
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

		$this->record_user( $post_id );

		/**
		 * Fires after a location was saved.
		 *
		 * @since 0.1.0
		 *
		 * @param int      $post_id  Post ID.
		 * @param Location $location Location as passed to save(), before rounding.
		 */
		do_action( 'hejlocation_location_saved', $post_id, $location );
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
		do_action( 'hejlocation_location_deleted', $post_id );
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
	 * Call it before save(): hejlocation_location_saved then sees the new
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

		$this->record_user( $post_id );

		/**
		 * Fires after the choice "use as current location" of a post changed.
		 *
		 * @since 0.4.0
		 *
		 * @param int    $post_id Post ID.
		 * @param string $value   '' automatic, '1' yes, '0' no.
		 */
		do_action( 'hejlocation_use_current_changed', $post_id, $value );
	}

	/**
	 * Records the logged-in user as the one who last decided about the location.
	 *
	 * Current\Post_Listener checks this user when cron publishes a scheduled
	 * post and nobody is logged in. Without a user (cron, WP-CLI) the record
	 * stays as it is: a background job must not erase who made the choice.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function record_user( int $post_id ): void {
		$user_id = get_current_user_id();

		if ( $user_id > 0 && $this->supports( $post_id ) ) {
			update_post_meta( $post_id, Meta_Registry::SET_BY, $user_id );
		}
	}

	/**
	 * Whether update_name() is writing right now.
	 *
	 * It computes the name from the stored location, so whoever started the
	 * job decided nothing about it.
	 *
	 * @return bool
	 */
	public static function is_updating_name(): bool {
		return self::$updating_name;
	}

	/**
	 * Users recorded by record_user().
	 *
	 * All rows, not only the first: with duplicated rows every user counts.
	 *
	 * @param int $post_id Post ID.
	 * @return int[] Empty for posts saved before 1.0.3 or without a user.
	 */
	public function recorded_users( int $post_id ): array {
		$values = get_metadata_raw( 'post', $post_id, Meta_Registry::SET_BY, false );

		return is_array( $values ) ? array_values( array_map( static fn( mixed $value ): int => is_numeric( $value ) ? (int) $value : 0, $values ) ) : array();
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

		self::$updating_name = true;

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

		self::$updating_name = false;

		/**
		 * Fires after an automatic place name was recalculated.
		 *
		 * @since 0.2.0
		 *
		 * @param int    $post_id      Post ID.
		 * @param string $address      New place name.
		 * @param string $country_code Country code.
		 */
		do_action( 'hejlocation_name_updated', $post_id, $address, $country_code );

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
