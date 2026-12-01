/* SEO Suite: counts clicks on links. No cookies, no visitor data; respects "do not track". */
( function () {
	'use strict';
	var cfg = window.seoSuiteClicks, nav = window.navigator;
	if ( ! cfg || ! nav.sendBeacon || nav.doNotTrack === '1' || window.doNotTrack === '1' || nav.globalPrivacyControl ) { return; }
	function onClick( e ) {
		if ( e.type === 'auxclick' && e.button !== 1 ) { return; }
		var a = e.target && e.target.closest ? e.target.closest( 'a[href]' ) : null;
		if ( ! a || ! /^(https?|mailto|tel):/.test( a.href ) || /\/wp-(admin|login)/.test( a.href ) ) { return; }
		var here = window.location.origin + window.location.pathname;
		var to = a.href.replace( /[?#].*$/, '' );
		if ( to === here ) { return; }
		nav.sendBeacon( cfg.url, new Blob( [ JSON.stringify( { p: here, t: to } ) ], { type: 'text/plain' } ) );
	}
	document.addEventListener( 'click', onClick, true );
	document.addEventListener( 'auxclick', onClick, true );
}() );
