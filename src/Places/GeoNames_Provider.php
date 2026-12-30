<?php
/**
 * GeoNames provider.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Places;

use HejChris\HejLocation\Database\Engine;
use HejChris\HejLocation\Database\Schema;
use HejChris\HejLocation\Database\Search_Key;
use HejChris\HejLocation\Database\Status;
use HejChris\HejLocation\Database\Upgrader;
use HejChris\HejLocation\Location\Precision;

defined( 'ABSPATH' ) || exit;

/**
 * Places from the local GeoNames database. Makes no external requests.
 */
final class GeoNames_Provider implements Provider {

	/**
	 * Provider ID.
	 *
	 * @var string
	 */
	public const string ID = 'geonames';

	/**
	 * Minimum query length in characters.
	 *
	 * @var int
	 */
	public const int MIN_QUERY = 2;

	/**
	 * Maximum results of a search.
	 *
	 * @var int
	 */
	public const int MAX_RESULTS = 10;

	/**
	 * Half sizes of the search box of the reverse search, in degrees of
	 * latitude (about 11 km, 55 km, 220 km).
	 *
	 * @var float[]
	 */
	private const array RADII = array( 0.1, 0.5, 2.0 );

	/**
	 * Half sizes of the search box for region centres while only the base
	 * data is loaded, in degrees of latitude (about 110 km, 550 km, 1,700 km).
	 *
	 * @var float[]
	 */
	private const array REGION_RADII = array( 1.0, 5.0, 15.0 );

	/**
	 * Search score: bonus if a name equals the query.
	 *
	 * @var float
	 */
	private const float SCORE_EXACT = 2.0;

	/**
	 * Search score: penalty per character the name is longer than the query.
	 *
	 * @var float
	 */
	private const float SCORE_LENGTH = 0.25;

	/**
	 * Search score: bonus for localities.
	 *
	 * @var float
	 */
	private const float SCORE_LOCALITY = 0.4;

