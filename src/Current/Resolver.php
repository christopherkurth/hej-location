<?php
/**
 * Name of the current location.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Current;

use HejChris\HejLocation\Location\Name_Origin;
use HejChris\HejLocation\Location\Precision;
use HejChris\HejLocation\Places\Formatter;
use HejChris\HejLocation\Places\Language;
use HejChris\HejLocation\Places\Place;
use HejChris\HejLocation\Places\Providers;
use HejChris\HejLocation\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Names the current location in the language and name format of the site
 * that shows it.
 *
 * - A typed name is shown as typed, on every site, but only at the level it
 *   was set: a fine name ("Café Rosa, Jena") must not reveal more than a
 *   coarser output level allows.
 * - Otherwise the place by its ID at the stored level, or a reverse search
 *   at a coarser level.
 *
 * The answer is cached in one transient per site. Its key covers the source
 * site, the revision and set time of the state, language, provider, place,
 * level and name format: any change on the source makes it miss, so a
 * following site never shows an old name.
 */
final class Resolver {

	/**
	 * Transient (per site) with { key, name }.
	 *
	 * @var string
	 */
	public const string CACHE = 'hejlocation_current_name';

	/**
	 * How long a name is cached.
	 *
	 * @var int
	 */
	public const int CACHE_TTL = 12 * HOUR_IN_SECONDS;

	/**
	 * Name of the current location on the current site.
	 *
	 * @param Current_Location $location State.
	 * @param Precision        $level    Output level (never finer than the stored one).
	 * @param int              $source   Site that keeps the state.
	 * @return string Empty if no name is known.
	 */
	public function name( Current_Location $location, Precision $level, int $source ): string {
		$level = Precision::coarser( $level, $location->precision );

		if ( Name_Origin::MANUAL === $location->name_origin && '' !== $location->name && $level === $location->precision ) {
			return $location->name;
		}

		$settings = new Settings();
		$lang     = Language::current();
		$key      = md5(
			(string) wp_json_encode(
				array( $source, $location->revision, $location->set_at, $lang, $location->provider, $location->place_id, $level->value, $settings->get( 'name_format' ), $location->latitude, $location->longitude )
			)
		);

		$cached = get_transient( self::CACHE );

		if ( is_array( $cached ) && isset( $cached['key'], $cached['name'] ) && $key === $cached['key'] && is_string( $cached['name'] ) ) {
			return $cached['name'];
		}

		$place = $this->place( $location, $level, $lang );
		$name  = null === $place ? '' : ( new Formatter( $settings ) )->format( $place );

		set_transient(
			self::CACHE,
			array(
				'key'  => $key,
				'name' => $name,
			),
			self::CACHE_TTL
		);

		return $name;
	}

	/**
	 * Place at the output level.
	 *
	 * @param Current_Location $location State.
	 * @param Precision        $level    Output level.
	 * @param string           $lang     Language.
	 * @return Place|null
	 */
	private function place( Current_Location $location, Precision $level, string $lang ): ?Place {
		$provider = Providers::active();

		if ( $level === $location->precision && '' !== $location->place_id && $provider->id() === $location->provider ) {
			$place = $provider->get( $location->place_id, $lang );

			if ( null !== $place ) {
				return $place;
			}
		}

		return $provider->reverse( $location->latitude, $location->longitude, $lang, $level );
	}
}
