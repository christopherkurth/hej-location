<?php
/**
 * Location statistics of a site.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Stats;

use HejChris\Location\Location\Location;
use HejChris\Location\Location\Precision;
use HejChris\Location\Map\Map_Data;
use HejChris\Location\Map\Points;
use HejChris\Location\Meta\Meta_Registry;
use HejChris\Location\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Counts the published posts of the enabled post types and their locations,
 * public and private, for the admin only (tab Statistics, "At a Glance").
 *
 * One aggregation query per site, cached in one transient with the map
 * revision: Map\Invalidator raises it on every change a count depends on
 * (location meta, publishing, passwords, settings).
 *
 * Public means geo_public = 1 and no password, as everywhere that data
 * leaves the site. Coordinates are only the output coordinates (geo_*);
 * the exact ones are never read here.
 *
 * @phpstan-type Type_Counts array{total: int, located: int, public: int, private: int}
 * @phpstan-type Map_Row array{type: string, lat: float, lng: float, address: string, precision: string, country: string, count: int, private: int}
 * @phpstan-type Data array{types: array<string, Type_Counts>, countries: array{public: array<string, int>, private: array<string, int>}, places: array{public: array<string, int>, private: array<string, int>}, rows: array<int, Map_Row>}
 */
final class Statistics {

	/**
	 * Transient with { rev, data } (one per site, overwritten on change).
	 *
	 * @var string
	 */
	public const string CACHE = 'hej_location_stats';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Data of this request.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private static array $memo = array();

	/**
	 * Creates the statistics.
	 *
	 * @param Settings|null $settings Settings; a new instance if omitted.
	 */
	public function __construct( ?Settings $settings = null ) {
		$this->settings = $settings ?? new Settings();
	}

	/**
	 * All figures, from the cache if it is still current.
	 *
	 * @return Data
	 */
	public function data(): array {
		$revision = Points::revision();
		$site     = get_current_blog_id();

		if ( isset( self::$memo[ $site ] ) && self::$memo[ $site ]['rev'] === $revision ) {
			/**
			 * Written below.
			 *
			 * @var Data $data
			 */
			$data = self::$memo[ $site ]['data'];

			return $data;
		}

		$cached = get_transient( self::CACHE );

		if ( is_array( $cached ) && ( $cached['rev'] ?? 0 ) === $revision && isset( $cached['data']['types'], $cached['data']['rows'] ) && is_array( $cached['data'] ) ) {
			/**
			 * Written by this class.
			 *
			 * @var Data $data
			 */
			$data = $cached['data'];
		} else {
			$data = $this->query();
			set_transient(
				self::CACHE,
				array(
					'rev'  => $revision,
					'data' => $data,
				),
				WEEK_IN_SECONDS
			);
		}

		self::$memo[ $site ] = array(
			'rev'  => $revision,
			'data' => $data,
		);

		return $data;
	}

	/**
	 * Posts with a location (public and private).
	 *
	 * @return int
	 */
	public function located(): int {
		return (int) array_sum( array_column( $this->data()['types'], 'located' ) );
	}

	/**
	 * Number of countries with at least one post (public and private).
	 *
	 * @return int
	 */
	public function country_count(): int {
		$countries = $this->data()['countries'];

		return count( $countries['public'] + $countries['private'] );
	}

	/**
	 * The first entries of a count list.
	 *
	 * @param array<string, int> $counts Counts by key, sorted.
	 * @param int                $limit  Entries.
	 * @return array<string, int>
	 */
	public static function top( array $counts, int $limit = 5 ): array {
		return array_slice( $counts, 0, $limit, true );
	}

	/**
	 * Forgets the cached figures.
	 *
	 * @return void
	 */
	public static function flush(): void {
		self::$memo = array();
		delete_transient( self::CACHE );
	}

	/**
	 * Reads and aggregates.
	 *
	 * @return Data
	 */
	private function query(): array {
		global $wpdb;

		$data  = array(
			'types'     => array(),
			'countries' => array(
				'public'  => array(),
				'private' => array(),
			),
			'places'    => array(
				'public'  => array(),
				'private' => array(),
			),
			'rows'      => array(),
		);
		$types = $this->settings->enabled_post_types();

		if ( array() === $types ) {
			return $data;
		}

		foreach ( $types as $type ) {
			$data['types'][ $type ] = array(
				'total'   => 0,
				'located' => 0,
				'public'  => 0,
				'private' => 0,
			);
		}

		$placeholders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );

