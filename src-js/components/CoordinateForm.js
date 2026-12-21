/**
 * Coordinates typed by hand.
 */
import { Button, TextControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { suggest } from '../lib/precision';
import { isNullIsland, newLocation } from '../lib/location';

/**
 * A coordinate from text ("50,927" or "50.927"), or null.
 *
 * @param {string} text  Input.
 * @param {number} limit Absolute limit (90 or 180).
 * @return {number|null} Value.
 */
function parse( text, limit ) {
	const clean = String( text ).trim().replace( ',', '.' );

	if ( ! /^-?\d{1,3}(\.\d+)?$/.test( clean ) ) {
		return null;
	}

	const value = Number( clean );

	return Number.isFinite( value ) && Math.abs( value ) <= limit
		? value
		: null;
}

/**
 * Latitude and longitude fields.
 *
 * @param {Object}                                     props          Props.
 * @param {(location: Object, place?: Object) => void} props.onPick   Receives the new location.
 * @param {boolean}                                    props.disabled Whether another step is running.
 * @return {Element} Element.
 */
export default function CoordinateForm( { onPick, disabled } ) {
	const [ lat, setLat ] = useState( '' );
	const [ lng, setLng ] = useState( '' );
	const [ touched, setTouched ] = useState( false );

	const latValue = parse( lat, 90 );
	const lngValue = parse( lng, 180 );
	const nullIsland =
		null !== latValue &&
		null !== lngValue &&
		isNullIsland( latValue, lngValue );
	const valid = null !== latValue && null !== lngValue && ! nullIsland;

	function submit( event ) {
		event.preventDefault();
		setTouched( true );

		if ( valid ) {
			onPick(
				newLocation( {
					lat: Number( latValue.toFixed( 6 ) ),
					lng: Number( lngValue.toFixed( 6 ) ),
					precision: suggest( 'exact' ),
					source: 'manual',
				} )
			);
		}
	}

	// A <form> inside the post form would submit the post: no form element,
	// the button handles it.
	return (
		<div className="hej-location-coordinates">
			<TextControl
				label={ __( 'Latitude', 'hej-location' ) }
				help={
					touched && null === latValue
						? __( 'A number from -90 to 90.', 'hej-location' )
						: __( 'e.g. 50.9271', 'hej-location' )
				}
				value={ lat }
				onChange={ setLat }
				inputMode="decimal"
				disabled={ disabled }
				__next40pxDefaultSize
				__nextHasNoMarginBottom
			/>
			<TextControl
				label={ __( 'Longitude', 'hej-location' ) }
				help={
					touched && null === lngValue
						? __( 'A number from -180 to 180.', 'hej-location' )
						: __( 'e.g. 11.5892', 'hej-location' )
				}
				value={ lng }
				onChange={ setLng }
				inputMode="decimal"
				disabled={ disabled }
				__next40pxDefaultSize
				__nextHasNoMarginBottom
			/>
			{ touched && nullIsland && (
				<p className="hej-location-help" role="alert">
					{ __(
						'The coordinates 0/0 are not a valid location. They usually mean that no position was known.',
						'hej-location'
					) }
				</p>
			) }
			<Button
				variant="secondary"
				onClick={ submit }
				disabled={ disabled }
				accessibleWhenDisabled
				__next40pxDefaultSize
			>
				{ __( 'Find place', 'hej-location' ) }
			</Button>
		</div>
	);
}
