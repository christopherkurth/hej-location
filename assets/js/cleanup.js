/**
 * HEJ Location: cleanup tools in the tab "Advanced" of the settings page.
 *
 * Every tool runs a dry run first (hej-location/v1/cleanup/<task>/start with
 * dry_run), steps it to the end and lists what it found. "Clean up now"
 * appears only when there is something to change; it asks once more and
 * starts the real run with the token of the dry run, which the server
 * compares, so exactly what was listed is changed. wp.apiFetch adds the
 * wp_rest nonce.
 */
( function () {
	'use strict';

	const root = document.getElementById( 'hej-location-cleanup' );

	if ( ! root || ! window.wp || ! window.wp.apiFetch ) {
		return;
	}

	const { __, _n, sprintf } = window.wp.i18n;
	const apiFetch = window.wp.apiFetch;
	const base = '/hej-location/v1/cleanup/';
	const editUrl = root.getAttribute( 'data-edit-url' ) || '';
	const limit = parseInt( root.getAttribute( 'data-list-limit' ), 10 ) || 0;

	/**
	 * Waits a moment.
	 *
	 * @param {number} ms Milliseconds.
	 * @return {Promise} Resolves after the time.
	 */
	function wait( ms ) {
		return new Promise( ( resolve ) => setTimeout( resolve, ms ) );
	}

	/**
	 * Text of an apiFetch error.
	 *
	 * @param {Object} error Error.
	 * @return {string} Message.
	 */
	function errorText( error ) {
		return error && error.message
			? error.message
			: __( 'The request failed. Please try again.', 'hej-location' );
	}

	/**
	 * Text of a duplicate's action.
	 *
	 * @param {string} action dedupe, restrict or conflict.
	 * @return {string} Text.
	 */
	function actionText( action ) {
		if ( 'restrict' === action ) {
			return __( 'different values: set to private (0)', 'hej-location' );
		}
		if ( 'conflict' === action ) {
			return __(
				'different values: left unchanged, please check',
				'hej-location'
			);
		}
		return __( 'equal values: merged into one', 'hej-location' );
	}

	/**
	 * Link to a post's edit screen.
	 *
	 * @param {number} id    Post ID.
	 * @param {string} label Link text.
	 * @return {HTMLElement} Link.
	 */
	function postLink( id, label ) {
		const link = document.createElement( 'a' );
		link.href = editUrl + String( id );
		link.textContent = label;
		return link;
	}

	/**
	 * The list of a finished dry run or run.
	 *
	 * @param {string} tool  Tool.
	 * @param {Object} state Task state.
	 * @return {HTMLElement|null} List or null.
	 */
	function list( tool, state ) {
		if ( ! state || ! state.items || ! state.items.length ) {
			return null;
		}

		const ul = document.createElement( 'ul' );
		ul.className = 'hej-location-cleanup__list';

		state.items.forEach( ( item ) => {
			const li = document.createElement( 'li' );
			li.appendChild( postLink( item.post_id, '#' + item.post_id ) );

			let text = '';
			if ( 'duplicates' === tool ) {
				text = sprintf(
					/* translators: 1: meta key, 2: number of rows, 3: what is done */
					__( '%1$s (%2$d×): %3$s', 'hej-location' ),
					item.key,
					item.rows,
					actionText( item.action )
				);
				if ( 'conflict' === item.action ) {
					li.className = 'is-conflict';
				}
			} else {
				text = item.title
					? sprintf(
							/* translators: 1: post title, 2: post type */
							__( '%1$s (%2$s)', 'hej-location' ),
							item.title,
							item.type
						)
					: item.type;
			}

			li.appendChild( document.createTextNode( ' ' + text ) );
			ul.appendChild( li );
		} );

		if ( limit && state.found > state.items.length ) {
			const li = document.createElement( 'li' );
			li.textContent = sprintf(
				/* translators: %d: number of further entries */
				_n(
					'… and %d more',
					'… and %d more',
					state.found - state.items.length,
					'hej-location'
				),
				state.found - state.items.length
			);
			ul.appendChild( li );
		}

		return ul;
	}

	/**
	 * Whether a dry run found something a real run would change.
	 *
	 * @param {string} tool  Tool.
	 * @param {Object} state Task state.
	 * @return {boolean} Whether.
	 */
	function actionable( tool, state ) {
		if ( ! state || ! state.dry_run || 'done' !== state.status ) {
			return false;
		}
		if ( 'duplicates' === tool ) {
			return (
				state.items.some( ( item ) => 'conflict' !== item.action ) ||
				state.found > state.items.length
			);
		}
		return state.found > 0;
	}

	root.querySelectorAll( '[data-hej-tool]' ).forEach( ( box ) => {
		const tool = box.getAttribute( 'data-hej-tool' );
		const checkButton = box.querySelector( '[data-hej-action="check"]' );
		const runButton = box.querySelector( '[data-hej-action="run"]' );
		const cancelButton = box.querySelector( '[data-hej-action="cancel"]' );
		const progressBox = box.querySelector( '[data-hej-area="progress"]' );
		const progress = progressBox.querySelector( 'progress' );
		const message = box.querySelector( '[data-hej-text="message"]' );
		const listArea = box.querySelector( '[data-hej-area="list"]' );
		let token = '';
		let cancelRequested = false;

		/**
		 * Shows a state.
		 *
		 * @param {boolean} busy  Whether a task runs.
		 * @param {Object}  state Task state, if any.
		 */
		function show( busy, state ) {
			checkButton.disabled = busy;
			cancelButton.hidden = ! busy || 'caches' === tool;
			progressBox.hidden = ! busy || 'caches' === tool;
			runButton.hidden = busy || ! actionable( tool, state );

			if ( state && 'number' === typeof state.progress ) {
				progress.value = state.progress;
			}
			if ( state && ( state.error || state.message ) ) {
				message.textContent = state.error || state.message;
			}

			listArea.textContent = '';
			const ul = busy ? null : list( tool, state );
			if ( ul ) {
				listArea.appendChild( ul );
			}

			token = state && state.dry_run ? state.token || '' : '';
		}

		/**
		 * Runs a job task to its end.
		 *
		 * @param {boolean} dryRun Whether only to check.
		 */
		async function drive( dryRun ) {
			cancelRequested = false;
			let state = null;

			try {
				state = await apiFetch( {
					path: base + tool + '/start',
					method: 'POST',
					data: { dry_run: dryRun, token: dryRun ? '' : token },
				} );
				show( true, state );

				while ( state && 'running' === state.status ) {
					if ( cancelRequested ) {
						await apiFetch( {
							path: base + tool + '/cancel',
							method: 'POST',
						} );
						show( false, null );
						message.textContent = __(
							'Cancelled.',
							'hej-location'
						);
						return;
					}

					try {
						state = await apiFetch( {
							path: base + tool + '/step',
							method: 'POST',
						} );
					} catch ( error ) {
						// Another step still holds the lock (e.g. a second tab).
						if (
							error &&
							'hej_location_job' === error.code &&
							/wait/i.test( error.message || '' )
						) {
							await wait( 3000 );
							continue;
						}
						throw error;
					}
					show( true, state );
				}

				show( false, state );
			} catch ( error ) {
				show( false, null );
				message.textContent = errorText( error );
			}
		}

		/**
		 * Checks or resets the caches.
		 *
		 * @param {boolean} dryRun Whether only to count.
		 */
		async function caches( dryRun ) {
			show( true, null );
			try {
				const result = await apiFetch( {
					path: base + 'caches',
					method: 'POST',
					data: { dry_run: dryRun },
				} );
				show( false, null );
				message.textContent = result.message;
				runButton.hidden = ! dryRun;
			} catch ( error ) {
				show( false, null );
				message.textContent = errorText( error );
			}
		}

		checkButton.addEventListener( 'click', () => {
			message.textContent = __( 'Checking …', 'hej-location' );
			if ( 'caches' === tool ) {
				caches( true );
			} else {
				drive( true );
			}
		} );

		runButton.addEventListener( 'click', () => {
			const question =
				'caches' === tool
					? __( 'Reset the caches now?', 'hej-location' )
					: __(
							'Change the data now as listed? This cannot be undone.',
							'hej-location'
						);
			// eslint-disable-next-line no-alert -- A deliberate, simple confirmation before data is changed.
			if ( ! window.confirm( question ) ) {
				return;
			}
			if ( 'caches' === tool ) {
				caches( false );
			} else {
				drive( false );
			}
		} );

		cancelButton.addEventListener( 'click', () => {
			cancelRequested = true;
			message.textContent = __(
				'Cancelling after the current step …',
				'hej-location'
			);
		} );
	} );
} )();
