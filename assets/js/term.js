/* Media picker for term screens. */
( function () {
	'use strict';
	document.addEventListener( 'click', function ( e ) {
		var pick = e.target.closest( '[data-seo-image-pick]' );
		var clear = e.target.closest( '[data-seo-image-clear]' );
		if ( ! pick && ! clear ) {
			return;
		}
		var wrap = e.target.closest( '[data-seo-image]' );
		var url = wrap.querySelector( '[data-seo-image-url]' );
		var id = wrap.querySelector( '[data-seo-image-id]' );
		var img = wrap.querySelector( '[data-seo-image-preview]' );
		var rm = wrap.querySelector( '[data-seo-image-clear]' );
		if ( clear ) {
			url.value = '';
			id.value = '';
			img.hidden = true;
			rm.hidden = true;
			return;
		}
		if ( ! window.wp || ! wp.media ) {
			return;
		}
		var frame = wp.media( { multiple: false, library: { type: 'image' } } );
		frame.on( 'select', function () {
			var a = frame.state().get( 'selection' ).first().toJSON();
			url.value = a.url;
			id.value = a.id;
			img.src = a.url;
			img.hidden = false;
			rm.hidden = false;
		} );
		frame.open();
	} );
}() );
