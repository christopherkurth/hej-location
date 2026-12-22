/**
 * Store of the location in the block editor.
 *
 * The location is not post meta of the editor: it is loaded from and saved
 * to hej-location/v1/posts/<id>/location, so the stored coordinates
 * (_hej_location_exact) never enter the post's REST representation.
 */
import { createReduxStore, register } from '@wordpress/data';

import { sameLocation } from '../lib/location';

export const STORE_NAME = 'hej-location/editor';

const DEFAULT_STATE = {
	loaded: false,
	saved: null,
	current: null,
	legacy: null,
};

const actions = {
	loaded( saved, legacy ) {
		return { type: 'LOADED', saved, legacy };
	},
	setCurrent( current ) {
		return { type: 'SET_CURRENT', current };
	},
	saved( saved, legacy ) {
		return { type: 'SAVED', saved, legacy };
	},
};

function reducer( state = DEFAULT_STATE, action ) {
	switch ( action.type ) {
		case 'LOADED':
			return {
				loaded: true,
				saved: action.saved,
				current: action.saved,
				legacy: action.legacy,
			};
		case 'SET_CURRENT':
			return { ...state, current: action.current };
		case 'SAVED':
			return {
				...state,
				saved: action.saved,
				current: action.saved,
				legacy: action.legacy,
			};
		default:
			return state;
	}
}

const selectors = {
	isLoaded: ( state ) => state.loaded,
	getCurrent: ( state ) => state.current,
	getSaved: ( state ) => state.saved,
	getLegacy: ( state ) => state.legacy,
	isDirty: ( state ) =>
		state.loaded && ! sameLocation( state.current, state.saved ),
};

export const store = createReduxStore( STORE_NAME, {
	reducer,
	actions,
	selectors,
} );

register( store );
