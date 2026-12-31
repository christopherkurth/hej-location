<?php
/**
 * WP-CLI: wp hej-location current.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Cli;

use HejChris\HejLocation\Current\Builder;
use HejChris\HejLocation\Current\Current_Source;
use HejChris\HejLocation\Current\Editor_State;
use HejChris\HejLocation\Current\Public_State;
use HejChris\HejLocation\Current\Store;
use HejChris\HejLocation\Location\Location_Input;
use HejChris\HejLocation\Location\Name_Origin;
use HejChris\HejLocation\Location\Precision;
use HejChris\HejLocation\Places\Language;
use HejChris\HejLocation\Places\Providers;
use InvalidArgumentException;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, sets and empties the current location of a site (use --url).
 *
 * On a following site, set and clear write into the source site.
 */
final class Current_Command {

	/**
	 * Shows the current location.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table or json. json includes the public answer of the REST endpoint.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp hej-location current get --url=example.com/en/
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function get( array $args, array $assoc_args ): void {
		unset( $args );

		$state  = ( new Editor_State() )->build();
		$public = ( new Public_State() )->build();

		if ( 'json' === ( $assoc_args['format'] ?? 'table' ) ) {
			WP_CLI::log(
				(string) wp_json_encode(
					array(
						'editor' => $state,
						'public' => $public,
					),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
				)
			);
			return;
		}

		$current = is_array( $state['current'] ) ? $state['current'] : array();
		$rows    = array(
			'active'      => $state['active'] ? 'yes' : 'no',
			'problem'     => $state['problem'],
			'source site' => $state['source_site']['id'] . ' (' . $state['source_site']['name'] . ')',
			'shared with' => implode( ', ', $state['shared_with'] ),
		);

		foreach ( array( 'name', 'country_code', 'precision', 'stored_precision', 'source', 'event_at', 'expires_at', 'set_at', 'set_by' ) as $key ) {
			$rows[ $key ] = isset( $current[ $key ] ) && is_scalar( $current[ $key ] ) ? (string) $current[ $key ] : '';
		}

		$rows['stale'] = isset( $current['stale'] ) ? ( $current['stale'] ? 'yes' : 'no' ) : '';
		$rows['post']  = isset( $current['post']['url'] ) ? $current['post']['title'] . ' <' . $current['post']['url'] . '>' : '';

		$items = array();
		foreach ( $rows as $field => $value ) {
			$items[] = array(
				'field' => $field,
				'value' => $value,
			);
		}

		WP_CLI\Utils\format_items( 'table', $items, array( 'field', 'value' ) );
	}

	/**
	 * Sets the current location (by hand, now).
	 *
	 * ## OPTIONS
	 *
	 * [<query>]
	 * : Place to search for; the first hit is used.
	 *
	 * [--lat=<lat>]
	 * : Latitude instead of a search.
	 *
	 * [--lng=<lng>]
	 * : Longitude instead of a search.
	 *
	 * [--precision=<precision>]
	 * : exact, locality, region or country. Default: the current location precision of the source site.
	 *
	 * [--name=<name>]
	 * : Place name as typed; shown as it is on every site.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hej-location current set Jena
	 *     wp hej-location current set --lat=50.927 --lng=11.589 --precision=region
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function set( array $args, array $assoc_args ): void {
		$store = new Store();

		if ( ! $store->is_active() ) {
			WP_CLI::error( 'The current location is switched off on this site or its source.' );
		}

		$precision = isset( $assoc_args['precision'] ) ? Precision::tryFrom( $assoc_args['precision'] ) : $store->source_settings()->current_precision();

		if ( null === $precision ) {
			WP_CLI::error( 'Unknown precision.' );
		}

		if ( isset( $args[0] ) && '' !== trim( $args[0] ) ) {
			$places = Providers::active()->search( $args[0], Language::current(), 1 );

			if ( array() === $places ) {
				WP_CLI::error( sprintf( 'No place found for "%s".', $args[0] ) );
			}

			$lat       = $places[0]->latitude;
			$lng       = $places[0]->longitude;
			$precision = Precision::coarser( $precision, $places[0]->precision() );
		} elseif ( isset( $assoc_args['lat'], $assoc_args['lng'] ) ) {
			$lat = $assoc_args['lat'];
			$lng = $assoc_args['lng'];
		} else {
			WP_CLI::error( 'Give a place to search for, or --lat and --lng.' );
		}

		$name = trim( (string) ( $assoc_args['name'] ?? '' ) );

		try {
			$location = Location_Input::from_array(
				array(
					'lat'         => $lat,
					'lng'         => $lng,
					'precision'   => $precision->value,
					'address'     => $name,
					'name_origin' => '' !== $name ? Name_Origin::MANUAL->value : Name_Origin::AUTO->value,
					'source'      => 'manual',
					'public'      => true,
				)
			);
		} catch ( InvalidArgumentException $e ) {
			WP_CLI::error( $e->getMessage() );
		}

		$store->set( ( new Builder( $store ) )->from_input( $location, Current_Source::MANUAL, get_current_user_id() ) );

		$details = ( new Public_State( $store ) )->details();

		WP_CLI::success(
			sprintf(
				'Current location set on site %d: %s (%s).',
				$store->source_site_id(),
				null === $details ? '(no name)' : $details['name'],
				null === $details ? $precision->value : $details['precision']
			)
		);
	}

	/**
	 * Empties the current location.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hej-location current clear --yes
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 * @return void
	 */
	public function clear( array $args, array $assoc_args ): void {
		unset( $args );

		$store = new Store();

		WP_CLI::confirm( sprintf( 'Empty the current location of site %d?', $store->source_site_id() ), $assoc_args );

		$store->clear();

		WP_CLI::success( 'Current location emptied.' );
	}
}
