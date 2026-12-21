/**
 * A set location in short: name, detail chips and actions, compact enough
 * for the 280 px wide sidebar.
 */
import { Button, Icon } from '@wordpress/components';
import { dateI18n, getSettings } from '@wordpress/date';
import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import {
	backup,
	globe,
	image,
	mapMarker,
	mobile,
	pencil,
	seen,
	trash,
	unseen,
} from '../lib/icons';
import { description, label } from '../lib/precision';
import Chip from './Chip';
import { sourceText } from './SourceInfo';

/**
 * Icons per source.
 *
 * @type {Object<string, Element>}
 */
const SOURCE_ICONS = {
	device: mobile,
	photo: image,
	adopted: backup,
	manual: pencil,
};

/**
 * Full text of the precision chip ("Precision: Region, about 10 km").
 *
 * @param {string} precision Precision value.
 * @return {string} Text.
 */
export function precisionHint( precision ) {
	const about = description( precision );

	return about
		? sprintf(
				/* translators: 1: precision level, e.g. "Region", 2: approximate accuracy, e.g. "about 10 km" */
				__( 'Precision: %1$s, %2$s', 'hej-location' ),
				label( precision ),
				about
			)
		: sprintf(
				/* translators: %s: precision level, e.g. "Region" */
				__( 'Precision: %s', 'hej-location' ),
				label( precision )
			);
}

/**
 * Full text of the source chip, with the capture time of a photo.
 *
 * Only a photo has a meaningful capture time; for the other sources it is
 * the time of entry.
 *
 * @param {Object} location Location.
 * @return {string} Text.
 */
function sourceHint( location ) {
	if ( 'photo' === location.source && location.captured_at ) {
		return sprintf(
			/* translators: 1: source, e.g. "Photo: IMG_0042.jpg", 2: date and time */
			__( 'Source: %1$s, taken %2$s', 'hej-location' ),
			sourceText( location ),
			dateI18n( getSettings().formats.datetime, location.captured_at )
		);
	}

	return sprintf(
		/* translators: %s: source of the location, e.g. "Your location (± 35 m)" */
		__( 'Source: %s', 'hej-location' ),
		sourceText( location )
	);
}

/**
 * "Remove location" with a short confirmation in place.
 *
 * @param {Object}     props            Props.
 * @param {() => void} props.onRemove   Removes the location.
 * @param {string}     [props.label]    Name of the trash button.
 * @param {string}     [props.question] Question of the confirmation.
 * @param {boolean}    [props.disabled] Whether another step is running.
 * @return {Element} Element.
 */
export function RemoveAction( {
	onRemove,
	label: buttonLabel = __( 'Remove location', 'hej-location' ),
	question = __( 'Remove location?', 'hej-location' ),
	disabled = false,
} ) {
	const id = useId();
	const [ confirming, setConfirming ] = useState( false );
	const confirm = useRef( null );
	const trigger = useRef( null );
	const asked = useRef( false );

	// The focus follows the step: to "Remove" when asked, back to the trash
	// button on "Cancel" (not on the first render).
	useEffect( () => {
		if ( confirming && confirm.current ) {
			confirm.current.focus();
		} else if ( asked.current && trigger.current ) {
			trigger.current.focus();
		}

		asked.current = asked.current || confirming;
	}, [ confirming ] );

	if ( ! confirming ) {
		return (
			<Button
				ref={ trigger }
				icon={ trash }
				label={ buttonLabel }
				showTooltip
				isDestructive
				size="small"
				onClick={ () => setConfirming( true ) }
				disabled={ disabled }
				accessibleWhenDisabled
			/>
		);
	}

	return (
		<div
			className="hej-location-confirm"
			role="group"
			aria-labelledby={ `${ id }-question` }
		>
			<span id={ `${ id }-question` }>{ question }</span>
			<Button
				ref={ confirm }
				variant="secondary"
				isDestructive
				size="small"
				onClick={ onRemove }
				disabled={ disabled }
				accessibleWhenDisabled
			>
				{ __( 'Remove', 'hej-location' ) }
			</Button>
			<Button
				variant="tertiary"
				size="small"
				onClick={ () => setConfirming( false ) }
			>
				{ __( 'Cancel', 'hej-location' ) }
			</Button>
		</div>
	);
}

/**
 * Name, precision, visibility and source, with "Change" and "Remove".
 *
 * @param {Object}     props          Props.
 * @param {Object}     props.location Location.
 * @param {() => void} props.onEdit   Opens the editing view.
 * @param {() => void} props.onRemove Removes the location.
 * @param {Object}     props.focusRef Ref for the element that gets the focus after a step.
 * @return {Element} Element.
 */
export default function Summary( { location, onEdit, onRemove, focusRef } ) {
	return (
		<div className="hej-location-summary">
			<p
				ref={ focusRef }
				tabIndex="-1"
				className="hej-location-summary__place"
			>
				<Icon icon={ mapMarker } size={ 24 } />
				<strong className="hej-location-summary__name">
					{ location.address ||
						__( 'Unnamed place', 'hej-location' ) }
				</strong>
			</p>
			<ul className="hej-location-chips">
				<li>
					<Chip
						icon={ globe }
						text={ label( location.precision ) }
						hint={ precisionHint( location.precision ) }
					/>
				</li>
				<li>
					{ location.public ? (
						<Chip
							icon={ seen }
							hint={ __(
								'Public: the location may be shown.',
								'hej-location'
							) }
						/>
					) : (
						<Chip
							icon={ unseen }
							text={ __( 'private', 'hej-location' ) }
							hint={ __(
								'Private: the location is not shown.',
								'hej-location'
							) }
						/>
					) }
				</li>
				<li>
					<Chip
						icon={ SOURCE_ICONS[ location.source ] || pencil }
						hint={ sourceHint( location ) }
					/>
				</li>
			</ul>
			<div className="hej-location-summary__actions">
				<Button variant="secondary" size="small" onClick={ onEdit }>
					{ __( 'Change', 'hej-location' ) }
				</Button>
				<RemoveAction onRemove={ onRemove } />
			</div>
		</div>
	);
}
