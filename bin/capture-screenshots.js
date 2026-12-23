/**
 * Capture WordPress.org screenshots for ShelterKit Events.
 *
 * Conventions that cost time to rediscover:
 *   - channel:'chrome', because the cached chromium can predate this Playwright
 *   - log in once; check for #wpadminbar rather than the URL, and step past
 *     the administration-email interstitial by navigating to /wp-admin/
 *   - element screenshots, not viewport clips, so tall content is not sliced
 *   - hide #wpadminbar, .notice, .update-nag before capturing
 *   - log in by POSTing wp-login.php through the context's request API: the
 *     form login times out on every other run
 *   - only the site itself is reachable; every other host is aborted
 *   - The Events Calendar's usage-data opt-in modal covers the admin screens
 *     on a fresh site. On the throwaway site, a must-use plugin with
 *     add_filter( 'tec_common_telemetry_show_optin_modal', '__return_false' )
 *     hides it without opting in
 *
 * Usage:
 *   WP_PASS='<throwaway admin password>' node bin/capture-screenshots.js screenshots-draft
 *
 * Then review screenshots-draft/ and copy the keepers into .wordpress-org/
 * with their final numbers. The numbers must line up with the readme's
 * == Screenshots == captions — bin/check-screenshots.sh verifies that.
 *
 * This needs fixture content on the site (programs, generated events, a page
 * holding the block, and a page holding the "Bingo night" pattern with its list
 * set to a bingo program). Create it, capture, then tear it down: no real
 * organisation's address, phone or email should reach a published screenshot.
 */

const path = require( 'path' );
const fs = require( 'fs' );

const PLAYWRIGHT = process.env.PLAYWRIGHT_PATH
	? path.resolve( process.env.PLAYWRIGHT_PATH )
	: 'playwright';

let chromium;
try {
	( { chromium } = require( PLAYWRIGHT ) );
} catch ( e ) {
	console.error(
		`Could not load Playwright from "${ PLAYWRIGHT }".\n` +
		'Set PLAYWRIGHT_PATH to a node_modules/playwright directory.'
	);
	process.exit( 1 );
}

const SITE = process.env.WP_URL || 'http://vchs-test.local';
const USER = process.env.WP_USER || 'shotbot';
const PASS = process.env.WP_PASS || '';
const OUT = process.argv[ 2 ] || 'screenshots-draft';

// The page holding the Shelter Event List block, for the front-end shot.
const BLOCK_PAGE = process.env.WP_BLOCK_PAGE || 'sk-events-shot';
// The page holding the "Bingo night" pattern, for the Bingo style's shot.
const BINGO_PAGE = process.env.WP_BINGO_PAGE || 'sk-events-bingo';
// A program to open the metabox on; slug, not ID, so it survives a reimport.
const PROGRAM_SLUG = process.env.WP_PROGRAM_SLUG || 'weekend-adoption';

const HIDE = `
  #wpadminbar, #wpfooter, .notice, .update-nag, #screen-meta, #screen-meta-links,
  #wpbody-content > .notice, .wp-header-end + .notice { display: none !important; }
  html { scroll-behavior: auto !important; }
`;

async function shot( page, selector, file ) {
	await page.addStyleTag( { content: HIDE } ).catch( () => {} );
	const target = await page.$( selector );
	if ( ! target ) {
		console.warn( `  SKIP  ${ file } — no element matching ${ selector }` );
		return false;
	}
	try {
		await target.screenshot( { path: path.join( OUT, file ), timeout: 20000 } );
	} catch ( e ) {
		// An element that is present but never becomes visible (a collapsed
		// metabox, a panel behind a modal) should cost one shot, not the run.
		console.warn( `  SKIP  ${ file } — ${ String( e.message || e ).split( '\n' )[ 0 ] }` );
		return false;
	}
	console.log( `  ok    ${ file }` );
	return true;
}

