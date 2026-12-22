/**
 * Takes the WordPress.org screenshots of HEJ Location with Playwright (Chromium).
 *
 * Started by bin/screenshots/run.sh, which sets up the site and passes:
 *   HEJ_SHOTS_URL   Site URL with trailing slash (the temporary site or the Playground).
 *   HEJ_SHOTS_USER  Login of the temporary admin.
 *   HEJ_SHOTS_PASS  Its password.
 *   HEJ_SHOTS_POST  ID of the post shown in the editor (Lisbon).
 *   HEJ_SHOTS_RAW   Folder for the full-resolution PNGs (2560 x 1920).
 *
 * Shrinking and optimising (ImageMagick, pngquant) is done by run.sh.
 */

import { chromium } from '@playwright/test';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';

const base = process.env.HEJ_SHOTS_URL;
const user = process.env.HEJ_SHOTS_USER;
const pass = process.env.HEJ_SHOTS_PASS;
const postId = process.env.HEJ_SHOTS_POST;
const raw = process.env.HEJ_SHOTS_RAW;
const only = ( process.env.HEJ_SHOTS_ONLY || '' )
	.split( ',' )
	.filter( Boolean )
	.map( Number );

if ( ! base || ! user || ! pass || ! postId || ! raw ) {
	throw new Error(
		'HEJ_SHOTS_URL, _USER, _PASS, _POST and _RAW are required.'
	);
}

// Admin notices of WordPress and other plugins are not what the screenshots are about.
const adminCss = `
	.notice:not([class*="hej-location"]), .update-nag, #wp-admin-bar-updates, #wp-admin-bar-comments,
	#wp-admin-bar-new-content, #screen-meta-links, #footer-upgrade,
	#dashboard_right_now .search-engines-info { display: none !important; }
`;

await mkdir( raw, { recursive: true } );

const browser = await chromium.launch();
const context = await browser.newContext( {
	viewport: { width: 1280, height: 960 },
	deviceScaleFactor: 2,
	ignoreHTTPSErrors: true,
	locale: 'en-US',
	timezoneId: 'Europe/Lisbon',
	colorScheme: 'light',
	reducedMotion: 'reduce',
} );
const page = await context.newPage();

/**
 * Saves one screenshot.
 *
 * @param {number} n Number of the screenshot.
 */
async function shot( n ) {
	await page.waitForTimeout( 400 );
	await page.screenshot( {
		path: path.join( raw, `screenshot-${ n }.png` ),
	} );
	// eslint-disable-next-line no-console -- Progress output of a CLI script.
	console.log( `screenshot-${ n }.png` );
}

/**
 * Opens an admin page with the notices hidden.
 *
 * @param {string} url Path below the site URL.
 */
async function admin( url ) {
	await page.goto( base + url, { waitUntil: 'load' } );
	await page.addStyleTag( { content: adminCss } );
}

/**
 * Prepares the block editor: no welcome guide, no tips, settings sidebar on the Post tab, only the
 * panels that matter next to "Location".
 */
async function editor() {
	await page.waitForFunction( () =>
		window.wp?.data?.select( 'core/editor' )?.getCurrentPostId()
	);
	await page.evaluate( () => {
		const { dispatch, select } = window.wp.data;
		dispatch( 'core/preferences' ).set(
			'core/edit-post',
			'welcomeGuide',
			false
		);
		dispatch( 'core/preferences' ).set(
			'core',
			'enableChoosePatternModal',
			false
		);
		dispatch( 'core/preferences' ).set( 'core', 'distractionFree', false );
		dispatch( 'core/edit-post' ).openGeneralSidebar( 'edit-post/document' );
		const editorStore = dispatch( 'core/editor' );
		for ( const panel of [
			'post-excerpt',
			'discussion-panel',
			'post-link',
			'template',
			'page-attributes',
			'taxonomy-panel-post_tag',
			'taxonomy-panel-category',
		] ) {
			if ( select( 'core/editor' ).isEditorPanelEnabled( panel ) ) {
				editorStore.toggleEditorPanelEnabled( panel );
			}
		}
		if (
			! select( 'core/editor' ).isEditorPanelOpened(
				'hej-location/hej-location'
			)
		) {
			editorStore.toggleEditorPanelOpened( 'hej-location/hej-location' );
		}
	} );
	// A pattern modal or guide that was already open.
	await page.keyboard.press( 'Escape' );
	const panel = page.locator( '.hej-location-panel' );
	await panel.waitFor();
	await panel.scrollIntoViewIfNeeded();
}

