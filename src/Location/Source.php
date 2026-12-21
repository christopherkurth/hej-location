<?php
/**
 * Source enum.
 *
 * @package HejChris\Location
 */

declare(strict_types=1);

namespace HejChris\Location\Location;

defined( 'ABSPATH' ) || exit;

/**
 * Where the coordinates come from.
 */
enum Source: string {

	case DEVICE = 'device';
	case PHOTO  = 'photo';
	case MANUAL = 'manual';

	/**
	 * Taken over from Geodata of other code (geo_*).
	 *
	 * @since 0.3.1 Earlier adoptions are stored as manual.
	 */
	case ADOPTED = 'adopted';
}
