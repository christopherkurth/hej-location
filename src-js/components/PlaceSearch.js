/**
 * Place search: a combobox with suggestions from the place database.
 *
 * Not ComboboxControl: it filters its options by their label itself, so a
 * place found through another name ("Niederlande" for "The Netherlands")
 * would disappear from the list.
 */
import { useEffect, useRef, useState, useId } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { searchPlaces } from '../lib/api';
import { suggest } from '../lib/precision';
import { newLocation } from '../lib/location';

/**
 * Minimum query length (as in PHP).
 *
 * @type {number}
 */
const MIN_QUERY = 2;

/**
 * Wait after the last keystroke before searching, in milliseconds.
 *
 * @type {number}
 */
const DEBOUNCE = 250;

/**
 * "Place, Region, Country" of a search result.
 *
 * @param {Object} place Place.
 * @return {string} Text.
 */
function placeText( place ) {
	return [ place.name, place.region, place.country ]
		.filter(
			( part, index, parts ) => part && parts.indexOf( part ) === index
		)
		.join( ', ' );
}

/**
 * Search field with a list of suggestions.
 *
 * @param {Object}                                     props          Props.
 * @param {(location: Object, place?: Object) => void} props.onPick   Receives the new location and the place.
 * @param {(message: string) => void}                  props.onStatus Receives status messages.
 * @param {boolean}                                    props.disabled Whether another step is running.
 * @return {Element} Element.
 */
export default function PlaceSearch( { onPick, onStatus, disabled } ) {
	const id = useId();
	const [ query, setQuery ] = useState( '' );
	const [ results, setResults ] = useState( [] );
	const [ open, setOpen ] = useState( false );
	const [ active, setActive ] = useState( -1 );
	const [ failed, setFailed ] = useState( false );
	const controller = useRef( null );

	useEffect( () => {
		const text = query.trim();

		if ( text.length < MIN_QUERY ) {
			setResults( [] );
			setOpen( false );
			return undefined;
		}

		const timer = setTimeout( () => {
			if ( controller.current ) {
				controller.current.abort();
			}

			controller.current = new window.AbortController();

			searchPlaces( text, controller.current.signal )
				.then( ( places ) => {
					setFailed( false );
					setResults( places );
					setActive( places.length ? 0 : -1 );
					setOpen( true );
					onStatus(
						places.length
							? sprintf(
									/* translators: %d: number of places found */
									_n(
										'%d place found. Use the arrow keys to choose.',
										'%d places found. Use the arrow keys to choose.',
										places.length,
										'hej-location'
									),
									places.length
								)
							: __( 'No place found.', 'hej-location' )
					);
				} )
				.catch( ( error ) => {
					if ( error && 'AbortError' === error.name ) {
						return;
					}

					setFailed( true );
					setResults( [] );
					setOpen( false );
				} );
		}, DEBOUNCE );

		return () => clearTimeout( timer );
		// onStatus is a new function on every render of the parent.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ query ] );

	function choose( place ) {
		setOpen( false );
		setQuery( '' );
		setResults( [] );

		onPick(
			newLocation( {
				lat: place.latitude,
				lng: place.longitude,
				precision: suggest( place.precision ),
				source: 'manual',
				address: place.address,
				autoAddress: place.address,
				country_code: place.country_code,
			} ),
			place
		);
	}

	function onKeyDown( event ) {
		if ( ! open || ! results.length ) {
			return;
		}

		if ( 'ArrowDown' === event.key ) {
			event.preventDefault();
			setActive( ( active + 1 ) % results.length );
		} else if ( 'ArrowUp' === event.key ) {
			event.preventDefault();
			setActive( ( active - 1 + results.length ) % results.length );
		} else if ( 'Enter' === event.key && active >= 0 ) {
			event.preventDefault();
			choose( results[ active ] );
		} else if ( 'Escape' === event.key ) {
			event.preventDefault();
			setOpen( false );
		}
	}

	const listId = `${ id }-list`;
	const optionId = ( index ) => `${ id }-option-${ index }`;
	const expanded = open && results.length > 0;

	return (
		<div className="hej-location-search">
			<label className="hej-location-label" htmlFor={ `${ id }-input` }>
				{ __( 'Search for a place', 'hej-location' ) }
			</label>
			<input
				id={ `${ id }-input` }
				className="components-text-control__input hej-location-search__input"
				type="text"
				role="combobox"
				autoComplete="off"
				aria-autocomplete="list"
				aria-expanded={ expanded }
				aria-controls={ listId }
				aria-activedescendant={
					expanded && active >= 0 ? optionId( active ) : undefined
				}
				aria-describedby={ `${ id }-help` }
				value={ query }
				disabled={ disabled }
				onChange={ ( event ) => setQuery( event.target.value ) }
				onKeyDown={ onKeyDown }
				onBlur={ () => setTimeout( () => setOpen( false ), 150 ) }
				onFocus={ () => results.length && setOpen( true ) }
			/>
			<p id={ `${ id }-help` } className="hej-location-help">
				{ __( 'At least 2 letters, e.g. "Jena".', 'hej-location' ) }
			</p>
			<ul
				id={ listId }
				role="listbox"
				className="hej-location-search__list"
				aria-label={ __( 'Places', 'hej-location' ) }
				hidden={ ! expanded }
			>
				{ results.map( ( place, index ) => (
					// The input handles the keyboard (aria-activedescendant).
					// eslint-disable-next-line jsx-a11y/click-events-have-key-events
					<li
						key={ `${ place.provider }-${ place.id }` }
						id={ optionId( index ) }
						role="option"
						aria-selected={ index === active }
						className={
							index === active
								? 'hej-location-search__option is-active'
								: 'hej-location-search__option'
						}
						onMouseDown={ ( event ) => event.preventDefault() }
						onClick={ () => choose( place ) }
					>
						<span>{ placeText( place ) }</span>
						{ place.matched && (
							<small className="hej-location-search__matched">
								{ sprintf(
									/* translators: %s: name the search matched, e.g. "The Netherlands" */
									__( 'found via “%s”', 'hej-location' ),
									place.matched
								) }
							</small>
						) }
					</li>
				) ) }
			</ul>
			{ failed && (
				<p className="hej-location-help">
					{ __(
						'The search failed. Please try again.',
						'hej-location'
					) }
				</p>
			) }
		</div>
	);
}
