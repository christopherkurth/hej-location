<?php
/**
 * Current source enum.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Current;

defined( 'ABSPATH' ) || exit;

/**
 * Where the current location comes from.
 */
enum Current_Source: string {

	/**
	 * Searched or typed by hand (dashboard, REST, WP-CLI).
	 */
	case MANUAL = 'manual';

	/**
	 * The device position (dashboard).
	 */
	case DEVICE = 'device';

	/**
	 * The public location of a post.
	 */
	case POST = 'post';
}
