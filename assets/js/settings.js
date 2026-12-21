/**
 * HEJ Location: settings page, tab "Current location".
 *
 * Hides the fields that only matter while the main switch is on. Without
 * JavaScript all fields stay visible and usable; hidden fields are still
 * submitted, so switching off never loses their values.
 */
( function () {
	'use strict';

	const toggle = document.getElementById( 'hej-location-current-enabled' );

	if ( ! toggle ) {
		return;
	}

	const rows = document.querySelectorAll( '.hej-location-current-dependent' );

	function update() {
		rows.forEach( ( row ) => {
			row.hidden = ! toggle.checked;
		} );
	}

	toggle.addEventListener( 'change', update );
	update();
}() );
