/**
 * Dashboard: shows and updates the current location of the site.
 *
 * The same components as the editor panel (device location, search,
 * suggestion). Saving goes to hej-location/v1/current right away; on a
 * following site the server writes into the source site.
 *
 * Views: summary (the state, or the two ways in when there is none),
 * choose (the two ways in, after "Set again"), edit (the suggestion).
 * Status messages go to a visually hidden live region.
 */
import {
	Button,
	ExternalLink,
	Icon,
	Notice,
	VisuallyHidden,
} from '@wordpress/components';
import { dateI18n, getSettings, humanTimeDiff } from '@wordpress/date';
import {
	createInterpolateElement,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { deleteCurrent, getCurrent, saveCurrent } from '../lib/api';
import config from '../lib/config';
import { clock, globe, mapMarker, mobile, pencil, post } from '../lib/icons';
import { withPlaceName } from '../lib/location';
import { allowed, label } from '../lib/precision';
import Chip from './Chip';
import DeviceLocation from './DeviceLocation';
import PlaceSearch from './PlaceSearch';
import Suggestion from './Suggestion';
import { RemoveAction, precisionHint } from './Summary';

/**
 * How long the success message stays, in milliseconds.
 *
 * @type {number}
 */
const SUCCESS_TIME = 4000;

/**
 * Icons per source of the current location.
 *
 * @type {Object<string, Element>}
 */
const SOURCE_ICONS = {
	post,
	device: mobile,
	manual: pencil,
};

/**
 * Where the state comes from, as text with an optional post link.
 *
 * @param {Object} props         Props.
 * @param {Object} props.current Current state.
 * @return {Element} Element.
 */
function Origin( { current } ) {
	if ( 'post' === current.source && current.post ) {
		return createInterpolateElement(
			/* translators: <post /> is the linked post title */
			__( 'from post “<post />”', 'hej-location' ),
			{ post: <a href={ current.post.url }>{ current.post.title }</a> }
		);
	}

	if ( 'post' === current.source ) {
		return __( 'from a post', 'hej-location' );
	}

	return 'device' === current.source
		? __( 'from your device', 'hej-location' )
		: __( 'set by hand', 'hej-location' );
}

/**
 * Text of the source chip.
 *
 * @param {Object} current Current state.
 * @return {string} Text.
 */
function sourceHint( current ) {
	if ( 'post' === current.source ) {
		return __( 'Source: a post', 'hej-location' );
	}

	return 'device' === current.source
		? __( 'Source: your device', 'hej-location' )
		: __( 'Source: set by hand', 'hej-location' );
}

/**
 * "current · 21 hours left" or "expired · 2 days ago", with a hint.
 *
 * @param {Object} props       Props.
 * @param {Object} props.state Editor state.
 * @param {number} props.now   Time in milliseconds.
 * @return {Element} Element.
 */
function FreshnessChip( { state, now } ) {
	const current = state.current;
	const expires = Date.parse( current.expires_at );
	const datetime = getSettings().formats.datetime;
	const left = expires - now;

	if ( current.stale || left <= 0 ) {
		return (
			<Chip
				icon={ clock }
				tone="warning"
				text={ sprintf(
					/* translators: %s: relative time, e.g. "2 days ago" */
					__( 'expired · %s', 'hej-location' ),
					humanTimeDiff( current.expires_at, now )
				) }
				hint={
					'hide' === state.mode
						? __(
								'The period is over: the location is hidden on the site.',
								'hej-location'
							)
						: __(
								'The period is over: the site shows "Last in …".',
								'hej-location'
							)
				}
			/>
		);
	}

	const hours = Math.ceil( left / 3600000 );
	const minutes = Math.max( 1, Math.ceil( left / 60000 ) );
	const text =
		left >= 3600000
			? sprintf(
					/* translators: %d: number of hours */
					_n(
						'current · %d hour left',
						'current · %d hours left',
						hours,
						'hej-location'
					),
					hours
				)
			: sprintf(
					/* translators: %d: number of minutes */
					_n(
						'current · %d minute left',
						'current · %d minutes left',
						minutes,
						'hej-location'
					),
					minutes
				);

	return (
		<Chip
			icon={ clock }
			tone="success"
			text={ text }
			hint={ sprintf(
				/* translators: %s: date and time */
				__( 'Current until %s.', 'hej-location' ),
				dateI18n( datetime, current.expires_at )
			) }
		/>
	);
}

/**
 * The state: marker and name, chips, origin and actions.
 *
 * @param {Object}     props          Props.
 * @param {Object}     props.state    Editor state.
 * @param {number}     props.now      Time in milliseconds.
 * @param {boolean}    props.busy     Whether a request runs.
 * @param {() => void} props.onAgain  Opens the two ways in.
 * @param {() => void} props.onRemove Removes the current location.
 * @param {Object}     props.focusRef Ref for the element that gets the focus.
 * @return {Element} Element.
 */
function Status( { state, now, busy, onAgain, onRemove, focusRef } ) {
	const current = state.current;

	return (
		<div className="hej-location-summary">
			<p
				ref={ focusRef }
				tabIndex="-1"
				className="hej-location-summary__place"
			>
				<Icon icon={ mapMarker } size={ 24 } />
				<strong className="hej-location-summary__name">
					{ current.name }
				</strong>
			</p>
			<ul className="hej-location-chips">
				<li>
					<FreshnessChip state={ state } now={ now } />
				</li>
				<li>
					<Chip
						icon={ globe }
						text={ label( current.precision ) }
						hint={ precisionHint( current.precision ) }
					/>
				</li>
				<li>
					<Chip
						icon={ SOURCE_ICONS[ current.source ] || pencil }
						hint={ sourceHint( current ) }
					/>
				</li>
			</ul>
			<p className="hej-location-help hej-location-current-widget__origin">
				<Origin current={ current } />
				{ ' · ' }
				<time
					dateTime={ current.event_at }
					title={ dateI18n(
						getSettings().formats.datetime,
						current.event_at
					) }
				>
					{ humanTimeDiff( current.event_at, now ) }
				</time>
			</p>
			<div className="hej-location-summary__actions">
				<Button
					variant="secondary"
					onClick={ onAgain }
					disabled={ busy }
					accessibleWhenDisabled
					__next40pxDefaultSize
				>
					{ __( 'Set again', 'hej-location' ) }
				</Button>
				<RemoveAction
					onRemove={ onRemove }
					label={ __( 'Remove current location', 'hej-location' ) }
					question={ __(
						'Remove the current location?',
						'hej-location'
					) }
					disabled={ busy }
				/>
			</div>
		</div>
	);
}

/**
 * The two ways in: the device location and the place search.
 *
 * @param {Object}                                    props          Props.
 * @param {boolean}                                   props.busy     Whether a request runs.
 * @param {(location: Object) => void}                props.onDevice Receives the device location.
 * @param {(location: Object, place: Object) => void} props.onPlace  Receives a found place.
 * @param {(message: string) => void}                 props.onStatus Receives status messages.
 * @return {Element} Element.
 */
function Ways( { busy, onDevice, onPlace, onStatus } ) {
	const [ searching, setSearching ] = useState( false );
	const box = useRef( null );

	useEffect( () => {
		const input =
			searching && box.current && box.current.querySelector( 'input' );

		if ( input ) {
			input.focus();
		}
	}, [ searching ] );

	return (
		<div ref={ box } className="hej-location-current-widget__ways">
			<div className="hej-location-current-widget__buttons">
				<DeviceLocation
					variant="primary"
					onPick={ onDevice }
					onStatus={ onStatus }
					disabled={ busy }
				/>
				{ ! searching && (
					<Button
						variant="secondary"
						onClick={ () => setSearching( true ) }
						disabled={ busy }
						accessibleWhenDisabled
						__next40pxDefaultSize
					>
						{ __( 'Search for a place', 'hej-location' ) }
					</Button>
				) }
			</div>
			{ searching && (
				<PlaceSearch
					onPick={ onPlace }
					onStatus={ onStatus }
					disabled={ busy }
				/>
			) }
		</div>
	);
}

/**
 * The widget.
 *
 * @param {Object} props         Props.
 * @param {Object} props.initial Editor state rendered with the page.
 * @return {Element} Element.
 */
export default function CurrentEditor( { initial } ) {
	const [ state, setState ] = useState( initial );
	const [ view, setView ] = useState( 'summary' );
	const [ draft, setDraft ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ status, setStatus ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const [ success, setSuccess ] = useState( '' );
	const [ now, setNow ] = useState( Date.now() );
	// Raised after each step; the live refresh on load must not move the focus.
	const [ step, setStep ] = useState( 0 );
	const focus = useRef( null );
	const mounted = useRef( false );

	// The page may have been open for a while: fetch the live state once.
	useEffect( () => {
		getCurrent()
			.then( setState )
			.catch( () => {} );
	}, [] );

	// "21 hours left" keeps counting while the dashboard stays open.
	useEffect( () => {
		const timer = setInterval( () => setNow( Date.now() ), 60000 );

		return () => clearInterval( timer );
	}, [] );

	useEffect( () => {
		if ( ! success ) {
			return undefined;
		}

		const timer = setTimeout( () => setSuccess( '' ), SUCCESS_TIME );

		return () => clearTimeout( timer );
	}, [ success ] );

	// Focus the new view after each step, not on the first render.
	useEffect( () => {
		if ( mounted.current && focus.current ) {
			focus.current.focus();
		}

		mounted.current = true;
	}, [ view, step ] );

	async function apply( location, lookup = true ) {
		setBusy( true );
		setStatus( __( 'Looking up the place …', 'hej-location' ) );

		const next = lookup
			? ( await withPlaceName( location ) ).location
			: location;

		setBusy( false );
		setStatus(
			next.address
				? __(
						'Suggestion ready. Check it before saving.',
						'hej-location'
					)
				: __( 'No place name found. You can type one.', 'hej-location' )
		);
		setDraft( { ...next, public: true } );
		setView( 'edit' );
	}

	function pickPlace( location, place ) {
		apply( location, location.precision !== place.precision );
	}

	async function run( request, done ) {
		setBusy( true );
		setError( '' );
		setSuccess( '' );

		try {
			setState( await request() );
			setStatus( done );
			setSuccess( done );
			setDraft( null );
			setView( 'summary' );
			setStep( ( value ) => value + 1 );
			setNow( Date.now() );
		} catch ( response ) {
			setError(
				( response && response.message ) ||
					__( 'Unknown error.', 'hej-location' )
			);
		}

		setBusy( false );
	}

	const shared = state.shared_with || [];
	const ways = (
		<Ways
			busy={ busy }
			onDevice={ apply }
			onPlace={ pickPlace }
			onStatus={ setStatus }
		/>
	);

	return (
		<div className="hej-location-editor hej-location-current-widget__app">
			<VisuallyHidden as="p" role="status" aria-live="polite">
				{ status }
			</VisuallyHidden>

			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }

			{ success && (
				<Notice status="success" onRemove={ () => setSuccess( '' ) }>
					{ success }
				</Notice>
			) }

			{ 'summary' === view && state.current && (
				<Status
					state={ state }
					now={ now }
					busy={ busy }
					onAgain={ () => setView( 'choose' ) }
					onRemove={ () =>
						run(
							deleteCurrent,
							__(
								'The current location was removed.',
								'hej-location'
							)
						)
					}
					focusRef={ focus }
				/>
			) }

			{ 'summary' === view && ! state.current && (
				<>
					<p
						ref={ focus }
						tabIndex="-1"
						className="hej-location-current-widget__empty"
					>
						{ __( 'No current location is set.', 'hej-location' ) }
					</p>
					{ ways }
				</>
			) }

			{ 'choose' === view && (
				<>
					<p
						ref={ focus }
						tabIndex="-1"
						className="hej-location-current-widget__empty"
					>
						{ __( 'Where are you?', 'hej-location' ) }
					</p>
					{ ways }
					<div className="hej-location-actions">
						<Button
							variant="tertiary"
							onClick={ () => setView( 'summary' ) }
							__next40pxDefaultSize
						>
							{ __( 'Cancel', 'hej-location' ) }
						</Button>
					</div>
				</>
			) }

			{ 'edit' === view && draft && (
				<>
					<p
						ref={ focus }
						tabIndex="-1"
						className="hej-location-current-widget__empty"
					>
						{ __( 'Suggestion', 'hej-location' ) }
					</p>
					<Suggestion
						location={ draft }
						onChange={ setDraft }
						onPrecision={ ( precision ) =>
							apply( {
								...draft,
								precision: allowed( precision ),
							} )
						}
						onRestoreName={ () =>
							apply( { ...draft, name_origin: 'auto' } )
						}
						disabled={ busy }
						showPublic={ false }
					/>
					<div className="hej-location-current-widget__buttons">
						<Button
							variant="primary"
							isBusy={ busy }
							onClick={ () =>
								run(
									() => saveCurrent( draft ),
									__(
										'The current location was saved.',
										'hej-location'
									)
								)
							}
							disabled={ busy }
							accessibleWhenDisabled
							__next40pxDefaultSize
						>
							{ __( 'Save', 'hej-location' ) }
						</Button>
						<Button
							variant="tertiary"
							onClick={ () =>
								setView( state.current ? 'choose' : 'summary' )
							}
							disabled={ busy }
							accessibleWhenDisabled
							__next40pxDefaultSize
						>
							{ __( 'Choose another place', 'hej-location' ) }
						</Button>
					</div>
					<p className="hej-location-help">
						{ __(
							'The current location is public. Its exact coordinates are never shown.',
							'hej-location'
						) }
					</p>
				</>
			) }

			{ shared.length > 0 && (
				<p className="hej-location-help">
					{ sprintf(
						/* translators: %s: comma-separated site names */
						__( 'Also applies to: %s', 'hej-location' ),
						shared.join( ', ' )
					) }
				</p>
			) }

			{ ( 'edit' === view || config.currentSettingsUrl ) && (
				<p className="hej-location-help hej-location-current-widget__footer">
					{ 'edit' === view && (
						<ExternalLink href="https://www.geonames.org/">
							{ __( 'Place data: GeoNames', 'hej-location' ) }
						</ExternalLink>
					) }
					{ config.currentSettingsUrl && (
						<a
							className="hej-location-current-widget__settings"
							href={ config.currentSettingsUrl }
						>
							{ __( 'Settings', 'hej-location' ) }
						</a>
					) }
				</p>
			) }
		</div>
	);
}
