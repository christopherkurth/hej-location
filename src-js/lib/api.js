/**
 * REST requests of the editor (namespace hej-location/v1).
 */
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';

import config from './config';

const NAMESPACE = '/hej-location/v1';

/**
 * Fields of a location as the endpoint and the meta box accept them.
 *
 * @type {string[]}
 */
export const FIELDS = [
	'lat',
	'lng',
	'address',
	'country_code',
	'precision',
	'name_origin',
	'source',
	'public',
	'captured_at',
	'use_current',
];

/**
 * A location without the editor-only fields (accuracy, autoAddress …).
 * use_current is left out while it is undefined, so the server keeps it.
 *
 * @param {Object} location Location.
 * @return {Object} Payload.
 */
export function toPayload( location ) {
	const payload = {};

	FIELDS.forEach( ( key ) => {
		payload[ key ] = location[ key ];
	} );

	return payload;
}

/**
 * Location and legacy Geodata of a post.
 *
 * @param {number} postId Post ID.
 * @return {Promise<Object>} { location, legacy }.
 */
export function getLocation( postId ) {
	return apiFetch( { path: `${ NAMESPACE }/posts/${ postId }/location` } );
}

/**
 * Saves the location of a post.
 *
 * @param {number} postId   Post ID.
 * @param {Object} location Location.
 * @return {Promise<Object>} { location, legacy }.
 */
export function saveLocation( postId, location ) {
	return apiFetch( {
		path: `${ NAMESPACE }/posts/${ postId }/location`,
		method: 'PUT',
		data: toPayload( location ),
	} );
}

/**
 * Removes the location of a post.
 *
 * @param {number} postId Post ID.
 * @return {Promise<Object>} { location, legacy }.
 */
export function deleteLocation( postId ) {
	return apiFetch( {
		path: `${ NAMESPACE }/posts/${ postId }/location`,
		method: 'DELETE',
	} );
}

/**
 * Places whose name starts with the query.
 *
 * @param {string}      query  Query.
 * @param {AbortSignal} signal Abort signal.
 * @return {Promise<Array>} Places.
 */
export function searchPlaces( query, signal ) {
	return apiFetch( {
		path: addQueryArgs( `${ NAMESPACE }/places`, {
			search: query,
			lang: config.lang,
			limit: 8,
		} ),
		signal,
	} );
}

/**
 * The place at coordinates.
 *
 * @param {number} lat       Latitude.
 * @param {number} lng       Longitude.
 * @param {string} precision Precision.
 * @return {Promise<Object|null>} Place with address and limited.
 */
export function reversePlace( lat, lng, precision ) {
	return apiFetch( {
		path: addQueryArgs( `${ NAMESPACE }/places/reverse`, {
			lat,
			lng,
			precision,
			lang: config.lang,
		} ),
	} );
}

/**
 * Images with GPS data among the given attachments.
 *
 * @param {number[]} ids     Attachment IDs (at most 50).
 * @param {boolean}  refresh Read the files again.
 * @return {Promise<Array>} Images.
 */
export function imagesWithGps( ids, refresh = false ) {
	if ( ! ids.length ) {
		return Promise.resolve( [] );
	}

	const args = { ids: ids.slice( 0, 50 ).join( ',' ) };

	if ( refresh ) {
		args.refresh = 1;
	}

	return apiFetch( {
		path: addQueryArgs( `${ NAMESPACE }/attachments/gps`, args ),
	} );
}

/**
 * The current location with source and times (users who may set it).
 *
 * @return {Promise<Object>} Editor state.
 */
export function getCurrent() {
	return apiFetch( {
		path: addQueryArgs( `${ NAMESPACE }/current`, { context: 'edit' } ),
	} );
}

/**
 * Sets the current location; the server takes now as its time.
 *
 * @param {Object} location Location (lat, lng, precision, address, name_origin, source).
 * @return {Promise<Object>} Editor state.
 */
export function saveCurrent( location ) {
	return apiFetch( {
		path: `${ NAMESPACE }/current`,
		method: 'PUT',
		data: {
			lat: location.lat,
			lng: location.lng,
			precision: location.precision,
			address: location.address,
			name_origin: location.name_origin,
			source: 'device' === location.source ? 'device' : 'manual',
		},
	} );
}

/**
 * Empties the current location.
 *
 * @return {Promise<Object>} Editor state.
 */
export function deleteCurrent() {
	return apiFetch( { path: `${ NAMESPACE }/current`, method: 'DELETE' } );
}
