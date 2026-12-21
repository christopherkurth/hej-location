/**
 * HEJ Location: keeps the current location up to date behind a page cache.
 *
 * The page holds the state at render time ([hej_location_current]). This
 * script asks hej-location/v1/current once per endpoint and updates text,
 * title and state. Without JavaScript, or when the request fails, the
 * rendered state stays. No dependencies.
 */
( function () {
	'use strict';

	var nodes = document.querySelectorAll( '[data-hej-location-current]' );

	if ( ! nodes.length || 'function' !== typeof window.fetch ) {
		return;
	}

	/**
	 * Relative time, rounded like Current\Relative_Time in PHP.
	 *
	 * @param {number} time   Unix time in milliseconds.
	 * @param {string} locale BCP 47 locale.
	 * @return {string} Text, empty if Intl cannot help.
	 */
	function relative( time, locale ) {
		var minutes = Math.max( 1, Math.round( Math.max( 0, Date.now() - time ) / 60000 ) );
		var value = minutes;
		var unit = 'minute';

		if ( minutes >= 60 ) {
			value = Math.round( minutes / 60 );
			unit = 'hour';

			if ( value >= 24 ) {
				value = Math.round( value / 24 );
				unit = 'day';
			}
		}

		try {
			return new Intl.RelativeTimeFormat( locale || undefined, { numeric: 'always' } ).format( -value, unit );
		} catch ( error ) {
			return '';
		}
	}

	/**
	 * Date and time in the site's time zone.
	 *
	 * @param {number} time     Unix time in milliseconds.
	 * @param {string} locale   BCP 47 locale.
	 * @param {string} timeZone IANA zone or offset; ignored if unknown.
	 * @return {string} Text.
	 */
	function absolute( time, locale, timeZone ) {
		var options = { dateStyle: 'medium', timeStyle: 'short' };

		try {
			if ( timeZone ) {
				options.timeZone = timeZone;
			}

			return new Intl.DateTimeFormat( locale || undefined, options ).format( time );
		} catch ( error ) {
			try {
				return new Intl.DateTimeFormat( locale || undefined, { dateStyle: 'medium', timeStyle: 'short' } ).format( time );
			} catch ( ignore ) {
				return '';
			}
		}
	}

	/**
	 * Applies an answer to one element.
	 *
	 * @param {HTMLElement} node Container.
	 * @param {Object}      data Answer { current, mode }.
	 */
	function update( node, data ) {
		var current = data && data.current;
		var mode = ( data && data.mode ) || node.getAttribute( 'data-mode' ) || 'last';
		var text = node.querySelector( '.hej-location-current__text' );
		var state = 'empty';

		if ( current && current.name ) {
			var event = Date.parse( current.event_at );
			var expires = Date.parse( current.expires_at );
			// The server decides, the clock of the visitor may only add: a page
			// left open goes stale without another request.
			var stale = !! current.stale || ( ! isNaN( expires ) && Date.now() >= expires );

			state = stale ? 'stale' : 'current';

			if ( stale && 'hide' === mode ) {
				state = 'hidden';
			} else if ( text ) {
				var template = node.getAttribute( stale ? 'data-format-stale' : 'data-format-current' ) || '{place}';
				var locale = node.getAttribute( 'data-locale' );

				text.textContent = template
					.split( '{place}' ).join( current.name )
					.split( '{time}' ).join( isNaN( event ) ? '' : relative( event, locale ) );

				if ( ! isNaN( event ) ) {
					text.title = absolute( event, locale, node.getAttribute( 'data-timezone' ) );
				}
			}
		}

		node.hidden = 'current' !== state && 'stale' !== state;
		node.classList.remove( 'is-current', 'is-stale', 'is-empty', 'is-hidden' );
		node.classList.add( 'is-' + state );
	}

	var groups = {};

	Array.prototype.forEach.call( nodes, function ( node ) {
		var endpoint = node.getAttribute( 'data-endpoint' );

		if ( endpoint ) {
			( groups[ endpoint ] = groups[ endpoint ] || [] ).push( node );
		}
	} );

	Object.keys( groups ).forEach( function ( endpoint ) {
		// No cookies: the answer is public and may come from a cache.
		window.fetch( endpoint, { credentials: 'omit', headers: { Accept: 'application/json' } } )
			.then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( String( response.status ) );
				}

				return response.json();
			} )
			.then( function ( data ) {
				groups[ endpoint ].forEach( function ( node ) {
					update( node, data );
				} );
			} )
			.catch( function () {
				// Keep what the server rendered.
			} );
	} );
}() );