	/**
	 * Mean earth radius in km.
	 *
	 * @var float
	 */
	private const float EARTH_RADIUS = 6371.0;

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'GeoNames (local place database)', 'hej-location' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * Prefix search on the normalized names in the language and the standard
	 * name; one result per place, ordered by one combined score:
	 *
	 *   log10(population + 10)
	 *   + SCORE_EXACT if a name equals the query
	 *   - SCORE_LENGTH per character the shortest matching name is longer than the query
	 *   + SCORE_LOCALITY for localities
	 *
	 * Population alone put Romania before Rome for "Rom" and any big region
	 * before the city it is named after; "exact first" let villages called
	 * "Rom" beat Rome. The length term prefers names close to the query, the
	 * locality bonus the city over its namesake region. The weights were
	 * tuned against the cities500 data (see tests/search-ranking.php).
	 *
	 * @param string $query Query.
	 * @param string $lang  Language.
	 * @param int    $limit Maximum results (1 to 10).
	 * @return Place[]
	 */
	public function search( string $query, string $lang, int $limit ): array {
		global $wpdb;

		$key   = Search_Key::make( $query );
		$lang  = Language::sanitize( $lang ) ?? '';
		$limit = max( 1, min( self::MAX_RESULTS, $limit ) );

		// Empty, not an error: without the place database (SQLite) the editor
		// still works, places are just not found.
		if ( mb_strlen( $key ) < self::MIN_QUERY || ! Engine::is_supported() ) {
			return array();
		}

		Upgrader::maybe_upgrade();

		// The tables could not be created: like SQLite, places are just not found.
		if ( ! Schema::is_ready() ) {
			return array();
		}

		$names  = Schema::table( Schema::NAMES );
		$places = Schema::table( Schema::PLACES );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from Schema constants.
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table; results change with every keystroke.
			$wpdb->prepare(
				"SELECT n.geoname_id,
					SUBSTRING_INDEX( GROUP_CONCAT( n.name ORDER BY CHAR_LENGTH( n.search_key ), n.lang DESC SEPARATOR '\n' ), '\n', 1 ) AS matched,
					LOG10( p.population + 10 )
						+ %f * MAX( n.search_key = %s )
						- %f * ( MIN( CHAR_LENGTH( n.search_key ) ) - %d )
						+ IF( p.type = 'locality', %f, 0 ) AS score
				FROM `{$names}` AS n
				INNER JOIN `{$places}` AS p ON p.geoname_id = n.geoname_id
				WHERE n.lang IN ( %s, '' ) AND n.search_key LIKE %s
				GROUP BY n.geoname_id, p.type, p.population
				ORDER BY score DESC, p.population DESC
				LIMIT %d",
				self::SCORE_EXACT,
				$key,
				self::SCORE_LENGTH,
				mb_strlen( $key ),
				self::SCORE_LOCALITY,
				$lang,
				$wpdb->esc_like( $key ) . '%',
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$matched = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$matched[ (int) $row['geoname_id'] ] = (string) $row['matched'];
		}

		$result = array();
		foreach ( $this->hydrate( array_keys( $matched ), $lang ) as $place ) {
			$name = $matched[ (int) $place->id ] ?? '';

			// Shown only if the hit came through another name than the one
			// displayed ("Niederlande" found via "The Netherlands").
			$result[] = '' === $name || $name === $place->name ? $place : $place->with_matched( $name );
		}

		return $result;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Limited while only the base data is loaded: its only localities are
	 * the capitals, so the nearest one says nothing about the place.
	 *
	 * @return bool
	 */
	public function is_limited(): bool {
		return ! Status::is_full();
	}

	/**
	 * {@inheritDoc}
	 *
	 * The nearest locality in a growing box; for region or country
	 * precision its region or country. A hit counts in a box only if it is
	 * within the box radius, otherwise the next box is tried.
	 *
	 * @param float     $lat       Latitude.
	 * @param float     $lng       Longitude.
	 * @param string    $lang      Language.
	 * @param Precision $precision Precision.
	 * @return Place|null
	 */
	public function reverse( float $lat, float $lng, string $lang, Precision $precision ): ?Place {
		if ( ! is_finite( $lat ) || ! is_finite( $lng ) || abs( $lat ) > 90 || abs( $lng ) > 180 || ! Engine::is_supported() ) {
			return null;
		}

		Upgrader::maybe_upgrade();

		// The tables could not be created: like SQLite, places are just not found.
		if ( ! Schema::is_ready() ) {
			return null;
		}

		$lang = Language::sanitize( $lang ) ?? '';

		if ( $this->is_limited() ) {
			return $this->reverse_country( $lat, $lng, $lang );
		}

		$nearest = null;
		$last    = count( self::RADII ) - 1;

		foreach ( self::RADII as $index => $radius ) {
			$best = $this->nearest_place( $lat, $lng, $radius, Place_Type::LOCALITY );

			if ( null !== $best && ( $best['distance'] <= $radius * 111.2 || $index === $last ) ) {
				$nearest = $best;
				break;
			}
		}

		// No locality anywhere near (sparse areas, open sea near a coast):
		// the country is still better than no name.
		if ( null === $nearest ) {
			return $this->reverse_country( $lat, $lng, $lang );
		}

		$type = Place_Type::for_precision( $precision );
		$id   = $nearest['id'];

		if ( Place_Type::LOCALITY !== $type ) {
			$id = $this->parent_id( $nearest['country_code'], $nearest['admin1_code'], $type );

			// No region known (admin1 "00" or missing): the country is the
			// best coarser answer, never the finer locality.
			if ( null === $id && Place_Type::REGION === $type ) {
				$id = $this->parent_id( $nearest['country_code'], '', Place_Type::COUNTRY );
			}
		}

		if ( null === $id ) {
			return null;
		}

		return $this->hydrate( array( $id ), $lang )[0] ?? null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $id   Geoname ID.
	 * @param string $lang Language.
	 * @return Place|null
	 */
	public function get( string $id, string $lang ): ?Place {
		if ( 1 !== preg_match( '/^[1-9][0-9]{0,19}$/', $id ) || ! Engine::is_supported() ) {
			return null;
		}

		Upgrader::maybe_upgrade();

		// The tables could not be created: like SQLite, places are just not found.
		if ( ! Schema::is_ready() ) {
			return null;
		}

		return $this->hydrate( array( (int) $id ), Language::sanitize( $lang ) ?? '' )[0] ?? null;
	}

	/**
	 * The country at the coordinates, from the nearest region centre.
	 *
	 * For the base data, whose finest places everywhere are regions, and as
	 * fallback where no locality is near. A region centre can lie closer to a point across a border
	 * than that point's own region centre, so near borders the answer can
	 * be the neighbour country; the editor says the result is limited.
	 *
	 * @param float  $lat  Latitude.
	 * @param float  $lng  Longitude.
	 * @param string $lang Language.
	 * @return Place|null
	 */
	private function reverse_country( float $lat, float $lng, string $lang ): ?Place {
		$nearest = null;
		$last    = count( self::REGION_RADII ) - 1;

		foreach ( self::REGION_RADII as $index => $radius ) {
			$best = $this->nearest_place( $lat, $lng, $radius, Place_Type::REGION );

			if ( null !== $best && ( $best['distance'] <= $radius * 111.2 || $index === $last ) ) {
				$nearest = $best;
				break;
			}
		}

		$id = null === $nearest ? null : $this->parent_id( $nearest['country_code'], '', Place_Type::COUNTRY );

		return null === $id ? null : ( $this->hydrate( array( $id ), $lang )[0] ?? null );
	}

	/**
	 * Nearest place of a type within a box around the coordinates.
	 *
	 * @param float      $lat    Latitude.
	 * @param float      $lng    Longitude.
	 * @param float      $radius Half box size in degrees of latitude.
	 * @param Place_Type $type   Locality or region.
	 * @return array{id: int, distance: float, country_code: string, admin1_code: string}|null
	 */
	private function nearest_place( float $lat, float $lng, float $radius, Place_Type $type ): ?array {
		global $wpdb;

		$places = Schema::table( Schema::PLACES );

		// A degree of longitude shrinks towards the poles.
		$lng_radius = min( 180.0, $radius / max( 0.05, cos( deg2rad( $lat ) ) ) );
		$lng_ranges = array();
		$west       = $lng - $lng_radius;
		$east       = $lng + $lng_radius;

		if ( $lng_radius >= 180.0 ) {
			$lng_ranges[] = array( -180.0, 180.0 );
		} elseif ( $west < -180.0 ) {
			$lng_ranges[] = array( $west + 360.0, 180.0 );
			$lng_ranges[] = array( -180.0, $east );
		} elseif ( $east > 180.0 ) {
			$lng_ranges[] = array( $west, 180.0 );
			$lng_ranges[] = array( -180.0, $east - 360.0 );
		} else {
			$lng_ranges[] = array( $west, $east );
		}

		$lng_sql = array();
		$values  = array( $type->value, max( -90.0, $lat - $radius ), min( 90.0, $lat + $radius ) );

		foreach ( $lng_ranges as $range ) {
			$lng_sql[] = 'longitude BETWEEN %f AND %f';
			$values[]  = $range[0];
			$values[]  = $range[1];
		}

		$lng_where = implode( ' OR ', $lng_sql );

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $values holds one value per placeholder, including those in $lng_where.
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table, coordinates differ per call.
			$wpdb->prepare(
				"SELECT geoname_id, latitude, longitude, country_code, admin1_code FROM `{$places}` WHERE type = %s AND latitude BETWEEN %f AND %f AND ( {$lng_where} )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table from constants; $lng_where holds only placeholders.
				$values
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		$best = null;
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$distance = self::distance( $lat, $lng, (float) $row['latitude'], (float) $row['longitude'] );

			if ( null === $best || $distance < $best['distance'] ) {
				$best = array(
					'id'           => (int) $row['geoname_id'],
					'distance'     => $distance,
					'country_code' => (string) $row['country_code'],
					'admin1_code'  => (string) $row['admin1_code'],
				);
			}
		}

		return $best;
	}

	/**
	 * ID of the region or country of a place.
	 *
	 * @param string     $country_code Country code.
	 * @param string     $admin1_code  Admin1 code (regions only).
	 * @param Place_Type $type         Region or country.
	 * @return int|null
	 */
	private function parent_id( string $country_code, string $admin1_code, Place_Type $type ): ?int {
		global $wpdb;

		if ( '' === $country_code || ( Place_Type::REGION === $type && ( '' === $admin1_code || '00' === $admin1_code ) ) ) {
			return null;
		}

		$places = Schema::table( Schema::PLACES );

		$id = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			$wpdb->prepare(
				"SELECT geoname_id FROM `{$places}` WHERE country_code = %s AND admin1_code = %s AND type = %s ORDER BY population DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from constants.
				$country_code,
				Place_Type::COUNTRY === $type ? '' : $admin1_code,
				$type->value
			)
		);

		return null === $id ? null : (int) $id;
	}

	/**
	 * Builds places with names, region and country for a list of IDs.
	 *
	 * @param int[]  $ids  Geoname IDs, in result order.
	 * @param string $lang Language.
	 * @return Place[]
	 */
	private function hydrate( array $ids, string $lang ): array {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( $ids ) ) );

