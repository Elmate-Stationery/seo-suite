/* SEO Suite AI Agent: content gaps, keyword briefs and drafts. Nothing reaches a page without approval. */
( function () {
	'use strict';

	var ui = window.seoSuiteAIUI, kit = window.seoSuiteAIKit, api = window.seoSuiteApi;
	if ( ! ui || ! kit || ! api || ui.cfg.tab !== 'content' || ! ui.rootEl ) { return; }
	var h = ui.h, btn = ui.btn, note = ui.note, card = ui.card, busy = ui.busy, __ = ui.__, fmt = ui.fmt, grid = kit.grid, setStatus = window.seoSuiteSetStatus;
	var root = ui.rootEl, start = ui.cfg.start || {}, nav;
	var CLASS = { empty: __( 'Empty' ), 'short': __( 'Short' ), improve: __( 'Needs improvement' ), unknown: __( 'Cannot judge' ), excluded: __( 'Excluded' ), ok: __( 'OK' ) };
	var STATUS = { queued: __( 'Waiting' ), running: __( 'Writing' ), questions: __( 'Needs your answers' ), draft: __( 'Ready for review' ), failed: __( 'Failed' ), rejected: __( 'Rejected' ), applied: __( 'Approved' ), reverted: __( 'Taken back' ), copied: __( 'Prepared for copying' ) };
	var MODE = { 'new': __( 'First text' ), expand: __( 'Add sections' ), create: __( 'New page' ) };
	var SRC = { you: __( 'Entered by you' ), gsc: __( 'Search Console (your site)' ), ai: __( 'AI idea (no data)' ), page: __( 'Text of this page' ), catalog: __( 'Your categories, tags and product data' ), autocomplete: __( 'Google autocomplete (suggested, no figures)' ), competitor: __( 'Seen on competitor pages (use, not search volume)' ), provider: __( 'Connected keyword service' ) };
	var WHY = { keyphrase: __( 'has this keyphrase' ), title: __( 'has this title' ), query: __( 'is shown by Google for this search:' ), draft: __( 'has an open draft for it' ) };
	root.textContent = '';

	function input( value, attrs ) { var i = h( 'input', Object.assign( { 'class': 'seo-input', type: 'text' }, attrs || {} ) ); i.value = value === undefined || value === null ? '' : value; return i; }
	function area( value, rows ) { var t = h( 'textarea', { 'class': 'seo-input', rows: rows || 3 } ); t.value = value || ''; return t; }
	function day( s ) { return s ? String( s ).slice( 0, 10 ) : '-'; }
	function fail( msg ) { return function ( e ) { setStatus( msg, e.message, 'error' ); }; }

	/* Pages -------------------------------------------------------------------- */

	var pstate = { 'class': '', kind: '', missing: '', s: '', sort: '', page: 1 }, chosen = {};
	function pages( body ) {
		chosen = {};
		var p = kit.panel( body, __( 'Pages with little or no text' ), __( 'Pages built with page builders or shortcodes are counted from what visitors see. A page that cannot be judged is never called empty.' ), 'content/pages', pstate, function ( out, d, load, msg ) {
			var bar = h( 'div', { 'class': 'seo-ai-row' } );
			out.appendChild( bar );
			bar.appendChild( kit.select( [ [ '', __( 'All kinds of problems' ) ] ].concat( Object.keys( CLASS ).map( function ( k ) { return [ k, CLASS[ k ] + ' (' + ( d.counts[ k ] || 0 ) + ')' ]; } ) ), pstate[ 'class' ], function ( v ) { pstate[ 'class' ] = v; pstate.page = 1; load(); } ) );
			bar.appendChild( kit.select( [ [ '', __( 'All content types' ) ] ].concat( ( d.kinds || [] ).map( function ( k ) { return Array.isArray( k ) ? k : [ k, k ]; } ) ), pstate.kind, function ( v ) { pstate.kind = v; pstate.page = 1; load(); } ) );
			bar.appendChild( kit.select( [ [ '', __( 'SEO fields: any' ) ], [ 'any', __( 'Missing SEO' ) + ' (' + ( d.missing || 0 ) + ')' ], [ 't', __( 'No SEO title' ) ], [ 'd', __( 'No meta description' ) ], [ 'k', __( 'No keyphrase' ) ] ], pstate.missing, function ( v ) { pstate.missing = v; pstate.page = 1; load(); } ) );
			var s = input( pstate.s, { type: 'search', placeholder: __( 'Search titles' ), 'aria-label': __( 'Search titles' ) } );
			s.addEventListener( 'change', function () { pstate.s = s.value; pstate.page = 1; load(); } );
			bar.appendChild( s );
			if ( ! d.done ) { out.appendChild( note( __( 'The list is not complete yet. Reading continues in the background.' ) ) ); }
			var foot = h( 'div', { 'class': 'seo-ai-row' },
				kit.action( __( 'Read more pages now' ), 'content/pages/scan', {}, load, msg ),
				kit.action( __( 'Read everything again' ), 'content/pages/scan', { restart: true }, load, msg ) );
			if ( ! d.items.length ) { out.appendChild( note( __( 'No pages match these filters. Change a filter above, or read the pages again.' ), 'empty' ) ); out.appendChild( foot ); return; }
			var tools = bulk( load, msg );
			out.appendChild( grid( [ '', __( 'Page' ), __( 'State' ), __( 'Next step' ), __( 'Why' ), '' ], d.items.map( function ( i ) {
				var key = i.type + ':' + i.id, cb = h( 'input', { type: 'checkbox', 'aria-label': i.title, disabled: ! i.can || null } );
				cb.checked = !! chosen[ key ];
				cb.addEventListener( 'change', function () { if ( cb.checked ) { chosen[ key ] = { type: i.type, id: i.id }; } else { delete chosen[ key ]; } tools.count(); } );
				var acts = h( 'div', { 'class': 'seo-ai-row' } );
				if ( i.job ) { acts.appendChild( btn( __( 'Open draft' ), 'seo-button--secondary', function () { openJob = i.job; nav.open( 1 ); } ) ); }
				else if ( i.can && i.modes && i.modes.mode && ! i.excluded ) { acts.appendChild( btn( i.modes.mode === 'new' ? __( 'Write a text' ) : __( 'Add sections' ), 'seo-button--primary', function () { newBrief = { type: i.type, obj: i.id }; nav.open( 1 ); } ) ); }
				var why = [];
				var info = i.info || {};
				if ( info.why ) { why.push( info.why ); }
				if ( info.evidence ) { why.push( fmt( __( '%d impressions, position %s' ), info.evidence.impressions, info.evidence.position ) + ( info.evidence.why === 'ctr' ? ' ' + __( '(few clicks for this position)' ) : '' ) + '.' ); }
				if ( info.missing ) { why.push( __( 'Missing:' ) + ' ' + info.missing.split( '' ).map( function ( l ) { return { t: __( 'SEO title' ), d: __( 'meta description' ), k: __( 'keyphrase' ) }[ l ] || l; } ).join( ', ' ) + '.' ); }
				( i.claims || [] ).forEach( function ( c ) { why.push( c.where + ': ' + c.text + ' (“' + c.detail + '”).' ); } );
				if ( i.protect >= 2 ) { why.push( ( i.protect === 3 ? __( 'Protected by a person:' ) : __( 'Protected because of its results:' ) ) + ' ' + i.guard + '.' ); }
				if ( i.review ) { why.push( __( 'SEO suggestion in the queue.' ) ); }
				if ( i.modes && i.modes.why && why.indexOf( i.modes.why ) === -1 ) { why.push( i.modes.why ); }
				return [ cb, h( 'div', null, kit.link( i ), h( 'div', { 'class': 'seo-ai-old', text: i.kind } ) ), h( 'div', null, kit.pill( CLASS[ i[ 'class' ] ] || i[ 'class' ], i[ 'class' ] === 'ok' ), h( 'div', { 'class': 'seo-ai-old', text: i['class'] === 'unknown' ? __( 'Words: No data' ) : fmt( '%d words', i.words ) } ) ), i.next ? h( 'span', { title: i.next.why }, h( 'strong', { text: i.next.label } ), i.next.why ? h( 'div', { 'class': 'seo-ai-old', text: i.next.why } ) : null ) : '', why.join( ' ' ), acts ];
			} ) ) );
			out.appendChild( tools.el );
			tools.count();
			out.appendChild( foot );
		} );
		return p;
	}
	function bulk( load, msg ) {
		var said = h( 'strong', { role: 'status' } );
		var act = kit.select( [ [ '', __( 'Choose an action' ) ], [ 'seo', __( 'Suggest SEO title, description and keyphrase (goes to review)' ) ], [ 'exclude', __( 'Leave out of this list' ) ], [ 'include', __( 'Put back into this list' ) ] ].concat( ui.cfg.manage ? [ [ 'protect', __( 'Protect: changes need a reason' ) ], [ 'unprotect', __( 'Remove the protection set by a person' ) ] ] : [], [ [ 'noindex', __( 'Hide from search engines (noindex)' ) ], [ 'merge', __( 'Merge: redirect to another page' ) ], [ 'trash', __( 'Move to trash' ) ] ] ), '' );
		var reason = input( '', { placeholder: __( 'Reason (why protected, or why change it anyway)' ), 'aria-label': __( 'Reason (why protected, or why change it anyway)' ) } ), target = h( 'span' ), tid = 0;
		act.addEventListener( 'change', function () {
			target.textContent = '';
			tid = 0;
			if ( act.value === 'merge' ) {
				var q = input( '', { type: 'search', placeholder: __( 'Search the target page' ), 'aria-label': __( 'Search the target page' ) } ), sel = h( 'span' );
				q.addEventListener( 'change', function () {
					api( kit.query( 'content/find', { s: q.value } ) ).then( function ( d ) {
						sel.textContent = '';
						tid = d.items.length ? d.items[ 0 ].id : 0;
						sel.appendChild( kit.select( d.items.map( function ( i ) { return [ String( i.id ), i.title ]; } ), String( tid ), function ( v ) { tid = Number( v ); } ) );
					} ).catch( fail( msg ) );
				} );
				target.appendChild( q );
				target.appendChild( sel );
			}
		} );
		var go = btn( __( 'Apply to the chosen pages' ), 'seo-button--secondary', function () {
			var list = Object.keys( chosen ).map( function ( k ) { return chosen[ k ]; } );
			if ( ! act.value || ! list.length ) { setStatus( msg, __( 'Choose pages and an action.' ), 'error' ); return; }
			if ( ( act.value === 'merge' || act.value === 'trash' ) && list.length > 1 ) { setStatus( msg, __( 'Merge and trash work on one page at a time.' ), 'error' ); return; }
			if ( [ 'noindex', 'merge', 'trash' ].indexOf( act.value ) !== -1 && ! window.confirm( fmt( __( 'Change %d pages? Visitors and search engines are affected.' ), list.length ) ) ) { return; }
			busy( go, true );
			api( 'content/pages/act', 'POST', { action: act.value, items: list, target: tid, reason: reason.value } ).then( function ( r ) {
				chosen = {};
				return load().then( function () { setStatus( msg, fmt( __( '%d done.' ), r.done ) + ' ' + r.errors.join( ' ' ), r.errors.length ? 'error' : 'ok' ); } );
			} ).catch( fail( msg ) ).then( function () { busy( go, false ); } );
		} );
		act.setAttribute( 'aria-label', __( 'Choose an action' ) );
		var el = h( 'div', { 'class': 'seo-ai-bulk', hidden: true }, said, act, target, reason, go );
		return { el: el, count: function () {
			var n = Object.keys( chosen ).length;
			el.hidden = ! n;
			said.textContent = n === 1 ? __( '1 page chosen' ) : fmt( '%d pages chosen', n );
		} };
	}

	/* Briefs & drafts ------------------------------------------------------------ */

	var newBrief = null, openJob = 0, openBrief = 0;
	function drafts( body ) {
		var top = h( 'div' );
		body.appendChild( top );
		if ( newBrief ) { var nb = newBrief; newBrief = null; briefForm( top, kit.query( 'content/briefs/draft', nb ) ); }
		else if ( openBrief ) { briefForm( top, 'content/briefs/' + openBrief ); openBrief = 0; }
		else if ( openJob ) { job( top, openJob ); openJob = 0; }
		else { top.appendChild( h( 'div', { 'class': 'seo-ai-row' }, btn( __( 'Plan a new page' ), 'seo-button--primary', function () { top.textContent = ''; briefForm( top, 'content/briefs/draft' ); } ) ) ); }
		var state = { status: '', page: 1 };
		kit.panel( body, __( 'Drafts' ), __( 'Approving writes exactly one draft to one page. New pages become WordPress drafts that you publish yourself, or scheduled posts if you choose a publishing time.' ), 'content/jobs', state, function ( out, d, load, msg ) {
			out.appendChild( h( 'div', { 'class': 'seo-ai-row' },
				kit.select( [ [ '', __( 'Open' ) ], [ 'applied', __( 'Approved' ) ], [ 'rejected', __( 'Rejected' ) ], [ 'reverted', __( 'Taken back' ) ], [ 'copied', __( 'Prepared for copying' ) ], [ 'all', __( 'All' ) ] ], state.status, function ( v ) { state.status = v; state.page = 1; load(); } ),
				( d.counts.queued || d.counts.running ) ? run( load, msg ) : null ) );
			if ( ! d.items.length ) { out.appendChild( note( __( 'No drafts with this status. Choose a page under "Pages" or plan a new page above to start one.' ), 'empty' ) ); return; }
			out.appendChild( grid( [ __( 'Page' ), __( 'Kind' ), __( 'Status' ), __( 'Date' ), '' ], d.items.map( function ( j ) {
				return [ j.page ? h( 'span', null, kit.link( j.page ) ) : j.title, MODE[ j.mode ] || j.mode, h( 'span', null, kit.pill( STATUS[ j.status ] || j.status, j.status === 'draft' ), j.note ? ' ' + j.note : '', j.stale ? ' ' + __( 'The page changed meanwhile.' ) : '' ), day( j.updated ),
					btn( __( 'Open' ), 'seo-button--secondary', function () { top.textContent = ''; job( top, j.id, load ); top.scrollIntoView(); } ) ];
			} ) ) );
		} );
		kit.panel( body, __( 'Keyword briefs' ), '', 'content/briefs', { page: 1 }, function ( out, d, load, msg ) {
			if ( ! d.items.length ) { out.appendChild( note( __( 'No briefs yet. A brief is saved when you plan a page.' ), 'empty' ) ); return; }
			out.appendChild( grid( [ __( 'Title' ), __( 'Main phrase' ), __( 'Date' ), '' ], d.items.map( function ( b ) {
				var del = btn( __( 'Delete' ), '', function () { if ( window.confirm( __( 'Delete this brief?' ) ) ) { api( 'content/briefs/' + b.id, 'DELETE' ).then( load ).catch( fail( msg ) ); } } );
				return [ b.title, b.data.primary, day( b.updated ), h( 'div', { 'class': 'seo-ai-row' }, btn( __( 'Open' ), 'seo-button--secondary', function () { top.textContent = ''; briefForm( top, 'content/briefs/' + b.id ); top.scrollIntoView(); } ), del ) ];
			} ) ) );
		} );
	}
	function run( load, msg ) {
		var b = btn( __( 'Write now' ), 'seo-button--primary', function () {
			busy( b, true );
			window.seoSuiteAIUI.askCost( 'drafts', __( 'Write the waiting drafts?' ) ).then( function ( go ) {
				if ( ! go ) { return null; }
				return ( function next() {
					setStatus( msg, __( 'Writing… this can take a few minutes.' ) );
					return api( 'content/jobs/run', 'POST', {} ).then( function ( r ) {
						if ( r.error ) { setStatus( msg, r.error, 'error' ); }
						return r.done && ! r.stopped && ! r.busy && ! r.error && r.remaining ? next() : load();
					} );
				}() );
			} ).catch( fail( msg ) ).then( function () { busy( b, false ); } );
		} );
		return b;
	}

	function briefForm( el, path ) {
		var c = card( __( 'Keyword brief' ), __( 'What the text is for and which facts it may use. The AI may not add facts of its own.' ) ), msg = kit.msgEl();
		el.appendChild( c );
		c.appendChild( msg );
		setStatus( msg, __( 'Loading…' ) );
		api( path ).then( function ( b ) {
			setStatus( msg, '', 'ok' );
			var d = b.data, sources = Object.assign( {}, d.sources || {} ), wrap = h( 'div' ), id = b.id || 0;
			var f = {
				title: input( b.title ), primary: input( d.primary ), secondary: area( ( d.secondary || [] ).join( '\n' ), 3 ), related: area( ( d.related || [] ).join( '\n' ), 4 ),
				intent: kit.select( [ [ '', __( 'Not set' ) ], [ 'informational', __( 'Wants to know' ) ], [ 'commercial', __( 'Compares' ) ], [ 'transactional', __( 'Wants to buy' ) ], [ 'navigational', __( 'Looks for you' ) ] ], d.intent || '' ),
				instructions: area( d.instructions, 3 ), facts: area( d.facts, 7 ),
				template: kit.select( Object.keys( b.templates || {} ).map( function ( k ) { return [ k, b.templates[ k ] ]; } ), d.template || '' ),
				post_type: kit.select( ( b.types || [] ).map( function ( t ) { return [ t, t ]; } ), d.post_type || 'page' )
			};
			if ( b.obj ) { c.appendChild( h( 'p', null, __( 'Page:' ) + ' ', kit.link( b.page ), ' ', kit.pill( MODE[ b.mode.mode ] || __( 'Not possible' ), !! b.mode.mode ) ) ); }
			if ( b.mode && b.mode.why ) { c.appendChild( note( b.mode.why, 'info' ) ); }
			if ( ! b.obj ) { wrap.appendChild( kit.field( __( 'Working title' ), f.title ) ); wrap.appendChild( kit.field( __( 'Create as' ), f.post_type ) ); }
			wrap.appendChild( kit.field( __( 'Main keyphrase' ), f.primary ) );
			wrap.appendChild( kit.field( __( 'Secondary keyphrases' ), f.secondary, __( 'One per line, at most 5.' ) ) );
			wrap.appendChild( kit.field( __( 'Related phrases' ), f.related, __( 'One per line. Used only where they fit.' ) ) );
			var pick = h( 'div' );
			wrap.appendChild( h( 'div', { 'class': 'seo-ai-row' }, btn( __( 'Suggest phrases' ), 'seo-button--secondary', function ( ) { picker( pick, b, f, sources, msg, false ); } ), btn( __( 'Suggest phrases, with AI' ), 'seo-button--secondary', function () { picker( pick, b, f, sources, msg, true ); } ) ) );
			wrap.appendChild( pick );
			wrap.appendChild( kit.field( __( 'What searchers want' ), f.intent ) );
			wrap.appendChild( kit.field( __( 'Structure' ), f.template ) );
			wrap.appendChild( kit.field( __( 'Instructions' ), f.instructions ) );
			wrap.appendChild( kit.field( __( 'Facts' ), f.facts, __( 'Everything the text may state: what you sell, sizes, prices, areas, terms.' ) ) );
			if ( b.facts ) { wrap.appendChild( h( 'details', null, h( 'summary', { text: __( 'Also known from the page itself' ) } ), h( 'pre', { 'class': 'seo-ai-old', style: 'white-space:pre-wrap', text: b.facts } ) ) ); }
			var con = h( 'div' ), seen = false;
			function save() {
				var o = { id: id, type: b.type, obj: b.obj, opportunity: b.opportunity || 0, sources: sources };
				Object.keys( f ).forEach( function ( k ) { o[ k ] = f[ k ].value; } );
				return api( 'content/briefs', 'POST', o ).then( function ( r ) { id = r.id; showConflicts( con, r.conflicts ); return r; } );
			}
			var sb = btn( __( 'Save brief' ), 'seo-button--secondary', function () { busy( sb, true ); save().then( function () { setStatus( msg, __( 'Saved.' ), 'ok' ); } ).catch( fail( msg ) ).then( function () { busy( sb, false ); } ); } );
			var gb = btn( __( 'Save and start a draft' ), 'seo-button--primary', function () {
				busy( gb, true );
				save().then( function ( r ) {
					if ( r.conflicts.length && ! seen ) {
						seen = true;
						setStatus( msg, __( 'Other pages already aim at this phrase. Look at them below; press again to start anyway.' ), 'error' );
						return null;
					}
					return api( 'content/jobs', 'POST', { brief: r.id, seen: seen } ).then( function () { nav.open( 1 ); } );
				} ).catch( fail( msg ) ).then( function () { busy( gb, false ); } );
			} );
			c.appendChild( wrap );
			c.appendChild( con );
			c.appendChild( h( 'div', { 'class': 'seo-ai-row' }, sb, ! b.mode || b.mode.mode ? gb : null, msg ) );
			if ( id ) { api( kit.query( 'content/conflicts', { phrase: d.primary, type: b.type, obj: b.obj, brief: id } ) ).then( function ( r ) { showConflicts( con, r.items ); } ).catch( function () {} ); }
		} ).catch( fail( msg ) );
	}
	function showConflicts( el, list ) {
		el.textContent = '';
		if ( ! list || ! list.length ) { return; }
		el.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: __( 'Already aiming at this phrase' ) } ) );
		el.appendChild( h( 'ul', null, list.map( function ( c ) {
			var p = c.page || c;
			return h( 'li', null, kit.link( p ), ' ' + ( WHY[ c.why ] || '' ) + ' ' + ( c.why === 'query' ? c.detail : '' ) );
		} ) ) );
	}
	function picker( el, b, f, sources, msg, ai ) {
		el.textContent = __( 'Loading…' );
		api( 'content/suggest', 'POST', { seed: f.primary.value, type: b.type, obj: b.obj, ai: ai } ).then( function ( d ) {
			el.textContent = '';
			( d.notes || [] ).forEach( function ( n ) { el.appendChild( note( n ) ); } );
			if ( ! d.items.length ) { return; }
			Object.keys( ui.cfg.manage ? d.services || {} : {} ).forEach( function ( p ) { el.appendChild( kit.action( fmt( __( 'Get figures from %s' ), d.services[ p ] ), 'keyword-data/fetch', { provider: p, phrases: d.items.map( function ( i ) { return i.phrase; } ) }, function () { picker( el, b, f, sources, msg, false ); }, msg, '', fmt( __( 'Send %d phrases to the keyword service? It may charge for this.' ), d.items.length ) ) ); } );
			var picks = {};
			el.appendChild( grid( [ __( 'Use as' ), __( 'Phrase' ), __( 'Source' ), __( 'Search Console' ), __( 'Search volume and difficulty' ) ], d.items.map( function ( i ) {
				var s = kit.select( [ [ '', '-' ], [ 'primary', __( 'Main' ) ], [ 'secondary', __( 'Secondary' ) ], [ 'related', __( 'Related' ) ], [ 'set', __( 'Keep in set' ) ] ], '', function ( v ) { picks[ i.phrase ] = { as: v, item: i }; } );
				s.setAttribute( 'aria-label', i.phrase );
				var g = i.data, pr = i.provider;
				return [ s, i.phrase, ( i.sources || [] ).map( function ( x ) { return ( d.sources && d.sources[ x ] ) || SRC[ x ] || x; } ).join( ', ' ), g && g.impressions !== undefined ? fmt( __( '%d impressions, position %s' ), g.impressions, g.position === null ? '-' : g.position ) : __( 'No data' ), ! pr ? __( 'No data' ) : ( pr.volume === null ? __( 'No data' ) : pr.volume ) + ' / ' + ( pr.difficulty === null ? __( 'No data' ) : pr.difficulty ) + ' (' + pr.name + ', ' + pr.date + ')' ];
			} ) ) );
			el.appendChild( h( 'div', { 'class': 'seo-ai-row' }, btn( __( 'Use the chosen phrases' ), 'seo-button--secondary', function () {
				Object.keys( picks ).forEach( function ( p ) {
					var k = picks[ p ];
					if ( ! k.as || k.as === 'set' ) { return; }
					sources[ p ] = ( k.item.sources || [] ).join( ',' );
					if ( k.as === 'primary' ) { f.primary.value = p; } else { f[ k.as ].value = ( f[ k.as ].value ? f[ k.as ].value + '\n' : '' ) + p; }
				} );
				el.textContent = '';
			} ), btn( __( 'Save the chosen phrases as a set' ), '', function () {
				var items = Object.keys( picks ).filter( function ( p ) { return picks[ p ].as; } ).map( function ( p ) { return { phrase: p, source: ( picks[ p ].item.sources || [ 'you' ] )[ 0 ], data: picks[ p ].item.data || null }; } );
				var name = items.length ? window.prompt( __( 'Name of the set' ), f.primary.value ) : '';
				if ( items.length && ! name ) { return; }
				api( 'content/sets', 'POST', { name: name, seed: f.primary.value, items: items } ).then( function () { setStatus( msg, __( 'Saved.' ), 'ok' ); } ).catch( fail( msg ) );
			} ) ) );
		} ).catch( function ( e ) { el.textContent = e.message; } );
	}

	/* One draft ------------------------------------------------------------------- */

	function job( el, id, changed ) {
		var c = card( __( 'Draft' ), '' ), msg = kit.msgEl(), out = h( 'div' );
		c.appendChild( msg );
		c.appendChild( out );
		el.appendChild( c );
		function load( text ) {
			return api( 'content/jobs/' + id ).then( function ( j ) { out.textContent = ''; setStatus( msg, text || '', 'ok' ); draw( j ); if ( changed ) { changed(); } } ).catch( fail( msg ) );
		}
		function post( what, body, text ) { return api( 'content/jobs/' + id + '/' + what, 'POST', body ).then( function () { return load( text ); } ); }
		function button( label, what, body, cls, ask ) {
			var b = btn( label, cls || 'seo-button--secondary', function () {
				if ( ask && ! window.confirm( ask ) ) { return; }
				busy( b, true );
				post( what, typeof body === 'function' ? body() : body || {} ).catch( fail( msg ) ).then( function () { busy( b, false ); } );
			} );
			return b;
		}
		function rejectRow() {
			var why = input( '', { placeholder: __( 'Why? (helps future drafts)' ), 'aria-label': __( 'Why? (helps future drafts)' ) } );
			return h( 'div', { 'class': 'seo-ai-row' }, why, button( __( 'Reject' ), 'reject', function () { return { why: why.value }; } ) );
		}
		function draw( j ) {
			out.appendChild( h( 'p', null, h( 'strong', { text: j.title } ), ' ', j.page ? kit.link( j.page ) : '', ' ', kit.pill( MODE[ j.mode ] || j.mode, false ), ' ', kit.pill( STATUS[ j.status ] || j.status, j.status === 'draft' ), ' ' + ( j.note || '' ) ) );
			if ( j.brief ) { out.appendChild( h( 'p', { 'class': 'seo-ai-old' }, __( 'Main phrase:' ) + ' ' + j.brief.data.primary + ' ', btn( __( 'Open the brief' ), '', function () { openBrief = j.brief.id; nav.open( 1 ); } ) ) ); }
			if ( j.stale ) { out.appendChild( note( __( 'The page was changed after this draft was started. Write a new draft from the current page.' ) ) ); }
			if ( j.status === 'questions' || ( j.status === 'draft' && j.questions.length ) ) { questions( j ); }
			if ( j.status === 'failed' ) { out.appendChild( h( 'div', { 'class': 'seo-ai-row' }, button( __( 'Try again' ), 'retry' ) ) ); }
			if ( j.status === 'draft' ) { review( j ); } else if ( j.sections.length ) { sectionsView( j ); }
			if ( j.status === 'copied' ) { copyBox( j ); }
			if ( j.status === 'applied' && j.publish_at ) { out.appendChild( note( fmt( __( 'Scheduled: WordPress publishes this post on %s (%s). Change or cancel the date in the WordPress editor.' ), j.publish_at.slice( 0, 16 ), j.tz ), 'ok' ) ); }
			if ( j.status === 'applied' && j.edit ) { out.appendChild( h( 'p', null, h( 'a', { href: j.edit, text: __( 'Open in the WordPress editor' ) } ) ) ); }
			if ( j.status === 'applied' ) { out.appendChild( h( 'div', { 'class': 'seo-ai-row' }, button( __( 'Take back' ), 'revert', {}, '', j.publish_at ? __( 'Move the scheduled post to the trash? It will not be published.' ) : __( 'Put the page back to the text before this draft?' ) ) ) ); }
			if ( [ 'queued', 'questions', 'draft', 'failed' ].indexOf( j.status ) !== -1 ) { out.appendChild( rejectRow() ); }
		}
		function questions( j ) {
			var f = {}, w = h( 'div' );
			w.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: __( 'Facts only you know' ) } ) );
			j.questions.forEach( function ( q ) {
				f[ q.q ] = area( j.answers[ q.q ] || '', 2 );
				w.appendChild( kit.field( q.q + ( q.must ? ' *' : '' ), f[ q.q ] ) );
			} );
			w.appendChild( h( 'div', { 'class': 'seo-ai-row' }, button( j.status === 'draft' ? __( 'Write again with these answers' ) : __( 'Send the answers' ), 'answer', function () {
				var a = {};
				Object.keys( f ).forEach( function ( k ) { a[ k ] = f[ k ].value; } );
				return { answers: a };
			}, j.status === 'draft' ? '' : 'seo-button--primary', j.status === 'draft' ? __( 'This replaces the current draft text.' ) : '' ) ) );
			out.appendChild( w );
		}
		function sectionsView( j ) {
			out.appendChild( h( 'div', { 'class': 'seo-ai-draft' }, j.sections.map( function ( s ) { return h( 'div', null, s.heading ? h( 'h3', { text: s.heading } ) : null, safe( s.html ) ); } ) ) );
		}
		function copyBox( j ) {
			var t = area( j.copy, 12 );
			t.readOnly = true;
			out.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: __( 'Copy into your page' ) } ) );
			out.appendChild( t );
			out.appendChild( h( 'div', { 'class': 'seo-ai-row' }, btn( __( 'Copy' ), 'seo-button--secondary', function () { t.select(); if ( navigator.clipboard ) { navigator.clipboard.writeText( t.value ); } else { document.execCommand( 'copy' ); } setStatus( msg, __( 'Copied.' ), 'ok' ); } ) ) );
		}
		function review( j ) {
			var edits = [], title = input( j.title ), ticks = {};
			out.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: fmt( __( 'Text (%d words)' ), j.words ) } ) );
			if ( j.mode === 'create' ) { out.appendChild( kit.field( __( 'Page title' ), title ) ); }
			j.sections.forEach( function ( s, n ) {
				var head = input( s.heading, { placeholder: __( 'Heading' ), 'aria-label': __( 'Heading' ) } ), html = area( s.html, Math.min( 16, 4 + Math.round( s.html.length / 120 ) ) ), wish = input( '', { placeholder: __( 'What should be different?' ) } ), gone = h( 'input', { type: 'checkbox' } );
				edits.push( function () { return gone.checked ? null : { heading: head.value, html: html.value }; } );
				out.appendChild( h( 'details', { open: j.sections.length < 4 || null }, h( 'summary', { text: s.heading || __( 'Opening' ) } ), kit.field( __( 'Heading' ), head ), h( 'div', { 'class': 'seo-ai-draft' }, safe( s.html ) ), kit.field( __( 'HTML' ), html ),
					h( 'div', { 'class': 'seo-ai-row' }, wish, button( __( 'Let the AI rewrite this section' ), 'section', function () { return { n: n, wish: wish.value }; } ), h( 'label', null, gone, ' ' + __( 'Leave out' ) ) ) ) );
			} );
			out.appendChild( h( 'div', { 'class': 'seo-ai-row' }, button( __( 'Save edits and check again' ), 'edit', function () { return { title: title.value, sections: edits.map( function ( e ) { return e(); } ).filter( Boolean ) }; } ), j.preview ? h( 'a', { 'class': 'seo-button seo-button--secondary', href: j.preview, target: '_blank', rel: 'noopener', text: __( 'Preview in the theme' ) } ) : null ) );
			if ( j.diff ) { var df = h( 'div', { 'class': 'seo-ai-diff' } ); df.innerHTML = j.diff; /* escaped by wp_text_diff() on the server */ out.appendChild( h( 'details', null, h( 'summary', { text: __( 'Compare with the page now' ) } ), df ) ); }
			out.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: __( 'Checks' ) } ) );
			if ( ! j.checks.length ) { out.appendChild( note( __( 'No problems found by the automatic checks. Please still read the text.' ), 'ok' ) ); }
			out.appendChild( h( 'ul', { 'class': 'seo-ai-checks' }, j.checks.map( function ( k ) {
				var cb = k.level === 'confirm' ? h( 'input', { type: 'checkbox' } ) : null;
				if ( cb ) { cb.addEventListener( 'change', function () { ticks[ k.id ] = cb.checked; } ); }
				return h( 'li', null, h( 'label', null, cb, ' ', kit.pill( k.level === 'block' ? __( 'Must be fixed' ) : k.level === 'confirm' ? __( 'Please confirm' ) : __( 'Note' ), k.level === 'note' ), ' ' + k.text + ( k.detail ? ': ' : '' ), k.detail ? h( 'em', { text: k.detail } ) : null ) );
			} ) ) );
			var reason = input( '', { placeholder: __( 'Reason for changing this page now' ), 'aria-label': __( 'Reason for changing this page now' ) } );
			if ( j.hold ) { out.appendChild( note( j.hold.text ) ); out.appendChild( reason ); }
			if ( ! j.can ) { out.appendChild( note( __( 'You may not edit this page.' ) ) ); return; }
			var when = null, timed = null;
			if ( j.can_schedule ) {
				when = h( 'input', { type: 'datetime-local', step: 60, disabled: true, 'aria-label': __( 'Publishing time' ) } );
				timed = h( 'input', { type: 'checkbox' } );
				timed.addEventListener( 'change', function () { when.disabled = ! timed.checked; if ( timed.checked ) { when.focus(); } } );
				out.appendChild( h( 'div', { 'class': 'seo-ai-row' }, h( 'label', null, timed, ' ' + __( 'Publish at a set time' ) ), when, h( 'span', { 'class': 'seo-ai-old', text: fmt( __( 'Site time (%s). At least five minutes ahead.' ), j.tz ) } ) ) );
			}
			var go = btn( j.format === 'copy' ? __( 'Approve for copying' ) : j.mode === 'create' ? __( 'Approve: create a WordPress draft' ) : __( 'Approve and write to the page' ), 'seo-button--primary', function () {
				var at = timed && timed.checked ? when.value : '';
				if ( timed && timed.checked && ! at ) { setStatus( msg, __( 'Choose a publishing time, or untick "Publish at a set time".' ), 'error' ); return; }
				var ask = at ? fmt( __( 'Schedule this post? WordPress will publish it on %s without asking again. You can change or cancel the date in the editor until then.' ), at.replace( 'T', ' ' ) ) : ( j.format === 'copy' || j.mode === 'create' ? '' : __( 'Write this text to the live page now?' ) );
				if ( ask && ! window.confirm( ask ) ) { return; }
				busy( go, true );
				post( 'approve', { confirmed: Object.keys( ticks ).filter( function ( k ) { return ticks[ k ]; } ), reason: reason.value, publish_at: at } ).catch( fail( msg ) ).then( function () { busy( go, false ); } );
			} );
			if ( timed ) { timed.addEventListener( 'change', function () { go.textContent = timed.checked ? __( 'Approve and schedule' ) : __( 'Approve: create a WordPress draft' ); } ); }
			out.appendChild( h( 'div', { 'class': 'seo-ai-row' }, go ) );
		}
		load();
	}
	/* The server allows only a few tags; attributes and anything else are dropped here once more. */
	function safe( html ) {
		var doc = new DOMParser().parseFromString( html, 'text/html' ), box = h( 'div' ), ok = [ 'P', 'UL', 'OL', 'LI', 'STRONG', 'EM', 'H3', 'BR' ];
		( function walk( from, to ) {
			Array.prototype.forEach.call( from.childNodes, function ( n ) {
				if ( n.nodeType === 3 ) { to.appendChild( document.createTextNode( n.nodeValue ) ); }
				else if ( n.nodeType === 1 && ok.indexOf( n.nodeName ) !== -1 ) { var e = document.createElement( n.nodeName ); to.appendChild( e ); walk( n, e ); }
			} );
		}( doc.body, box ) );
		return box;
	}

	/* Keyword sets ------------------------------------------------------------------ */

	function sets( body ) {
		kit.panel( body, __( 'Keyword sets' ), __( 'Saved research. Each phrase keeps its source; figures appear only where a source delivered them.' ), 'content/sets', { page: 1 }, function ( out, d, load, msg ) {
			if ( ! d.items.length ) { out.appendChild( note( __( 'No sets yet. Save phrases from a brief to create one.' ), 'empty' ) ); return; }
			d.items.forEach( function ( s ) {
				out.appendChild( h( 'details', null, h( 'summary', { text: s.title + ' (' + ( s.data.items || [] ).length + ')' } ), grid( [ __( 'Phrase' ), __( 'Source' ) ], ( s.data.items || [] ).map( function ( i ) { return [ i.phrase, SRC[ i.source ] || i.source ]; } ) ),
					h( 'div', { 'class': 'seo-ai-row' }, btn( __( 'Delete' ), '', function () { if ( window.confirm( __( 'Delete this set?' ) ) ) { api( 'content/briefs/' + s.id, 'DELETE' ).then( load ).catch( fail( msg ) ); } } ) ) ) );
			} );
		} );
	}

	if ( ! ui.cfg.configured ) { root.appendChild( note( __( 'Connect an AI provider in the settings to write drafts. Finding pages and saving briefs works without one.' ), 'info' ) ); }
	if ( start.opportunity || start.obj ) { newBrief = start.opportunity ? { opportunity: start.opportunity } : { type: start.type, obj: start.obj }; }
	if ( start.job ) { openJob = start.job; }
	if ( newBrief || openJob ) { window.location.hash = 'drafts'; }
	var defs = [ [ 'pages', __( 'Pages' ), pages ], [ 'drafts', __( 'Briefs & drafts' ), drafts ], [ 'sets', __( 'Keyword sets' ), sets ] ];
	nav = { open: function () {} };
	nav = kit.tabs( root, defs );
}() );
