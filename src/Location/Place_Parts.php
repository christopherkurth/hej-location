<?php
/**
 * Parts of a post's place name.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Location;

use HejChris\HejLocation\Database\Status;
use HejChris\HejLocation\Meta\Meta_Registry;
use HejChris\HejLocation\Places\Language;
use HejChris\HejLocation\Places\Place;
use HejChris\HejLocation\Places\Place_Type;
use HejChris\HejLocation\Places\Providers;
use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Place, region and country of a post location, at its output precision.
 *
 * The stored geo_address is one finished string, so other formats and
 * single parts need the place itself. It is looked up exactly like the automatic name:
 * reverse search on the stored coordinates (_hejlocation_exact) at the
 * output precision, limited by Place::limit(). The rounded geo_* would be
 * wrong near small places: rounding to about 1 km can land in the next
 * village, and the parts would contradict the name. The exact coordinates
 * never leave this class; only names no finer than the output precision do.
 *
 * Cache: post meta _hejlocation_parts = { key, … } with one entry; a
 * different key (coordinates, precision, language, provider, data) is
 * overwritten, never added.
 *
 * @phpstan-type Stored array{key: string, provider: string, id: string, type: string, name: string, region: string, country: string, country_code: string, level: string}
 * @phpstan-type Parts array{place: string, region: string, country: string, country_code: string}
 */
final class Place_Parts {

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
	 * Creates the resolver.
	 *
	 * @param Settings|null   $settings   Settings; a new instance if omitted.
	 * @param Repository|null $repository Repository; a new instance if omitted.
	 */
	public function __construct( ?Settings $settings = null, ?Repository $repository = null ) {
		$this->settings   = $settings ?? new Settings();
		$this->repository = $repository ?? new Repository( $this->settings );
	}

	/**
	 * Registers the hooks: fill the cache when a location or name changes,
	 * so the front end rarely has to write.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'hejlocation_location_saved', array( $this, 'on_change' ), 20 );
		add_action( 'hejlocation_name_updated', array( $this, 'on_change' ), 20 );
	}

	/**
	 * Brings the cache of a post up to date.
	 *
	 * A lookup happens only when the key changed (coordinates, precision,
	 * language, data): after the name job stored the parts from its own
	 * answer, name_updated finds them valid and asks nothing again.
	 *
	 * @param mixed $post_id Post ID.
	 * @return void
	 */
	public function on_change( $post_id ): void {
		if ( is_numeric( $post_id ) && (int) $post_id > 0 ) {
			$this->stored( (int) $post_id );
		}
	}

	/**
	 * Public parts of a post's place, empty strings where unknown or finer
	 * than the output precision.
	 *
	 * The caller decides about visibility (geo_public); this class only
	 * names the place.
	 *
	 * @param int $post_id Post ID.
	 * @return Parts|null Null without a location or without an answer of the place database.
	 */
	public function get( int $post_id ): ?array {
		$stored = $this->stored( $post_id );

		return null === $stored ? null : self::parts( $stored );
	}

	/**
	 * The place as a Place object at its output precision, for formatting.
	 *
	 * @param int $post_id Post ID.
	 * @return Place|null
	 */
	public function place( int $post_id ): ?Place {
		$stored = $this->stored( $post_id );

		if ( null === $stored ) {
			return null;
		}

		$type = Place_Type::tryFrom( $stored['type'] ) ?? Place_Type::COUNTRY;

		// Coordinates of the place are not kept; the formatter does not need them.
		return new Place( $stored['provider'], $stored['id'], $stored['name'], $stored['region'], $stored['country'], $stored['country_code'], 0.0, 0.0, $type );
	}

	/**
	 * Looks the place up again and stores it.
	 *
	 * @param int $post_id Post ID.
	 * @return Stored|null
	 */
	public function refresh( int $post_id ): ?array {
		$location = $this->repository->get( $post_id );

		if ( null === $location ) {
			delete_post_meta( $post_id, Meta_Registry::PARTS );

			return null;
		}

		$lang     = Language::current();
		$provider = Providers::active();
		$place    = $provider->reverse( $location->latitude, $location->longitude, $lang, $location->precision );

		if ( null === $place ) {
			delete_post_meta( $post_id, Meta_Registry::PARTS );

			return null;
		}

		return $this->store( $post_id, $location, $place );
	}

