/* Bulk editor: edit SEO title, description and keyphrase for many posts. */
( function () {
	'use strict';

	var root = document.querySelector( '[data-seo-bulk]' );
	var api = window.seoSuiteApi;
	if ( ! root || ! api ) {
		return;
	}
	var i18n = window.wp && wp.i18n ? wp.i18n : { __: function ( s ) { return s; } };
	var __ = function ( s ) { return i18n.__( s, 'seo-suite' ); };
	var esc = function ( s ) { return String( s == null ? '' : s ).replace( /[&<>"']/g, function ( c ) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ]; } ); };
	var types = JSON.parse( root.getAttribute( 'data-types' ) || '[]' );
	var state = { type: types.length ? types[ 0 ].slug : 'post', page: 1, search: '', pages: 1 };

	root.innerHTML = '<section class="seo-card"><div class="seo-toolbar"><select class="seo-input seo-input--short" data-type>'
		+ types.map( function ( t ) { return '<option value="' + esc( t.slug ) + '">' + esc( t.label ) + '</option>'; } ).join( '' )
		+ '</select> <input type="search" class="seo-input seo-input--short" data-search placeholder="' + __( 'Search' ) + '"> <span class="seo-toolbar__spacer"></span><span class="seo-form__status" data-msg role="status"></span></div><div data-list></div></section>';

	function counter( len, min, max ) {
		return '<span class="seo-count ' + ( len === 0 ? '' : ( len < min || len > max ? 'is-ok' : 'is-good' ) ) + '">' + len + '</span>';
	}

	function load() {
		api( 'bulk?post_type=' + encodeURIComponent( state.type ) + '&page=' + state.page + '&search=' + encodeURIComponent( state.search ) ).then( function ( d ) {
			state.pages = d.pages || 1;
			var rows = d.items.map( function ( p ) {
				var dis = p.can_edit ? '' : ' disabled';
				return '<tr data-id="' + p.id + '"><td class="seo-bulk__title"><a href="' + esc( p.edit ) + '">' + esc( p.title || __( '(no title)' ) ) + '</a><br><small>' + esc( p.status ) + '</small></td>'
					+ '<td><input class="seo-input" data-k="seo_title" value="' + esc( p.seo_title ) + '" placeholder="' + esc( p.preview ) + '"' + dis + '><div class="seo-count-wrap" data-c="seo_title">' + counter( ( p.seo_title || p.preview ).length, 30, 60 ) + '</div></td>'
					+ '<td><textarea class="seo-input" rows="2" data-k="metadesc"' + dis + '>' + esc( p.metadesc ) + '</textarea><div class="seo-count-wrap" data-c="metadesc">' + counter( p.metadesc.length, 120, 156 ) + '</div></td>'
					+ '<td><input class="seo-input" data-k="focuskw" value="' + esc( p.focuskw ) + '"' + dis + '></td><td class="seo-bulk__state" data-state></td></tr>';
			} ).join( '' );
			root.querySelector( '[data-list]' ).innerHTML = '<div class="seo-table-wrap"><table class="seo-table seo-bulk"><thead><tr><th>' + __( 'Content' ) + '</th><th>' + __( 'SEO title' ) + '</th><th>' + __( 'Meta description' ) + '</th><th>' + __( 'Keyphrase' ) + '</th><th></th></tr></thead><tbody>'
				+ ( rows || '<tr><td colspan="5">' + __( 'Nothing found.' ) + '</td></tr>' ) + '</tbody></table></div>'
				+ '<div class="seo-pager"><button type="button" class="seo-button seo-button--secondary" data-prev ' + ( state.page <= 1 ? 'disabled' : '' ) + '>&lsaquo;</button><span>' + state.page + ' / ' + state.pages + ' &middot; ' + d.total + '</span><button type="button" class="seo-button seo-button--secondary" data-next ' + ( state.page >= state.pages ? 'disabled' : '' ) + '>&rsaquo;</button></div>';
		} ).catch( function ( e ) { root.querySelector( '[data-msg]' ).textContent = e.message; } );
	}

	var timers = {};
	root.addEventListener( 'input', function ( e ) {
		var el = e.target;
		if ( el.matches( '[data-search]' ) ) {
			window.clearTimeout( timers.s );
			timers.s = window.setTimeout( function () { state.search = el.value; state.page = 1; load(); }, 300 );
			return;
		}
		var tr = el.closest( 'tr' );
		if ( ! tr || ! el.getAttribute( 'data-k' ) ) {
			return;
		}
		var k = el.getAttribute( 'data-k' );
		var c = tr.querySelector( '[data-c="' + k + '"]' );
		if ( c ) {
			c.innerHTML = k === 'seo_title' ? counter( el.value.length, 30, 60 ) : counter( el.value.length, 120, 156 );
		}
		var id = tr.getAttribute( 'data-id' );
		window.clearTimeout( timers[ id ] );
		var st = tr.querySelector( '[data-state]' );
		st.textContent = '…';
		timers[ id ] = window.setTimeout( function () {
			var body = {};
			tr.querySelectorAll( '[data-k]' ).forEach( function ( f ) { body[ f.getAttribute( 'data-k' ) ] = f.value; } );
			api( 'bulk/' + id, 'POST', body ).then( function () {
				st.textContent = '✓';
				st.className = 'seo-bulk__state is-ok';
			} ).catch( function ( err ) {
				st.textContent = '!';
				st.title = err.message;
				st.className = 'seo-bulk__state is-error';
			} );
		}, 700 );
	} );

	root.addEventListener( 'change', function ( e ) {
		if ( e.target.matches( '[data-type]' ) ) {
			state.type = e.target.value;
			state.page = 1;
			load();
		}
	} );
	root.addEventListener( 'click', function ( e ) {
		if ( e.target.closest( '[data-prev]' ) ) {
			state.page = Math.max( 1, state.page - 1 );
			load();
		} else if ( e.target.closest( '[data-next]' ) ) {
			state.page = Math.min( state.pages, state.page + 1 );
			load();
		}
	} );
	load();
}() );
