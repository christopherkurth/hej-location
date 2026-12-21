/**
 * Building and comparing locations in the editor.
 */
import { FIELDS, reversePlace } from './api';
import config from './config';
import { coarser } from './precision';

/**
 * Whether coordinates are the placeholder 0/0 rather than a place.
 *
 * Same rule as Location::is_null_island() in PHP; the tolerance comes from
 * there through the configuration.
 *
 * @param {number} lat Latitude.
 * @param {number} lng Longitude.
 * @return {boolean} Whether both are (almost) 0.
 */
export function isNullIsland( lat, lng ) {
	const tolerance = Number( config.nullIsland ) || 0.0001;

	return Math.abs( lat ) < tolerance && Math.abs( lng ) < tolerance;
}

/**
 * Current time as ISO 8601 in UTC without milliseconds.
 *
 * @return {string} Time.
 */
export function now() {
	return new Date().toISOString().replace( /\.\d{3}Z$/, 'Z' );
}

/**
 * A new location with the defaults: public, automatic name.
 *
 * @param {Object} fields Fields to set.
 * @return {Object} Location.
 */
export function newLocation( fields ) {
	return {
		address: '',
		country_code: '',
		name_origin: 'auto',
		source: 'manual',
		public: true,
		captured_at: now(),
		...fields,
	};
}

/**
 * Looks up the place for the coordinates and precision of a location.
 *
 * Always updates the country code and the remembered automatic name; the
 * place name itself only while it is automatic. If the answer is only a
 * region or country (sparse area, base data only), the precision becomes
 * that coarse too; the coordinates stay unchanged.
 *
 * @param {Object} location Location.
 * @return {Promise<{location: Object, limited: boolean}>} Updated location.
 */
export async function withPlaceName( location ) {
	let place = null;

	try {
		place = await reversePlace(
			location.lat,
			location.lng,
			location.precision
		);
	} catch {
		// No name is no reason to lose the location; the author can type one.
		place = null;
	}

	const autoAddress = place && place.address ? place.address : '';
	const precision =
		place && 'locality' !== place.type
			? coarser( location.precision, place.precision )
			: location.precision;

	return {
		location: {
			...location,
			precision,
			country_code:
				place && place.country_code
					? place.country_code
					: location.country_code || '',
			address:
				'auto' === location.name_origin
					? autoAddress
					: location.address,
			autoAddress,
		},
		limited: !! ( place && place.limited ),
	};
}

/**
 * Whether two locations are the same for saving.
 *
 * @param {Object|null} a First location.
 * @param {Object|null} b Second location.
 * @return {boolean} Same.
 */
export function sameLocation( a, b ) {
	if ( ! a || ! b ) {
		return ! a && ! b;
	}

	return FIELDS.every(
		( key ) => String( a[ key ] ?? '' ) === String( b[ key ] ?? '' )
	);
}

/**
 * Attachment IDs of image and gallery blocks, including inner blocks.
 *
 * @param {Array} blocks Blocks of the block editor.
 * @return {number[]} IDs.
 */
export function imageIds( blocks ) {
	const ids = [];

	const walk = ( list ) => {
		list.forEach( ( block ) => {
			const attributes = block.attributes || {};

			if ( 'core/image' === block.name && attributes.id ) {
				ids.push( Number( attributes.id ) );
			}

			if (
				'core/gallery' === block.name &&
				Array.isArray( attributes.ids )
			) {
				ids.push( ...attributes.ids.map( Number ) );
			}

			if ( block.innerBlocks && block.innerBlocks.length ) {
				walk( block.innerBlocks );
			}
		} );
	};

	walk( blocks || [] );

	return [ ...new Set( ids.filter( Boolean ) ) ];
}

/**
 * Carries the choice "use as current location" over to a new location.
 *
 * A location picked anew has no use_current; without this, the server
 * would keep the old choice while the checkbox showed the automatic one.
 *
 * @param {Object|null} next     New location.
 * @param {Object|null} previous Previous location.
 * @return {Object|null} New location with the previous choice.
 */
export function keepChoice( next, previous ) {
	if ( ! next || ! previous || undefined !== next.use_current ) {
		return next;
	}

	return undefined === previous.use_current
		? next
		: { ...next, use_current: previous.use_current };
}
