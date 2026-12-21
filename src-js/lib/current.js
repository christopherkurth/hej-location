/**
 * Preview of "Use as current location" in the editor.
 *
 * The same rules as Current\Freshness in PHP, with the windows from there.
 * Only a preview: the server decides when the post is published.
 */
import config from './config';

const HOUR = 3600;
const DAY = 86400;

/**
 * Whether the checkbox is offered at all.
 *
 * @return {boolean} Offered.
 */
export function isAvailable() {
	return !! ( config.current && config.current.enabled );
}

/**
 * Whether a public post location counts as fresh.
 *
 * @param {Object} location         Location.
 * @param {Object} post             Post.
 * @param {string} post.status      Status (publish, draft, future …).
 * @param {?Date}  post.date        Publication date; null while it follows the save.
 * @param {number} [now=Date.now()] Time in milliseconds.
 * @return {boolean} Fresh.
 */
export function isFresh( location, post, now = Date.now() ) {
	if ( ! location || ! location.public ) {
		return false;
	}

	const current = config.current || {};
	const publishWindow = ( Number( current.publishWindow ) || HOUR ) * 1000;
	const photoWindow = ( Number( current.photoWindow ) || DAY ) * 1000;

	if ( 'photo' === location.source ) {
		const taken = Date.parse( location.captured_at );

		return (
			! isNaN( taken ) &&
			now - taken <= photoWindow &&
			taken <= now + publishWindow
		);
	}

	if ( 'device' === location.source || 'manual' === location.source ) {
		// No date yet: published "now" when it is published.
		if ( ! post || ! post.date || isNaN( post.date.getTime() ) ) {
			return true;
		}

		// A future date is checked again when it is actually published.
		return now - post.date.getTime() <= publishWindow;
	}

	// Adopted Geodata is old by nature.
	return false;
}

/**
 * Whether the checkbox is ticked: the author's choice, else the preview.
 *
 * @param {Object} location Location with use_current ('', '1', '0').
 * @param {Object} post     Post, see isFresh().
 * @return {boolean} Ticked.
 */
export function isChecked( location, post ) {
	const choice = location ? location.use_current || '' : '';

	return '' === choice ? isFresh( location, post ) : '1' === choice;
}
