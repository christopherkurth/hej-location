<?php
/**
 * Provider registry.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Places;

defined( 'ABSPATH' ) || exit;

/**
 * Knows the place providers and which one is active.
 */
final class Providers {

	/**
	 * All providers, keyed by ID.
	 *
	 * @return array<string, Provider>
	 */
	public static function all(): array {
		$default = new GeoNames_Provider();
		$list    = array( $default->id() => $default );

		/**
		 * Filters the place providers.
		 *
		 * Add an object implementing HejChris\HejLocation\Places\Provider.
		 *
		 * @since 0.2.0
		 *
		 * @param array<string, Provider> $providers Providers keyed by ID.
		 */
		$filtered = apply_filters( 'hejlocation_providers', $list );

		if ( ! is_array( $filtered ) ) {
			return $list;
		}

		$valid = array();
		foreach ( $filtered as $provider ) {
			if ( $provider instanceof Provider && 1 === preg_match( '/^[a-z0-9_-]+$/', $provider->id() ) ) {
				$valid[ $provider->id() ] = $provider;
			}
		}

		return array() === $valid ? $list : $valid;
	}

	/**
	 * The active provider.
	 *
	 * @return Provider
	 */
	public static function active(): Provider {
		$all = self::all();

		/**
		 * Filters the ID of the active place provider.
		 *
		 * @since 0.2.0
		 *
		 * @param string $id Provider ID.
		 */
		$id = apply_filters( 'hejlocation_active_provider', GeoNames_Provider::ID );

		if ( is_string( $id ) && isset( $all[ $id ] ) ) {
			return $all[ $id ];
		}

		return $all[ GeoNames_Provider::ID ] ?? reset( $all );
	}
}
