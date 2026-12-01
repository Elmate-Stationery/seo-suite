/* SEO Suite AI Agent: internal links. Nothing is written into a page without a click here. */
( function () {
	'use strict';

	var ui = window.seoSuiteAIUI, kit = window.seoSuiteAIKit, api = window.seoSuiteApi;
	if ( ! ui || ! kit || ! api || ui.cfg.tab !== 'links' || ! ui.rootEl ) { return; }
	var h = ui.h, btn = ui.btn, note = ui.note, busy = ui.busy, __ = ui.__, fmt = ui.fmt, grid = kit.grid, setStatus = window.seoSuiteSetStatus;
	var root = ui.rootEl;
	var STATE = { broken: __( 'Leads nowhere' ), gone: __( 'Removed for good (410)' ), redirect: __( 'Old address' ), noindex: __( 'Page hidden from Google' ) };
	var PLACE = { content: __( 'Text' ), excerpt: __( 'Short description' ), desc: __( 'Category description' ), builder: __( 'Page builder' ) };
	root.textContent = '';

	function fail( msg ) { return function ( e ) { setStatus( msg, e.message, 'error' ); }; }

	/* Suggestions --------------------------------------------------------------- */

	var sstate = { status: 'new', page: 1 };
	function suggestions( body ) {
		kit.panel( body, __( 'Suggested links' ), __( 'Places where your own text already names another page. Phrases come from keyphrases, titles and real searches, not from AI. The wording stays the same; only a link is added.' ), 'links/suggestions', sstate, function ( out, d, load, msg ) {
			out.appendChild( h( 'div', { 'class': 'seo-ai-row' },
				kit.select( [ [ 'new', __( 'To decide' ) ], [ 'applied', __( 'Done' ) ], [ 'rejected', __( 'Rejected' ) ], [ 'reverted', __( 'Taken back' ) ] ], sstate.status, function ( v ) { sstate.status = v; sstate.page = 1; load(); } ),
				ui.cfg.manage && sstate.status === 'new' ? kit.action( __( 'Look for links now' ), 'links/suggest', {}, function ( r ) { load().then( function () { setStatus( msg, fmt( __( '%d new' ), r.found ), 'ok' ); } ); }, msg ) : null ) );
			if ( ! d.items.length ) { out.appendChild( note( sstate.status === 'new' ? __( 'No open suggestions. New ones are looked for once a day.' ) : __( 'Nothing with this status.' ), 'empty' ) ); return; }
			out.appendChild( grid( [ __( 'On this page' ), __( 'Text' ), __( 'Link to' ), __( 'Why' ), '' ], d.items.map( function ( i ) {
				var text = i.kind === 'new'
					? h( 'span', null, '…' + ( i.context[ 0 ] || '' ), h( 'mark', { text: i.anchor } ), ( i.context[ 1 ] || '' ) + '…' )
					: h( 'span', null, i.anchor || '', h( 'div', { 'class': 'seo-ai-old', text: i.context[ 0 ] + ' → ' + i.context[ 1 ] } ) );
				var why = h( 'span', null, i.why.map( function ( w ) { return h( 'div', { text: w } ); } ), i.hold ? h( 'div', { 'class': 'seo-ai-warn', text: i.hold } ) : null );
				var acts = h( 'div', { 'class': 'seo-ai-row' } );
				if ( i.can && i.status === 'new' ) {
					var go = btn( __( 'Add the link' ), 'seo-button--primary', function () {
						var reason = '';
						if ( i.hold ) {
							reason = window.prompt( __( 'Reason for changing this page now:' ) ) || '';
							if ( ! reason ) { return; }
						}
						busy( go, true );
						api( 'links/suggestions/' + i.id + '/apply', 'POST', { reason: reason } ).then( load ).catch( fail( msg ) ).then( function () { busy( go, false ); } );
					} );
					acts.appendChild( go );
					acts.appendChild( kit.action( __( 'No' ), 'links/suggestions/' + i.id + '/reject', {}, load, msg ) );
				} else if ( i.can && i.status === 'applied' ) {
					acts.appendChild( kit.action( __( 'Undo' ), 'links/suggestions/' + i.id + '/undo', {}, load, msg, '', __( 'Take this change back?' ) ) );
				}
				return [ kit.link( i.source ), text, kit.link( i.target ), why, acts ];
			} ) ) );
		} );
	}

	/* Problems ------------------------------------------------------------------ */

	var pstate = { state: '', page: 1 };
	function problems( body ) {
		kit.panel( body, __( 'Links with a problem' ), __( 'Own addresses are judged from the database, so checking costs almost nothing. Other websites are only asked when you switch that on in the settings.' ), 'links/problems', pstate, function ( out, d, load, msg ) {
			out.appendChild( h( 'div', { 'class': 'seo-ai-row' },
				kit.select( [ [ '', __( 'All problems' ) ] ].concat( Object.keys( STATE ).map( function ( k ) { return [ k, STATE[ k ] ]; } ) ), pstate.state, function ( v ) { pstate.state = v; pstate.page = 1; load(); } ),
				ui.cfg.manage ? kit.action( __( 'Check now' ), 'links/check', {}, load, msg ) : null ) );
			if ( ! d.items.length ) { out.appendChild( note( __( 'No problems known. Links that were not checked yet are not counted.' ), 'empty' ) ); return; }
			out.appendChild( grid( [ __( 'On this page' ), __( 'Link' ), __( 'Problem' ), '' ], d.items.map( function ( i ) {
				var acts = h( 'div', { 'class': 'seo-ai-row' } );
				if ( i.fix ) {
					acts.appendChild( kit.action( __( 'Use the new address' ), 'links/address', { id: i.id }, load, msg, 'seo-button--primary' ) );
					acts.appendChild( kit.action( __( 'Everywhere' ), 'links/address', { all: i.url }, function ( r ) {
						load().then( function () { setStatus( msg, fmt( __( '%d pages updated.' ), r.done ) + ' ' + r.errors.slice( 0, 2 ).join( ' ' ), r.errors.length ? 'error' : 'ok' ); } );
					}, msg, '', __( 'Update this address on all pages you may edit?' ) ) );
				}
				return [ kit.link( i.source ), h( 'span', null, i.anchor ? h( 'strong', { text: i.anchor } ) : null, h( 'div', { 'class': 'seo-ai-old', text: i.url } ), i.to ? h( 'div', { 'class': 'seo-ai-old', text: '→ ' + i.to } ) : null ),
					h( 'span', null, kit.pill( STATE[ i.state ] || i.label, false ), h( 'div', { 'class': 'seo-ai-old', text: PLACE[ i.place ] || '' } ) ), acts ];
			} ) ) );
		} );
	}

	/* Orphans ------------------------------------------------------------------- */

	function orphans( body ) {
		kit.panel( body, __( 'Pages no text links to' ), __( 'Links in texts, categories and page builders count, also links in menus. Category lists and archives are named: visitors find the page there, but such a list says little about it.' ), 'links/orphans', { page: 1 }, function ( out, d ) {
			if ( ! d.items.length ) { out.appendChild( note( __( 'Every indexable page has at least one link.' ), 'empty' ) ); return; }
			out.appendChild( h( 'p', { text: fmt( __( '%d pages' ), d.total ) } ) );
			out.appendChild( grid( [ __( 'Page' ), __( 'Type' ), __( 'Listed in' ) ], d.items.map( function ( i ) { return [ kit.link( i ), i.kind, i.lists.concat( i.archive ? [ i.archive ] : [] ).join( ', ' ) || __( 'Nothing' ) ]; } ) ) );
		} );
	}

	/* Top ----------------------------------------------------------------------- */

	var top = h( 'div' );
	root.appendChild( top );
	api( 'links/summary' ).then( function ( s ) {
		if ( ! s.enabled ) { top.appendChild( note( __( 'The text link counter is switched off in the settings, so links are not read.' ) ) ); return; }
		top.appendChild( h( 'p', { text: fmt( __( '%d internal links. Leading nowhere: %d. Old addresses: %d. To hidden pages: %d. Pages without a link: %d. Not checked yet: %d.' ), s.counts.total, s.counts.broken + s.counts.gone, s.counts.redirect, s.counts.noindex, s.orphans, s.counts.waiting ) } ) );
		if ( s.reading ) { top.appendChild( note( __( 'Links are still being read in the background. Numbers are not complete yet.' ), 'info' ) ); }
	} ).catch( function ( e ) { top.appendChild( note( e.message, 'error' ) ); } );
	kit.tabs( root, [ [ 'suggestions', __( 'Suggestions' ), suggestions ], [ 'problems', __( 'Problems' ), problems ], [ 'orphans', __( 'Without links' ), orphans ] ] );
}() );
