/**
 * Dashboard widget "Update location".
 */
import { createRoot } from '@wordpress/element';

import CurrentEditor from '../components/CurrentEditor';
import config from '../lib/config';

import '../components/location-editor.scss';
import './dashboard.scss';

const container = document.getElementById( 'hej-location-current-root' );

if ( container && config.initialCurrent ) {
	createRoot( container ).render(
		<CurrentEditor initial={ config.initialCurrent } />
	);
}
