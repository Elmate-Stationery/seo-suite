/* SEO Suite: protect a page by hand, from the editor. Saved at once. */
( function () {
	'use strict';

	var cfg = window.seoSuiteProtect, b = document.querySelector( '[data-seo-protect]' ), msg = document.querySelector( '[data-seo-protect-msg]' ), now = document.querySelector( '[data-seo-protect-now]' );
	if ( ! cfg || ! b || ! msg || ! window.wp || ! wp.apiFetch ) { return; }
	var __ = function ( s ) { return wp.i18n.__( s, 'seo-suite' ); };

	b.addEventListener( 'click', function () {
		var on = b.getAttribute( 'data-seo-protect' ) === '1', why = '';
		if ( on ) {
			why = window.prompt( __( 'Why should this page be protected? The reason is shown to others.' ), '' );
			if ( why === null ) { return; }
		}
		b.disabled = true;
		msg.textContent = '';
		wp.apiFetch( { path: '/seo-suite/v1/evidence/protect', method: 'POST', data: { type: 'post', id: Number( cfg.id ), level: on ? 1 : 0, why: why } } ).then( function ( p ) {
			b.setAttribute( 'data-seo-protect', on ? '0' : '1' );
			b.textContent = on ? __( 'Remove protection' ) : __( 'Protect this page' );
			if ( now ) { now.remove(); now = null; }
			msg.textContent = on ? __( 'Protected:' ) + ' ' + p.why : __( 'Protection removed.' );
		} ).catch( function ( e ) {
			msg.textContent = e.message;
		} ).then( function () { b.disabled = false; } );
	} );
}() );
