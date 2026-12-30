<?php
/**
 * Location input from the editor.
 *
 * @package HejChris\HejLocation
 */

declare(strict_types=1);

namespace HejChris\HejLocation\Location;

use HejChris\HejLocation\Meta\Meta_Registry;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Turns submitted location data into a Location and back.
 *
 * The one validation for the REST endpoint and the classic meta box, so both
 * ways of saving accept exactly the same input.
 *
 * Input and output shape:
 * lat, lng, address, country_code, precision, name_origin, source, public, captured_at (ISO 8601).
 */
final class Location_Input {

	/**
	 * Longest place name in characters.
	 *
	 * @var int
	 */
	public const int MAX_ADDRESS = 200;

	/**
	 * Exception code: the coordinates are 0/0 (Location::is_null_island()).
	 *
	 * @var int
	 */
	public const int ERROR_NULL_ISLAND = 2;

	/**
	 * Builds a location from submitted data.
	 *
	 * Not typed: the data comes from a request.
	 *
	 * @param mixed $data Submitted data.
	 * @return Location
	 *
	 * @throws InvalidArgumentException If a required value is missing or invalid; code
	 *                                  ERROR_NULL_ISLAND for coordinates 0/0.
	 */
	public static function from_array( $data ): Location {
		if ( ! is_array( $data ) ) {
			throw new InvalidArgumentException( 'Location data must be an object.' );
		}

		$lat = Meta_Registry::coordinate( $data['lat'] ?? null, 90.0 );
		$lng = Meta_Registry::coordinate( $data['lng'] ?? null, 180.0 );

		if ( null === $lat || null === $lng ) {
			throw new InvalidArgumentException( 'Invalid coordinates.' );
		}

		if ( Location::is_null_island( $lat, $lng ) ) {
			throw new InvalidArgumentException( 'Coordinates 0/0 are no location.', self::ERROR_NULL_ISLAND ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed message and an integer code; never printed as HTML.
		}

		$precision   = Precision::tryFrom( self::string( $data['precision'] ?? '' ) );
		$name_origin = Name_Origin::tryFrom( self::string( $data['name_origin'] ?? '' ) );
		$source      = Source::tryFrom( self::string( $data['source'] ?? '' ) );

		if ( null === $precision || null === $name_origin || null === $source ) {
			throw new InvalidArgumentException( 'Invalid precision, name origin or source.' );
		}

		$address = mb_substr( sanitize_text_field( self::string( $data['address'] ?? '' ) ), 0, self::MAX_ADDRESS );
		// Privacy first: only an explicit true makes it public.
		$is_public   = true === filter_var( $data['public'] ?? false, FILTER_VALIDATE_BOOLEAN );
		$time        = self::string( $data['captured_at'] ?? '' );
		$captured_at = '' === $time ? false : strtotime( $time );

		return new Location(
			latitude: $lat,
			longitude: $lng,
			address: $address,
			country_code: Meta_Registry::sanitize_country( self::string( $data['country_code'] ?? '' ) ),
			precision: $precision,
			name_origin: $name_origin,
			source: $source,
			is_public: $is_public,
			captured_at: false === $captured_at ? null : $captured_at,
		);
	}

	/**
	 * Location as array for the editor; includes the exact coordinates.
	 *
	 * Only for people who may edit the post: never use it for public output.
	 *
	 * @param Location $location Location.
	 * @return array{lat: float, lng: float, address: string, country_code: string, precision: string, name_origin: string, source: string, public: bool, captured_at: string}
	 */
	public static function to_array( Location $location ): array {
		return array(
			'lat'          => $location->latitude,
			'lng'          => $location->longitude,
			'address'      => $location->address,
			'country_code' => $location->country_code,
			'precision'    => $location->precision->value,
			'name_origin'  => $location->name_origin->value,
			'source'       => $location->source->value,
			'public'       => $location->is_public,
			'captured_at'  => null === $location->captured_at ? '' : gmdate( 'Y-m-d\TH:i:s\Z', $location->captured_at ),
		);
	}

	/**
	 * JSON schema of the input, for REST route arguments.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function schema(): array {
		$values = static fn( array $cases ): array => array_map( static fn( \BackedEnum $c ): string => (string) $c->value, $cases );

		return array(
			'lat'          => array(
				'type'     => 'number',
				'minimum'  => -90,
				'maximum'  => 90,
				'required' => true,
			),
			'lng'          => array(
				'type'     => 'number',
				'minimum'  => -180,
				'maximum'  => 180,
				'required' => true,
			),
			'address'      => array(
				'type'      => 'string',
				'maxLength' => self::MAX_ADDRESS,
				'default'   => '',
			),
			'country_code' => array(
				'type'    => 'string',
				'pattern' => '^([A-Za-z]{2})?$',
				'default' => '',
			),
			'precision'    => array(
				'type'     => 'string',
				'enum'     => $values( Precision::cases() ),
				'required' => true,
			),
			'name_origin'  => array(
				'type'    => 'string',
				'enum'    => $values( Name_Origin::cases() ),
				'default' => Name_Origin::AUTO->value,
			),
			'source'       => array(
				'type'    => 'string',
				'enum'    => $values( Source::cases() ),
				'default' => Source::MANUAL->value,
			),
			'public'       => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'captured_at'  => array(
				'type'    => 'string',
				'default' => '',
			),
		);
	}

	/**
	 * A scalar as string, anything else as ''.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function string( mixed $value ): string {
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}
}
