<?php
/**
 * Place provider interface.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Places;

use HejChris\HejLocation\Location\Precision;

defined( 'ABSPATH' ) || exit;

/**
 * A source of places: search by name, find by coordinates, get by ID.
 *
 * $lang is a value of Language::SUPPORTED; '' means the provider's
 * standard names.
 */
interface Provider {

	/**
	 * Unique ID, [a-z0-9_-]+.
	 *
	 * @return string
	 */
	public function id(): string;

	/**
	 * Translated name.
	 *
	 * @return string
	 */
	public function label(): string;

	/**
	 * Places whose name starts with the query.
	 *
	 * A place found through another name than its displayed one should carry
	 * that name in Place::$matched (Place::with_matched()).
	 *
	 * @param string $query Query.
	 * @param string $lang  Language.
	 * @param int    $limit Maximum results.
	 * @return Place[]
	 */
	public function search( string $query, string $lang, int $limit ): array;

	/**
	 * Whether reverse() can only answer coarsely right now (at most the
	 * country), e.g. while a provider's detailed data is not loaded.
	 *
	 * @since 0.3.0
	 *
	 * @return bool
	 */
	public function is_limited(): bool;

	/**
	 * The place at the coordinates, in the requested precision.
	 *
	 * @param float     $lat       Latitude.
	 * @param float     $lng       Longitude.
	 * @param string    $lang      Language.
	 * @param Precision $precision Locality (and exact), region or country.
	 * @return Place|null Null if nothing is near.
	 */
	public function reverse( float $lat, float $lng, string $lang, Precision $precision ): ?Place;

	/**
	 * A place by its ID.
	 *
	 * @param string $id   Place ID.
	 * @param string $lang Language.
	 * @return Place|null
	 */
	public function get( string $id, string $lang ): ?Place;
}
