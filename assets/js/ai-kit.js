/* SEO Suite AI Agent: small building blocks shared by the screens. */
( function () {
	'use strict';

	var ui = window.seoSuiteAIUI;
	var api = window.seoSuiteApi;
	if ( ! ui || ! api ) { return; }
	var h = ui.h, btn = ui.btn, note = ui.note, card = ui.card, busy = ui.busy, __ = ui.__, fmt = ui.fmt;
	var statusEl = window.seoSuiteSetStatus;

	function msgEl() {
		return h( 'span', { 'class': 'seo-form__status', role: 'status', 'aria-live': 'polite' } );
	}
	function grid( head, rows ) {
		return h( 'div', { 'class': 'seo-table-wrap' }, h( 'table', { 'class': 'seo-ai-table' + ( head.length > 3 ? ' is-wide' : '' ) },
			h( 'thead', null, h( 'tr', null, head.map( function ( t ) { return h( 'th', { text: t } ); } ) ) ),
			h( 'tbody', null, rows.map( function ( r ) { return h( 'tr', null, r.map( function ( c ) { return h( 'td', null, c ); } ) ); } ) )
		) );
	}
	function pill( text, on ) {
		return h( 'span', { 'class': 'seo-pill ' + ( on ? 'seo-pill--on' : 'seo-pill--off' ), text: text } );
	}
	function select( options, value, onChange ) {
		var s = h( 'select', { 'class': 'seo-input', onChange: function () { if ( onChange ) { onChange( s.value ); } } }, options.map( function ( o ) { return h( 'option', { value: o[ 0 ], text: o[ 1 ] } ); } ) );
		s.value = value;
		// Filters have no visible label: name them for screen readers, unless a label holds them.
		setTimeout( function () {
			var first = options[ 0 ];
			if ( ! s.getAttribute( 'aria-label' ) && ! ( s.labels && s.labels.length ) ) { s.setAttribute( 'aria-label', first && first[ 0 ] === '' && first[ 1 ].indexOf( ' ' ) > 0 ? first[ 1 ] : __( 'Show' ) ); }
		}, 0 );
		return s;
	}
	function field( label, input, help ) {
		return h( 'p', { 'class': 'seo-ai-field' }, h( 'label', null, h( 'strong', { text: label } ), h( 'br' ), input ), help ? h( 'span', { 'class': 'seo-ai-old', text: ' ' + help } ) : null );
	}
	function link( p ) {
		return p && p.title ? h( 'a', { href: p.edit || p.url || '#', text: p.title } ) : '-';
	}
	function query( path, args ) {
		var q = Object.keys( args ).filter( function ( k ) { return args[ k ] !== '' && args[ k ] !== undefined && args[ k ] !== null; } ).map( function ( k ) { return k + '=' + encodeURIComponent( args[ k ] ); } ).join( '&' );
		return path + ( q ? ( path.indexOf( '?' ) === -1 ? '?' : '&' ) + q : '' );
	}
	/** Card whose content is loaded from the API: draw( out, data, reload, msg ). state holds the query arguments. */
	function panel( root, title, desc, path, state, draw ) {
		var c = card( title, desc ), out = h( 'div' ), msg = msgEl();
		function load() {
			statusEl( msg, __( 'Loading…' ) );
			return api( query( path, state ) ).then( function ( d ) {
				statusEl( msg, '', 'ok' );
				out.textContent = '';
				draw( out, d, load, msg );
				if ( d && d.total !== undefined && d.items ) { pager( out, d, state, load ); }
			} ).catch( function ( e ) { out.textContent = ''; statusEl( msg, e.message, 'error' ); } );
		}
		c.appendChild( h( 'div', null, msg ) );
		c.appendChild( out );
		root.appendChild( c );
		load();
		return { el: c, load: load, msg: msg };
	}
	function pager( out, d, state, load ) {
		var per = d.per || 25, pages = Math.ceil( d.total / per ), page = Number( state.page || 1 );
		if ( pages < 2 ) { return; }
		out.appendChild( h( 'div', { 'class': 'seo-ai-row' },
			page > 1 ? btn( __( 'Previous' ), '', function () { state.page = page - 1; load(); } ) : null,
			h( 'span', { text: fmt( 'Page %d of %d', page, pages ) } ),
			page < pages ? btn( __( 'Next' ), '', function () { state.page = page + 1; load(); } ) : null ) );
	}
	/** Button that posts and then calls done( response ). */
	function action( label, path, body, done, msg, cls, confirmText ) {
		var b = btn( label, cls || 'seo-button--secondary', function () {
			if ( confirmText && ! window.confirm( confirmText ) ) { return; }
			busy( b, true );
			api( path, 'POST', typeof body === 'function' ? body() : body || {} ).then( function ( r ) { if ( done ) { done( r ); } } )
				.catch( function ( e ) { if ( msg ) { statusEl( msg, e.message, 'error' ); } else { window.alert( e.message ); } } )
				.then( function () { busy( b, false ); } );
		} );
		return b;
	}
	/** Switch between sub screens inside one tab. */
	function tabs( root, defs ) {
		var bar = h( 'div', { 'class': 'seo-ai-row seo-ai-tabs', role: 'tablist' } ), body = h( 'div' ), buttons = [];
		function open( i ) {
			buttons.forEach( function ( b, n ) { b.setAttribute( 'aria-selected', n === i ? 'true' : 'false' ); b.className = 'seo-button ' + ( n === i ? 'seo-button--primary' : 'seo-button--secondary' ); } );
			body.textContent = '';
			defs[ i ][ 2 ]( body );
			window.location.hash = defs[ i ][ 0 ];
		}
		defs.forEach( function ( d, i ) {
			var b = btn( d[ 1 ], '', function () { open( i ); } );
			b.setAttribute( 'role', 'tab' );
			buttons.push( b );
			bar.appendChild( b );
		} );
		root.appendChild( bar );
		root.appendChild( body );
		var first = 0;
		defs.forEach( function ( d, i ) { if ( '#' + d[ 0 ] === window.location.hash ) { first = i; } } );
		open( first );
		return { open: open };
	}

	window.seoSuiteAIKit = { msgEl: msgEl, grid: grid, pill: pill, select: select, field: field, link: link, query: query, panel: panel, action: action, tabs: tabs, note: note, fmt: fmt };
}() );
