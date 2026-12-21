/**
 * HEJ Location: tooltips and keyboard access for the dot map.
 *
 * Without this script the map still works: every dot has a <title> (shown
 * on hover by the browser) and a visually hidden list repeats all places.
 * With it: a tooltip on hover, focus and tap, Escape closes it, the arrow
 * keys move between dots (one tab stop per map, roving tabindex), and the
 * current location disappears once its period is over, also on a page
 * served from a cache. No dependencies.
 */
( function () {
	'use strict';

	const maps = document.querySelectorAll( '[data-hej-location-map]' );

	if ( ! maps.length ) {
		return;
	}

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
		return {
			x: parseFloat( dot.getAttribute( 'cx' ) ) || 0,
			y: parseFloat( dot.getAttribute( 'cy' ) ) || 0,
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
	 * Sets up one map.
	 *
	 * @param {Element} figure Map container.
	 */
	function init( figure ) {
		const svg = figure.querySelector( 'svg' );
		const doc = figure.ownerDocument;
		let pinned = null;

		if ( ! svg ) {
			return;
		}

		const tooltip = doc.createElement( 'div' );

		/**
		 * The dots, read again each time: the current location may go.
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
		 * Removes the current location once its period is over.
		 */
		function expire() {
			const group = figure.querySelector(
				'.hej-location-map__current[data-expires-at]'
			);
			const time = group
				? Date.parse( group.getAttribute( 'data-expires-at' ) )
				: NaN;

			if ( ! group || isNaN( time ) ) {
				return;
			}

			const remove = function () {
				const item = figure.querySelector( '[data-hej-current]' );
				const wasStop = !! group.querySelector( '[tabindex="0"]' );

				if (
					group.contains( pinned ) ||
					group.contains( doc.activeElement )
				) {
					hide();
				}

				group.parentNode.removeChild( group );

				if ( item ) {
					item.parentNode.removeChild( item );
				}

				if ( wasStop && dots().length ) {
					activate( dots()[ 0 ] );
				}
			};

			if ( time <= Date.now() ) {
				remove();
			} else if ( time - Date.now() < 2147483647 ) {
				window.setTimeout( remove, time - Date.now() );
			}
		}

		expire();

		if ( ! dots().length ) {
			return;
		}

		// The script shows its own tooltip; the browser's would double it.
		dots().forEach( function ( dot ) {
			const title = dot.querySelector( 'title' );

			if ( title ) {
				dot.removeChild( title );
			}
		} );

		tooltip.className = 'hej-location-map__tooltip';
		tooltip.hidden = true;
		// The tooltip repeats the accessible name of the dot.
		tooltip.setAttribute( 'aria-hidden', 'true' );
		figure.appendChild( tooltip );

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

	Array.prototype.forEach.call( maps, init );
} )();
