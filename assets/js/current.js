/**
 * HEJ Location: keeps the current location up to date behind a page cache.
 *
 * The page holds the state at render time ([hej_location_current]). This
 * script asks hej-location/v1/current once per endpoint and updates text,
 * title and state. Without JavaScript, or when the request fails, the
 * rendered state stays. No dependencies.
 *
 * window.hejLocationCurrentInit() handles elements that are not set up
 * yet; page builders (Bricks) call it after rendering an element again.
 */
( function () {
	'use strict';

	if ( 'function' !== typeof window.fetch ) {
		return;
	}

	/**
	 * Relative time, rounded like Current\Relative_Time in PHP.
	 *
	 * @param {number} time   Unix time in milliseconds.
	 * @param {string} locale BCP 47 locale.
	 * @param {Object} one    Translated texts for exactly one unit.
	 * @return {string} Text, empty if Intl cannot help.
	 */
	function relative( time, locale, one ) {
		const minutes = Math.max(
			1,
			Math.round( Math.max( 0, Date.now() - time ) / 60000 )
		);
		let value = minutes;
		let unit = 'minute';

		if ( minutes >= 60 ) {
			value = Math.round( minutes / 60 );
			unit = 'hour';

			if ( value >= 24 ) {
				value = Math.round( value / 24 );
				unit = 'day';
			}
		}

		// "vor einer Stunde" from the translation, not Intl's "vor 1 Stunde".
		if ( 1 === value && one && 'string' === typeof one[ unit ] ) {
			return one[ unit ];
		}

		try {
			return new Intl.RelativeTimeFormat( locale || undefined, {
				numeric: 'always',
			} ).format( -value, unit );
		} catch {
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
		const options = { dateStyle: 'medium', timeStyle: 'short' };

		try {
			if ( timeZone ) {
				options.timeZone = timeZone;
			}

			return new Intl.DateTimeFormat(
				locale || undefined,
				options
			).format( time );
		} catch {
			try {
				return new Intl.DateTimeFormat( locale || undefined, {
					dateStyle: 'medium',
					timeStyle: 'short',
				} ).format( time );
			} catch {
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
		const current = data && data.current;
		const mode =
			( data && data.mode ) || node.getAttribute( 'data-mode' ) || 'last';
		const text = node.querySelector( '.hej-location-current__text' );
		let state = 'empty';

		if ( current && current.name ) {
			const event = Date.parse( current.event_at );
			const expires = Date.parse( current.expires_at );
			// The server decides, the clock of the visitor may only add: a page
			// left open goes stale without another request.
			const stale =
				!! current.stale ||
				( ! isNaN( expires ) && Date.now() >= expires );

			state = stale ? 'stale' : 'current';

			if ( stale && 'hide' === mode ) {
				state = 'hidden';
			} else if ( text ) {
				const template =
					node.getAttribute(
						stale ? 'data-format-stale' : 'data-format-current'
					) || '{place}';
				const locale = node.getAttribute( 'data-locale' );
				let one = null;

				try {
					one = JSON.parse(
						node.getAttribute( 'data-time-one' ) || 'null'
					);
				} catch {
					one = null;
				}

				text.textContent = template
					.split( '{place}' )
					.join( current.name )
					.split( '{time}' )
					.join(
						isNaN( event ) ? '' : relative( event, locale, one )
					);

				if ( ! isNaN( event ) ) {
					text.title = absolute(
						event,
						locale,
						node.getAttribute( 'data-timezone' )
					);
				}
			}
		}

		node.hidden = 'current' !== state && 'stale' !== state;
		node.classList.remove(
			'is-current',
			'is-stale',
			'is-empty',
			'is-hidden'
		);
		node.classList.add( 'is-' + state );
	}

	/**
	 * Fetches the state once per endpoint for every element below a root
	 * that is not set up yet.
	 *
	 * @param {Element|Document} [root] Where to look; the document if omitted.
	 */
	window.hejLocationCurrentInit = function ( root ) {
		const groups = {};

		Array.prototype.forEach.call(
			( root || document ).querySelectorAll(
				'[data-hej-location-current]:not([data-hej-ready])'
			),
			function ( node ) {
				const endpoint = node.getAttribute( 'data-endpoint' );

				node.setAttribute( 'data-hej-ready', '' );

				if ( endpoint ) {
					( groups[ endpoint ] = groups[ endpoint ] || [] ).push(
						node
					);
				}
			}
		);

		Object.keys( groups ).forEach( function ( endpoint ) {
			// No cookies: the answer is public and may come from a cache.
			window
				.fetch( endpoint, {
					credentials: 'omit',
					headers: { Accept: 'application/json' },
				} )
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
	};

	window.hejLocationCurrentInit();
} )();
