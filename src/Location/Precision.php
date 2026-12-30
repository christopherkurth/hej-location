<?php
/**
 * Precision enum.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Location;

defined( 'ABSPATH' ) || exit;

/**
 * How precise a location is stored or shown.
 *
 * The order from fine to coarse is fixed in rank(). It must not depend on the
 * filterable decimals(): a filter could make two levels round to the same
 * number of decimals, and "coarser" still has to be well defined.
 */
enum Precision: string {

	case EXACT    = 'exact';
	case LOCALITY = 'locality';
	case REGION   = 'region';
	case COUNTRY  = 'country';

	/**
	 * Position from fine (0) to coarse (3).
	 *
	 * @return int
	 */
	public function rank(): int {
		return match ( $this ) {
			self::EXACT    => 0,
			self::LOCALITY => 1,
			self::REGION   => 2,
			self::COUNTRY  => 3,
		};
	}

	/**
	 * Decimal places coordinates are rounded to.
	 *
	 * @return int Between 0 and 6.
	 */
	public function decimals(): int {
		$decimals = match ( $this ) {
			self::EXACT    => 6,
			self::LOCALITY => 2,
			self::REGION   => 1,
			self::COUNTRY  => 0,
		};

		/**
		 * Filters the decimal places for a precision level.
		 *
		 * @since 0.1.0
		 *
		 * @param int       $decimals  Decimal places (0 to 6).
		 * @param Precision $precision Precision level.
		 */
		$filtered = apply_filters( 'hejlocation_precision_decimals', $decimals, $this );

		// More than 6 decimals adds no meaning (6 is about 0.1 m), negative
		// values would round to tens of degrees.
		return is_numeric( $filtered ) ? max( 0, min( 6, (int) $filtered ) ) : $decimals;
	}

	/**
	 * Translated name.
	 *
	 * @return string
	 */
	public function label(): string {
		return match ( $this ) {
			self::EXACT    => __( 'Exact', 'hej-location' ),
			self::LOCALITY => __( 'Locality', 'hej-location' ),
			self::REGION   => __( 'Region', 'hej-location' ),
			self::COUNTRY  => __( 'Country', 'hej-location' ),
		};
	}

	/**
	 * Translated hint how precise the level is.
	 *
	 * @return string
	 */
	public function description(): string {
		return match ( $this ) {
			self::EXACT    => __( 'about 0.1 m', 'hej-location' ),
			self::LOCALITY => __( 'about 1 km', 'hej-location' ),
			self::REGION   => __( 'about 10 km', 'hej-location' ),
			self::COUNTRY  => __( 'about 100 km', 'hej-location' ),
		};
	}

	/**
	 * Returns the coarser of two levels.
	 *
	 * @param Precision $a First level.
	 * @param Precision $b Second level.
	 * @return Precision
	 */
	public static function coarser( Precision $a, Precision $b ): Precision {
		return $a->rank() >= $b->rank() ? $a : $b;
	}

	/**
	 * Rounds a coordinate to this level.
	 *
	 * @param float $value Coordinate.
	 * @return float
	 */
	public function round( float $value ): float {
		return round( $value, $this->decimals() );
	}
}
