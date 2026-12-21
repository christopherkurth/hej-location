/**
 * Relative time with the plugin's own strings.
 *
 * Not humanTimeDiff(): it puts core's "%s ago" around "1 hour" and gives
 * "vor eine Stunde" in German, which needs the dative ("vor einer Stunde").
 * Same strings, units and rounding as Current\Relative_Time in PHP, so the
 * dashboard and the page show the same text.
 */
import { _n, sprintf } from '@wordpress/i18n';

/**
 * "5 minutes ago", "an hour ago", "3 days ago".
 *
 * @param {string|number} time  Past moment: ISO 8601 or milliseconds.
 * @param {number}        [now] Time in milliseconds; now if omitted.
 * @return {string} Text.
 */
export function ago( time, now = Date.now() ) {
	const then = 'number' === typeof time ? time : Date.parse( time );
	const minutes = Math.max(
		1,
		Math.round( Math.max( 0, now - then ) / 60000 )
	);

	if ( minutes < 60 ) {
		return sprintf(
			/* translators: %s: number of minutes */
			_n( '%s minute ago', '%s minutes ago', minutes, 'hej-location' ),
			minutes
		);
	}

	const hours = Math.round( minutes / 60 );

	if ( hours < 24 ) {
		return sprintf(
			/* translators: %s: number of hours */
			_n( '%s hour ago', '%s hours ago', hours, 'hej-location' ),
			hours
		);
	}

	const days = Math.round( hours / 24 );

	return sprintf(
		/* translators: %s: number of days */
		_n( '%s day ago', '%s days ago', days, 'hej-location' ),
		days
	);
}
