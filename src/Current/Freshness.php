<?php
/**
 * Freshness of a post location.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Current;

use HejChris\HejLocation\Location\Location;
use HejChris\HejLocation\Location\Source;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * When a post location is "fresh", and when its author was there.
 *
 * Fresh posts become the current location without asking (the checkbox is
 * preselected); others only when the author ticks it, and then still only
 * if they are newer than the current state.
 */
final class Freshness {

	/**
	 * How long before publishing a post date may lie and still count as "now".
	 *
	 * @var int
	 */
	public const int PUBLISH_WINDOW = HOUR_IN_SECONDS;

	/**
	 * How old a photo may be and still count as fresh.
	 *
	 * @var int
	 */
	public const int PHOTO_WINDOW = DAY_IN_SECONDS;

	/**
	 * Publish window after the filter.
	 *
	 * @return int Seconds.
	 */
	public static function publish_window(): int {
		/**
		 * Filters how far a post date may lie in the past for the post to count
		 * as published "now" (device or hand-entered location).
		 *
		 * @since 0.4.0
		 *
		 * @param int $seconds Seconds (default 3600).
		 */
		$seconds = apply_filters( 'hejlocation_current_publish_window', self::PUBLISH_WINDOW );

		return is_numeric( $seconds ) && (int) $seconds > 0 ? (int) $seconds : self::PUBLISH_WINDOW;
	}

	/**
	 * Photo window after the filter.
	 *
	 * @return int Seconds.
	 */
	public static function photo_window(): int {
		/**
		 * Filters how old a photo may be for its location to count as fresh.
		 *
		 * @since 0.4.0
		 *
		 * @param int $seconds Seconds (default 86400).
		 */
		$seconds = apply_filters( 'hejlocation_current_photo_window', self::PHOTO_WINDOW );

		return is_numeric( $seconds ) && (int) $seconds > 0 ? (int) $seconds : self::PHOTO_WINDOW;
	}

	/**
	 * When the author was at the post location.
	 *
	 * Photo: its capture time. Anything else: the publication time, the best
	 * we know for "I was here when I posted this".
	 *
	 * @param WP_Post  $post     Post.
	 * @param Location $location Its location.
	 * @return int Unix time.
	 */
	public static function event_at( WP_Post $post, Location $location ): int {
		if ( Source::PHOTO === $location->source && null !== $location->captured_at ) {
			return $location->captured_at;
		}

		return self::post_time( $post );
	}

	/**
	 * Whether the location of a published post is fresh.
	 *
	 * @param WP_Post  $post     Post.
	 * @param Location $location Its location.
	 * @param int|null $now      Unix time; now if omitted.
	 * @return bool
	 */
	public static function is_fresh( WP_Post $post, Location $location, ?int $now = null ): bool {
		$now = $now ?? time();

		if ( ! $location->is_public ) {
			return false;
		}

		return match ( $location->source ) {
			Source::PHOTO                  => null !== $location->captured_at && $now - $location->captured_at <= self::photo_window() && $location->captured_at <= $now + self::publish_window(),
			Source::DEVICE, Source::MANUAL => $now - self::post_time( $post ) <= self::publish_window(),
			// Adopted Geodata is old by nature.
			Source::ADOPTED                => false,
		};
	}

	/**
	 * Publication time of a post (UTC), now for a post without a date yet.
	 *
	 * @param WP_Post $post Post.
	 * @return int
	 */
	private static function post_time( WP_Post $post ): int {
		$time = '0000-00-00 00:00:00' !== $post->post_date_gmt ? strtotime( $post->post_date_gmt . ' UTC' ) : false;

		return false === $time ? time() : $time;
	}
}
