/**
 * Where the coordinates come from, as text.
 */
import { dateI18n, getSettings } from '@wordpress/date';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Source of a location as a short text.
 *
 * @param {Object} location Location.
 * @return {string} Text.
 */
export function sourceText( location ) {
	switch ( location.source ) {
		case 'device':
			return location.accuracy
				? sprintf(
						/* translators: %s: accuracy radius in metres, e.g. "35" */
						__( 'Your location (± %s m)', 'hej-location' ),
						location.accuracy.toLocaleString()
					)
				: __( 'Your location', 'hej-location' );
		case 'photo':
			return location.photo
				? sprintf(
						/* translators: %s: file name of the photo */
						__( 'Photo: %s', 'hej-location' ),
						location.photo
					)
				: __( 'Photo', 'hej-location' );
		case 'adopted':
			return __( 'Adopted from existing location data', 'hej-location' );
		default:
			return __( 'Entered by hand', 'hej-location' );
	}
}

/**
 * Source and capture time.
 *
 * @param {Object} props          Props.
 * @param {Object} props.location Location.
 * @return {Element} Element.
 */
export default function SourceInfo( { location } ) {
	return (
		<p className="hej-location-source">
			<span>
				{ sprintf(
					/* translators: %s: source of the location, e.g. "Your location (± 35 m)" */
					__( 'Source: %s', 'hej-location' ),
					sourceText( location )
				) }
			</span>
			{ location.captured_at && (
				<span>
					{ sprintf(
						/* translators: %s: date and time */
						__( 'Taken: %s', 'hej-location' ),
						dateI18n(
							getSettings().formats.datetime,
							location.captured_at
						)
					) }
				</span>
			) }
		</p>
	);
}