		// One query for everything: posts without a location group into one
		// row per type (their meta joins stay empty through the marker
		// condition). "Public" needs a geo_public 1 and no other value, so a
		// conflicting duplicate counts as private, the restrictive reading.
		// COUNT DISTINCT, because a duplicated meta row must not count a post twice.
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from $wpdb and $placeholders (one %s per post type, filled by the spread arguments) only.
		$results = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in the transient hej_location_stats.
			$wpdb->prepare(
				"SELECT p.post_type AS type,
					IF( marker.meta_id IS NULL, 0, 1 ) AS located,
					IF( pub.meta_id IS NOT NULL AND nopub.meta_id IS NULL AND p.post_password = '', 1, 0 ) AS public,
					COALESCE( lat.meta_value, '' ) AS lat,
					COALESCE( lng.meta_value, '' ) AS lng,
					COALESCE( address.meta_value, '' ) AS address,
					COALESCE( prec.meta_value, '' ) AS prec,
					COALESCE( country.meta_value, '' ) AS country,
					COUNT( DISTINCT p.ID ) AS posts
				FROM {$wpdb->posts} AS p
				LEFT JOIN {$wpdb->postmeta} AS marker ON marker.post_id = p.ID AND marker.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} AS pub ON pub.post_id = p.ID AND marker.meta_id IS NOT NULL AND pub.meta_key = %s AND pub.meta_value = '1'
				LEFT JOIN {$wpdb->postmeta} AS nopub ON nopub.post_id = p.ID AND marker.meta_id IS NOT NULL AND nopub.meta_key = %s AND nopub.meta_value <> '1'
				LEFT JOIN {$wpdb->postmeta} AS lat ON lat.post_id = p.ID AND marker.meta_id IS NOT NULL AND lat.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} AS lng ON lng.post_id = p.ID AND marker.meta_id IS NOT NULL AND lng.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} AS address ON address.post_id = p.ID AND marker.meta_id IS NOT NULL AND address.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} AS prec ON prec.post_id = p.ID AND marker.meta_id IS NOT NULL AND prec.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} AS country ON country.post_id = p.ID AND marker.meta_id IS NOT NULL AND country.meta_key = %s
				WHERE p.post_status = 'publish' AND p.post_type IN ( {$placeholders} )
				GROUP BY type, located, public, lat, lng, address, prec, country",
				Meta_Registry::EXACT,
				Meta_Registry::GEO_PUBLIC,
				Meta_Registry::GEO_PUBLIC,
				Meta_Registry::GEO_LATITUDE,
				Meta_Registry::GEO_LONGITUDE,
				Meta_Registry::GEO_ADDRESS,
				Meta_Registry::PRECISION,
				Meta_Registry::COUNTRY,
				...$types
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$default = $this->settings->output_precision();
		$rows    = array();

		foreach ( is_array( $results ) ? $results : array() as $row ) {
			$type  = (string) $row['type'];
			$posts = (int) $row['posts'];

			if ( ! isset( $data['types'][ $type ] ) ) {
				continue;
			}

			$data['types'][ $type ]['total'] += $posts;

			if ( '1' !== (string) $row['located'] ) {
				continue;
			}

			$public     = '1' === (string) $row['public'];
			$visibility = $public ? 'public' : 'private';

			$data['types'][ $type ]['located']     += $posts;
			$data['types'][ $type ][ $visibility ] += $posts;

			$lat       = Meta_Registry::coordinate( $row['lat'], 90.0 );
			$lng       = Meta_Registry::coordinate( $row['lng'], 180.0 );
			$valid     = null !== $lat && null !== $lng && ! Location::is_null_island( $lat, $lng );
			$iso       = Meta_Registry::sanitize_country( (string) $row['country'] );
			$precision = ( Precision::tryFrom( (string) $row['prec'] ) ?? $default )->value;

			if ( '' === $iso && $valid ) {
				$country = Map_Data::country( Map_Data::country_at( $lat, $lng ) );
				$iso     = null === $country ? '' : $country['iso'];
			}

			if ( '' !== $iso ) {
				$data['countries'][ $visibility ][ $iso ] = ( $data['countries'][ $visibility ][ $iso ] ?? 0 ) + $posts;
			}

			// Places: below the country level only; the country lists cover the rest.
			$address = trim( (string) $row['address'] );
			if ( Precision::COUNTRY->value !== $precision && '' !== $address ) {
				$data['places'][ $visibility ][ $address ] = ( $data['places'][ $visibility ][ $address ] ?? 0 ) + $posts;
			}

			if ( ! $valid ) {
				continue;
			}

			// One map row per place, with its private share.
			$key = implode( '|', array( $type, $lat, $lng, $address, $precision, $iso ) );
			if ( ! isset( $rows[ $key ] ) ) {
				$rows[ $key ] = array(
					'type'      => $type,
					'lat'       => $lat,
					'lng'       => $lng,
					'address'   => $address,
					'precision' => $precision,
					'country'   => $iso,
					'count'     => 0,
					'private'   => 0,
				);
			}
			$rows[ $key ]['count'] += $posts;
			if ( ! $public ) {
				$rows[ $key ]['private'] += $posts;
			}
		}

		foreach ( array( 'countries', 'places' ) as $list ) {
			foreach ( array( 'public', 'private' ) as $visibility ) {
				// Most posts first, then by name. Keys untyped: PHP turns a
				// numeric name into an integer key.
				$counts = $data[ $list ][ $visibility ];
				uksort(
					$data[ $list ][ $visibility ],
					static fn( int|string $a, int|string $b ): int => array( $counts[ $b ], (string) $a ) <=> array( $counts[ $a ], (string) $b )
				);
			}
		}

		$data['rows'] = array_values( $rows );

		return $data;
	}
}
