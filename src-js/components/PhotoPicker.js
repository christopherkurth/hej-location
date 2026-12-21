/**
 * "Location from photo": images of the post with GPS data.
 */
import { Button, Spinner } from '@wordpress/components';
import { dateI18n, getSettings } from '@wordpress/date';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { suggest } from '../lib/precision';
import { newLocation, now } from '../lib/location';

/**
 * Lists the images with GPS data and turns the chosen one into a location.
 *
 * @param {Object}                                       props            Props.
 * @param {(refresh: boolean) => Promise<Array<Object>>} props.loadImages Returns a promise of the images; gets `refresh`.
 * @param {boolean}                                      props.canRefresh Whether to offer "Read again".
 * @param {(location: Object, place?: Object) => void}   props.onPick     Receives the new location.
 * @param {(message: string) => void}                    props.onStatus   Receives status messages.
 * @param {boolean}                                      props.disabled   Whether another step is running.
 * @return {Element} Element.
 */
export default function PhotoPicker( {
	loadImages,
	canRefresh,
	onPick,
	onStatus,
	disabled,
} ) {
	const [ images, setImages ] = useState( null );
	const [ loading, setLoading ] = useState( false );
	const [ failed, setFailed ] = useState( false );

	function load( refresh ) {
		setLoading( true );
		setFailed( false );
		onStatus(
			__( 'Looking for photos with location data …', 'hej-location' )
		);

		loadImages( refresh )
			.then( ( list ) => {
				setImages( list );
				onStatus( '' );
			} )
			.catch( () => {
				setImages( [] );
				setFailed( true );
				onStatus( '' );
			} )
			.finally( () => setLoading( false ) );
	}

	function pick( image ) {
		onPick(
			newLocation( {
				lat: image.lat,
				lng: image.lng,
				precision: suggest( 'exact' ),
				source: 'photo',
				captured_at: image.captured_at || now(),
				photo: image.filename,
			} )
		);
	}

	const format = getSettings().formats.datetime;

	return (
		<div className="hej-location-method">
			{ null === images && (
				<Button
					variant="secondary"
					onClick={ () => load( false ) }
					isBusy={ loading }
					disabled={ disabled || loading }
					accessibleWhenDisabled
					__next40pxDefaultSize
				>
					{ __( 'Use location from photo', 'hej-location' ) }
				</Button>
			) }

			{ null !== images && loading && <Spinner /> }

			{ null !== images && ! loading && (
				<>
					{ failed && (
						<p>
							{ __(
								'The photos could not be checked.',
								'hej-location'
							) }
						</p>
					) }
					{ ! failed && ! images.length && (
						<p>
							{ __(
								'No image of this post contains location data. Images are the featured image and the images in the content.',
								'hej-location'
							) }
						</p>
					) }
					{ !! images.length && (
						<ul
							className="hej-location-photos"
							aria-label={ __(
								'Photos with location data',
								'hej-location'
							) }
						>
							{ images.map( ( image ) => (
								<li key={ image.id }>
									<button
										type="button"
										className="hej-location-photo"
										onClick={ () => pick( image ) }
										disabled={ disabled }
									>
										{ image.thumbnail && (
											<img
												src={ image.thumbnail }
												alt=""
												width="48"
												height="48"
											/>
										) }
										<span>
											<span className="hej-location-photo__name">
												{ image.filename }
											</span>
											<span className="hej-location-photo__time">
												{ image.captured_at
													? dateI18n(
															format,
															image.captured_at
														)
													: __(
															'Capture time unknown',
															'hej-location'
														) }
											</span>
										</span>
									</button>
								</li>
							) ) }
						</ul>
					) }
					{ canRefresh && (
						<Button
							variant="tertiary"
							onClick={ () => load( true ) }
							disabled={ disabled }
							__next40pxDefaultSize
						>
							{ __( 'Read again', 'hej-location' ) }
						</Button>
					) }
				</>
			) }
		</div>
	);
}
