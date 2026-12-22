/**
 * Community Events Calendar: clean shared links (1.57.0).
 *
 * Instagram, Facebook, Google Ads and newsletters add tracking tags to
 * links (utm_source=ig, fbclid=…), so the address someone copies and
 * passes on is long and full of codes. This takes those tags out of the
 * address bar as the page opens, without reloading it. Real settings in
 * the address (the calendar's place filter, week links, event pages)
 * are kept. The site has no analytics, so nothing reads these tags.
 */
( function () {
	if ( ! window.history || ! window.history.replaceState || ! window.URL ) {
		return;
	}
	var exact = [ 'fbclid', 'gclid', 'gbraid', 'wbraid', 'dclid', 'msclkid', 'igshid', 'igsh', 'ttclid', 'twclid', 'li_fat_id', 'mc_cid', 'mc_eid', '_hsenc', '_hsmi', 'srsltid', 'si' ];
	var url;
	try {
		url = new URL( window.location.href );
	} catch ( e ) {
		return;
	}
	var removed = false;
	Array.from( url.searchParams.keys() ).forEach( function ( key ) {
		var k = key.toLowerCase();
		if ( 0 === k.indexOf( 'utm_' ) || exact.indexOf( k ) > -1 ) {
			url.searchParams.delete( key );
			removed = true;
		}
	} );
	if ( removed ) {
		window.history.replaceState( window.history.state, '', url.pathname + ( url.search ? url.search : '' ) + url.hash );
	}
} )();
