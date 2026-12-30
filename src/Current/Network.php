<?php
/**
 * Sites of the network for the follow model.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Current;

use HejChris\HejLocation\Settings\Settings;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Which sites can be followed, and who follows whom.
 *
 * A site either keeps its own current location or follows exactly one site
 * that keeps its own. No chains: a following site is never a source. On a
 * single site there is nothing to follow, and every method answers so.
 */
final class Network {

	/**
	 * Whether HEJ Location runs on a site (per site or network-wide).
	 *
	 * @param int $site_id Site ID.
	 * @return bool
	 */
	public function is_plugin_active( int $site_id ): bool {
		if ( ! is_multisite() ) {
			return true;
		}

		$plugin  = plugin_basename( HEJLOCATION_FILE );
		$network = get_site_option( 'active_sitewide_plugins', array() );

		if ( is_array( $network ) && isset( $network[ $plugin ] ) ) {
			return true;
		}

		$active = get_blog_option( $site_id, 'active_plugins', array() );

		return is_array( $active ) && in_array( $plugin, $active, true );
	}

	/**
	 * Whether a site exists and is neither deleted, archived nor spam.
	 *
	 * @param int $site_id Site ID.
	 * @return bool
	 */
	public function is_usable_site( int $site_id ): bool {
		if ( ! is_multisite() ) {
			return get_current_blog_id() === $site_id;
		}

		$site = get_site( $site_id );

		return null !== $site && '1' !== (string) $site->deleted && '1' !== (string) $site->archived && '1' !== (string) $site->spam;
	}

	/**
	 * Whether $source may be followed by $site_id.
	 *
	 * @param int $source  Site to follow.
	 * @param int $site_id Following site.
	 * @return bool
	 */
	public function is_valid_source( int $source, int $site_id ): bool {
		return is_multisite()
			&& $source > 0
			&& $source !== $site_id
			&& $this->is_usable_site( $source )
			&& $this->is_plugin_active( $source )
			&& 0 === Settings::for_site( $source )->current_source_site();
	}

	/**
	 * Sites that $site_id could follow, MSLS-linked sites first.
	 *
	 * @param int $site_id Following site.
	 * @return list<array{id: int, name: string, url: string, linked: bool, enabled: bool}>
	 */
	public function candidates( int $site_id ): array {
		if ( ! is_multisite() ) {
			return array();
		}

		$linked = $this->linked_sites();
		$result = array();

		foreach ( $this->site_ids() as $id ) {
			if ( ! $this->is_valid_source( $id, $site_id ) ) {
				continue;
			}

			$result[] = array(
				'id'      => $id,
				'name'    => $this->site_name( $id ),
				'url'     => (string) get_home_url( $id ),
				'linked'  => in_array( $id, $linked, true ),
				'enabled' => Settings::for_site( $id )->current_enabled(),
			);
		}

		usort(
			$result,
			static fn( array $a, array $b ): int => array( (int) ! $a['linked'], $a['name'] ) <=> array( (int) ! $b['linked'], $b['name'] )
		);

		return $result;
	}

	/**
	 * Sites that follow $site_id.
	 *
	 * @param int $site_id Source site.
	 * @return int[]
	 */
	public function followers( int $site_id ): array {
		if ( ! is_multisite() ) {
			return array();
		}

		$followers = array();

		foreach ( $this->site_ids() as $id ) {
			if ( $id !== $site_id && $this->is_plugin_active( $id ) && Settings::for_site( $id )->current_source_site() === $site_id ) {
				$followers[] = $id;
			}
		}

		return $followers;
	}

	/**
	 * Sites linked to the current site through Multisite Language Switcher.
	 *
	 * Only a suggestion: MSLS is not required, and any failure inside it
	 * just means no suggestions.
	 *
	 * @return int[]
	 */
	public function linked_sites(): array {
		if ( ! is_multisite() || ! function_exists( 'msls_blog_collection' ) ) {
			return array();
		}

		$ids = array();

		try {
			foreach ( msls_blog_collection()->get_objects() as $blog ) {
				// MSLS blogs answer through __get() without __isset(), so isset() is always false.
				$id = is_object( $blog ) && method_exists( $blog, '__get' ) ? absint( $blog->__get( 'userblog_id' ) ) : 0;

				if ( $id > 0 && get_current_blog_id() !== $id ) {
					$ids[] = $id;
				}
			}
		} catch ( Throwable ) {
			return array();
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Name of a site.
	 *
	 * @param int $site_id Site ID.
	 * @return string
	 */
	public function site_name( int $site_id ): string {
		if ( ! is_multisite() ) {
			return (string) get_bloginfo( 'name' );
		}

		$details = get_blog_details( $site_id );
		$name    = false !== $details ? trim( (string) $details->blogname ) : '';

		return '' !== $name ? $name : (string) get_home_url( $site_id );
	}

	/**
	 * Name and address of a site, unique even when two sites share a name.
	 *
	 * @param int $site_id Site ID.
	 * @return string
	 */
	public function site_label( int $site_id ): string {
		$address = (string) preg_replace( '#^https?://#', '', untrailingslashit( (string) get_home_url( $site_id ) ) );

		return sprintf(
			/* translators: 1: site name, 2: site address */
			__( '%1$s (%2$s)', 'hej-location' ),
			$this->site_name( $site_id ),
			$address
		);
	}

	/**
	 * IDs of all sites (no limit: this runs on settings and dashboard screens only).
	 *
	 * @return int[]
	 */
	private function site_ids(): array {
		$ids = get_sites(
			array(
				'fields'   => 'ids',
				'number'   => 0,
				'deleted'  => 0,
				'archived' => 0,
				'spam'     => 0,
			)
		);

		return array_map( 'intval', $ids );
	}
}
