// City page quick filters and layout in real Chromium (CEC 1.64.0).
// Usage: node tests/city-page-e2e.js <page URL> <screenshot folder>
const { chromium } = require( 'playwright' );
const fs = require( 'fs' );
const [ URL_, OUT ] = process.argv.slice( 2 );
fs.mkdirSync( OUT, { recursive: true } );
const ok = ( label, pass ) => console.log( ( pass ? 'PASS ' : 'FAIL ' ) + label );
const ymd = ( d ) => d.getFullYear() + '-' + String( d.getMonth() + 1 ).padStart( 2, '0' ) + '-' + String( d.getDate() ).padStart( 2, '0' );
const plus = ( n ) => { const d = new Date(); d.setDate( d.getDate() + n ); return d; };
( async () => {
	const browser = await chromium.launch();
	const errors = [];
	try {
		const ctx = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
		const page = await ctx.newPage();
		page.on( 'pageerror', ( e ) => errors.push( e.message ) );
		await page.goto( URL_ );
		await page.waitForSelector( '.cec-city-page' );
		const shown = async () => page.$$eval( '.cec-city-event:not([hidden]) .cec-city-event-title', ( els ) => els.map( ( e ) => e.textContent ) );
		ok( 'filters shown once the script runs', await page.isVisible( '.cec-city-filters' ) );
		const all = await shown();
		ok( 'All shows the 5 Cptown events', 5 === all.length );

		const folded = async () => page.$$eval( '.cec-city-day.is-folded', ( els ) => els.map( ( e ) => e.dataset.date ) );
		ok( 'first 3 days open, the later day folded into a row', JSON.stringify( await folded() ) === JSON.stringify( [ ymd( plus( 10 ) ) ] ) && ! ( await page.isVisible( '.cec-city-day.is-folded .cec-city-events' ) ) );
		ok( 'first days have no fold row', 0 === ( await page.locator( '.cec-city-day:not(.can-fold) .cec-city-day-toggle:visible' ).count() ) );
		const row = page.locator( '.cec-city-day.is-folded .cec-city-day-toggle' );
		ok( 'folded row says how many and names them', ( await row.innerText() ).includes( '1 event' ) && ( await row.innerText() ).includes( 'CP Far Night' ) && 'false' === await row.getAttribute( 'aria-expanded' ) );
		await row.click();
		ok( 'tapping the row opens that day', await page.isVisible( 'text=CP Far Night >> visible=true' ) && 'true' === await page.getAttribute( '.cec-city-day[data-date="' + ymd( plus( 10 ) ) + '"] .cec-city-day-toggle', 'aria-expanded' ) );
		await page.click( '.cec-city-day[data-date="' + ymd( plus( 10 ) ) + '"] .cec-city-day-toggle' );
		ok( 'tapping again folds it', 1 === ( await folded() ).length );

		await page.click( '.cec-city-filter[data-filter="week"]' );
		const week = await shown();
		ok( 'Next 7 days: days 1-3 only, not day 10', week.length === 4 && ! week.includes( 'CP Far Night' ) );
		ok( 'pressed button marked', 'true' === await page.getAttribute( '.cec-city-filter[data-filter="week"]', 'aria-pressed' ) && 'false' === await page.getAttribute( '.cec-city-filter[data-filter=""]', 'aria-pressed' ) );

		await page.click( '.cec-city-filter[data-filter="repeats"]' );
		ok( 'a filter other than All opens every day (no fold rows)', 0 === ( await folded() ).length && 0 === ( await page.locator( '.cec-city-day-toggle:visible' ).count() ) );
		ok( 'Regular nights: only the weekly series', JSON.stringify( await shown() ) === JSON.stringify( [ 'CP Weekly Karaoke' ] ) );
		ok( 'empty day groups hidden', 1 === ( await page.locator( '.cec-city-day:visible' ).count() ) );

		await page.click( '.cec-city-filter[data-filter="weekend"]' );
		const dow = new Date().getDay();
		const fri = plus( 5 - dow );
		const from = 0 === dow ? ymd( new Date() ) : ( dow >= 5 ? ymd( new Date() ) : ymd( fri ) );
		const to = 0 === dow ? ymd( new Date() ) : ymd( plus( 7 - dow ) );
		const days = await page.$$eval( '.cec-city-day:not([hidden])', ( els ) => els.map( ( e ) => e.dataset.date ) );
		ok( 'This weekend: only days from Friday (or today) to Sunday', days.every( ( d ) => d >= from && d <= to ) );
		const none = await page.isVisible( '.cec-city-filter-none' );
		ok( '"Nothing in that range" shows only when nothing matches', none === ( 0 === days.length ) );
		await page.click( '.cec-city-filter[data-filter=""]' );
		ok( 'All again shows everything, later day folded again', 5 === ( await shown() ).length && 1 === ( await folded() ).length );

		const wide = await page.$eval( '.cec-city-page', ( el ) => el.getBoundingClientRect().width );
		ok( 'page widens past the theme column (up to 1200px)', wide > 1100 && wide <= 1200 );
		const cols = await page.$eval( '.cec-city-events', ( el ) => getComputedStyle( el ).gridTemplateColumns.split( ' ' ).length );
		ok( 'two event cards a row on desktop', 2 === cols );
		const faq = await page.$eval( '.colb-city-faq h3', ( el ) => getComputedStyle( el ).color );
		ok( 'page FAQ block restyled (lime questions)', 'rgb(225, 245, 119)' === faq );
		ok( 'FAQ becomes tap-to-open: 2 questions, closed, closing note left outside', 2 === ( await page.locator( '.colb-city-faq details.cec-faq-item' ).count() ) && 0 === ( await page.locator( '.colb-city-faq details[open]' ).count() ) && ! ( await page.isVisible( '.colb-city-faq .cec-faq-a' ) ) && await page.isVisible( '.colb-city-faq > p:last-child em' ) );
		await page.click( '.colb-city-faq summary >> nth=1' );
		ok( 'tapping a question opens only its answer', 1 === ( await page.locator( '.colb-city-faq details[open]' ).count() ) && ( await page.locator( '.colb-city-faq details[open] .cec-faq-a' ).innerText() ).includes( 'A two.' ) );
		ok( 'answers stay in the page for search (JSON-LD untouched, text in HTML)', ( await page.content() ).includes( 'A one.' ) );
		for ( let y = 0; y < 8000; y += 600 ) { await page.evaluate( ( v ) => window.scrollTo( 0, v ), y ); await page.waitForTimeout( 40 ); }
		await page.screenshot( { path: OUT + '/city-desktop.png', fullPage: true } );

		const phone = await browser.newPage( { viewport: { width: 390, height: 844 } } );
		phone.on( 'pageerror', ( e ) => errors.push( e.message ) );
		await phone.goto( URL_ );
		await phone.waitForSelector( '.cec-city-page' );
		const pw = await phone.$eval( '.cec-city-page', ( el ) => el.getBoundingClientRect() );
		ok( 'phone: fits the screen', pw.left >= 0 && pw.right <= 390 );
		ok( 'phone: no sideways scroll', await phone.evaluate( () => document.documentElement.scrollWidth <= window.innerWidth + 1 ) );
		const rb = await phone.$eval( '.cec-city-day.is-folded .cec-city-day-toggle', ( el ) => el.getBoundingClientRect().right );
		ok( 'phone: folded row fits the screen', rb <= 390 );
		ok( 'phone: one event card a row', 1 === await phone.$eval( '.cec-city-events', ( el ) => getComputedStyle( el ).gridTemplateColumns.split( ' ' ).length ) );
		await phone.screenshot( { path: OUT + '/city-phone.png', fullPage: true } );
		ok( 'no script errors', 0 === errors.length );
	} catch ( e ) {
		ok( 'browser checks ran: ' + e.message, false );
	}
	await browser.close();
} )();
