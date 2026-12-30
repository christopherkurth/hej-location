<?php
/**
 * Editor state of the current location.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Current;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * What people who may set the current location see: the public details
 * plus where it comes from, who set it and which sites share it.
 *
 * No coordinates either: the dashboard shows names only.
 */
final class Editor_State {

	/**
	 * Public state.
	 *
	 * @var Public_State
	 */
	private Public_State $state;

	/**
	 * Network helper.
	 *
	 * @var Network
	 */
	private Network $network;

	/**
	 * Creates the editor state.
	 *
	 * @param Public_State|null $state   Public state; a new instance if omitted.
	 * @param Network|null      $network Network helper; a new instance if omitted.
	 */
	public function __construct( ?Public_State $state = null, ?Network $network = null ) {
		$this->state   = $state ?? new Public_State();
		$this->network = $network ?? new Network();
	}

	/**
	 * The state.
	 *
	 * @return array<string, mixed>
	 */
	public function build(): array {
		$store    = $this->state->store();
		$settings = $store->settings();
		$source   = $store->source_site_id();
		$location = $store->current();
		$details  = null === $location ? null : $this->state->details();
		$current  = null;

		if ( null !== $location && null !== $details ) {
			$user    = $location->set_by > 0 ? get_userdata( $location->set_by ) : false;
			$current = $details + array(
				'stored_precision' => $location->precision->value,
				'name_origin'      => $location->name_origin->value,
				'source'           => $location->source->value,
				'post'             => $this->post( $location ),
				'set_at'           => gmdate( 'Y-m-d\TH:i:s\Z', $location->set_at ),
				'set_by'           => false !== $user ? $user->display_name : '',
			);
		}

		return array(
			'active'      => $store->is_active(),
			'problem'     => $store->source_problem(),
			'following'   => $store->is_following(),
			'source_site' => array(
				'id'   => $source,
				'name' => $this->network->site_label( $source ),
			),
			'shared_with' => $this->shared_with( $source ),
			'current'     => $current,
			'mode'        => $settings->current_stale_mode(),
			'ttl'         => (int) ( $settings->current_ttl() / HOUR_IN_SECONDS ),
		);
	}

	/**
	 * Names of the other sites that show the same current location.
	 *
	 * @param int $source Source site.
	 * @return string[]
	 */
	public function shared_with( int $source ): array {
		$own   = get_current_blog_id();
		$sites = array_merge( array( $source ), $this->network->followers( $source ) );
		$names = array();

		foreach ( array_unique( $sites ) as $site_id ) {
			if ( $site_id !== $own ) {
				$names[] = $this->network->site_label( $site_id );
			}
		}

		return $names;
	}

	/**
	 * Title and link of the source post, while it is published.
	 *
	 * @param Current_Location $location State.
	 * @return array{title: string, url: string}|null
	 */
	private function post( Current_Location $location ): ?array {
		if ( Current_Source::POST !== $location->source || $location->post_id <= 0 ) {
			return null;
		}

		$switch = is_multisite() && $location->post_site_id > 0 && get_current_blog_id() !== $location->post_site_id;

		if ( $switch ) {
			switch_to_blog( $location->post_site_id );
		}

		$post   = get_post( $location->post_id );
		$result = $post instanceof WP_Post && 'publish' === $post->post_status
			? array(
				'title' => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
				'url'   => (string) get_permalink( $post ),
			)
			: null;

		if ( $switch ) {
			restore_current_blog();
		}

		return $result;
	}
}
