/**
 * Classic editor: the "Location" meta box.
 *
 * Renders the same LocationEditor as the block editor panel. The state goes
 * into two hidden fields and is saved with the post (save_post in PHP).
 */
import { createRoot, useState } from '@wordpress/element';

import LocationEditor from '../components/LocationEditor';
import config from '../lib/config';
import { imagesWithGps, toPayload } from '../lib/api';
import { sameLocation } from '../lib/location';

const initial = ( config.initial && config.initial.location ) || null;
const legacy = ( config.initial && config.initial.legacy ) || null;

/**
 * Writes the state into the hidden fields.
 *
 * @param {Object|null} location Current location.
 */
function writeFields( location ) {
	const action = document.getElementById( 'hej-location-action' );
	const data = document.getElementById( 'hej-location-data' );

	if ( ! action || ! data ) {
		return;
	}

	if ( sameLocation( location, initial ) ) {
		action.value = 'keep';
		data.value = '';
	} else if ( location ) {
		action.value = 'save';
		data.value = JSON.stringify( toPayload( location ) );
	} else {
		action.value = 'delete';
		data.value = '';
	}
}

/**
 * Images the server found in the saved content and the featured image.
 *
 * @param {boolean} refresh Read the files again.
 * @return {Promise<Array>} Images.
 */
function loadImages( refresh ) {
	return imagesWithGps( config.imageIds || [], refresh );
}

/**
 * The meta box content.
 *
 * @return {Element} Element.
 */
function MetaBox() {
	const [ location, setLocation ] = useState( initial );

	function onChange( next ) {
		setLocation( next );
		writeFields( next );
	}

	return (
		<LocationEditor
			value={ location }
			legacy={ legacy }
			onChange={ onChange }
			loadImages={ loadImages }
			canRefresh
		/>
	);
}

const container = document.getElementById( 'hej-location-root' );

if ( container ) {
	createRoot( container ).render( <MetaBox /> );
}