	/**
	 * Stores a place that was just looked up for a post (by the name job).
	 *
	 * @param int      $post_id  Post ID.
	 * @param Location $location Location as read from the repository.
	 * @param Place    $place    Reverse answer at the output precision.
	 * @return Stored
	 */
	public function store( int $post_id, Location $location, Place $place ): array {
		$provider = Providers::active();
		// As for the name: while only base data is loaded, a country answer
		// must not count as the level of the place for good.
		$level = $provider->is_limited() ? $location->precision : $place->limit( $location->precision );

		$stored = array(
			'key'          => $this->key( $location ),
			'provider'     => $place->provider,
			'id'           => $place->id,
			'type'         => $place->type->value,
			'name'         => $place->name,
			'region'       => $place->region,
			'country'      => $place->country,
			'country_code' => $place->country_code,
			'level'        => $level->value,
		);

		$current = get_post_meta( $post_id, Meta_Registry::PARTS, true );

		if ( $current !== $stored ) {
			update_post_meta( $post_id, Meta_Registry::PARTS, $stored );
		}

		return $stored;
	}

	/**
	 * The stored entry if it is still valid, else a fresh lookup.
	 *
	 * @param int $post_id Post ID.
	 * @return Stored|null
	 */
	private function stored( int $post_id ): ?array {
		$location = $this->repository->get( $post_id );

		if ( null === $location ) {
			return null;
		}

		$stored = get_post_meta( $post_id, Meta_Registry::PARTS, true );

		if ( is_array( $stored ) && ( $stored['key'] ?? null ) === $this->key( $location ) && self::is_valid( $stored ) ) {
			/**
			 * Checked by is_valid().
			 *
			 * @var Stored $stored
			 */
			return $stored;
		}

		return $this->refresh( $post_id );
	}

	/**
	 * Cache key of a location on this site.
	 *
	 * @param Location $location Location.
	 * @return string
	 */
	private function key( Location $location ): string {
		$status = Status::get();

		return md5(
			(string) wp_json_encode(
				array(
					$location->latitude,
					$location->longitude,
					$location->precision->value,
					Language::current(),
					Providers::active()->id(),
					null === $status ? '' : $status['dataset'] . '|' . $status['data_date'] . '|' . $status['imported_at'],
				)
			)
		);
	}

	/**
	 * Whether a stored entry has every field.
	 *
	 * @param array<mixed> $stored Stored value.
	 * @return bool
	 */
	private static function is_valid( array $stored ): bool {
		foreach ( array( 'provider', 'id', 'type', 'name', 'region', 'country', 'country_code', 'level' ) as $field ) {
			if ( ! isset( $stored[ $field ] ) || ! is_string( $stored[ $field ] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Public parts of a stored entry.
	 *
	 * A locality name only at locality or exact, a region from region on;
	 * the country always.
	 *
	 * @param array $stored Stored entry.
	 * @phpstan-param Stored $stored
	 * @return Parts
	 */
	private static function parts( array $stored ): array {
		$level = Precision::tryFrom( $stored['level'] ) ?? Precision::COUNTRY;
		$type  = Place_Type::tryFrom( $stored['type'] ) ?? Place_Type::COUNTRY;
		$parts = array(
			'place'        => '',
			'region'       => '',
			'country'      => '',
			'country_code' => strtoupper( $stored['country_code'] ),
		);

		switch ( $type ) {
			case Place_Type::LOCALITY:
				$parts['place']   = $level->rank() <= Precision::LOCALITY->rank() ? $stored['name'] : '';
				$parts['region']  = $level->rank() <= Precision::REGION->rank() ? $stored['region'] : '';
				$parts['country'] = $stored['country'];
				break;

			case Place_Type::REGION:
				$parts['region']  = $level->rank() <= Precision::REGION->rank() ? $stored['name'] : '';
				$parts['country'] = $stored['country'];
				break;

			default:
				$parts['country'] = $stored['name'];
		}

		return $parts;
	}
}
