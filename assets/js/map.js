/**
 * HEJ Location: tooltips, keyboard access and the live current location
 * for the dot map.
 *
 * Without this script the map still works: every dot has a <title> (shown
 * on hover by the browser) and a visually hidden list repeats all places.
 * With it: a tooltip on hover, focus and tap, Escape closes it, the arrow
 * keys move between dots (one tab stop per map, roving tabindex). Maps
 * with the current location ask hej-location/v1/map/current where it is
 * now (grid position only, never coordinates) and move, add or remove its
 * dot, also on a page served from a cache; once its period is over it
 * disappears. No dependencies.
 *
 * window.hejLocationMapInit() sets up maps that are not set up yet; page
 * builders (Bricks) call it after rendering an element again.
 */
( function () {
	'use strict';

	const SVG_NS = 'http://www.w3.org/2000/svg';

	// Fallback fill, as the presentation attribute the server writes.
	const CURRENT_FILL = '#1f6fd1';

	let counter = 0;

	// Arrow keys as direction [ x, y ].
	const MOVES = {
		ArrowLeft: [ -1, 0 ],
		ArrowRight: [ 1, 0 ],
		ArrowUp: [ 0, -1 ],
		ArrowDown: [ 0, 1 ],
	};

	/**
	 * Centre of a dot in SVG units.
	 *
	 * @param {Element} dot Dot.
	 * @return {{x: number, y: number}} Centre.
	 */
	function centre( dot ) {
		// Shapes of the admin map are groups: their centre is in data-cx/-cy.
		return {
			x:
				parseFloat(
					dot.getAttribute( 'cx' ) || dot.getAttribute( 'data-cx' )
				) || 0,
			y:
				parseFloat(
					dot.getAttribute( 'cy' ) || dot.getAttribute( 'data-cy' )
				) || 0,
		};
	}

	/**
	 * Nearest dot in a direction.
	 *
	 * The distance across the direction counts double, so "right" prefers
	 * a dot on the same line over a closer one far above.
	 *
	 * @param {Element[]} dots From all dots.
	 * @param {Element}   from Start.
	 * @param {number}    dx   -1, 0 or 1.
	 * @param {number}    dy   -1, 0 or 1.
	 * @return {Element|null} Dot or null.
	 */
	function nearest( dots, from, dx, dy ) {
		const start = centre( from );
		let best = null;
		let score = Infinity;

		dots.forEach( function ( dot ) {
			if ( dot === from ) {
				return;
			}

			const c = centre( dot );
			const along = ( c.x - start.x ) * dx + ( c.y - start.y ) * dy;
			const across =
				Math.abs( ( c.x - start.x ) * dy ) +
				Math.abs( ( c.y - start.y ) * dx );

			if ( along <= 0 ) {
				return;
			}

			if ( along + 2 * across < score ) {
				score = along + 2 * across;
				best = dot;
			}
		} );

		return best;
	}

	/**
	 * Sets up one map (once).
	 *
	 * @param {Element} figure Map container.
	 */
	function init( figure ) {
		const svg = figure.querySelector( 'svg' );
		const doc = figure.ownerDocument;
		let pinned = null;
		let timer = 0;
		let hinted = false;

		if ( ! svg || figure.hasAttribute( 'data-hej-ready' ) ) {
			return;
		}

		figure.setAttribute( 'data-hej-ready', '' );

		const tooltip = doc.createElement( 'div' );

		/**
		 * The dots, read again each time: the current location may change.
		 *
		 * @return {Element[]} Dots.
		 */
		function dots() {
			return Array.prototype.slice.call(
				figure.querySelectorAll( '[data-hej-dot]' )
			);
		}

		/**
		 * Makes a dot the one tab stop of the map.
		 *
		 * @param {Element} dot Dot.
		 */
		function activate( dot ) {
			dots().forEach( function ( other ) {
				other.setAttribute( 'tabindex', other === dot ? '0' : '-1' );
			} );
		}

		/**
		 * Keeps exactly one tab stop while there are dots.
		 */
		function ensureStop() {
			const list = dots();

			if (
				list.length &&
				! list.some( function ( dot ) {
					return '0' === dot.getAttribute( 'tabindex' );
				} )
			) {
				activate( list[ 0 ] );
			}
		}

		/**
		 * Removes the browser tooltip of a dot: the script shows its own.
		 *
		 * @param {Element} dot Dot.
		 */
		function dropTitle( dot ) {
			const title = dot.querySelector( 'title' );

			if ( title ) {
				dot.removeChild( title );
			}
		}

		/**
		 * Adds the keyboard hint once the map has dots.
		 */
		function ensureHint() {
			if ( hinted || ! dots().length ) {
				return;
			}

			hinted = true;

			if ( figure.getAttribute( 'data-hint' ) ) {
				const hint = doc.createElement( 'span' );

				hint.id = 'hej-location-map-hint-' + ++counter;
				hint.className = 'hej-location-visually-hidden';
				hint.textContent = figure.getAttribute( 'data-hint' );
				figure.appendChild( hint );
				svg.setAttribute(
					'aria-describedby',
					(
						( svg.getAttribute( 'aria-describedby' ) || '' ) +
						' ' +
						hint.id
					).trim()
				);
			}
		}

		/**
		 * Shows the tooltip at a dot.
		 *
		 * @param {Element} dot Dot.
		 */
		function show( dot ) {
			const box = figure.getBoundingClientRect();
			const rect = dot.getBoundingClientRect();
			let left = rect.left + rect.width / 2 - box.left;
			let top = rect.top - box.top;

			tooltip.textContent = dot.getAttribute( 'aria-label' ) || '';
			tooltip.hidden = false;
			tooltip.classList.toggle(
				'is-below',
				top < tooltip.offsetHeight + 8
			);

			if ( tooltip.classList.contains( 'is-below' ) ) {
				top = rect.bottom - box.top;
			}

			// Keep the tooltip inside the map horizontally.
			const half = tooltip.offsetWidth / 2;
			left = Math.max( half, Math.min( box.width - half, left ) );

			tooltip.style.left = left + 'px';
			tooltip.style.top = top + 'px';
		}

		/**
		 * Hides the tooltip.
		 */
		function hide() {
			tooltip.hidden = true;
			pinned = null;
		}

		/**
		 * Removes the current location: dot, list entry, legend entry.
		 */
		function removeCurrent() {
			const group = figure.querySelector( '.hej-location-map__current' );
			const item = figure.querySelector( '[data-hej-current]' );
			const legend = figure.querySelector( '[data-hej-current-legend]' );

			window.clearTimeout( timer );

			if ( group ) {
				if (
					group.contains( pinned ) ||
					group.contains( doc.activeElement )
				) {
					hide();
				}

				group.parentNode.removeChild( group );
			}

			if ( item ) {
				item.parentNode.removeChild( item );
			}

			if ( legend ) {
				legend.hidden = true;
			}

			ensureStop();
		}

		/**
		 * Removes the current location once its period is over.
		 */
		function expire() {
			const group = figure.querySelector(
				'.hej-location-map__current[data-expires-at]'
			);
			const time = group
				? Date.parse( group.getAttribute( 'data-expires-at' ) )
				: NaN;

			window.clearTimeout( timer );

			if ( ! group || isNaN( time ) ) {
				return;
			}

			if ( time <= Date.now() ) {
				removeCurrent();
			} else if ( time - Date.now() < 2147483647 ) {
				timer = window.setTimeout( removeCurrent, time - Date.now() );
			}
		}

		/**
		 * Draws the current location at a grid position.
		 *
		 * @param {{x: number, y: number, name: string, expires_at: string}} current State.
		 */
		function drawCurrent( current ) {
			const template =
				figure.getAttribute( 'data-current-label' ) || '%s';
			const text = template.replace( '%s', current.name );
			let group = figure.querySelector( '.hej-location-map__current' );
			let places = svg.querySelector( '.hej-location-map__places' );

			if ( group ) {
				const dot = group.querySelector( '[data-hej-dot]' );

				if (
					! dot ||
					current.x !== centre( dot ).x ||
					current.y !== centre( dot ).y
				) {
					removeCurrent();
					group = null;
				}
			}

			if ( ! group ) {
				const pulse = doc.createElementNS( SVG_NS, 'circle' );
				const dot = doc.createElementNS( SVG_NS, 'circle' );

				group = doc.createElementNS( SVG_NS, 'g' );
				group.setAttribute( 'class', 'hej-location-map__current' );

				[ pulse, dot ].forEach( function ( circle ) {
					circle.setAttribute( 'cx', String( current.x ) );
					circle.setAttribute( 'cy', String( current.y ) );
				} );

				pulse.setAttribute( 'class', 'hej-location-map__pulse' );
				pulse.setAttribute( 'r', '6' );
				pulse.setAttribute( 'fill', 'none' );
				pulse.setAttribute( 'stroke', CURRENT_FILL );
				pulse.setAttribute( 'aria-hidden', 'true' );

				dot.setAttribute( 'class', 'hej-location-map__dot is-current' );
				dot.setAttribute( 'r', '5' );
				dot.setAttribute( 'fill', CURRENT_FILL );
				dot.setAttribute( 'role', 'img' );
				dot.setAttribute( 'tabindex', '-1' );
				dot.setAttribute( 'data-hej-dot', '' );

				group.appendChild( pulse );
				group.appendChild( dot );

				if ( ! places ) {
					places = doc.createElementNS( SVG_NS, 'g' );
					places.setAttribute( 'class', 'hej-location-map__places' );
					svg.appendChild( places );
				}

				places.appendChild( group );
			}

			const dot = group.querySelector( '[data-hej-dot]' );

			dot.setAttribute( 'aria-label', text );
			dropTitle( dot );
			group.setAttribute( 'data-expires-at', current.expires_at );

			let item = figure.querySelector( '[data-hej-current]' );

			if ( ! item ) {
				let list = figure.querySelector(
					'ul.hej-location-visually-hidden'
				);

				if ( ! list ) {
					list = doc.createElement( 'ul' );
					list.className = 'hej-location-visually-hidden';
					svg.parentNode.insertBefore( list, svg.nextSibling );
				}

				item = doc.createElement( 'li' );
				item.setAttribute( 'data-hej-current', '' );
				list.appendChild( item );
			}

			item.textContent = text;

			const legend = figure.querySelector( '[data-hej-current-legend]' );

			if ( legend ) {
				legend.hidden = false;
			}

			ensureStop();
			ensureHint();
			expire();
		}

		/**
		 * Asks the server where the current location is now.
		 */
		function live() {
			const key = figure.getAttribute( 'data-map' );
			const endpoint = figure.getAttribute( 'data-current-endpoint' );

			if ( ! key || ! endpoint || 'function' !== typeof window.fetch ) {
				return;
			}

			const url =
				endpoint +
				( -1 === endpoint.indexOf( '?' ) ? '?' : '&' ) +
				'map=' +
				encodeURIComponent( key );

			window
				.fetch( url, { credentials: 'omit' } )
				.then( function ( response ) {
					return response.ok ? response.json() : null;
				} )
				.then( function ( data ) {
					// Another frame (auto maps after a change): the rendered
					// state stays rather than a dot in the wrong place.
					if (
						! data ||
						data.view_box !== svg.getAttribute( 'viewBox' )
					) {
						return;
					}

					if ( data.current ) {
						drawCurrent( data.current );
					} else {
						removeCurrent();
					}
				} )
				.catch( function () {} );
		}

		tooltip.className = 'hej-location-map__tooltip';
		tooltip.hidden = true;
		// The tooltip repeats the accessible name of the dot.
		tooltip.setAttribute( 'aria-hidden', 'true' );
		figure.appendChild( tooltip );

		dots().forEach( dropTitle );
		ensureHint();
		expire();
		live();

		figure.addEventListener( 'pointerover', function ( event ) {
			const dot = event.target.closest( '[data-hej-dot]' );

			if ( dot && 'touch' !== event.pointerType && ! pinned ) {
				show( dot );
			}
		} );

		figure.addEventListener( 'pointerout', function ( event ) {
			const dot = event.target.closest( '[data-hej-dot]' );

			if (
				dot &&
				'touch' !== event.pointerType &&
				! pinned &&
				doc.activeElement !== dot
			) {
				hide();
			}
		} );

		figure.addEventListener( 'focusin', function ( event ) {
			const dot = event.target.closest( '[data-hej-dot]' );

			if ( dot ) {
				activate( dot );
				show( dot );
			}
		} );

		figure.addEventListener( 'focusout', function ( event ) {
			if (
				event.target.closest( '[data-hej-dot]' ) &&
				event.target !== pinned
			) {
				hide();
			}
		} );

		// Tap (and click): pin the tooltip, a second tap closes it.
		figure.addEventListener( 'click', function ( event ) {
			const dot = event.target.closest( '[data-hej-dot]' );

			if ( ! dot ) {
				hide();
				return;
			}

			if ( pinned === dot ) {
				hide();
				return;
			}

			activate( dot );
			dot.focus( { preventScroll: true } );
			show( dot );
			pinned = dot;
		} );

		doc.addEventListener( 'pointerdown', function ( event ) {
			if ( ! figure.contains( event.target ) ) {
				hide();
			}
		} );

		window.addEventListener( 'resize', hide );

		svg.addEventListener( 'keydown', function ( event ) {
			const dot = event.target.closest( '[data-hej-dot]' );

			if ( ! dot ) {
				return;
			}

			if ( 'Escape' === event.key ) {
				if ( ! tooltip.hidden ) {
					event.preventDefault();
				}
				hide();
				return;
			}

			const list = dots();
			let next = null;

			if ( MOVES[ event.key ] ) {
				next = nearest(
					list,
					dot,
					MOVES[ event.key ][ 0 ],
					MOVES[ event.key ][ 1 ]
				);
			} else if ( 'Home' === event.key ) {
				next = list[ 0 ];
			} else if ( 'End' === event.key ) {
				next = list[ list.length - 1 ];
			} else {
				return;
			}

			event.preventDefault();

			if ( next && next !== dot ) {
				pinned = null;
				activate( next );
				next.focus();
			}
		} );
	}

	/**
	 * Sets up every map below a root that is not set up yet.
	 *
	 * @param {Element|Document} [root] Where to look; the document if omitted.
	 */
	window.hejLocationMapInit = function ( root ) {
		Array.prototype.forEach.call(
			( root || document ).querySelectorAll( '[data-hej-location-map]' ),
			init
		);
	};

	window.hejLocationMapInit();
} )();
