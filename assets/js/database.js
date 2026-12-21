/**
 * HEJ Location: place database section on the settings page.
 *
 * Drives the import and the name recalculation step by step through the
 * REST endpoints hej-location/v1/database/* and hej-location/v1/names/*.
 * wp.apiFetch adds the wp_rest nonce.
 */
( function () {
	'use strict';

	const root = document.getElementById( 'hej-location-database' );

	if ( ! root || ! window.wp || ! window.wp.apiFetch ) {
		return;
	}

	const { __, sprintf } = window.wp.i18n;
	const apiFetch = window.wp.apiFetch;

	const consent = root.querySelector( '#hej-location-db-consent' );
	const startButtons = root.querySelectorAll( '[data-hej-action="start"]' );
	const progressBox = root.querySelector( '[data-hej-show="progress"]' );
	const progress = progressBox.querySelector( 'progress' );
	const message = root.querySelector( '#hej-location-db-message' );
	const resumeButton = root.querySelector( '[data-hej-action="resume"]' );
	const cancelButton = root.querySelector( '[data-hej-action="cancel"]' );
	const resetButton = root.querySelector( '[data-hej-action="reset"]' );
	const namesButton = root.querySelector( '[data-hej-action="names"]' );
	// The cities1000 button and its size note.
	const fallbackItems = root.querySelectorAll( '[data-hej-show="fallback"]' );

	let busy = false;
	let cancelRequested = false;

	/**
	 * Enables or disables all controls while a task runs.
	 *
	 * @param {boolean} running Whether a task runs.
	 */
	function setBusy( running ) {
		busy = running;
		startButtons.forEach( ( button ) => {
			button.disabled = running || ! consent.checked;
		} );
		consent.disabled = running;
		namesButton.disabled = running;
		resetButton.disabled = running;
		resumeButton.hidden = true;
		cancelButton.hidden = ! running;
		cancelButton.disabled = false;
	}

	/**
	 * Shows or hides the offer of the smaller dataset.
	 *
	 * @param {boolean} show Whether to show it.
	 */
	function showFallback( show ) {
		fallbackItems.forEach( ( item ) => {
			item.hidden = ! show;
		} );
	}

	/**
	 * Shows a job state.
	 *
	 * @param {Object|null} job Public job state from the REST overview.
	 */
	function showJob( job ) {
		if ( ! job ) {
			return;
		}

		progressBox.hidden = false;
		progress.value = Math.round( 100 * job.progress );
		progress.textContent = progress.value + ' %';

		if ( 'failed' === job.status ) {
			message.textContent = sprintf(
				/* translators: %s: error message */
				__( 'Error: %s', 'hej-location' ),
				job.error
			);
			showFallback( 'cities1000' === job.fallback );
		} else {
			message.textContent = job.message;
		}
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
	 * @param {string} base REST base: "database" or "names".
	 * @param {string} key  Key of the job in the overview: "import" or "names".
	 * @return {Promise<Object|null>} Final job state.
	 */
	async function drive( base, key ) {
		setBusy( true );
		cancelRequested = false;
		let job = null;

		while ( ! cancelRequested ) {
			try {
				const overview = await apiFetch( {
					path: '/hej-location/v1/' + base + '/step',
					method: 'POST',
				} );
				job = overview[ key ];
				showJob( job );
			} catch ( error ) {
				// Another step still holds the lock (e.g. a second tab).
				if ( error && 'hej_location_job' === error.code && /wait/i.test( error.message || '' ) ) {
					await wait( 3000 );
					continue;
				}
				message.textContent = errorText( error );
				job = null;
				break;
			}

			if ( ! job || 'running' !== job.status ) {
				break;
			}
		}

		if ( cancelRequested ) {
			try {
				await apiFetch( { path: '/hej-location/v1/' + base + '/cancel', method: 'POST' } );
				progress.value = 0;
				message.textContent = __( 'Cancelled. Nothing was changed.', 'hej-location' );
			} catch ( error ) {
				message.textContent = errorText( error );
			}
		}

		setBusy( false );
		return job;
	}

	/**
	 * Starts the import of a dataset.
	 *
	 * @param {string} dataset cities500 or cities1000.
	 */
	async function startImport( dataset ) {
		setBusy( true );
		showFallback( false );
		progressBox.hidden = false;
		message.textContent = __( 'Starting …', 'hej-location' );

		try {
			const overview = await apiFetch( {
				path: '/hej-location/v1/database/start',
				method: 'POST',
				data: { dataset },
			} );
			showJob( overview.import );
		} catch ( error ) {
			message.textContent = errorText( error );
			setBusy( false );
			return;
		}

		finishImport( await drive( 'database', 'import' ) );
	}

	/**
	 * Reloads the page after a successful import, so all figures are fresh.
	 *
	 * @param {Object|null} job Final job state.
	 */
	function finishImport( job ) {
		if ( job && 'done' === job.status ) {
			message.textContent = job.message + ' ' + __( 'The page is reloaded …', 'hej-location' );
			setTimeout( () => window.location.reload(), 2000 );
		}
	}

	consent.addEventListener( 'change', () => setBusy( busy ) );

	startButtons.forEach( ( button ) => {
		button.addEventListener( 'click', () => {
			if ( consent.checked && ! busy ) {
				startImport( button.dataset.hejDataset );
			}
		} );
	} );

	resumeButton.addEventListener( 'click', async () => {
		finishImport( await drive( 'database', 'import' ) );
	} );

	cancelButton.addEventListener( 'click', () => {
		cancelRequested = true;
		cancelButton.disabled = true;
		message.textContent = __( 'Cancelling after the current step …', 'hej-location' );
	} );

	resetButton.addEventListener( 'click', async () => {
		// eslint-disable-next-line no-alert
		if ( busy || ! window.confirm( __( 'Reset the place database to the base data? Towns and villages can no longer be found until you load the full version again. On a network, this applies to all sites.', 'hej-location' ) ) ) {
			return;
		}

		setBusy( true );
		progressBox.hidden = false;
		message.textContent = __( 'Loading the base data …', 'hej-location' );

		try {
			await apiFetch( { path: '/hej-location/v1/database/reset', method: 'POST' } );
			window.location.reload();
		} catch ( error ) {
			message.textContent = errorText( error );
			setBusy( false );
		}
	} );

	namesButton.addEventListener( 'click', async () => {
		if ( busy ) {
			return;
		}

		setBusy( true );
		progressBox.hidden = false;
		message.textContent = __( 'Starting …', 'hej-location' );

		try {
			await apiFetch( { path: '/hej-location/v1/names/cancel', method: 'POST' } );
			const overview = await apiFetch( { path: '/hej-location/v1/names/start', method: 'POST' } );
			showJob( overview.names );
		} catch ( error ) {
			message.textContent = errorText( error );
			setBusy( false );
			return;
		}

		const job = await drive( 'names', 'names' );

		if ( job && 'done' === job.status ) {
			const hint = root.querySelector( '[data-hej-show="names_suggested"]' );
			if ( hint ) {
				hint.hidden = true;
			}
		}
	} );

	// Initial state: an import interrupted by a closed tab can be resumed.
	const initial = window.hejLocationDatabase || {};
	setBusy( false );

	if ( initial.import ) {
		showJob( initial.import );

		if ( 'running' === initial.import.status ) {
			message.textContent = sprintf(
				/* translators: %s: last status message */
				__( 'The import was interrupted (%s). You can resume or cancel it.', 'hej-location' ),
				initial.import.message
			);
			resumeButton.hidden = false;
			cancelButton.hidden = false;
			cancelButton.addEventListener(
				'click',
				async () => {
					if ( busy ) {
						return;
					}
					try {
						await apiFetch( { path: '/hej-location/v1/database/cancel', method: 'POST' } );
						progress.value = 0;
						message.textContent = __( 'Cancelled. Nothing was changed.', 'hej-location' );
						resumeButton.hidden = true;
						cancelButton.hidden = true;
					} catch ( error ) {
						message.textContent = errorText( error );
					}
				},
				{ once: true }
			);
		}
	}
}() );
