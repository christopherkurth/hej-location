<?php
/**
 * Public state of the current location.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Current;

use HejChris\HejLocation\Location\Precision;

defined( 'ABSPATH' ) || exit;

/**
 * What anyone may know about the current location: name, country, level,
 * times and whether it is stale. Never coordinates.
 *
 * The output level is the coarsest of the stored level and the current
 * location precision of the source and of the showing site. Period and the
 * mode after it are those of the showing site.
 */
final class Public_State {

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private Store $store;

	/**
	 * Resolver.
	 *
	 * @var Resolver
	 */
	private Resolver $resolver;

	/**
	 * Creates the state builder.
	 *
	 * @param Store|null    $store    Store; a new instance if omitted.
	 * @param Resolver|null $resolver Resolver; a new instance if omitted.
	 */
	public function __construct( ?Store $store = null, ?Resolver $resolver = null ) {
		$this->store    = $store ?? new Store();
		$this->resolver = $resolver ?? new Resolver();
	}

	/**
	 * The store.
	 *
	 * @return Store
	 */
	public function store(): Store {
		return $this->store;
	}

	/**
	 * Output level of a state on this site.
	 *
	 * @param Current_Location $location State.
	 * @return Precision
	 */
	public function level( Current_Location $location ): Precision {
		return Precision::coarser(
			Precision::coarser( $location->precision, $this->store->source_settings()->current_precision() ),
			$this->store->settings()->current_precision()
		);
	}

	/**
	 * Public answer for this site.
	 *
	 * Switched off: { current: null }. In use: { current, mode }, with
	 * current null when there is nothing to show. In the mode "hide" a stale
	 * state is not given out at all: hidden means hidden.
	 *
	 * @param int|null $now Unix time; now if omitted.
	 * @return array{current: array{name: string, country_code: string, precision: string, event_at: string, expires_at: string, stale: bool}|null, mode?: string}
	 */
	public function build( ?int $now = null ): array {
		if ( ! $this->store->is_active() ) {
			return array( 'current' => null );
		}

		$mode    = $this->store->settings()->current_stale_mode();
		$details = $this->details( $now );

		if ( null !== $details && $details['stale'] && 'hide' === $mode ) {
			$details = null;
		}

		return array(
			'current' => $details,
			'mode'    => $mode,
		);
	}

	/**
	 * Name, level and times of the state in use, or null.
	 *
	 * @param int|null $now Unix time; now if omitted.
	 * @return array{name: string, country_code: string, precision: string, event_at: string, expires_at: string, stale: bool}|null
	 */
	public function details( ?int $now = null ): ?array {
		$location = $this->store->current();

		if ( null === $location ) {
			return null;
		}

		$level = $this->level( $location );
		$name  = $this->resolver->name( $location, $level, $this->store->source_site_id() );

		if ( '' === $name ) {
			return null;
		}

		$expires = $location->event_at + $this->store->settings()->current_ttl();

		return array(
			'name'         => $name,
			'country_code' => $location->country_code,
			'precision'    => $level->value,
			'event_at'     => gmdate( 'Y-m-d\TH:i:s\Z', $location->event_at ),
			'expires_at'   => gmdate( 'Y-m-d\TH:i:s\Z', $expires ),
			'stale'        => ( $now ?? time() ) >= $expires,
		);
	}
}