/**
 * Scrolls an element to a given distance from the top of the viewport.
 *
 * @param {import('@playwright/test').Locator} locator Element.
 * @param {number}                             offset  Pixels above it.
 */
async function top( locator, offset ) {
	await locator.waitFor();
	await locator.evaluate( ( element, gap ) => {
		window.scrollTo(
			0,
			element.getBoundingClientRect().top + window.scrollY - gap
		);
	}, offset );
}

// Log in.
await page.goto( base + 'wp-login.php', { waitUntil: 'networkidle' } );
await page.fill( '#user_login', user );
await page.fill( '#user_pass', pass );
await Promise.all( [
	page.waitForNavigation( { waitUntil: 'networkidle' } ),
	page.click( '#wp-submit' ),
] );

const steps = {
	// 1. Block editor, panel "Location" with summary and chips.
	1: async () => {
		await admin( `wp-admin/post.php?post=${ postId }&action=edit` );
		await editor();
		await page
			.locator( '.hej-location-panel .hej-location-chips' )
			.waitFor();
		await shot( 1 );
	},

	// 2. Place search with suggestions for "Lis".
	2: async () => {
		await admin( 'wp-admin/post-new.php' );
		await editor();
		const title = page
			.frameLocator( 'iframe[name="editor-canvas"]' )
			.locator( '.editor-post-title__input, h1[contenteditable]' )
			.first();
		await title.click();
		await title.pressSequentially( 'A weekend by the river' );
		const input = page.locator(
			'.hej-location-panel .hej-location-search__input'
		);
		await input.click();
		await input.pressSequentially( 'Lis', { delay: 120 } );
		const options = page.locator(
			'.hej-location-search__list [role="option"]'
		);
		await options.first().waitFor();
		await page.waitForTimeout( 300 );
		// The list opens below the field: the panel goes to the top of the sidebar, the mouse
		// leaves the list so no suggestion looks hovered.
		await page
			.locator( '.hej-location-panel' )
			.evaluate( ( panel ) =>
				panel.scrollIntoView( { block: 'start' } )
			);
		await page.mouse.move( 500, 600 );
		await shot( 2 );
	},

	// 3. World map on the front end (block, legend, borders).
	3: async () => {
		await page.goto( base + 'map/', { waitUntil: 'networkidle' } );
		await top( page.locator( 'figure[data-hej-ready]' ).first(), 140 );
		await shot( 3 );
	},

	// 4. Europe with a tooltip over a dot.
	4: async () => {
		await page.goto( base + 'europe/', { waitUntil: 'networkidle' } );
		const map = page.locator( 'figure[data-hej-ready]' ).first();
		await top( map, 150 );
		const dot = map
			.locator( '[data-hej-dot][aria-label*="Berlin"]' )
			.first();
		await dot.hover();
		await page.waitForTimeout( 600 );
		await shot( 4 );
	},

	// 5. Dashboard: "Update location" and "At a Glance".
	5: async () => {
		await admin( 'wp-admin/index.php' );
		await page.locator( '#hej_location_current' ).waitFor();
		await shot( 5 );
	},

	// 6. Settings → Statistics.
	6: async () => {
		await admin(
			'wp-admin/options-general.php?page=hej-location&tab=stats'
		);
		await shot( 6 );
	},

	// 7. Settings → Place database.
	7: async () => {
		await admin(
			'wp-admin/options-general.php?page=hej-location&tab=database'
		);
		await shot( 7 );
	},

	// 8. Post list with location icons and the filter.
	8: async () => {
		await admin( 'wp-admin/edit.php' );
		await shot( 8 );
	},
};

for ( const [ n, step ] of Object.entries( steps ) ) {
	if ( only.length && ! only.includes( Number( n ) ) ) {
		continue;
	}
	await step();
}

await browser.close();
