/**
 * "Use my location": position of the device.
 */
import { Button, Notice } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { fromAccuracy, suggest } from '../lib/precision';
import { isNullIsland, newLocation } from '../lib/location';

/**
 * Timeout of the position request in milliseconds.
 *
 * @type {number}
 */
const TIMEOUT = 15000;

/**
 * Explanation for a failed position request.
 *
 * Shown as a hint, not as an error: a refused permission or a missing
 * HTTPS connection is a normal situation, not a fault of the site.
 *
 * @param {number} code GeolocationPositionError code.
 * @return {string} Hint.
 */
function hint( code ) {
	switch ( code ) {
		case 1:
			return __(
				'Your browser did not allow access to your location. You can allow it in the site settings of your browser, or search for the place instead.',
				'hej-location'
			);
		case 3:
			return __(
				'Your location could not be determined in time. Try again outdoors or search for the place instead.',
				'hej-location'
			);
		default:
			return __(
				'Your location is not available right now. Search for the place instead.',
				'hej-location'
			);
	}
}

/**
 * Button that turns the device position into a location.
 *
 * @param {Object}                                     props             Props.
 * @param {(location: Object, place?: Object) => void} props.onPick      Receives the new location.
 * @param {(message: string) => void}                  props.onStatus    Receives status messages for screen readers.
 * @param {boolean}                                    props.disabled    Whether another step is running.
 * @param {string}                                     [props.variant]   Button variant.
 * @param {Element}                                    [props.icon]      Icon in front of the text.
 * @param {string}                                     [props.text]      Button text.
 * @param {boolean}                                    [props.compact]   Core's compact button height instead of 40 px.
 * @param {(message: string) => void}                  [props.onMessage] Receives the hint instead of showing it here.
 * @return {Element} Element.
 */
export default function DeviceLocation( {
	onPick,
	onStatus,
	disabled,
	variant = 'secondary',
	icon,
	text = __( 'Use my location', 'hej-location' ),
	compact = false,
	onMessage,
} ) {
	const [ busy, setBusy ] = useState( false );
	const [ ownMessage, setOwnMessage ] = useState( '' );
	// A toolbar has no room for the hint: the caller shows it elsewhere.
	const message = onMessage ? '' : ownMessage;
	const setMessage = onMessage || setOwnMessage;

	const available =
		window.isSecureContext &&
		'undefined' !== typeof navigator &&
		!! navigator.geolocation;

	function locate() {
		setMessage( '' );

		if ( ! available ) {
			setMessage(
				__(
					'Your location can only be used on a secure connection (HTTPS) in a browser that supports it. Search for the place instead.',
					'hej-location'
				)
			);
			return;
		}

		setBusy( true );
		onStatus( __( 'Determining your location …', 'hej-location' ) );

		navigator.geolocation.getCurrentPosition(
			( position ) => {
				setBusy( false );

				if (
					isNullIsland(
						position.coords.latitude,
						position.coords.longitude
					)
				) {
					onStatus( '' );
					setMessage( hint( 2 ) );
					return;
				}

				const accuracy = Math.round( position.coords.accuracy );

				onPick(
					newLocation( {
						lat: Number( position.coords.latitude.toFixed( 6 ) ),
						lng: Number( position.coords.longitude.toFixed( 6 ) ),
						precision: suggest( fromAccuracy( accuracy ) ),
						source: 'device',
						accuracy,
					} )
				);
			},
			( error ) => {
				setBusy( false );
				onStatus( '' );
				setMessage( hint( error.code ) );
			},
			{ enableHighAccuracy: true, timeout: TIMEOUT, maximumAge: 60000 }
		);
	}

	return (
		<div className="hej-location-method">
			<Button
				variant={ variant }
				icon={ icon }
				onClick={ locate }
				isBusy={ busy }
				disabled={ disabled || busy }
				accessibleWhenDisabled
				size={ compact ? 'compact' : undefined }
				__next40pxDefaultSize={ ! compact }
			>
				{ text }
			</Button>
			{ message && (
				<Notice status="info" isDismissible={ false }>
					{ message }
				</Notice>
			) }
		</div>
	);
}
