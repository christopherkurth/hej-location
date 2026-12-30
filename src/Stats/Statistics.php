<?php
/**
 * Location statistics of a site.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Stats;

use HejChris\HejLocation\Location\Location;
use HejChris\HejLocation\Location\Precision;
use HejChris\HejLocation\Location\Visibility;
use HejChris\HejLocation\Map\Map_Data;
use HejChris\HejLocation\Map\Points;
use HejChris\HejLocation\Meta\Meta_Registry;
use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Counts the published posts of the enabled post types and their locations,
 * public and private, for the admin only (tab Statistics, "At a Glance").
 *
 * One aggregation query per site, cached in one transient with the map
 * revision: Map\Invalidator raises it on every change a count depends on
 * (location meta, publishing, passwords, settings).
 *
 * Public means geo_public = 1 (Visibility) and no password, as everywhere that data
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
	public const string CACHE = 'hejlocation_stats';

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
	 * Posts with a location.
	 *
	 * @param string[] $with_private Post types whose private locations count too.
	 * @return int
	 */
	public function located( array $with_private ): int {
		$sum = 0;

		foreach ( $this->data()['types'] as $type => $counts ) {
			$sum += in_array( $type, $with_private, true ) ? $counts['located'] : $counts['public'];
		}

		return $sum;
	}

	/**
	 * Number of countries with at least one post.
	 *
	 * @param bool $with_private Whether private locations count too.
	 * @return int
	 */
	public function country_count( bool $with_private ): int {
		$countries = $this->data()['countries'];

		return count( $with_private ? $countries['public'] + $countries['private'] : $countries['public'] );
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

		// Conditions and columns over the meta rows (m) of one post.
		$public   = Visibility::group_sql( 'm' );
		$lat      = Visibility::first_value_sql( 'm', Meta_Registry::GEO_LATITUDE );
		$lng      = Visibility::first_value_sql( 'm', Meta_Registry::GEO_LONGITUDE );
		$address  = Visibility::first_value_sql( 'm', Meta_Registry::GEO_ADDRESS );
		$prec     = Visibility::first_value_sql( 'm', Meta_Registry::PRECISION );
		$country  = Visibility::first_value_sql( 'm', Meta_Registry::COUNTRY );
		$keys     = array( Meta_Registry::EXACT, Meta_Registry::GEO_PUBLIC, Meta_Registry::GEO_LATITUDE, Meta_Registry::GEO_LONGITUDE, Meta_Registry::GEO_ADDRESS, Meta_Registry::PRECISION, Meta_Registry::COUNTRY );
		$key_list = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );

		// One query for everything: inside, one row per post with what the
		// repository would read of it (visibility and duplicated rows as on the
		// map); outside, posts with the same place are counted, and those
		// without a location group into one row per type.
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from $wpdb, prepared expressions from Visibility and generated placeholders (one %s per key and post type, filled by the spread arguments) only.
		$results = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in the transient hejlocation_stats.
			$wpdb->prepare(
				"SELECT type, located, is_public,
					IF( located = 1, lat, '' ) AS lat, IF( located = 1, lng, '' ) AS lng,
					IF( located = 1, address, '' ) AS address, IF( located = 1, prec, '' ) AS prec,
					IF( located = 1, country, '' ) AS country, COUNT(*) AS posts
				FROM (
					SELECT p.ID, p.post_type AS type,
						IF( COUNT( CASE WHEN m.meta_key = %s THEN 1 END ) > 0, 1, 0 ) AS located,
						IF( COUNT( CASE WHEN m.meta_key = %s THEN 1 END ) > 0 AND p.post_password = '' AND {$public}, 1, 0 ) AS is_public,
						COALESCE( {$lat}, '' ) AS lat, COALESCE( {$lng}, '' ) AS lng,
						COALESCE( {$address}, '' ) AS address,
						COALESCE( {$prec}, '' ) AS prec,
						COALESCE( {$country}, '' ) AS country
					FROM {$wpdb->posts} AS p
					LEFT JOIN {$wpdb->postmeta} AS m ON m.post_id = p.ID AND m.meta_key IN ( {$key_list} )
					WHERE p.post_status = 'publish' AND p.post_type IN ( {$placeholders} )
					GROUP BY p.ID, p.post_type, p.post_password
				) AS per_post
				GROUP BY 1, 2, 3, 4, 5, 6, 7, 8",
				...array_merge( array( Meta_Registry::EXACT, Meta_Registry::EXACT ), $keys, $types )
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

			$public     = '1' === (string) $row['is_public'];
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
