/**
 * HEJ Location: tab "Place database" on the settings page.
 *
 * Drives the import and the name recalculation step by step through the
 * REST endpoints hej-location/v1/database/* and hej-location/v1/names/*.
 * wp.apiFetch adds the wp_rest nonce.
 *
 * The import area is always in exactly one state, and only that state's
 * controls are visible:
 * - idle:        the closed or open "Update" box with the consent.
 * - running:     progress bar and "Cancel".
 * - interrupted: progress bar, "Resume" and "Cancel" (job left running by a
 *                closed tab, found when the page loads).
 * - failed:      error notice, with "Load the smaller version" if offered.
 * - done:        short success notice, no progress bar.
 *
 * On a network, site administrators only see the state of the shared
 * database: the import area and the reset button are then not in the page,
 * and only the name recalculation runs here.
 */
( function () {
	'use strict';

	const root = document.getElementById( 'hej-location-database' );

	if ( ! root || ! window.wp || ! window.wp.apiFetch ) {
		return;
	}

	const { __, sprintf } = window.wp.i18n;
	const apiFetch = window.wp.apiFetch;

	const area = ( name ) => root.querySelector( '[data-hej-area="' + name + '"]' );
	const action = ( name ) => root.querySelector( '[data-hej-action="' + name + '"]' );

	const consent = root.querySelector( '#hej-location-db-consent' );
	const startButtons = root.querySelectorAll( '[data-hej-action="start"]' );
	const mainStart = root.querySelector( '[data-hej-dataset="cities500"]' );
	const fallbackItems = root.querySelectorAll( '[data-hej-show="fallback"]' );
	const notice = area( 'notice' );
	const noticeText = root.querySelector( '[data-hej-text="notice"]' );
	const progressBox = area( 'progress' );
	const progress = progressBox && progressBox.querySelector( 'progress' );
	const message = root.querySelector( '#hej-location-db-message' );
	const updateBox = area( 'update' );
	const resumeButton = action( 'resume' );
	const cancelButton = action( 'cancel' );
	const resetRow = root.querySelector( '[data-hej-show="reset"]' );
	const resetButton = action( 'reset' );
	const namesButton = action( 'names' );
	const namesCancel = action( 'names-cancel' );
	const namesProgressBox = area( 'names-progress' );
	const namesProgress = namesProgressBox.querySelector( 'progress' );
	const namesMessage = root.querySelector( '[data-hej-text="names"]' );
	const namesHint = root.querySelector( '[data-hej-show="names_suggested"]' );

	// Whether the import area is in the page (see above).
	const canImport = !! progressBox;

	// What runs in this tab: '', 'import' or 'names'.
	let running = '';
	let cancelRequested = false;

	/**
	 * Shows a notice below the table, or hides it with an empty text.
	 *
	 * @param {string}  type     success, error, warning or info.
	 * @param {string}  text     Text.
	 * @param {boolean} fallback Whether to offer the smaller dataset.
	 */
	function showNotice( type, text, fallback = false ) {
		notice.hidden = '' === text;
		notice.className = 'notice inline hej-location-db-notice notice-' + type;
		noticeText.textContent = text;
		fallbackItems.forEach( ( item ) => {
			item.hidden = ! fallback;
		} );
	}

	/**
	 * Sets a progress bar.
	 *
	 * @param {HTMLProgressElement} bar   Bar.
	 * @param {number}              share 0 to 1.
	 */
	function setProgress( bar, share ) {
		bar.value = Math.round( 100 * ( share || 0 ) );
		bar.textContent = bar.value + ' %';
	}

	/**
	 * Shows one state of the import area.
	 *
	 * @param {string}      state idle, running, interrupted, failed or done.
	 * @param {Object|null} job   Public job state.
	 */
	function showImport( state, job ) {
		if ( ! canImport ) {
			updateControls();
			return;
		}

		const active = 'running' === state || 'interrupted' === state;

		progressBox.hidden = ! active;
		updateBox.hidden = active;
		resumeButton.hidden = 'interrupted' !== state;
		cancelButton.hidden = ! active;
		cancelButton.disabled = false;

		if ( job ) {
			setProgress( progress, job.progress );
		}

		if ( 'running' === state ) {
			showNotice( 'info', '' );
			message.textContent = job ? job.message : __( 'Starting …', 'hej-location' );
		} else if ( 'interrupted' === state ) {
			showNotice( 'info', '' );
			message.textContent = sprintf(
				/* translators: %s: last status message */
				__( 'The import was interrupted (%s). You can resume or cancel it.', 'hej-location' ),
				job ? job.message : ''
			);
		} else if ( 'failed' === state ) {
			showNotice(
				'error',
				sprintf(
					/* translators: %s: error message */
					__( 'Error: %s', 'hej-location' ),
					job ? job.error : ''
				),
				!! job && 'cities1000' === job.fallback
			);
		} else if ( 'done' === state ) {
			showNotice( 'success', job ? job.message : __( 'Done.', 'hej-location' ) );
		}

		updateControls();
	}

	/**
	 * Enables the controls that may be used right now.
	 */
	function updateControls() {
		const free = '' === running;

		if ( canImport ) {
			startButtons.forEach( ( button ) => {
				button.disabled = ! free || ! consent.checked;
			} );
			consent.disabled = ! free;
			resetButton.disabled = ! free;
			resumeButton.disabled = ! free;
		}
		namesButton.disabled = ! free || ( canImport && ! progressBox.hidden );
		namesButton.hidden = 'names' === running;
		namesCancel.hidden = 'names' !== running;
	}

	/**
	 * Updates the table after an import.
	 *
	 * @param {Object} overview REST overview with "display".
	 */
	function showOverview( overview ) {
		const display = overview && overview.display;

		if ( ! display ) {
			return;
		}

		root.querySelectorAll( '[data-hej-field]' ).forEach( ( cell ) => {
			const value = display[ cell.dataset.hejField ];
			if ( 'string' === typeof value ) {
				cell.textContent = value;
			}
		} );

		resetRow.hidden = ! display.is_full;
		mainStart.textContent = display.is_full
			? __( 'Update', 'hej-location' )
			: __( 'Load full place database', 'hej-location' );
		namesHint.hidden = ! overview.names_suggested;
	}

	/**
	 * Error message of a failed request.
	 *
	 * @param {Object} error apiFetch error.
	 * @return {string} Message.
	 */
	function errorText( error ) {
		return error && error.message ? error.message : __( 'The request failed.', 'hej-location' );
	}

	/**
	 * Waits.
	 *
	 * @param {number} ms Milliseconds.
	 * @return {Promise} Resolves after the time.
	 */
	function wait( ms ) {
		return new Promise( ( resolve ) => setTimeout( resolve, ms ) );
	}

	/**
	 * Steps a job until it is done, failed or cancelled.
	 *
	 * @param {string}   base   REST base: "database" or "names".
	 * @param {string}   key    Key of the job in the overview: "import" or "names".
	 * @param {Function} onStep Receives each job state.
	 * @return {Promise<Object>} { job, overview, error, cancelled }.
	 */
	async function drive( base, key, onStep ) {
		cancelRequested = false;
		let result = { job: null, overview: null, error: '', cancelled: false };

		while ( ! cancelRequested ) {
			try {
				const overview = await apiFetch( {
					path: '/hej-location/v1/' + base + '/step',
					method: 'POST',
				} );
				result = { ...result, job: overview[ key ], overview };
				onStep( result.job );
			} catch ( error ) {
				// Another step still holds the lock (e.g. a second tab).
				if ( error && 'hej_location_job' === error.code && /wait/i.test( error.message || '' ) ) {
					await wait( 3000 );
					continue;
				}
				return { ...result, error: errorText( error ) };
			}

			if ( ! result.job || 'running' !== result.job.status ) {
				return result;
			}
		}

		try {
			await apiFetch( { path: '/hej-location/v1/' + base + '/cancel', method: 'POST' } );
			return { ...result, cancelled: true };
		} catch ( error ) {
			return { ...result, error: errorText( error ) };
		}
	}

	/**
	 * Runs the import until it ends and shows the final state.
	 *
	 * @param {Object|null} start Response of database/start, if just started.
	 */
	async function runImport( start = null ) {
		running = 'import';
		showImport( 'running', start ? start.import : null );

		const result = await drive( 'database', 'import', ( job ) => showImport( 'running', job ) );

		running = '';

		if ( result.cancelled ) {
			showImport( 'idle', null );
			showNotice( 'info', __( 'Cancelled. Nothing was changed.', 'hej-location' ) );
		} else if ( result.error ) {
			showImport( 'failed', { error: result.error, fallback: '' } );
		} else if ( result.job && 'failed' === result.job.status ) {
			showImport( 'failed', result.job );
		} else if ( result.job && 'done' === result.job.status ) {
			showOverview( result.overview );
			consent.checked = false;
			updateBox.open = false;
			showImport( 'done', result.job );
		} else {
			showImport( 'idle', null );
		}
	}

	/**
	 * Starts the import of a dataset.
	 *
	 * @param {string} dataset cities500 or cities1000.
	 */
	async function startImport( dataset ) {
		running = 'import';
		showImport( 'running', null );

		let overview;
		try {
			overview = await apiFetch( {
				path: '/hej-location/v1/database/start',
				method: 'POST',
				data: { dataset },
			} );
		} catch ( error ) {
			running = '';
			showImport( 'failed', { error: errorText( error ), fallback: '' } );
			return;
		}

		runImport( overview );
	}

	if ( canImport ) {
		consent.addEventListener( 'change', updateControls );

		startButtons.forEach( ( button ) => {
			button.addEventListener( 'click', () => {
				if ( consent.checked && '' === running ) {
					startImport( button.dataset.hejDataset );
				} else if ( ! consent.checked ) {
					// The smaller version sits outside the box with the consent.
					updateBox.open = true;
					consent.focus();
				}
			} );
		} );

		resumeButton.addEventListener( 'click', () => {
			if ( '' === running ) {
				runImport();
			}
		} );

		cancelButton.addEventListener( 'click', async () => {
			if ( 'import' === running ) {
				cancelRequested = true;
				cancelButton.disabled = true;
				message.textContent = __( 'Cancelling after the current step …', 'hej-location' );
				return;
			}

			// Interrupted: nothing steps, cancel right away.
			cancelButton.disabled = true;
			try {
				await apiFetch( { path: '/hej-location/v1/database/cancel', method: 'POST' } );
				showImport( 'idle', null );
				showNotice( 'info', __( 'Cancelled. Nothing was changed.', 'hej-location' ) );
			} catch ( error ) {
				cancelButton.disabled = false;
				message.textContent = errorText( error );
			}
		} );

		resetButton.addEventListener( 'click', async () => {
			// eslint-disable-next-line no-alert
			if ( '' !== running || ! window.confirm( __( 'Reset the place database to the base data? Towns and villages can no longer be found until you load the full version again. On a network, this applies to all sites.', 'hej-location' ) ) ) {
				return;
			}

			running = 'import';
			updateControls();
			showNotice( 'info', __( 'Loading the base data …', 'hej-location' ) );

			try {
				await apiFetch( { path: '/hej-location/v1/database/reset', method: 'POST' } );
				window.location.reload();
			} catch ( error ) {
				running = '';
				showNotice( 'error', errorText( error ) );
				updateControls();
			}
		} );
	}

	namesButton.addEventListener( 'click', async () => {
		if ( '' !== running ) {
			return;
		}

		running = 'names';
		updateControls();
		namesProgressBox.hidden = false;
		setProgress( namesProgress, 0 );
		namesMessage.textContent = __( 'Starting …', 'hej-location' );

		try {
			await apiFetch( { path: '/hej-location/v1/names/cancel', method: 'POST' } );
			await apiFetch( { path: '/hej-location/v1/names/start', method: 'POST' } );
		} catch ( error ) {
			running = '';
			namesProgressBox.hidden = true;
			namesMessage.textContent = errorText( error );
			updateControls();
			return;
		}

		const result = await drive( 'names', 'names', ( job ) => {
			if ( job ) {
				setProgress( namesProgress, job.progress );
				namesMessage.textContent = job.message;
			}
		} );

		running = '';
		namesProgressBox.hidden = true;
		namesCancel.disabled = false;

		if ( result.cancelled ) {
			namesMessage.textContent = __( 'Cancelled.', 'hej-location' );
		} else if ( result.error ) {
			namesMessage.textContent = result.error;
		} else if ( result.job && 'failed' === result.job.status ) {
			namesMessage.textContent = sprintf(
				/* translators: %s: error message */
				__( 'Error: %s', 'hej-location' ),
				result.job.error
			);
		} else if ( result.job && 'done' === result.job.status ) {
			namesMessage.textContent = result.job.message;
			namesHint.hidden = true;
		}

		updateControls();
	} );

	namesCancel.addEventListener( 'click', () => {
		cancelRequested = true;
		namesCancel.disabled = true;
		namesMessage.textContent = __( 'Cancelling after the current step …', 'hej-location' );
	} );

	// State after loading the page: a finished import is history, not news.
	const initial = ( window.hejLocationDatabase || {} ).import;

	if ( initial && 'running' === initial.status ) {
		showImport( 'interrupted', initial );
	} else if ( initial && 'failed' === initial.status ) {
		showImport( 'failed', initial );
	} else {
		showImport( 'idle', null );
	}
}() );
