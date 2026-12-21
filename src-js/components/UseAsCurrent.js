/**
 * Checkbox "Use as current location" below the location editor.
 *
 * Untouched it follows the freshness of the post (use_current stays empty,
 * the server decides on publish). Ticking or unticking stores the choice.
 */
import { CheckboxControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { isAvailable, isChecked, isFresh } from '../lib/current';

/**
 * The checkbox.
 *
 * @param {Object}                     props          Props.
 * @param {Object|null}                props.location Current location of the post.
 * @param {Object}                     props.post     Post status and date (see lib/current).
 * @param {(location: Object) => void} props.onChange Receives the location with use_current.
 * @return {Element|null} Element.
 */
export default function UseAsCurrent( { location, post, onChange } ) {
	if ( ! isAvailable() || ! location || ! location.public ) {
		return null;
	}

	const fresh = isFresh( location, post );
	const checked = isChecked( location, post );
	const automatic = ! location.use_current;

	let help;
	if ( ! checked ) {
		help = __(
			'The current location of the site stays as it is.',
			'hej-location'
		);
	} else if ( fresh ) {
		help = automatic
			? __(
					'Preselected because the location is fresh. It becomes the current location when the post is published.',
					'hej-location'
				)
			: __(
					'It becomes the current location when the post is published.',
					'hej-location'
				);
	} else {
		help = __(
			'Replaces the current location only if this post is newer.',
			'hej-location'
		);
	}

	return (
		<div className="hej-location-use-current">
			<CheckboxControl
				label={ __( 'Use as current location', 'hej-location' ) }
				help={ help }
				checked={ checked }
				onChange={ ( value ) =>
					onChange( { ...location, use_current: value ? '1' : '0' } )
				}
				__nextHasNoMarginBottom
			/>
		</div>
	);
}