// 'load', not 'networkidle'. WordPress admin runs the Heartbeat API, which
// polls on a timer forever, so the network is never idle and every admin
// navigation times out. Wait for the document instead, then for the element
// the shot actually needs.
async function go( page, url, settle = '#wpbody-content' ) {
	await page.goto( url, { waitUntil: 'load', timeout: 60000 } );
	if ( settle ) {
		await page.waitForSelector( settle, { timeout: 30000 } ).catch( () => {} );
	}
	await page.waitForTimeout( 800 );
}

( async () => {
	if ( ! PASS ) {
		console.error( 'Set WP_PASS to the password of a throwaway admin user.' );
		process.exit( 1 );
	}
	fs.mkdirSync( OUT, { recursive: true } );

	const browser = await chromium.launch( { channel: 'chrome' } );
	const origin = new URL( SITE ).origin;
	const fence = ( context ) =>
		context.route( '**/*', ( route ) =>
			route.request().url().startsWith( origin ) ? route.continue() : route.abort()
		);

	const admin = await browser.newContext( {
		viewport: { width: 1440, height: 1100 },
		deviceScaleFactor: 2,
	} );
	await fence( admin );
	const page = await admin.newPage();

	// --- log in ---------------------------------------------------------------
	await admin.request.get( `${ SITE }/wp-login.php` );
	await admin.request.post( `${ SITE }/wp-login.php`, {
		form: {
			log: USER,
			pwd: PASS,
			'wp-submit': 'Log In',
			redirect_to: `${ SITE }/wp-admin/`,
			testcookie: '1',
		},
		maxRedirects: 0,
	} );
	await go( page, `${ SITE }/wp-admin/`, '#wpadminbar' );
	if ( ! ( await page.$( '#wpadminbar' ) ) ) {
		console.error( 'Login failed: no admin bar on /wp-admin/.' );
		process.exit( 1 );
	}

	// --- 1. the program editor, showing the schedule metabox ------------------
	// The CPT registers show_in_rest, so this is the block editor and the
	// metabox renders in the meta-boxes area below the canvas, not in a classic
	// #post-body. The welcome guide modal covers everything on a fresh profile.
	const prog = await page.evaluate( async ( site ) => {
		const r = await fetch( `${ site }/wp-json/wp/v2/shelter_program?per_page=20`, { credentials: 'include' } );
		const j = await r.json();
		const hit = Array.isArray( j ) ? j.find( ( p ) => p.slug === 'weekend-adoption' ) || j[ 0 ] : null;
		return hit ? hit.id : null;
	}, SITE );

	if ( prog ) {
		await go( page, `${ SITE }/wp-admin/post.php?post=${ prog }&action=edit`, '.block-editor' );
		await page.waitForTimeout( 4000 );
		await page.click( '.components-modal__screen-overlay button[aria-label="Close"]' ).catch( () => {} );

		// The metabox drawer at the bottom of the block editor starts collapsed,
		// so the metabox is in the DOM at full height but lays out at 0x0 and any
		// screenshot of it times out waiting for a visible box. Expand it first.
		// Playwright's own click misses this control; dispatching the DOM click
		// works. It reports aria-expanded=false synchronously and flips after.
		await page.evaluate( () => {
			const btn = [ ...document.querySelectorAll( 'button' ) ]
				.find( ( e ) => /^\s*Meta Boxes\s*$/i.test( e.textContent || '' ) );
			if ( btn && 'true' !== btn.getAttribute( 'aria-expanded' ) ) {
				btn.click();
			}
		} );
		await page.waitForFunction( () => {
			const e = document.querySelector( '#shelter-program-schedule' );
			return e && e.getBoundingClientRect().height > 200;
		}, { timeout: 15000 } ).catch( () => {} );
		// The metabox is wider than the default canvas -- the venue row's ZIP
		// field falls off the right edge at 1440 -- so widen for this shot and
		// close the settings sidebar, which takes 280px of it. The metabox sits
		// in a scrolling pane about as tall as the window, and the part below
		// the fold screenshots as blank, so make the window taller than the
		// metabox. Bound the height so the shot ends after the Details section.
		await page.evaluate( () => {
			const btn = document.querySelector( '.editor-header__settings button[aria-label="Settings"][aria-pressed="true"]' )
				|| [ ...document.querySelectorAll( 'button[aria-pressed="true"]' ) ].find( ( e ) => 'Settings' === e.getAttribute( 'aria-label' ) );
			if ( btn ) {
				btn.click();
			}
		} );
		await page.setViewportSize( { width: 1800, height: 2600 } );
		await page.waitForTimeout( 1200 );
		await page.addStyleTag( { content: `
			#shelter-program-schedule { max-height: ${ process.env.WP_EDITOR_SHOT_HEIGHT || 2000 }px; overflow: hidden; }
			#shelter-program-schedule .postbox-header { display: none !important; }
		` } ).catch( () => {} );
		await page.waitForTimeout( 400 );
		await shot( page, '#shelter-program-schedule', 'program-editor.png' );
		await page.setViewportSize( { width: 1440, height: 1100 } );
	} else {
		console.warn( '  SKIP  program-editor.png — no program found via REST' );
	}

	// --- 2 & 3. the Generate Events screen, card by card -----------------------
	// Capturing #wpbody-content whole gives a 5000px-tall image that the listing
	// page shrinks into illegibility. The cards are the actual subjects.
	const generate = `${ SITE }/wp-admin/edit.php?post_type=tribe_events&page=shelter-events-generate`;
	await go( page, generate );
	// The first admin visit after activating The Events Calendar can land on
	// its own welcome screen instead. One more visit gets the real page.
	if ( ! ( await page.$( '.shelter-card' ) ) ) {
		await go( page, generate );
	}

	// Keep the long event table short: hide its rows after the eighth rather
	// than capping its height, so the shot ends on a whole row instead of one
	// sliced through the middle.
	// nth-of-type counts every div sibling, and the admin notices shift the
	// numbering, so index the .shelter-card handles directly instead.
	await page.addStyleTag( { content: `
		.shelter-card table tbody tr:nth-child(n+9) { display: none; }
	` } ).catch( () => {} );
	const cards = await page.$$( '.shelter-card' );
	const card = async ( i, file ) => {
		if ( ! cards[ i ] ) {
			console.warn( `  SKIP  ${ file } — no .shelter-card at index ${ i }` );
			return;
		}
		await page.addStyleTag( { content: HIDE } ).catch( () => {} );
		await cards[ i ].screenshot( { path: path.join( OUT, file ), timeout: 20000 } )
			.then( () => console.log( `  ok    ${ file }` ) )
			.catch( ( e ) => console.warn( `  SKIP  ${ file } — ${ String( e.message || e ).split( '\n' )[ 0 ] }` ) );
	};
	await card( 0, 'programs-overview.png' );
	await card( 1, 'upcoming-events.png' );
	// Whole cards, so the heading and the next automatic run are included.
	await shot( page, '.shelter-card:has(#shelter_generate_nonce)', 'generate-form.png' );
	await shot( page, '.shelter-card:has(#shelter_blackout_nonce)', 'blackout-dates.png' );

	// --- 4. the generated events in The Events Calendar's own list -------------
	// post_status=publish so drafts do not appear, and a wider viewport so the
	// Title column is not squeezed to two words per line by TEC's many columns.
	await page.setViewportSize( { width: 1900, height: 1100 } );
	await go( page, `${ SITE }/wp-admin/edit.php?post_type=tribe_events&post_status=publish` );
	await page.addStyleTag( { content: `
		#wpbody-content { max-height: 1200px; overflow: hidden; }
	` } ).catch( () => {} );
	await page.waitForTimeout( 400 );
	await shot( page, '#wpbody-content', 'generated-events.png' );
	await page.setViewportSize( { width: 1440, height: 1100 } );

	// --- 5. the staff guide ----------------------------------------------------
	// The rendered README runs to ~16000px. Bound it: an element screenshot
	// captures the whole element, and a max-height makes the element itself
	// short rather than slicing the image.
	await go( page, `${ SITE }/wp-admin/edit.php?post_type=tribe_events&page=shelter-events-help` );
	// Move the cut up to the top of any line it would slice through, so the
	// shot ends between two lines of text rather than across one.
	await page.evaluate( ( limit ) => {
		const body = document.querySelector( '#wpbody-content' );
		if ( ! body ) {
			return;
		}
		const top = body.getBoundingClientRect().top;
		const lines = [ ...body.querySelectorAll( 'h1, h2, h3, h4, h5, p, li, dt, dd, pre, tr' ) ];
		let cut = limit;
		for ( let moved = true; moved; ) {
			moved = false;
			for ( const el of lines ) {
				const r = el.getBoundingClientRect();
				// A list item holding a nested list can straddle the cut while
				// its own text sits well above it: only the leaves count.
				if ( el.querySelector( 'p, li, dt, dd, pre, tr' ) ) {
					continue;
				}
				if ( r.top - top < cut && r.bottom - top > cut ) {
					cut = Math.floor( r.top - top ) - 4;
					moved = true;
				}
			}
		}
		// border-box, or wp-admin's 65px bottom padding shows below the cut.
		body.style.boxSizing = 'border-box';
		body.style.maxHeight = `${ cut }px`;
		body.style.overflow = 'hidden';
	}, 1560 );
	await shot( page, '#wpbody-content', 'staff-guide.png' );

	// --- 6. the block on the front end -----------------------------------------
	// Logged out, so the page renders as a visitor sees it and the admin bar is
	// gone entirely rather than merely hidden with CSS.
	const visitor = await browser.newContext( {
		viewport: { width: 1280, height: 1000 },
		deviceScaleFactor: 2,
	} );
	await fence( visitor );
	const pub = await visitor.newPage();
	await pub.goto( `${ SITE }/${ BLOCK_PAGE }/`, { waitUntil: 'load', timeout: 60000 } ).catch( () => {} );
	await pub.waitForTimeout( 1200 );
	// Target the block itself, not the page: the surrounding theme header and
	// footer are this dev site's, not the plugin's.
	await shot( pub, '.shelter-event-list', 'event-list-block.png' );

	// --- 7. a single event page, with its program's details ---------------------
	// The first event in the block whose title starts with EVENT_TITLE; the
	// program should have several details set, so the list has something to show.
	const EVENT_TITLE = process.env.WP_EVENT_TITLE || 'Weekend Adoption Event';
	const href = await pub.evaluate( ( title ) => {
		const a = [ ...document.querySelectorAll( '.shelter-event-item__title a' ) ]
			.find( ( e ) => ( e.textContent || '' ).trim().startsWith( title ) );
		return a ? a.href : null;
	}, EVENT_TITLE );
	if ( href ) {
		await pub.goto( href, { waitUntil: 'load', timeout: 60000 } ).catch( () => {} );
		await pub.waitForTimeout( 1200 );
		await shot( pub, process.env.WP_EVENT_SELECTOR || '#tribe-events-content, .tribe-events-single, main', 'event-page.png' );
	} else {
		console.warn( `  SKIP  event-page.png — no "${ EVENT_TITLE }" event in the block` );
	}

	// --- 8. the Bingo style, through the "Bingo night" pattern ------------------
	// The pattern's group, so its heading and line are in the shot with the list.
	await pub.goto( `${ SITE }/${ BINGO_PAGE }/`, { waitUntil: 'load', timeout: 60000 } ).catch( () => {} );
	await pub.waitForTimeout( 1200 );
	await shot( pub, '.wp-block-group:has(> .shelter-event-list.is-style-bingo)', 'bingo-style.png' );

	await browser.close();
	console.log( `\nDrafts in ${ OUT }/ — review, then copy the keepers into` );
	console.log( '.wordpress-org/ as screenshot-1.png, screenshot-2.png, ...' );
	console.log( 'and keep readme.txt == Screenshots == in the same order.' );
} )().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
