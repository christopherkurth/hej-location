/**
 * A set location in short.
 */
import { Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { label } from '../lib/precision';
import { sourceText } from './SourceInfo';

/**
 * Name, precision, visibility and source, with "Change" and "Remove".
 *
 * @param {Object}     props          Props.
 * @param {Object}     props.location Location.
 * @param {() => void} props.onEdit   Opens the editing view.
 * @param {() => void} props.onRemove Removes the location.
 * @return {Element} Element.
 */
export default function Summary( { location, onEdit, onRemove } ) {
	return (
		<div className="hej-location-summary">
			<p className="hej-location-summary__name">
				{ location.address || __( 'Unnamed place', 'hej-location' ) }
			</p>
			<dl className="hej-location-summary__details">
				<dt>{ __( 'Precision', 'hej-location' ) }</dt>
				<dd>{ label( location.precision ) }</dd>
				<dt>{ __( 'Visibility', 'hej-location' ) }</dt>
				<dd>
					{ location.public
						? __( 'public', 'hej-location' )
						: __( 'private', 'hej-location' ) }
				</dd>
				<dt>{ __( 'Source', 'hej-location' ) }</dt>
				<dd>{ sourceText( location ) }</dd>
			</dl>
			<div className="hej-location-actions">
				<Button
					variant="secondary"
					onClick={ onEdit }
					__next40pxDefaultSize
				>
					{ __( 'Change', 'hej-location' ) }
				</Button>
				<Button
					variant="tertiary"
					isDestructive
					onClick={ onRemove }
					__next40pxDefaultSize
				>
					{ __( 'Remove location', 'hej-location' ) }
				</Button>
			</div>
		</div>
	);
}
