<?php
/**
 * Current location value object.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Current;

use HejChris\HejLocation\Location\Location;
use HejChris\HejLocation\Location\Name_Origin;
use HejChris\HejLocation\Location\Precision;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * The last known location of a site, as stored in its option.
 *
 * Holds the exact coordinates (rounded to the storage precision of the site
 * that keeps it): they are for name lookups only and never leave the
 * server. Times are Unix seconds, UTC.
 */
final readonly class Current_Location {

	/**
	 * ISO 3166-1 alpha-2 code in upper case, or an empty string.
	 *
	 * @var string
	 */
	public string $country_code;

	/**
	 * Creates a current location.
	 *
	 * @param float          $latitude     Latitude, -90 to 90.
	 * @param float          $longitude    Longitude, -180 to 180.
	 * @param Precision      $precision    Level stored when it was set; output is never finer.
	 * @param string         $provider     Place provider ID, e.g. geonames.
	 * @param string         $place_id     Place ID at the stored level, empty if unknown.
	 * @param string         $country_code ISO 3166-1 alpha-2 code, empty allowed.
	 * @param string         $name         Name as typed (only with Name_Origin::MANUAL).
	 * @param Name_Origin    $name_origin  Whether the name is looked up or was typed.
	 * @param Current_Source $source       Where it comes from.
	 * @param int            $post_id      Source post (Current_Source::POST), else 0.
	 * @param int            $post_site_id Site of the source post, else 0.
	 * @param int            $event_at     When the author was there (decides "newest wins").
	 * @param int            $set_at       When it was stored.
	 * @param int            $set_by       User who set it, 0 for none (cron, WP-CLI).
	 * @param int            $revision     Counter, raised by the store on every write.
	 *
	 * @throws InvalidArgumentException If a coordinate or the country code is invalid.
	 */
	public function __construct(
		public float $latitude,
		public float $longitude,
		public Precision $precision,
		public string $provider = '',
		public string $place_id = '',
		string $country_code = '',
		public string $name = '',
		public Name_Origin $name_origin = Name_Origin::AUTO,
		public Current_Source $source = Current_Source::MANUAL,
		public int $post_id = 0,
		public int $post_site_id = 0,
		public int $event_at = 0,
		public int $set_at = 0,
		public int $set_by = 0,
		public int $revision = 0,
	) {
		// Same checks as a post location: one rule for valid coordinates.
		$location           = new Location( $latitude, $longitude, '', $country_code );
		$this->country_code = $location->country_code;
	}

	/**
	 * Whether it was taken from this post.
	 *
	 * @param int $site_id Site of the post.
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public function is_from_post( int $site_id, int $post_id ): bool {
		return Current_Source::POST === $this->source && $post_id > 0 && $this->post_id === $post_id && $this->post_site_id === $site_id;
	}

	/**
	 * A copy with another revision.
	 *
	 * @param int $revision Revision.
	 * @return Current_Location
	 */
	public function with_revision( int $revision ): Current_Location {
		return new self(
			$this->latitude,
			$this->longitude,
			$this->precision,
			$this->provider,
			$this->place_id,
			$this->country_code,
			$this->name,
			$this->name_origin,
			$this->source,
			$this->post_id,
			$this->post_site_id,
			$this->event_at,
			$this->set_at,
			$this->set_by,
			$revision
		);
	}

	/**
	 * A copy with another event time (tests and migrations).
	 *
	 * @param int $event_at Unix time.
	 * @return Current_Location
	 */
	public function with_event_at( int $event_at ): Current_Location {
		return new self(
			$this->latitude,
			$this->longitude,
			$this->precision,
			$this->provider,
			$this->place_id,
			$this->country_code,
			$this->name,
			$this->name_origin,
			$this->source,
			$this->post_id,
			$this->post_site_id,
			$event_at,
			$this->set_at,
			$this->set_by,
			$this->revision
		);
	}

	/**
	 * Array for the option. Contains the exact coordinates: never output it.
	 *
	 * @return array<string, int|float|string>
	 */
	public function to_array(): array {
		return array(
			'lat'          => $this->latitude,
			'lng'          => $this->longitude,
			'precision'    => $this->precision->value,
			'provider'     => $this->provider,
			'place_id'     => $this->place_id,
			'country_code' => $this->country_code,
			'name'         => $this->name,
			'name_origin'  => $this->name_origin->value,
			'source'       => $this->source->value,
			'post_id'      => $this->post_id,
			'site_id'      => $this->post_site_id,
			'event_at'     => $this->event_at,
			'set_at'       => $this->set_at,
			'set_by'       => $this->set_by,
		);
	}

	/**
	 * Builds it from the option.
	 *
	 * Not typed: the option may have been changed by anyone.
	 *
	 * @param mixed $data   Stored array.
	 * @param int   $revision Revision kept next to it.
	 * @return Current_Location|null Null for missing or invalid data.
	 */
	public static function from_array( $data, int $revision = 0 ): ?Current_Location {
		if ( ! is_array( $data ) || ! isset( $data['lat'], $data['lng'] ) || ! is_numeric( $data['lat'] ) || ! is_numeric( $data['lng'] ) ) {
			return null;
		}

		$text = static fn( string $key ): string => isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? trim( (string) $data[ $key ] ) : '';
		$int  = static fn( string $key ): int => isset( $data[ $key ] ) && is_numeric( $data[ $key ] ) ? max( 0, (int) $data[ $key ] ) : 0;

		$precision = Precision::tryFrom( $text( 'precision' ) );
		$source    = Current_Source::tryFrom( $text( 'source' ) );

		if ( null === $precision || null === $source ) {
			return null;
		}

		try {
			return new self(
				latitude: (float) $data['lat'],
				longitude: (float) $data['lng'],
				precision: $precision,
				provider: sanitize_key( $text( 'provider' ) ),
				place_id: $text( 'place_id' ),
				country_code: $text( 'country_code' ),
				name: sanitize_text_field( $text( 'name' ) ),
				name_origin: Name_Origin::tryFrom( $text( 'name_origin' ) ) ?? Name_Origin::AUTO,
				source: $source,
				post_id: $int( 'post_id' ),
				post_site_id: $int( 'site_id' ),
				event_at: $int( 'event_at' ),
				set_at: $int( 'set_at' ),
				set_by: $int( 'set_by' ),
				revision: $revision,
			);
		} catch ( InvalidArgumentException ) {
			return null;
		}
	}
}
