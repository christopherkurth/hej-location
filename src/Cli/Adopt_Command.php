<?php
/**
 * WP-CLI: wp hej-location adopt.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Cli;

use HejChris\HejLocation\Location\Legacy_Geo;
use HejChris\HejLocation\Meta\Meta_Registry;
use HejChris\HejLocation\Settings\Settings;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Adopts Geodata (geo_*) of other code as HEJ Location locations.
 */
final class Adopt_Command {

	/**
	 * Posts per batch.
	 *
	 * @var int
	 */
	private const int BATCH = 200;

	/**
	 * Adopts geo_* fields of posts that have no HEJ Location location yet.
	 *
	 * Rules: coordinates as exact (rounded to the storage precision), source
	 * adopted, output precision from the settings, public only if geo_public
	 * is 1. An empty geo_address gets an automatic name from the place
	 * database; an existing one is kept as a manual name. Coordinates 0/0 are
	 * skipped and left untouched. Runs on the current site only (use --url on
	 * multisite).
	 *
	 * ## OPTIONS
	 *
	 * [--post_type=<post_type>]
	 * : Only this post type. It must be enabled. Default: all enabled post types.
	 *
	 * [--dry-run]
	 * : Show what would be adopted without saving anything.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hej-location adopt --post_type=hej_micro --dry-run
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		unset( $args );

		$settings   = new Settings();
		$enabled    = $settings->enabled_post_types();
		$post_types = isset( $assoc_args['post_type'] ) ? array( sanitize_key( $assoc_args['post_type'] ) ) : $enabled;
		$dry_run    = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );

		if ( array() === $post_types || array() !== array_diff( $post_types, $enabled ) ) {
			WP_CLI::error( __( 'The post type is not enabled for locations.', 'hej-location' ) );
		}

		$legacy      = new Legacy_Geo( $settings );
		$counts      = array(
			'adopted' => 0,
			'invalid' => 0,
		);
		$null_island = array();
		$last_id     = 0;

		do {
			$ids   = $this->candidates( $post_types, $last_id );
			$batch = count( $ids );

			foreach ( $ids as $post_id ) {
				$last_id = $post_id;
				$found   = $legacy->find( $post_id );

				if ( null !== $found && Legacy_Geo::NULL_ISLAND === $found['invalid'] ) {
					$null_island[] = $post_id;
					WP_CLI::log( sprintf( '#%d: %s', $post_id, __( 'skipped (0/0)', 'hej-location' ) ) );
					continue;
				}

				$location = $legacy->prepare( $post_id );

				if ( null === $location ) {
					++$counts['invalid'];
					WP_CLI::log( sprintf( '#%d: %s', $post_id, __( 'no valid coordinates, skipped', 'hej-location' ) ) );
					continue;
				}

				if ( ! $dry_run ) {
					$legacy->adopt( $post_id );
				}

				++$counts['adopted'];
				WP_CLI::log(
					sprintf(
						'#%d: %s (%s, %s, %s)',
						$post_id,
						'' === $location->address ? '–' : $location->address,
						$location->precision->value,
						$location->name_origin->value,
						$location->is_public ? __( 'public', 'hej-location' ) : __( 'private', 'hej-location' )
					)
				);
			}
		} while ( self::BATCH === $batch );

		if ( $dry_run ) {
			/* translators: 1: number of posts, 2: number of skipped posts */
			$format = __( 'Dry run: %1$d posts would be adopted, %2$d skipped.', 'hej-location' );
		} else {
			/* translators: 1: number of posts, 2: number of skipped posts */
			$format = __( '%1$d posts adopted, %2$d skipped.', 'hej-location' );
		}

		if ( array() !== $null_island ) {
			WP_CLI::log(
				sprintf(
					/* translators: %s: list of post IDs, e.g. "#12, #34" */
					__( 'Skipped (0/0): %s', 'hej-location' ),
					implode( ', ', array_map( static fn( int $id ): string => '#' . $id, $null_island ) )
				)
			);
		}

		$message = sprintf( $format, $counts['adopted'], $counts['invalid'] + count( $null_island ) );

		WP_CLI::success( $message );
	}

	/**
	 * Posts with geo_latitude or geo_longitude but without _hejlocation_exact.
	 *
	 * @param string[] $post_types Post types.
	 * @param int      $after_id   Return only IDs above this one.
	 * @return int[]
	 */
	private function candidates( array $post_types, int $after_id ): array {
		global $wpdb;

		$in = implode( ', ', array_fill( 0, count( $post_types ), '%s' ) );

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names from $wpdb; $in holds one %s per post type, filled by the spread arguments.
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-off CLI run over all posts; the meta API cannot express "has A but not B".
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} AS p
				INNER JOIN {$wpdb->postmeta} AS geo ON geo.post_id = p.ID AND geo.meta_key IN ( %s, %s )
				LEFT JOIN {$wpdb->postmeta} AS marker ON marker.post_id = p.ID AND marker.meta_key = %s
				WHERE marker.meta_id IS NULL AND p.ID > %d AND p.post_status NOT IN ( 'auto-draft', 'inherit' ) AND p.post_type IN ( {$in} )
				ORDER BY p.ID ASC LIMIT %d",
				Meta_Registry::GEO_LATITUDE,
				Meta_Registry::GEO_LONGITUDE,
				Meta_Registry::EXACT,
				$after_id,
				...array_merge( $post_types, array( self::BATCH ) )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return array_map( 'intval', $ids );
	}
}
