// Tap-to-open questions in real Chromium (CEC 1.65.0).
// Usage: node tests/faq-accordion-e2e.js <event URL> <group URL> <orgs page URL> <screenshot folder>
const { chromium } = require( 'playwright' );
const fs = require( 'fs' );
const [ EVENT, GROUP, ORGS, OUT ] = process.argv.slice( 2 );
fs.mkdirSync( OUT, { recursive: true } );
const ok = ( label, pass ) => console.log( ( pass ? 'PASS ' : 'FAIL ' ) + label );
( async () => {
	const browser = await chromium.launch();
	const errors = [];
	try {
		for ( const [ name, url ] of [ [ 'event page', EVENT ], [ 'group page', GROUP ], [ 'Organizations page', ORGS ] ] ) {
			const page = await ( await browser.newContext( { viewport: { width: 1280, height: 900 } } ) ).newPage();
			page.on( 'pageerror', ( e ) => errors.push( e.message ) );
			await page.goto( url );
			const n = await page.locator( 'details.cec-faq-item' ).count();
			ok( name + ': questions shown closed', n >= 3 && 0 === ( await page.locator( 'details.cec-faq-item[open]' ).count() ) && ! ( await page.isVisible( 'details.cec-faq-item .cec-faq-a' ) ) );
			const q = await page.$eval( '.cec-faq-q', ( el ) => { const s = getComputedStyle( el ); return { color: s.color, tt: s.textTransform, font: s.fontFamily }; } );
			ok( name + ': questions in the bar guide look (lime, Inter, not uppercase)', 'rgb(225, 245, 119)' === q.color && 'none' === q.tt && /Inter/.test( q.font ) );
			const chev = await page.$eval( '.cec-faq-item > summary', ( el ) => getComputedStyle( el, '::after' ).borderRightColor );
			ok( name + ': pink chevron', 'rgb(255, 80, 215)' === chev );
			await page.click( 'details.cec-faq-item >> nth=1 >> summary' );
			ok( name + ': a tap opens only that answer', 1 === ( await page.locator( 'details.cec-faq-item[open]' ).count() ) && await page.isVisible( 'details.cec-faq-item[open] .cec-faq-a' ) );
			await page.screenshot( { path: OUT + '/' + name.replace( / /g, '-' ) + '.png', fullPage: true } );
			await page.click( 'details.cec-faq-item >> nth=1 >> summary' );
			ok( name + ': tapping again closes it', 0 === ( await page.locator( 'details.cec-faq-item[open]' ).count() ) );
			await page.focus( 'details.cec-faq-item >> nth=0 >> summary' );
			await page.keyboard.press( 'Enter' );
			ok( name + ': opens from the keyboard', 1 === ( await page.locator( 'details.cec-faq-item[open]' ).count() ) );
		}
		const phone = await ( await browser.newContext( { viewport: { width: 375, height: 800 }, isMobile: true, hasTouch: true } ) ).newPage();
		await phone.goto( EVENT );
		await phone.tap( 'details.cec-faq-item >> nth=0 >> summary' );
		ok( 'phone: tap opens, no sideways scroll', 1 === ( await phone.locator( 'details.cec-faq-item[open]' ).count() ) && ( await phone.evaluate( () => document.documentElement.scrollWidth <= window.innerWidth + 1 ) ) );
		await phone.screenshot( { path: OUT + '/event-phone.png', fullPage: true } );
	} catch ( e ) {
		ok( 'browser run finished (' + e.message.split( '\n' )[0] + ')', false );
	}
	ok( 'no script errors', 0 === errors.length );
	await browser.close();
} )();
