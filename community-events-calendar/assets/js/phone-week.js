/**
 * Community Events Calendar: phone week view and the Week / Month
 * switch (1.57.0). See CEC_Phone_Week.
 *
 * Phones (below 700px) open on Week. Picking Month (or Week) is kept in
 * this browser only (localStorage), so a visitor who prefers the month
 * grid gets it next time. Desktop shows the month whatever is picked.
 */
( function ( $ ) {
	var KEY = 'cecPhoneView';

	function savedView() {
		try {
			return 'month' === window.localStorage.getItem( KEY ) ? 'month' : 'week';
		} catch ( e ) {
			return 'week';
		}
	}

	function setView( $wrap, view, remember ) {
		$wrap.attr( 'data-phone-view', view );
		$wrap.find( '.cec-cal-viewbtn' ).each( function () {
			$( this ).attr( 'aria-pressed', $( this ).data( 'view' ) === view ? 'true' : 'false' );
		} );
		if ( remember ) {
			try {
				window.localStorage.setItem( KEY, view );
			} catch ( e ) {}
		}
	}

	function placeFilter( $wrap ) {
		var out = { cec_country: '', cec_region: '', cec_city: '' };
		$wrap.find( '.cec-loc-select' ).each( function () {
			out[ 'cec_' + $( this ).data( 'level' ) ] = $( this ).val() || '';
		} );
		return out;
	}

	// refocus: 0 or 1 for the previous / next arrow, 'title' for the
	// week's heading, or nothing. The view is replaced, so the button
	// that was pressed is gone; keyboard and screen-reader users are put
	// back on its twin in the new week.
	function loadWeek( $wrap, week, refocus ) {
		var $view = $wrap.find( '.cec-cal-weekview' );
		if ( ! $view.length || ! window.CEC ) {
			return;
		}
		$wrap.addClass( 'cec-cal-wloading' );
		$.post( CEC.ajax_url, $.extend( {
			action: 'cec_calendar_week',
			nonce: CEC.nonce,
			week: week
		}, placeFilter( $wrap ) ) ).done( function ( res ) {
			if ( res && res.success ) {
				$view.html( res.data.html ).attr( 'data-week', res.data.week );
				if ( 'title' === refocus ) {
					$view.find( '.cec-cal-wtitle' ).attr( 'tabindex', '-1' ).trigger( 'focus' );
				} else if ( 'number' === typeof refocus ) {
					$view.find( '.cec-cal-wnav' ).eq( refocus ).trigger( 'focus' );
				}
			}
		} ).always( function () {
			$wrap.removeClass( 'cec-cal-wloading' );
		} );
	}

	$( function () {
		$( '.cec-calendar-wrap[data-phone-view]' ).each( function () {
			setView( $( this ), savedView(), false );
		} );
	} );

	$( document ).on( 'click', '.cec-cal-viewbtn', function () {
		setView( $( this ).closest( '.cec-calendar-wrap' ), $( this ).data( 'view' ), true );
	} );

	$( document ).on( 'click', '.cec-cal-wnav, .cec-cal-wtoday', function () {
		var $btn = $( this );
		var $wrap = $btn.closest( '.cec-calendar-wrap' );
		var refocus = $btn.hasClass( 'cec-cal-wtoday' ) ? 'title' : $wrap.find( '.cec-cal-wnav' ).index( $btn );
		loadWeek( $wrap, $btn.data( 'week' ), refocus );
	} );

	// The Country / State / City filter changed (frontend.js): reload
	// the week shown with the new place.
	$( document ).on( 'cec:placechange', '.cec-calendar-wrap', function () {
		var $wrap = $( this );
		loadWeek( $wrap, $wrap.find( '.cec-cal-weekview' ).attr( 'data-week' ) );
	} );
} )( jQuery );
