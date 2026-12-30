<?php
/**
 * Name origin enum.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Location;

defined( 'ABSPATH' ) || exit;

/**
 * Where the place name (geo_address) comes from.
 *
 * Only an automatic name may be recalculated; a name typed by the author
 * is never overwritten.
 */
enum Name_Origin: string {

	case AUTO   = 'auto';
	case MANUAL = 'manual';
}
