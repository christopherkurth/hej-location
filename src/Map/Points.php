<?php
/**
 * Public post locations of a site, for the map.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Map;

use HejChris\Location\Location\Location;
use HejChris\Location\Location\Precision;
use HejChris\Location\Meta\Meta_Registry;
use HejChris\Location\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Groups the public locations of published posts by their output
 * coordinates, with the number of posts.
 *
 * Only what may be shown: geo_public = 1, the output coordinates (geo_*,
 * never _hej_location_exact), published posts without a password, enabled
 * post types, and only posts with a HEJ Location location (the marker
 * _hej_location_exact). The result is cached with the revision it was built
 * for; Invalidator raises the revision on every change that matters.
 *
 * @phpstan-type Point array{type: string, lat: float, lng: float, address: string, precision: string, country: string, count: int}
 */
final class Points {

	/**
	 * Revision option (per site).
	 *
	 * @var string
	 */
	public const string REVISION_OPTION = 'hej_location_map_rev';

	/**
	 * Transient with { rev, rows } (one per site, overwritten on change).
	 *
	 * @var string
	 */
	public const string CACHE = 'hej_location_map_points';

	/**
	 * Whether the revision was raised in this request and not read since.
	 *
	 * Saving one location writes about ten meta fields, each of them a
	 * reason to invalidate. One raise is enough until someone reads again.
	 * Per site, because a request can switch between sites.
	 *
	 * @var array<int, true>
	 */
	private static array $raised = array();

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Creates the reader.
	 *
	 * @param Settings|null $settings Settings; a new instance if omitted.
	 */
	public function __construct( ?Settings $settings = null ) {
		$this->settings = $settings ?? new Settings();
	}

	/**
	 * Current revision.
	 *
	 * @return int
	 */
	public static function revision(): int {
		return max( 1, (int) get_option( self::REVISION_OPTION, 1 ) );
	}

	/**
	 * Raises the revision (once until the next read).
	 *
	 * @return void
	 */
	public static function invalidate(): void {
		$site = get_current_blog_id();

		if ( isset( self::$raised[ $site ] ) ) {
			return;
		}

		self::$raised[ $site ] = true;
		update_option( self::REVISION_OPTION, self::revision() + 1 );
	}

	/**
	 * Whether the cache holds the current revision.
	 *
	 * @return bool
	 */
	public static function is_cached(): bool {
		$cached = get_transient( self::CACHE );

		return is_array( $cached ) && ( $cached['rev'] ?? 0 ) === self::revision();
	}

	/**
	 * The grouped locations.
	 *
	 * @return array<int, Point>
	 */
	public function rows(): array {
		$revision = self::revision();
		$cached   = get_transient( self::CACHE );

		unset( self::$raised[ get_current_blog_id() ] );

		if ( is_array( $cached ) && ( $cached['rev'] ?? 0 ) === $revision && isset( $cached['rows'] ) && is_array( $cached['rows'] ) ) {
			/**
			 * Written by this class.
			 *
			 * @var array<int, Point> $rows
			 */
			$rows = $cached['rows'];

			return $rows;
		}

		$rows = $this->query();

		// With an expiry, so the transient is not autoloaded on every request.
		set_transient(
			self::CACHE,
			array(
				'rev'  => $revision,
				'rows' => $rows,
			),
			WEEK_IN_SECONDS
		);

		return $rows;
	}

	/**
	 * Reads the locations from the database.
	 *
	 * @return array<int, Point>
	 */
	private function query(): array {
		global $wpdb;

		$types = $this->settings->enabled_post_types();

		if ( array() === $types ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );

		// One query for all posts: the meta API would load every post. COUNT
		// DISTINCT, because a duplicated meta row must not count a post twice.
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from $wpdb and $placeholders (one %s per post type, filled by the spread arguments) only.
		$results = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in the transient hej_location_map_points.
			$wpdb->prepare(
				"SELECT p.post_type AS type, lat.meta_value AS lat, lng.meta_value AS lng,
					COALESCE( address.meta_value, '' ) AS address,
					COALESCE( prec.meta_value, '' ) AS prec,
					COALESCE( country.meta_value, '' ) AS country,
					COUNT( DISTINCT p.ID ) AS posts
				FROM {$wpdb->posts} AS p
				INNER JOIN {$wpdb->postmeta} AS marker ON marker.post_id = p.ID AND marker.meta_key = %s
				INNER JOIN {$wpdb->postmeta} AS pub ON pub.post_id = p.ID AND pub.meta_key = %s AND pub.meta_value = '1'
				INNER JOIN {$wpdb->postmeta} AS lat ON lat.post_id = p.ID AND lat.meta_key = %s
				INNER JOIN {$wpdb->postmeta} AS lng ON lng.post_id = p.ID AND lng.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} AS address ON address.post_id = p.ID AND address.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} AS prec ON prec.post_id = p.ID AND prec.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} AS country ON country.post_id = p.ID AND country.meta_key = %s
				WHERE p.post_status = 'publish' AND p.post_password = '' AND p.post_type IN ( {$placeholders} )
				GROUP BY p.post_type, lat.meta_value, lng.meta_value, address.meta_value, prec.meta_value, country.meta_value",
				Meta_Registry::EXACT,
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
			$lat = Meta_Registry::coordinate( $row['lat'] ?? null, 90.0 );
			$lng = Meta_Registry::coordinate( $row['lng'] ?? null, 180.0 );

			if ( null === $lat || null === $lng || Location::is_null_island( $lat, $lng ) ) {
				continue;
			}

			$rows[] = array(
				'type'      => (string) $row['type'],
				'lat'       => $lat,
				'lng'       => $lng,
				'address'   => (string) $row['address'],
				'precision' => ( Precision::tryFrom( (string) $row['prec'] ) ?? $default )->value,
				'country'   => Meta_Registry::sanitize_country( (string) $row['country'] ),
				'count'     => (int) $row['posts'],
			);
		}

		/**
		 * Filters the public post locations of the map before they are cached.
		 *
		 * Each row: type, lat, lng (output coordinates), address, precision,
		 * country, count. Never add exact coordinates here.
		 *
		 * @since 0.5.0
		 *
		 * @param array $rows Rows.
		 */
		$filtered = apply_filters( 'hej_location/map_points', $rows );

		return is_array( $filtered ) ? self::clean( $filtered ) : $rows;
	}

	/**
	 * Keeps only well-formed rows (after a filter).
	 *
	 * @param array<mixed> $rows Rows.
	 * @return array<int, Point>
	 */
	private static function clean( array $rows ): array {
		$clean = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['lat'], $row['lng'], $row['count'] ) || ! is_numeric( $row['lat'] ) || ! is_numeric( $row['lng'] ) ) {
				continue;
			}

			$clean[] = array(
				'type'      => is_string( $row['type'] ?? null ) ? $row['type'] : '',
				'lat'       => (float) $row['lat'],
				'lng'       => (float) $row['lng'],
				'address'   => is_string( $row['address'] ?? null ) ? $row['address'] : '',
				'precision' => ( Precision::tryFrom( is_string( $row['precision'] ?? null ) ? $row['precision'] : '' ) ?? Precision::LOCALITY )->value,
				'country'   => Meta_Registry::sanitize_country( $row['country'] ?? '' ),
				'count'     => max( 1, (int) $row['count'] ),
			);
		}

		return $clean;
	}
}
