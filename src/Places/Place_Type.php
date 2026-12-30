<?php
/**
 * Place type enum.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Places;

use HejChris\HejLocation\Location\Precision;

defined( 'ABSPATH' ) || exit;

/**
 * Kind of place in the place database.
 */
enum Place_Type: string {

	case COUNTRY  = 'country';
	case REGION   = 'region';
	case LOCALITY = 'locality';

	/**
	 * The precision a place of this type stands for.
	 *
	 * @return Precision
	 */
	public function precision(): Precision {
		return match ( $this ) {
			self::COUNTRY  => Precision::COUNTRY,
			self::REGION   => Precision::REGION,
			self::LOCALITY => Precision::LOCALITY,
		};
	}

	/**
	 * Order in search results (lower first).
	 *
	 * @return int
	 */
	public function relevance(): int {
		return match ( $this ) {
			self::COUNTRY  => 0,
			self::REGION   => 1,
			self::LOCALITY => 2,
		};
	}

	/**
	 * Type for a precision: exact and locality both mean a locality.
	 *
	 * @param Precision $precision Precision.
	 * @return Place_Type
	 */
	public static function for_precision( Precision $precision ): Place_Type {
		return match ( $precision ) {
			Precision::COUNTRY => self::COUNTRY,
			Precision::REGION  => self::REGION,
			default            => self::LOCALITY,
		};
	}
}
