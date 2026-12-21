/**
 * Block editor: the "Location" panel in the document settings.
 *
 * Saving: when the post is saved (not on autosave or preview), the
 * location is written with PUT or DELETE, only if it changed. A change
 * bumps the helper meta _hej_location_rev, so "Save"/"Update" becomes
 * active even if nothing else changed.
 */
import { Notice, Spinner } from '@wordpress/components';
import {
	dispatch,
	select,
	subscribe,
	useDispatch,
	useSelect,
} from '@wordpress/data';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { getDate } from '@wordpress/date';
import { useEffect, useState } from '@wordpress/element';
import { addAction, doActionAsync } from '@wordpress/hooks';
import { __, _x, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { registerPlugin } from '@wordpress/plugins';

import LocationEditor from '../components/LocationEditor';
import UseAsCurrent from '../components/UseAsCurrent';
import config from '../lib/config';
import {
	deleteLocation,
	getLocation,
	imagesWithGps,
	saveLocation,
} from '../lib/api';
import { imageIds, keepChoice } from '../lib/location';
import { store } from './store';

/**
 * Marks the post as changed through the helper meta field.
 */
function bumpRevision() {
	const meta = select( editorStore ).getEditedPostAttribute( 'meta' ) || {};

	dispatch( editorStore ).editPost( {
		meta: {
			[ config.revKey ]: ( Number( meta[ config.revKey ] ) || 0 ) + 1,
		},
	} );
}

/**
 * Writes the location if it changed since the last load or save.
 *
 * Errors become an editor notice; the post is marked as changed again so
 * saving can be retried.
 */
async function persist() {
	const state = select( store );

	if ( ! state.isLoaded() || ! state.isDirty() ) {
		return;
	}

	const postId = select( editorStore ).getCurrentPostId();
	const current = state.getCurrent();

	try {
		const response = current
			? await saveLocation( postId, current )
			: await deleteLocation( postId );

		// Keep the editor-only details (accuracy, photo name) for the summary.
		const saved =
			current && response.location
				? { ...current, ...response.location }
				: response.location;

		dispatch( store ).saved( saved, response.legacy );
		dispatch( noticesStore ).removeNotice( 'hej-location-save' );
	} catch ( error ) {
		dispatch( noticesStore ).createErrorNotice(
			sprintf(
				/* translators: %s: error message */
				__( 'The location could not be saved: %s', 'hej-location' ),
				( error && error.message ) ||
					__( 'Unknown error.', 'hej-location' )
			),
			{ id: 'hej-location-save' }
		);
		bumpRevision();
	}
}

if ( 'function' === typeof doActionAsync ) {
	// Runs after the post was saved successfully and is awaited, so the
	// editor stays in its saving state until the location is written.
	addAction( 'editor.savePost', 'hej-location/save', ( post, options ) => {
		if ( options && ( options.isAutosave || options.isPreview ) ) {
			return undefined;
		}

		return persist();
	} );
} else {
	// Older editors without the async savePost action.
	let saving = false;

	subscribe( () => {
		const editor = select( editorStore );

		if ( editor.isSavingPost() && ! editor.isAutosavingPost() ) {
			saving = true;
		} else if ( saving && ! editor.isSavingPost() ) {
			saving = false;

			if ( editor.didPostSaveRequestSucceed() ) {
				persist();
			}
		}
	}, editorStore );
}

/**
 * Images with GPS data among the blocks and the featured image.
 *
 * @return {Promise<Array>} Images.
 */
function loadImages() {
	const ids = imageIds( select( 'core/block-editor' ).getBlocks() );
	const featured = Number(
		select( editorStore ).getEditedPostAttribute( 'featured_media' )
	);

	return imagesWithGps( featured ? [ featured, ...ids ] : ids );
}

/**
 * The panel.
 *
 * @return {Element} Element.
 */
function LocationPanel() {
	const { postId, loaded, current, legacy, post } = useSelect(
		( selectStore ) => {
			const editor = selectStore( editorStore );
			const date = editor.getEditedPostAttribute( 'date' );

			return {
				postId: editor.getCurrentPostId(),
				loaded: selectStore( store ).isLoaded(),
				current: selectStore( store ).getCurrent(),
				legacy: selectStore( store ).getLegacy(),
				post: {
					status: editor.getEditedPostAttribute( 'status' ),
					// The date is in the site's time zone; a floating date
					// becomes the moment of publishing.
					date:
						date && ! editor.isEditedPostDateFloating()
							? getDate( date )
							: null,
				},
			};
		},
		[]
	);
	const { loaded: setLoaded, setCurrent } = useDispatch( store );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		if ( ! postId || loaded ) {
			return;
		}

		getLocation( postId )
			.then( ( response ) =>
				setLoaded( response.location, response.legacy )
			)
			.catch( ( response ) =>
				setError(
					( response && response.message ) ||
						__(
							'The location could not be loaded.',
							'hej-location'
						)
				)
			);
	}, [ postId, loaded, setLoaded ] );

	function onChange( location ) {
		setCurrent( keepChoice( location, current ) );
		bumpRevision();
	}

	let content;
	if ( error ) {
		content = (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		);
	} else if ( ! loaded ) {
		content = <Spinner />;
	} else {
		content = (
			<>
				<LocationEditor
					value={ current }
					legacy={ legacy }
					onChange={ onChange }
					loadImages={ loadImages }
				/>
				<UseAsCurrent
					location={ current }
					post={ post }
					onChange={ onChange }
				/>
			</>
		);
	}

	return (
		<PluginDocumentSettingPanel
			name="hej-location"
			title={ _x( 'Location', 'editor panel title', 'hej-location' ) }
			className="hej-location-panel"
		>
			{ content }
		</PluginDocumentSettingPanel>
	);
}

registerPlugin( 'hej-location', { render: LocationPanel } );
