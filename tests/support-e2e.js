// Mental health page and city box in real Chromium (CEC 1.66.0).
// Usage: node tests/support-e2e.js <page URL> <city page URL> <screenshot folder>
const { chromium } = require( 'playwright' );
const fs = require( 'fs' );
const [ PAGE, CITY, OUT ] = process.argv.slice( 2 );
fs.mkdirSync( OUT, { recursive: true } );
const ok = ( label, pass ) => console.log( ( pass ? 'PASS ' : 'FAIL ' ) + label );
( async () => {
	const browser = await chromium.launch();
	const errors = [];
	try {
		for ( const [ name, vp, scale ] of [ [ 'desktop', { width: 1280, height: 900 }, 1 ], [ 'phone', { width: 390, height: 844 }, 1 ] ] ) {
			const ctx = await browser.newContext( { viewport: vp, deviceScaleFactor: scale } );
			const page = await ctx.newPage();
			page.on( 'pageerror', ( e ) => errors.push( e.message ) );
			await page.goto( PAGE );
			await page.waitForSelector( '.cec-support-page' );
			const hidden = await page.$$eval( '.cec-support-page a[href^="tel:"], .cec-support-page a[href^="sms:"]', ( els ) => els.filter( ( e ) => ! e.offsetParent ).length );
			ok( name + ': every call and text link is visible without a tap', 0 === hidden );
			const over = await page.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth );
			ok( name + ': no sideways scrolling', over <= 1 );
			await page.click( '.cec-support-city-buttons a[href="#toledo"]' );
			await page.waitForTimeout( 300 );
			ok( name + ': city button scrolls to that city', await page.evaluate( () => { const r = document.getElementById( 'toledo' ).getBoundingClientRect(); return r.top < window.innerHeight && r.bottom > 0; } ) );
			await page.evaluate( () => window.scrollTo( 0, 0 ) );
			// colandb.com's theme kit draws a dark page; the test theme is white.
			await page.addStyleTag( { content: 'body{background:#0b0a10 !important;color:#F5F4F7}' } );
			await page.screenshot( { path: `${ OUT }/Mental health page - ${ name }.png`, fullPage: true } );
			await page.goto( CITY );
			await page.waitForSelector( '.cec-support-box' );
			const box = page.locator( '.cec-support-box' );
			ok( name + ': city box shown with 988 and the local line', ( await box.isVisible() ) && ( await box.innerText() ).includes( '614-276-2273' ) && ( await box.innerText() ).includes( '988' ) );
			const over2 = await page.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth );
			ok( name + ': city page no sideways scrolling', over2 <= 1 );
			await page.addStyleTag( { content: 'body{background:#0b0a10 !important}' } );
			await box.screenshot( { path: `${ OUT }/City page support box - ${ name }.png` } );
			await ctx.close();
		}
		ok( 'no JavaScript errors', 0 === errors.length );
		if ( errors.length ) { console.log( errors.join( '\n' ) ); }
	} finally {
		await browser.close();
	}
} )();
