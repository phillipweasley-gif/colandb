// Browser half of tests/phone-week-e2e.sh (CEC 1.57.0).
// Usage: node tests/phone-week-e2e.js <calendar page URL> <output folder> <week start> <today> <next week start>
const { chromium, devices } = require( 'playwright' );
const [ , , URL_, OUT, WS, TODAY, NEXT ] = process.argv;

let pass = 0, fail = 0;
function ok( name, cond, got ) {
	if ( cond ) { pass++; console.log( 'PASS ' + name ); } else { fail++; console.log( 'FAIL ' + name + ( undefined !== got ? ' (got: ' + JSON.stringify( got ) + ')' : '' ) ); }
}

( async () => {
	const browser = await chromium.launch();
	const errors = [];
	const phoneCtx = await browser.newContext( { ...devices[ 'iPhone 13' ] } );
	const visible = ( page, sel ) => page.locator( sel ).first().isVisible();
	const waitWeek = ( page ) => page.waitForFunction( () => ! document.querySelector( '.cec-calendar-wrap.cec-cal-wloading' ) );

	// Phone: opens on Week.
	let page = await phoneCtx.newPage();
	page.on( 'pageerror', ( e ) => errors.push( e.message ) );
	await page.goto( URL_ );
	await page.waitForSelector( '.cec-calendar-wrap' );
	ok( 'phone: week view shows first', await visible( page, '.cec-cal-weekview' ) );
	ok( 'phone: month grid is hidden at first', ! ( await visible( page, '.cec-cal-month' ) ) );
	ok( 'phone: Week / Month switch shows', await visible( page, '.cec-cal-viewswitch' ) );
	ok( 'phone: Week is pressed', 'true' === await page.getAttribute( '.cec-cal-viewbtn[data-view="week"]', 'aria-pressed' ) );
	const today = page.locator( `.cec-cal-wday[data-date="${ TODAY }"]` );
	ok( "phone: today's row is marked Today and lists tonight's event", ( await today.innerText() ).includes( 'ZZ PW Tonight' ) && ( await today.locator( '.cec-cal-wday-tag' ).count() ) === 1 );
	const sw = await page.locator( '.cec-cal-viewbtn' ).first().boundingBox();
	ok( 'phone: switch buttons are at least 44px tall', sw && sw.height >= 44, sw );
	const nb = await page.locator( '.cec-cal-wnav' ).first().boundingBox();
	ok( 'phone: week arrows are at least 44px', nb && nb.width >= 44 && nb.height >= 44, nb );
	ok( 'phone: page does not scroll sideways', await page.evaluate( () => document.documentElement.scrollWidth <= window.innerWidth + 1 ) );
	await page.screenshot( { path: OUT + '/phone-week.png', fullPage: true } );

	// Arrows centered in their round buttons.
	const offCenter = ( sel ) => page.$$eval( sel, ( btns ) => btns.filter( ( b ) => b.offsetParent ).map( ( b ) => {
		const r = b.getBoundingClientRect(), s = b.querySelector( 'svg' ).getBoundingClientRect();
		return Math.max( Math.abs( ( r.left + r.width / 2 ) - ( s.left + s.width / 2 ) ), Math.abs( ( r.top + r.height / 2 ) - ( s.top + s.height / 2 ) ) );
	} ) );
	let off = await offCenter( '.cec-cal-wnav' );
	ok( 'phone: week arrows are centered (within 1px)', off.length === 2 && off.every( ( o ) => o <= 1 ), off );

	// Next week, then back to This week.
	await page.click( '.cec-cal-wnav >> nth=1' );
	await page.waitForFunction( ( n ) => document.querySelector( '.cec-cal-weekview' ).getAttribute( 'data-week' ) === n, NEXT );
	ok( 'phone: next arrow shows next week', ( await page.locator( '.cec-cal-weekview' ).innerText() ).includes( 'ZZ PW Next Week' ) );
	ok( 'phone: focus stays on the next arrow', await page.evaluate( () => document.activeElement && document.activeElement.classList.contains( 'cec-cal-wnav' ) ) );
	ok( "phone: 'This week' appears away from this week", await visible( page, '.cec-cal-wtoday' ) );
	await page.click( '.cec-cal-wtoday' );
	await page.waitForFunction( ( w ) => document.querySelector( '.cec-cal-weekview' ).getAttribute( 'data-week' ) === w, WS );
	ok( "phone: 'This week' comes back and focuses the week's title", await page.evaluate( () => document.activeElement && document.activeElement.classList.contains( 'cec-cal-wtitle' ) ) );

	// Place filter reloads the week.
	await page.selectOption( '.cec-loc-select[data-level="city"]', 'Cleveland' );
	await waitWeek( page );
	await page.waitForFunction( () => ! document.querySelector( '.cec-cal-weekview' ).innerText.includes( 'ZZ PW Tonight' ) );
	ok( 'phone: picking a city reloads the week', ( await page.locator( '.cec-cal-weekview' ).innerText() ).includes( 'ZZ PW Last Day' ) );
	await page.click( '.cec-loc-clear' );
	await page.waitForFunction( () => document.querySelector( '.cec-cal-weekview' ).innerText.includes( 'ZZ PW Tonight' ) );

	// Month, remembered.
	await page.click( '.cec-cal-viewbtn[data-view="month"]' );
	ok( 'phone: Month shows the month grid', await visible( page, '.cec-cal-phone' ) && ! ( await visible( page, '.cec-cal-weekview' ) ) );
	off = await offCenter( '.cec-cal-nav' );
	ok( 'phone: month arrows are centered (within 1px)', off.length === 2 && off.every( ( o ) => o <= 1 ), off );
	await page.screenshot( { path: OUT + '/phone-month.png', fullPage: true } );
	await page.reload();
	await page.waitForSelector( '.cec-calendar-wrap' );
	ok( 'phone: Month is remembered after reload', await visible( page, '.cec-cal-phone' ) && 'true' === await page.getAttribute( '.cec-cal-viewbtn[data-view="month"]', 'aria-pressed' ) );
	await page.click( '.cec-cal-viewbtn[data-view="week"]' );
	ok( 'phone: Week again', await visible( page, '.cec-cal-weekview' ) );

	// Desktop: unchanged month view.
	const desk = await browser.newPage( { viewport: { width: 1366, height: 900 } } );
	desk.on( 'pageerror', ( e ) => errors.push( e.message ) );
	await desk.goto( URL_ );
	await desk.waitForSelector( '.cec-calendar-wrap' );
	ok( 'desktop: month grid shows', await visible( desk, '.cec-cal-grid-wrap' ) );
	ok( 'desktop: no switch, no week view', ! ( await visible( desk, '.cec-cal-viewswitch' ) ) && ! ( await visible( desk, '.cec-cal-weekview' ) ) );
	const doff = await desk.$$eval( '.cec-cal-nav', ( btns ) => btns.map( ( b ) => {
		const r = b.getBoundingClientRect(), s = b.querySelector( 'svg' ).getBoundingClientRect();
		return Math.max( Math.abs( ( r.left + r.width / 2 ) - ( s.left + s.width / 2 ) ), Math.abs( ( r.top + r.height / 2 ) - ( s.top + s.height / 2 ) ) );
	} ) );
	ok( 'desktop: month arrows are centered (within 1px)', doff.length === 2 && doff.every( ( o ) => o <= 1 ), doff );
	await desk.click( '.cec-cal-next' );
	await desk.waitForFunction( () => ! document.querySelector( '.cec-calendar-wrap.cec-cal-loading' ) );
	ok( 'desktop: month arrows still change the month', ( await desk.getAttribute( '.cec-calendar-wrap', 'data-month' ) ) !== String( Number( TODAY.slice( 5, 7 ) ) ) );

	// Clean shared links.
	const tagged = URL_ + '&utm_content=link_in_bio&utm_medium=social&utm_source=ig&fbclid=PAdGRleAWX485&cec_city=Columbus#cal';
	await desk.goto( tagged );
	await desk.waitForSelector( '.cec-calendar-wrap' );
	const href = await desk.evaluate( () => location.href );
	ok( 'clean link: utm_ and fbclid tags leave the address bar', ! /utm_|fbclid/.test( href ), href );
	ok( 'clean link: page_id, cec_city and #cal stay', /page_id=/.test( href ) && /cec_city=Columbus/.test( href ) && /#cal$/.test( href ), href );
	await desk.goto( URL_ + '&cec_city=Columbus' );
	ok( 'clean link: an address with no tags is left alone', ( await desk.evaluate( () => location.href ) ).endsWith( 'cec_city=Columbus' ) );

	ok( 'no JavaScript errors', 0 === errors.length, errors );
	await browser.close();
	console.log( `browser: ${ pass } passed, ${ fail } failed` );
} )().catch( ( e ) => { console.log( 'FAIL browser crashed: ' + e.message ); process.exit( 1 ); } );
