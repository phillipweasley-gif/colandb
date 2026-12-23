// Bar guide banner in real Chromium (CEC 1.60.0): city buttons, arrows,
// details card, Google reviews loaded on open, deep link, phone layout.
// Usage: node tests/guide-banner-e2e.js <page URL> <screenshot folder>
const { chromium } = require( 'playwright' );
const fs = require( 'fs' );
const [ URL_, OUT ] = process.argv.slice( 2 );
fs.mkdirSync( OUT, { recursive: true } );
const ok = ( label, pass ) => console.log( ( pass ? 'PASS ' : 'FAIL ' ) + label );
( async () => {
	const browser = await chromium.launch();
	const errors = [];
	try {
		const ctx = await browser.newContext( { viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2 } );
		const page = await ctx.newPage();
		page.on( 'pageerror', ( e ) => errors.push( e.message ) );
		let reviewCalls = 0;
		page.on( 'request', ( r ) => { if ( r.url().includes( 'guide%2Freviews' ) || r.url().includes( 'guide/reviews' ) ) { reviewCalls++; } } );
		await page.goto( URL_ );
		await page.waitForSelector( '.cec-gb' );
		await page.locator( '.cec-gb' ).scrollIntoViewIfNeeded();
		await page.screenshot( { path: OUT + '/1-desktop-banner.png', fullPage: true } );
		ok( 'no reviews loaded before a bar is opened', 0 === reviewCalls );
		const cards = page.locator( '.cec-gb-card' );
		ok( 'three cards visible', 3 === ( await cards.count() ) && await cards.first().isVisible() );

		await page.click( '.cec-gb-city[data-city="cincinnati"]' );
		ok( 'Cincinnati button pressed', 'true' === await page.getAttribute( '.cec-gb-city[data-city="cincinnati"]', 'aria-pressed' ) );
		ok( 'only Cincinnati cards shown', 1 === ( await page.locator( '.cec-gb-card:visible' ).count() ) );
		await page.click( '.cec-gb-city[data-city=""]' );
		ok( 'All Ohio shows every card again', 3 === ( await page.locator( '.cec-gb-card:visible' ).count() ) );

		const first = page.locator( '.cec-gb-card-link', { hasText: 'GB Leather Lounge' } );
		await first.click();
		const id = await first.getAttribute( 'data-detail' );
		await page.waitForSelector( '#' + id + ':not([hidden])' );
		ok( 'picking a card opens its details card (no page change)', ( await page.url() ).includes( '#' + id ) && 'true' === await first.getAttribute( 'aria-expanded' ) );
		await page.waitForSelector( '#' + id + ' .cec-gb-review', { timeout: 8000 } );
		ok( 'Google reviews load when opened', 2 === ( await page.locator( '#' + id + ' .cec-gb-review' ).count() ) && 1 === reviewCalls );
		const txt = await page.locator( '#' + id + ' .cec-gb-reviews' ).innerText();
		ok( 'Google Maps credit, author, date, links shown', txt.includes( 'Google Maps' ) && txt.includes( 'Sam P' ) && txt.includes( '2 weeks ago' ) && txt.includes( 'View on Google Maps' ) && txt.includes( 'Report' ) );
		ok( 'review HTML shown as text, not markup', 0 === ( await page.locator( '#' + id + ' .cec-gb-review-text b' ).count() ) );
		ok( 'long review folded with Read more', 1 === ( await page.locator( '#' + id + ' .cec-gb-review-more' ).count() ) );
		await page.locator( '#' + id ).scrollIntoViewIfNeeded();
		await page.screenshot( { path: OUT + '/2-desktop-details.png', fullPage: true } );

		await page.click( '#' + id + ' .cec-gb-close' );
		ok( 'close button hides the card', await page.locator( '#' + id ).isHidden() );
		await first.click();
		await page.waitForSelector( '#' + id + ':not([hidden])' );
		ok( 'opening again does not call Google again', 1 === reviewCalls );
		await page.keyboard.press( 'Escape' );
		ok( 'Escape closes it', await page.locator( '#' + id ).isHidden() );

		const other = page.locator( '.cec-gb-card-link', { hasText: 'GB Queen City' } );
		const oid = await other.getAttribute( 'data-detail' );
		const p2 = await ctx.newPage();
		p2.on( 'pageerror', ( e ) => errors.push( e.message ) );
		await p2.goto( URL_ + '#' + oid );
		await p2.waitForSelector( '.cec-gb' );
		ok( 'deep link opens that bar', await p2.locator( '#' + oid ).isVisible() );

		const phone = await browser.newContext( { ...require( 'playwright' ).devices[ 'iPhone 13' ] } );
		const pp = await phone.newPage();
		pp.on( 'pageerror', ( e ) => errors.push( e.message ) );
		await pp.goto( URL_ );
		await pp.waitForSelector( '.cec-gb' );
		const over = await pp.evaluate( () => document.documentElement.scrollWidth - window.innerWidth );
		ok( 'phone: no sideways page scroll', over <= 1 );
		ok( 'phone: arrows hidden (swipe instead)', ! ( await pp.locator( '.cec-gb-next' ).isVisible() ) );
		await pp.locator( '.cec-gb' ).scrollIntoViewIfNeeded();
		await pp.screenshot( { path: OUT + '/3-phone-banner.png', fullPage: true } );
		await pp.locator( '.cec-gb-card-link', { hasText: 'GB Leather Lounge' } ).click();
		await pp.waitForSelector( '.cec-gb-detail:not([hidden]) .cec-gb-review', { timeout: 8000 } );
		await pp.screenshot( { path: OUT + '/4-phone-details.png', fullPage: true } );
		ok( 'phone: details card opens', await pp.locator( '.cec-gb-detail:not([hidden])' ).isVisible() );
		ok( 'no JavaScript errors', 0 === errors.length );
		if ( errors.length ) { console.log( 'ERR ' + errors.join( ' | ' ) ); }
	} catch ( e ) {
		console.log( 'ERR ' + e.message );
	}
	await browser.close();
} )();
