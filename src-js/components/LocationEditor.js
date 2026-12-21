/**
 * The location editor shared by the block editor panel and the classic
 * meta box. Controlled: the parent holds the location and saves it with
 * the post.
 *
 * Views:
 * - choose:  no location (or "choose another"): the three ways in
 * - edit:    the suggestion, adjustable before saving
 * - summary: a set location with "Change" and "Remove"
 *
 * Status messages go to a visually hidden live region only: they are for
 * screen readers, the views themselves show what happened.
 */
import {
	Button,
	ExternalLink,
	Notice,
	PanelRow,
	VisuallyHidden,
} from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import config from '../lib/config';
import { allowed, suggest } from '../lib/precision';
import { withPlaceName } from '../lib/location';
import CoordinateForm from './CoordinateForm';
import DeviceLocation from './DeviceLocation';
import PhotoPicker from './PhotoPicker';
import PlaceSearch from './PlaceSearch';
import Suggestion from './Suggestion';
import Summary from './Summary';

import './location-editor.scss';

/**
 * Hint while only the base data of the place database is loaded.
 *
 * @return {Element} Element.
 */
function LimitedNotice() {
	return (
		<Notice status="info" isDismissible={ false }>
			{ __(
				'Only the base data of the place database is loaded, so places are found at most as countries.',
				'hej-location'
			) }{ ' ' }
			{ config.settingsUrl ? (
				<a href={ config.settingsUrl }>
					{ __( 'Load the full version', 'hej-location' ) }
				</a>
			) : (
				__(
					'An administrator can load the full version.',
					'hej-location'
				)
			) }
		</Notice>
	);
}

/**
 * Location editor.
 *
 * @param {Object}                                       props            Props.
 * @param {Object|null}                                  props.value      Current location (null: none).
 * @param {Object|null}                                  props.legacy     Geodata of other code that can be adopted.
 * @param {(location: ?Object) => void}                  props.onChange   Receives the new location or null.
 * @param {(refresh: boolean) => Promise<Array<Object>>} props.loadImages Returns a promise of the images with GPS data.
 * @param {boolean}                                      props.canRefresh Whether the photo list offers "Read again".
 * @return {Element} Element.
 */
