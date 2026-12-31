<?php
/**
 * Personal data export.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Privacy;

use HejChris\HejLocation\Current\Network;
use HejChris\HejLocation\Current\Resolver;
use HejChris\HejLocation\Current\Store;
use HejChris\HejLocation\Meta\Meta_Registry;
use HejChris\HejLocation\Settings\Settings;
use WP_Query;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Exports the current location a user set on this site.
 *
 * Only the current site: privacy requests are handled per site, and a site
 * administrator must not see another site's data. A following site keeps no
 * current location of its own; the export says where it is kept instead.
 * Post locations belong to their posts (like the post content), so the
 * export only says how many of the user's posts have one, and on how many
 * posts the user is recorded as the one who last saved the location.
 */
final class Exporter {

	/**
	 * Exporter ID.
	 *
	 * @var string
	 */
	public const string ID = 'hej-location';

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private Store $store;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Creates the exporter.
	 *
	 * @param Settings   $settings Settings.
	 * @param Store|null $store    Store; a new instance if omitted.
	 */
	public function __construct( Settings $settings, ?Store $store = null ) {
		$this->settings = $settings;
		$this->store    = $store ?? new Store();
	}

	/**
	 * Registers the hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'add' ) );
	}

	/**
	 * Adds the exporter.
	 *
	 * Not typed: other plugins may pass anything through this filter.
	 *
	 * @param mixed $exporters Exporters.
	 * @return mixed
	 */
	public function add( $exporters ) {
		if ( ! is_array( $exporters ) ) {
			return $exporters;
		}

		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'HEJ Location', 'hej-location' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Export callback.
	 *
	 * Not typed: called by core with the request's values.
	 *
	 * @param mixed $email_address Email address of the request.
	 * @param mixed $page          Page (only one).
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public function export( $email_address, $page = 1 ): array {
		unset( $page );

		$user = is_string( $email_address ) ? get_user_by( 'email', $email_address ) : false;

		if ( ! $user instanceof WP_User ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$data = array();

		if ( $this->store->is_following() ) {
			$data[] = self::group(
				'current',
				array(
					array(
						'name'  => __( 'Note', 'hej-location' ),
						'value' => sprintf(
							/* translators: %s: name of the site that keeps the current location */
							__( 'This site shows the current location of %s; it is stored there and exported with requests on that site.', 'hej-location' ),
							( new Network() )->site_label( $this->store->source_site_id() )
						),
					),
				)
			);
		} else {
			$location = $this->store->get();

			if ( null !== $location && $location->set_by === $user->ID ) {
				$name   = ( new Resolver() )->name( $location, $location->precision, get_current_blog_id() );
				$data[] = self::group(
					'current',
					array(
						array(
							'name'  => __( 'Place', 'hej-location' ),
							'value' => '' !== $name ? $name : $location->country_code,
						),
						array(
							'name'  => __( 'Coordinates', 'hej-location' ),
							'value' => $location->latitude . ', ' . $location->longitude,
						),
						array(
							'name'  => __( 'Precision', 'hej-location' ),
							'value' => $location->precision->label(),
						),
						array(
							'name'  => __( 'Source', 'hej-location' ),
							'value' => $location->source->value,
						),
						array(
							'name'  => __( 'Time of the location', 'hej-location' ),
							'value' => wp_date( 'c', $location->event_at ),
						),
						array(
							'name'  => __( 'Set at', 'hej-location' ),
							'value' => wp_date( 'c', $location->set_at ),
						),
					)
				);
			}
		}

		$posts = $this->located_posts( $user->ID );
		if ( $posts > 0 ) {
			$data[] = self::group(
				'posts',
				array(
					array(
						'name'  => __( 'Note', 'hej-location' ),
						'value' => sprintf(
							/* translators: %s: number of posts */
							_n( '%s of your posts on this site has a location. It belongs to the post and is exported and deleted with it.', '%s of your posts on this site have a location. It belongs to the post and is exported and deleted with it.', $posts, 'hej-location' ),
							number_format_i18n( $posts )
						),
					),
				)
			);
		}

		$records = Location_Records::count( $user->ID );
		if ( $records > 0 ) {
			$data[] = self::group(
				'records',
				array(
					array(
						'name'  => __( 'Note', 'hej-location' ),
						'value' => sprintf(
							/* translators: %s: number of posts */
							_n( 'On %s post on this site your user ID is stored as the one who last saved or changed its location.', 'On %s posts on this site your user ID is stored as the one who last saved or changed their location.', $records, 'hej-location' ),
							number_format_i18n( $records )
						),
					),
				)
			);
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * One export group.
	 *
	 * @param string                                         $id   Item ID.
	 * @param array<int, array{name: string, value: string}> $rows Rows.
	 * @return array<string, mixed>
	 */
	private static function group( string $id, array $rows ): array {
		return array(
			'group_id'          => 'hej-location',
			'group_label'       => __( 'Location', 'hej-location' ),
			'group_description' => __( 'Location data of HEJ Location on this site.', 'hej-location' ),
			'item_id'           => 'hej-location-' . $id,
			'data'              => $rows,
		);
	}

	/**
	 * Posts of the user with a location, in the enabled post types.
	 *
	 * @param int $user_id User ID.
	 * @return int
	 */
	private function located_posts( int $user_id ): int {
		$types = $this->settings->enabled_post_types();

		if ( array() === $types ) {
			return 0;
		}

		$query = new WP_Query(
			array(
				'post_type'              => $types,
				'post_status'            => 'any',
				'author'                 => $user_id,
				'fields'                 => 'ids',
				'posts_per_page'         => 1,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only on a privacy request; the marker key is the only way to find these posts.
					array(
						'key'     => Meta_Registry::EXACT,
						'compare' => 'EXISTS',
					),
				),
			)
		);

		return (int) $query->found_posts;
	}
}