		if ( array() === $ids ) {
			return array();
		}

		$places = Schema::table( Schema::PLACES );
		$in     = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			$wpdb->prepare( "SELECT geoname_id, type, country_code, admin1_code, latitude, longitude FROM `{$places}` WHERE geoname_id IN ( {$in} )", $ids ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table from constants; $in holds only placeholders.
			ARRAY_A
		);

		$by_id     = array();
		$regions   = array();
		$countries = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$by_id[ (int) $row['geoname_id'] ] = $row;
			$countries[ $row['country_code'] ] = true;

			if ( Place_Type::LOCALITY->value === $row['type'] && '' !== $row['admin1_code'] ) {
				$regions[ $row['country_code'] . '.' . $row['admin1_code'] ] = array( $row['country_code'], $row['admin1_code'] );
			}
		}

		$parents = $this->parents( array_keys( $countries ), array_values( $regions ) );
		$names   = $this->names( array_merge( array_keys( $by_id ), array_values( $parents ) ), $lang );

		$result = array();
		foreach ( $ids as $id ) {
			if ( ! isset( $by_id[ $id ] ) ) {
				continue;
			}

			$row  = $by_id[ $id ];
			$type = Place_Type::tryFrom( (string) $row['type'] ) ?? Place_Type::LOCALITY;

			$region_id  = $parents[ 'region:' . $row['country_code'] . '.' . $row['admin1_code'] ] ?? 0;
			$country_id = $parents[ 'country:' . $row['country_code'] ] ?? 0;

			$result[] = new Place(
				provider: self::ID,
				id: (string) $id,
				name: $names[ $id ] ?? '',
				region: Place_Type::LOCALITY === $type ? ( $names[ $region_id ] ?? '' ) : '',
				country: Place_Type::COUNTRY === $type ? '' : ( $names[ $country_id ] ?? '' ),
				country_code: (string) $row['country_code'],
				latitude: (float) $row['latitude'],
				longitude: (float) $row['longitude'],
				type: $type,
			);
		}

		return $result;
	}

	/**
	 * IDs of countries and regions.
	 *
	 * @param string[]                                $country_codes Country codes.
	 * @param array<int, array{0: string, 1: string}> $regions Pairs of country and admin1 code.
	 * @return array<string, int> "country:DE" / "region:DE.15" => ID.
	 */
	private function parents( array $country_codes, array $regions ): array {
		global $wpdb;

		$places = Schema::table( Schema::PLACES );
		$where  = array();
		$values = array();

		if ( array() !== $country_codes ) {
			$where[] = "( type = 'country' AND country_code IN ( " . implode( ', ', array_fill( 0, count( $country_codes ), '%s' ) ) . ' ) )';
			$values  = array_merge( $values, $country_codes );
		}

		if ( array() !== $regions ) {
			$where[] = "( type = 'region' AND ( country_code, admin1_code ) IN ( " . implode( ', ', array_fill( 0, count( $regions ), '( %s, %s )' ) ) . ' ) )';
			$values  = array_merge( $values, ...$regions );
		}

		if ( array() === $where ) {
			return array();
		}

		$sql  = "SELECT geoname_id, type, country_code, admin1_code FROM `{$places}` WHERE " . implode( ' OR ', $where ) . ' ORDER BY population ASC';
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $values ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Table from constants; the conditions hold only placeholders.

		// Ascending population: if a code exists twice, the larger place wins.
		$parents = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$key             = 'country' === $row['type'] ? 'country:' . $row['country_code'] : 'region:' . $row['country_code'] . '.' . $row['admin1_code'];
			$parents[ $key ] = (int) $row['geoname_id'];
		}

		return $parents;
	}

	/**
	 * Names in the language, falling back to the standard name.
	 *
	 * @param int[]  $ids  Geoname IDs.
	 * @param string $lang Language.
	 * @return array<int, string>
	 */
	private function names( array $ids, string $lang ): array {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( $ids ) ) );

		if ( array() === $ids ) {
			return array();
		}

		$table = Schema::table( Schema::NAMES );
		$in    = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Own table.
			$wpdb->prepare( "SELECT geoname_id, lang, name FROM `{$table}` WHERE lang IN ( %s, '' ) AND geoname_id IN ( {$in} )", array_merge( array( $lang ), $ids ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table from constants; $in holds only placeholders.
			ARRAY_A
		);

		$names = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$id = (int) $row['geoname_id'];

			// The language name wins over the standard name.
			if ( ! isset( $names[ $id ] ) || '' !== $row['lang'] ) {
				$names[ $id ] = (string) $row['name'];
			}
		}

		return $names;
	}

	/**
	 * Great-circle distance in km (Haversine).
	 *
	 * @param float $lat1 Latitude 1.
	 * @param float $lng1 Longitude 1.
	 * @param float $lat2 Latitude 2.
	 * @param float $lng2 Longitude 2.
	 * @return float
	 */
	public static function distance( float $lat1, float $lng1, float $lat2, float $lng2 ): float {
		$d_lat = deg2rad( $lat2 - $lat1 );
		$d_lng = deg2rad( $lng2 - $lng1 );
		$a     = sin( $d_lat / 2 ) ** 2 + cos( deg2rad( $lat1 ) ) * cos( deg2rad( $lat2 ) ) * sin( $d_lng / 2 ) ** 2;

		return 2 * self::EARTH_RADIUS * asin( min( 1.0, sqrt( $a ) ) );
	}
}