export default function LocationEditor( {
	value,
	legacy,
	onChange,
	loadImages,
	canRefresh = false,
} ) {
	const [ view, setView ] = useState( value ? 'summary' : 'choose' );
	const [ busy, setBusy ] = useState( false );
	const [ status, setStatus ] = useState( '' );
	const [ limited, setLimited ] = useState( !! config.limited );
	const [ showCoordinates, setShowCoordinates ] = useState( false );
	const heading = useRef( null );
	const mounted = useRef( false );

	// Move the focus to the new view after each step (not on the first
	// render, which must not take the focus away from the editor).
	useEffect( () => {
		if ( mounted.current && heading.current ) {
			heading.current.focus();
		}

		mounted.current = true;
	}, [ view ] );

	/**
	 * Looks up the place name and makes the location the suggestion.
	 *
	 * @param {Object}  location Location.
	 * @param {boolean} lookup   Whether the name must be looked up.
	 */
	async function apply( location, lookup = true ) {
		setBusy( true );
		setStatus( __( 'Looking up the place …', 'hej-location' ) );

		let next = location;

		if ( lookup ) {
			const result = await withPlaceName( location );
			next = result.location;
			setLimited( result.limited || !! config.limited );
		}

		setBusy( false );
		setStatus(
			next.address
				? __(
						'Suggestion ready. Check it before saving.',
						'hej-location'
					)
				: __( 'No place name found. You can type one.', 'hej-location' )
		);
		onChange( next );
		setView( 'edit' );
	}

	function pickPlace( location, place ) {
		// The name of the search hit fits only if the precision stayed.
		apply( location, location.precision !== place.precision );
	}

	function adopt() {
		apply( {
			lat: legacy.lat,
			lng: legacy.lng,
			address: legacy.address,
			country_code: '',
			precision: suggest( config.defaultPrecision || 'locality' ),
			name_origin: legacy.address ? 'manual' : 'auto',
			source: 'adopted',
			public: !! legacy.public,
			captured_at: '',
		} );
	}

	async function changePrecision( precision ) {
		apply( { ...value, precision: allowed( precision ) } );
	}

	async function restoreName() {
		apply( { ...value, name_origin: 'auto' } );
	}

	function remove() {
		onChange( null );
		setStatus(
			__(
				'The location will be removed when you save the post.',
				'hej-location'
			)
		);
		setView( 'choose' );
	}

	return (
		<div className="hej-location-editor">
			<VisuallyHidden as="p" role="status" aria-live="polite">
				{ status }
			</VisuallyHidden>

			{ /* No heading: the panel or meta box title already says "Location". */ }
			{ 'summary' === view && value && (
				<Summary
					location={ value }
					onEdit={ () => setView( 'edit' ) }
					onRemove={ remove }
					focusRef={ heading }
				/>
			) }

			{ 'edit' === view && value && (
				<>
					<h3
						ref={ heading }
						tabIndex="-1"
						className="hej-location-heading"
					>
						{ __( 'Suggestion', 'hej-location' ) }
					</h3>
					{ limited && <LimitedNotice /> }
					<Suggestion
						location={ value }
						onChange={ onChange }
						onPrecision={ changePrecision }
						onRestoreName={ restoreName }
						disabled={ busy }
					/>
					<div className="hej-location-actions">
						<Button
							variant="primary"
							onClick={ () => setView( 'summary' ) }
							disabled={ busy }
							accessibleWhenDisabled
							__next40pxDefaultSize
						>
							{ __( 'Done', 'hej-location' ) }
						</Button>
						<Button
							variant="tertiary"
							onClick={ () => setView( 'choose' ) }
							disabled={ busy }
							accessibleWhenDisabled
							__next40pxDefaultSize
						>
							{ __( 'Choose another place', 'hej-location' ) }
						</Button>
					</div>
					<p className="hej-location-help">
						{ __(
							'The location is saved together with the post.',
							'hej-location'
						) }
					</p>
				</>
			) }

			{ ( 'choose' === view || ! value ) && (
				<>
					<h3
						ref={ heading }
						tabIndex="-1"
						className="hej-location-heading"
					>
						{ value
							? __( 'Choose another place', 'hej-location' )
							: __( 'Add a location', 'hej-location' ) }
					</h3>

					{ ! value && legacy && legacy.invalid && (
						<Notice status="warning" isDismissible={ false }>
							{ __(
								'Existing location data is invalid (0/0).',
								'hej-location'
							) }
						</Notice>
					) }

					{ ! value && legacy && ! legacy.invalid && (
						<Notice status="info" isDismissible={ false }>
							<p>
								{ __(
									'Existing location data found.',
									'hej-location'
								) }{ ' ' }
								{ legacy.address ||
									`${ legacy.lat }, ${ legacy.lng }` }
							</p>
							<Button
								variant="secondary"
								onClick={ adopt }
								disabled={ busy }
								accessibleWhenDisabled
								__next40pxDefaultSize
							>
								{ __( 'Adopt', 'hej-location' ) }
							</Button>
						</Notice>
					) }

					{ limited && <LimitedNotice /> }

					<DeviceLocation
						onPick={ apply }
						onStatus={ setStatus }
						disabled={ busy }
					/>
					<PhotoPicker
						loadImages={ loadImages }
						canRefresh={ canRefresh }
						onPick={ apply }
						onStatus={ setStatus }
						disabled={ busy }
					/>
					<PlaceSearch
						onPick={ pickPlace }
						onStatus={ setStatus }
						disabled={ busy }
					/>

					<PanelRow>
						<Button
							variant="link"
							aria-expanded={ showCoordinates }
							onClick={ () =>
								setShowCoordinates( ! showCoordinates )
							}
						>
							{ __( 'Enter coordinates', 'hej-location' ) }
						</Button>
					</PanelRow>
					{ showCoordinates && (
						<CoordinateForm onPick={ apply } disabled={ busy } />
					) }

					{ value && (
						<Button
							variant="tertiary"
							onClick={ () => setView( 'summary' ) }
							__next40pxDefaultSize
						>
							{ __( 'Cancel', 'hej-location' ) }
						</Button>
					) }
				</>
			) }

			{ /* The attribution belongs where place data is searched and suggested. */ }
			{ ( 'summary' !== view || ! value ) && (
				<p className="hej-location-help">
					<ExternalLink href="https://www.geonames.org/">
						{ __( 'Place data: GeoNames', 'hej-location' ) }
					</ExternalLink>
				</p>
			) }
		</div>
	);
}
