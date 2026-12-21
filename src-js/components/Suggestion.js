/**
 * The suggestion: name, precision and visibility, editable before saving.
 */
import {
	Button,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { options } from '../lib/precision';
import SourceInfo from './SourceInfo';

/**
 * Fields of the suggestion.
 *
 * @param {Object}                      props               Props.
 * @param {Object}                      props.location      Location.
 * @param {(location: ?Object) => void} props.onChange      Receives the changed location.
 * @param {(precision: string) => void} props.onPrecision   Receives a new precision (looks up the name).
 * @param {() => void}                  props.onRestoreName Restores the automatic name.
 * @param {boolean}                     props.disabled      Whether a lookup is running.
 * @param {boolean}                     props.showPublic    Whether to offer the visibility (the current location is always public).
 * @return {Element} Element.
 */
export default function Suggestion( {
	location,
	onChange,
	onPrecision,
	onRestoreName,
	disabled,
	showPublic = true,
} ) {
	return (
		<div className="hej-location-suggestion">
			<TextControl
				label={ __( 'Place name', 'hej-location' ) }
				value={ location.address }
				onChange={ ( address ) =>
					onChange( { ...location, address, name_origin: 'manual' } )
				}
				help={
					'auto' === location.name_origin
						? __(
								'Set automatically from the place database.',
								'hej-location'
							)
						: __( 'Typed by you.', 'hej-location' )
				}
				__next40pxDefaultSize
				__nextHasNoMarginBottom
			/>
			{ 'manual' === location.name_origin && (
				<Button
					variant="link"
					onClick={ onRestoreName }
					disabled={ disabled }
					accessibleWhenDisabled
				>
					{ __( 'Restore automatic name', 'hej-location' ) }
				</Button>
			) }
			<SelectControl
				label={ __( 'Precision', 'hej-location' ) }
				help={ __(
					'How precisely the location may be shown. The exact coordinates are never shown.',
					'hej-location'
				) }
				value={ location.precision }
				options={ options() }
				onChange={ onPrecision }
				disabled={ disabled }
				__next40pxDefaultSize
				__nextHasNoMarginBottom
			/>
			{ showPublic && (
				<ToggleControl
					label={ __( 'Public', 'hej-location' ) }
					help={
						location.public
							? __( 'The location may be shown.', 'hej-location' )
							: __(
									'The location stays private.',
									'hej-location'
								)
					}
					checked={ !! location.public }
					onChange={ ( value ) =>
						onChange( { ...location, public: value } )
					}
					__nextHasNoMarginBottom
				/>
			) }
			<SourceInfo location={ location } />
		</div>
	);
}
