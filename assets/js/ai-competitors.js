/* SEO Suite AI Agent: competitors. Observed facts only; nothing here is a ranking or a search volume. */
( function () {
	'use strict';

	var ui = window.seoSuiteAIUI, kit = window.seoSuiteAIKit, api = window.seoSuiteApi;
	if ( ! ui || ! kit || ! api || ui.cfg.tab !== 'competitors' || ! ui.rootEl ) { return; }
	var h = ui.h, btn = ui.btn, note = ui.note, __ = ui.__, fmt = ui.fmt, grid = kit.grid, setStatus = window.seoSuiteSetStatus;
	var root = ui.rootEl, SEV = { 1: __( 'Low' ), 2: __( 'Medium' ), 3: __( 'High' ), 4: __( 'Critical' ) };
	var TYPES = [ [ 'direct', __( 'Direct' ) ], [ 'indirect', __( 'Indirect' ) ], [ 'content', __( 'Content' ) ], [ 'marketplace', __( 'Marketplace' ) ] ];
	var PRIO = [ [ '3', __( 'High' ) ], [ '2', __( 'Normal' ) ], [ '1', __( 'Low' ) ] ];
	var FREQ = [ [ 'daily', __( 'Daily' ) ], [ 'weekly', __( 'Weekly' ) ], [ 'monthly', __( 'Monthly' ) ] ];
	var HEALTH = { 'new': __( 'Not read yet' ), ok: __( 'OK' ), slow: __( 'Waiting after errors' ), blocked: __( 'Blocked' ), robots: __( 'robots.txt forbids reading' ) };
	var STATES = { 'new': __( 'waiting' ), live: __( 'live' ), unlisted: __( 'no longer listed' ), gone: __( 'deleted' ), moved: __( 'moved' ), dup: __( 'duplicate' ), robots: __( 'forbidden by robots.txt' ), render: __( 'needs JavaScript' ), other: __( 'not a page' ), error: __( 'error' ), outside: __( 'outside the chosen sections' ) };
	root.textContent = '';

	function day( s ) { return s ? String( s ).slice( 0, 10 ) : '-'; }
	function ext( url, text ) { return h( 'a', { href: /^https?:/i.test( url ) ? url : '#', target: '_blank', rel: 'noopener noreferrer nofollow', text: text || url } ); }
	function input( value, attrs ) { var i = h( 'input', Object.assign( { 'class': 'seo-input', type: 'text' }, attrs || {} ) ); i.value = value === undefined || value === null ? '' : value; return i; }
	function money( v, c ) { return v === null || v === undefined ? __( 'No data' ) : Number( v ).toFixed( 2 ) + ' ' + ( c || '' ); }
	function gsc( g ) { return g ? fmt( '%d impressions, position %s (%s to %s)', g.impressions, g.position === null ? '-' : g.position, g.from, g.to ) : __( 'No data' ); }
	function show( b, path, draw ) {
		b.hidden = false;
		b.textContent = __( 'Loading…' );
		api( path ).then( function ( d ) { b.textContent = ''; b.appendChild( btn( __( 'Close' ), '', function () { b.hidden = true; } ) ); draw( b, d ); b.scrollIntoView(); } ).catch( function ( e ) { b.textContent = e.message; } );
	}

	/* Competitors -------------------------------------------------------------- */

	function form( c, done ) {
		var f = {
			domain: input( c.home || '', { placeholder: 'competitor.com' } ), name: input( c.name ), category: input( c.category ), page_cap: input( c.page_cap || 2000, { type: 'number', min: 10, max: 20000 } ),
			type: kit.select( TYPES, c.type || 'direct' ), priority: kit.select( PRIO, String( c.priority || 2 ) ), frequency: kit.select( FREQ, c.frequency || 'weekly' ),
			sections: h( 'textarea', { 'class': 'seo-input', rows: 3 } ), notes: h( 'textarea', { 'class': 'seo-input', rows: 2 } )
		}, msg = kit.msgEl(), wrap = h( 'div' );
		f.sections.value = ( c.sections || [] ).join( '\n' );
		f.notes.value = c.notes || '';
		if ( ! c.id ) { wrap.appendChild( kit.field( __( 'Domain' ), f.domain ) ); }
		wrap.appendChild( kit.field( __( 'Name' ), f.name ) );
		wrap.appendChild( kit.field( __( 'Type' ), f.type ) );
		wrap.appendChild( kit.field( __( 'Priority' ), f.priority, __( 'High priority pages are read more often.' ) ) );
		wrap.appendChild( kit.field( __( 'Category' ), f.category ) );
		wrap.appendChild( kit.field( __( 'Look for new pages' ), f.frequency ) );
		wrap.appendChild( kit.field( __( 'Sections' ), f.sections, __( 'One path per line, for example /blog/. Start a line with - to leave a path out. Empty means the whole site.' ) ) );
		wrap.appendChild( kit.field( __( 'Page limit' ), f.page_cap ) );
		wrap.appendChild( kit.field( __( 'Notes' ), f.notes ) );
		wrap.appendChild( h( 'div', { 'class': 'seo-ai-row' }, kit.action( c.id ? __( 'Save' ) : __( 'Add competitor' ), c.id ? 'competitors/' + c.id : 'competitors', function () {
			var b = {};
			Object.keys( f ).forEach( function ( k ) { if ( k !== 'domain' || ! c.id ) { b[ k ] = f[ k ].value; } } );
			return b;
		}, done, msg, 'seo-button--primary' ), msg ) );
		return wrap;
	}

	function profile( b, id, reload ) {
		show( b, 'competitors/' + id, function ( el, c ) {
			var msg = kit.msgEl();
			el.appendChild( h( 'h3', { 'class': 'seo-ai__h3' }, c.name + ' · ', ext( c.home ) ) );
			el.appendChild( h( 'p', { text: fmt( 'Status: %s. Last look for pages: %s, next: %s.', HEALTH[ c.health ] || c.health, c.last_run || '-', c.next_run || '-' ) + ( c.why ? ' ' + __( 'Last problem:' ) + ' ' + c.why : '' ) } ) );
			if ( c.wait ) { el.appendChild( note( fmt( 'Waiting until %s UTC before the next request.', c.wait ), 'info' ) ); }
			if ( ! c.baseline ) { el.appendChild( note( __( 'The first look is not finished. Changes are reported only after it.' ), 'info' ) ); }
			if ( c.cut ) { el.appendChild( note( fmt( '%d addresses were left out because of the page limit.', c.cut ) ) ); }
			el.appendChild( h( 'p', { text: fmt( 'Last 7 days: %d requests, %d answered normally, %d ms on average.', c.crawl.requests, c.crawl.ok, c.crawl.ms ) } ) );
			el.appendChild( h( 'p', { text: __( 'Pages found: ' ) + Object.keys( c.states ).map( function ( k ) { return ( STATES[ k ] || k ) + ' ' + c.states[ k ]; } ).join( ', ' ) } ) );
			if ( c.kinds.length ) { el.appendChild( grid( [ __( 'Kind of page' ), __( 'Pages read' ), __( 'Average words' ) ], c.kinds.map( function ( k ) { return [ k.kind, k.n, k.words || '-' ]; } ) ) ); }
			if ( c.topics.length ) {
				el.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: __( 'Main subjects (from the titles of pages that were read; intent is inferred)' ) } ) );
				el.appendChild( grid( [ __( 'Phrase' ), __( 'Pages' ), __( 'Inferred intent' ) ], c.topics.slice( 0, 20 ).map( function ( t ) { return [ t.term, t.pages, t.intent || '-' ]; } ) ) );
			}
			if ( c.links.top.length ) {
				el.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: fmt( 'Most linked pages inside the site (from %d pages that were read, menus not counted)', c.links.pages ) } ) );
				el.appendChild( grid( [ __( 'Page' ), __( 'Links' ), __( 'Link texts' ) ], c.links.top.map( function ( l ) { return [ ext( l.url, l.title || l.url ), l.n, l.examples ]; } ) ) );
			}
			el.appendChild( h( 'details', null, h( 'summary', { text: __( 'Crawl log' ) } ), grid( [ __( 'When (UTC)' ), __( 'What' ), __( 'Address' ), __( 'Answer' ), __( 'Note' ) ], c.log.map( function ( l ) { return [ l.at, l.kind, l.url, Number( l.status ) || '-', l.note ]; } ) ) ) );
			el.appendChild( h( 'details', null, h( 'summary', { text: __( 'Edit' ) } ), form( c, function () { reload(); profile( b, id, reload ); } ) ) );
			var acts = h( 'div', { 'class': 'seo-ai-actions' } );
			[ [ 'active', __( 'Resume' ) ], [ 'paused', __( 'Pause' ) ], [ 'archived', __( 'Archive' ) ] ].forEach( function ( s ) { if ( s[ 0 ] !== c.status ) { acts.appendChild( kit.action( s[ 1 ], 'competitors/' + id + '/status', { status: s[ 0 ] }, function () { reload(); profile( b, id, reload ); }, msg ) ); } } );
			var del = btn( __( 'Delete' ), 'seo-button--danger', function () {
				if ( ! window.confirm( __( 'Delete this competitor with all stored pages, prices and changes?' ) ) ) { return; }
				api( 'competitors/' + id, 'DELETE' ).then( function () { b.hidden = true; reload(); } ).catch( function ( e ) { setStatus( msg, e.message, 'error' ); } );
			} );
			acts.appendChild( del );
			el.appendChild( acts );
			el.appendChild( msg );
		} );
	}

	function competitors( el ) {
		var b = h( 'div', { 'class': 'seo-card', hidden: true } );
		kit.panel( el, __( 'Competitors' ), __( 'Public pages are read slowly, following robots.txt, without AI. Check that reading a site is allowed by its terms. A change is reported only after a second look confirms it.' ), 'competitors', {}, function ( out, d, load, msg ) {
			if ( ! d.items.length ) { out.appendChild( note( __( 'No competitors yet. Add the first one below.' ), 'empty' ) ); }
			else {
				out.appendChild( grid( [ __( 'Competitor' ), __( 'Priority' ), __( 'Status' ), __( 'Pages read' ), __( 'Waiting' ), __( 'Products' ), __( 'Changes, 7 days' ), '' ], d.items.map( function ( c ) {
					return [ h( 'span', null, c.name, h( 'br' ), ext( c.home ) ), ( PRIO.filter( function ( p ) { return p[ 0 ] === String( c.priority ); } )[ 0 ] || [ '', '' ] )[ 1 ], ( c.status === 'active' ? '' : c.status + ' · ' ) + ( HEALTH[ c.health ] || c.health ), c.pages, c.waiting, c.products, c.changes,
						h( 'span', null, btn( __( 'Open' ), '', function () { profile( b, c.id, load ); } ), ' ', c.status === 'active' ? kit.action( __( 'Scan now' ), 'competitors/' + c.id + '/scan', {}, function () { setStatus( msg, __( 'Started in the background.' ), 'ok' ); }, msg ) : null ) ];
				} ) ) );
			}
			out.appendChild( h( 'details', { open: d.items.length ? null : 'open' }, h( 'summary', { text: __( 'Add a competitor' ) } ), form( {}, load ) ) );
		} );
		el.appendChild( b );
	}

	/** Choice of a competitor, shared by the other tabs. */
	var known = null;
	function pick( st, load, all ) {
		var wrap = h( 'span' );
		function draw() {
			wrap.appendChild( kit.select( ( all ? [ [ '', __( 'All competitors' ) ] ] : [] ).concat( known.map( function ( c ) { return [ String( c.id ), c.name ]; } ) ), String( st.comp || '' ), function ( v ) { st.comp = v; st.page = 1; load(); } ) );
		}
		if ( known ) { draw(); } else { api( 'competitors' ).then( function ( d ) { known = d.items; draw(); } ); }
		return wrap;
	}
	function withComp( el, fn ) {
		api( 'competitors' ).then( function ( d ) {
			known = d.items;
			if ( ! known.length ) { el.appendChild( note( __( 'Add a competitor first.' ), 'empty' ) ); return; }
			fn( String( known[ 0 ].id ) );
		} ).catch( function ( e ) { el.appendChild( note( e.message, 'error' ) ); } );
	}

	/* Changes ------------------------------------------------------------------ */

	/** What the AI wrote about a change, or a button to ask it. */
	function explain( c ) {
		var box = h( 'div' ), msg = kit.msgEl();
		function draw( n ) {
			box.textContent = '';
			if ( n ) {
				box.appendChild( h( 'div', { 'class': 'seo-ai-old', text: __( 'AI note: ' ) + ( n.summary || __( 'nothing that can be stated from the data' ) ) + ( n.matters ? ' ' + n.matters : '' ) } ) );
				if ( n.opportunity ) { box.appendChild( h( 'div', { 'class': 'seo-ai-old', text: __( 'An opportunity was added. It waits for your decision.' ) } ) ); }
			} else if ( ui.cfg.configured && [ 'content', 'title', 'h1', 'meta', 'new_page', 'new_product', 'new_category' ].indexOf( c.kind ) !== -1 ) {
				box.appendChild( kit.action( __( 'Explain with AI' ), 'competitors/changes/' + c.id + '/explain', {}, draw, msg ) );
				box.appendChild( msg );
			}
		}
		draw( c.note );
		return box;
	}
	function changeRow( c ) {
		var more = null;
		if ( c.added.length || c.removed.length ) {
			more = h( 'details', null, h( 'summary', { text: __( 'Before and after' ) } ),
				c.removed.length ? h( 'div', null, h( 'strong', { text: __( 'Removed' ) } ), ui.list( c.removed ) ) : null,
				c.added.length ? h( 'div', null, h( 'strong', { text: __( 'Added' ) } ), ui.list( c.added ) ) : null );
		} else if ( c.before || c.after ) {
			more = h( 'div', null, h( 'div', { 'class': 'seo-ai-old', text: __( 'Before: ' ) + ( c.before || '-' ) } ), h( 'div', { 'class': 'seo-ai-old', text: __( 'After: ' ) + ( c.after || '-' ) } ) );
		}
		return [ c.at, SEV[ c.severity ], h( 'span', null, c.title, more, explain( c ) ), c.url ? ext( c.url, c.page || c.url ) : '-' ];
	}
	function changes( el ) {
		var st = { comp: '', kind: '', severity: '', page: 1 };
		kit.panel( el, __( 'Changes' ), __( 'Alerts about them are under Results & indexing, where they can be acted on, watched, dismissed or muted.' ), 'competitors/changes', st, function ( out, d, load ) {
			out.appendChild( h( 'div', { 'class': 'seo-ai-row' }, pick( st, load, true ),
				kit.select( [ [ '', __( 'All kinds' ) ] ].concat( [ 'new_page', 'new_product', 'new_category', 'deleted', 'moved', 'content', 'title', 'h1', 'meta', 'canonical', 'noindex', 'schema', 'price', 'promo_end', 'stock' ].map( function ( k ) { return [ k, k.replace( /_/g, ' ' ) ]; } ) ), st.kind, function ( v ) { st.kind = v; st.page = 1; load(); } ),
				kit.select( [ [ '', __( 'All levels' ) ], [ '2', __( 'Medium and up' ) ], [ '3', __( 'High and up' ) ], [ '4', __( 'Critical' ) ] ], st.severity, function ( v ) { st.severity = v; st.page = 1; load(); } ) ) );
			if ( ! d.items.length ) { out.appendChild( note( __( 'No changes recorded. Pages are compared each time they are read again.' ), 'empty' ) ); return; }
			out.appendChild( grid( [ __( 'When (UTC)' ), __( 'Level' ), __( 'Change' ), __( 'Page' ) ], d.items.map( changeRow ) ) );
		} );
	}

	/* Pages -------------------------------------------------------------------- */

	function pages( el ) {
		withComp( el, function ( first ) {
			var st = { comp: first, state: '', kind: '', s: '', page: 1 }, b = h( 'div', { 'class': 'seo-card', hidden: true } ), holder = h( 'div' );
			el.appendChild( holder );
			function mount() {
				holder.textContent = '';
				kit.panel( holder, __( 'Pages' ), __( 'Watched pages are read every day and reported one level higher.' ), 'competitors/' + st.comp + '/pages', st, function ( out, d, load, msg ) {
					var s = input( st.s, { placeholder: __( 'Search' ) } );
					out.appendChild( h( 'div', { 'class': 'seo-ai-row' }, pick( st, mount ),
						kit.select( [ [ '', __( 'All states' ) ] ].concat( Object.keys( STATES ).map( function ( k ) { return [ k, STATES[ k ] ]; } ) ), st.state, function ( v ) { st.state = v; st.page = 1; load(); } ),
						kit.select( [ [ '', __( 'All kinds' ) ], [ 'home', 'home' ], [ 'category', 'category' ], [ 'product', 'product' ], [ 'post', 'post' ], [ 'page', 'page' ] ], st.kind, function ( v ) { st.kind = v; st.page = 1; load(); } ),
						s, btn( __( 'Search' ), '', function () { st.s = s.value; st.page = 1; load(); } ) ) );
					if ( ! d.items.length ) { out.appendChild( note( __( 'Nothing with these filters.' ), 'empty' ) ); return; }
					out.appendChild( grid( [ __( 'Page' ), __( 'Kind' ), __( 'State' ), __( 'Words' ), __( 'First seen' ), __( 'Changed' ), '' ], d.items.map( function ( p ) {
						return [ ext( p.url, p.title || p.url ), p.kind, ( STATES[ p.state ] || p.state ) + ( p.note ? ' · ' + p.note : '' ), Number( p.words ) || '-', day( p.first_seen ), day( p.changed_at ), h( 'span', null,
							btn( __( 'History' ), '', function () { pageBox( b, p.id ); } ), ' ',
							kit.action( Number( p.watch ) ? __( 'Stop watching' ) : __( 'Watch' ), 'competitors/page/' + p.id, { watch: Number( p.watch ) ? 0 : 1 }, load, msg ), ' ',
							kit.action( __( 'Check now' ), 'competitors/page/' + p.id, { check: 1 }, function () { setStatus( msg, __( 'Started in the background.' ), 'ok' ); }, msg ) ) ];
					} ) ) );
				} );
			}
			mount();
			el.appendChild( b );
		} );
	}
	function pageBox( b, id ) {
		show( b, 'competitors/page/' + id, function ( el, d ) {
			el.appendChild( h( 'h3', { 'class': 'seo-ai__h3' }, ext( d.page.url, d.page.title || d.page.url ) ) );
			if ( d.facts ) {
				el.appendChild( ui.list( [ __( 'Title: ' ) + d.facts.title, __( 'Description: ' ) + ( d.facts.meta || '-' ), 'H1: ' + ( d.facts.h1 || '-' ), __( 'Words: ' ) + d.facts.words, __( 'Published: ' ) + ( d.facts.published || __( 'not stated' ) ), __( 'Structured data: ' ) + ( d.facts.schema.join( ', ' ) || '-' ), __( 'Indexing: ' ) + ( d.facts.noindex ? 'noindex' : __( 'allowed' ) ) ] ) );
				el.appendChild( h( 'details', null, h( 'summary', { text: __( 'Headings' ) } ), ui.list( d.facts.headings.map( function ( x ) { return x[ 0 ].toUpperCase() + ' ' + x[ 1 ]; } ) ) ) );
			}
			if ( d.terms.length ) { el.appendChild( h( 'details', null, h( 'summary', { text: __( 'Observed phrases' ) } ), grid( [ __( 'Phrase' ), __( 'Where' ), __( 'In the text' ) ], d.terms.map( function ( t ) { return [ t.term, t.where.join( ', ' ), t.n ]; } ) ) ) ); }
			if ( d.changes.length ) { el.appendChild( grid( [ __( 'When (UTC)' ), __( 'Level' ), __( 'Change' ), __( 'Page' ) ], d.changes.map( changeRow ) ) ); } else { el.appendChild( note( __( 'No changes since the first look.' ) ) ); }
		} );
	}

	/* Products ------------------------------------------------------------------ */

	function products( el ) {
		withComp( el, function ( first ) {
			var st = { comp: first, show: '', s: '', page: 1 }, b = h( 'div', { 'class': 'seo-card', hidden: true } ), holder = h( 'div' );
			el.appendChild( holder );
			function mount() {
				holder.textContent = '';
				kit.panel( holder, __( 'Products' ), __( 'Prices as shown on the page to an anonymous visitor. A price counts only when two looks agree.' ), 'competitors/' + st.comp + '/products', st, function ( out, d, load, msg ) {
					var s = input( st.s, { placeholder: __( 'Search' ) } );
					out.appendChild( h( 'div', { 'class': 'seo-ai-row' }, pick( st, mount ), kit.select( [ [ '', __( 'All' ) ], [ 'matched', __( 'Matched with ours' ) ], [ 'sale', __( 'On sale' ) ], [ 'dynamic', __( 'Changing prices' ) ], [ 'out', __( 'Out of stock' ) ], [ 'gone', __( 'Removed' ) ] ], st.show, function ( v ) { st.show = v; st.page = 1; load(); } ), s, btn( __( 'Search' ), '', function () { st.s = s.value; st.page = 1; load(); } ) ) );
					if ( ! d.items.length ) { out.appendChild( note( __( 'No products found with these filters.' ), 'empty' ) ); return; }
					out.appendChild( grid( [ __( 'Product' ), __( 'Price' ), __( 'Stock' ), __( 'Our product' ), '' ], d.items.map( function ( p ) {
						var own = input( p.own ? p.own.id : '', { type: 'number', min: 0, style: 'width:7em', 'aria-label': __( 'ID of our product' ) } );
						return [ h( 'span', null, ext( p.url, p.name ), h( 'br' ), [ p.brand, p.sku, p.state === 'gone' ? __( 'removed' ) : '' ].filter( Boolean ).join( ' · ' ) ),
							money( p.price, p.currency ) + ( p.regular ? ' (' + __( 'regular' ) + ' ' + money( p.regular, p.currency ) + ')' : '' ) + ( p.dynamic ? ' · ' + __( 'changes often, not reported' ) : '' ), p.stock || __( 'not stated' ),
							p.own ? h( 'span', null, h( 'a', { href: p.own.edit || '#', text: p.own.title } ), ' ', p.own.price && p.own.currency === p.currency ? money( p.own.price, p.own.currency ) : '', h( 'br' ), __( 'matched by ' ) + p.own.by ) : '-',
							h( 'span', null, btn( __( 'History' ), '', function () {
								show( b, 'competitors/product/' + p.id, function ( x, r ) {
									x.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: r.product.name } ) );
									x.appendChild( grid( [ __( 'When (UTC)' ), __( 'Price' ), __( 'Regular' ), __( 'Stock' ), __( 'Note' ) ], r.prices.map( function ( q ) { return [ q.at, money( q.price, q.currency ), q.regular ? money( q.regular, q.currency ) : '-', q.stock || '-', q.note ]; } ) ) );
									x.appendChild( h( 'div', { 'class': 'seo-ai-row' }, __( 'ID of our product (0 for none): ' ), own, kit.action( __( 'Save match' ), 'competitors/product/' + p.id, function () { return { own: Number( own.value || 0 ) }; }, function () { b.hidden = true; load(); }, msg ), p.dynamic ? kit.action( __( 'Report its prices again' ), 'competitors/product/' + p.id, { dynamic: 0 }, function () { b.hidden = true; load(); }, msg ) : null ) );
								} );
							} ) ) ];
					} ) ) );
				} );
			}
			mount();
			el.appendChild( b );
		} );
	}

	/* Keywords ------------------------------------------------------------------ */

	function figures( p ) {
		if ( ! p ) { return __( 'No data' ); }
		return h( 'span', null, __( 'Volume: ' ) + ( p.volume === null ? __( 'No data' ) : p.volume ) + ', ' + __( 'difficulty: ' ) + ( p.difficulty === null ? __( 'No data' ) : p.difficulty ) + ( p.position === null ? '' : ', ' + __( 'position: ' ) + p.position ), h( 'div', { 'class': 'seo-ai-old', text: p.provider + ', ' + p.date } ) );
	}
	function dataBox( el ) {
		kit.panel( el, __( 'Figures from outside' ), __( 'Search volume, difficulty and positions are only shown when a keyword service or a file you import delivered them. They are never estimated.' ), 'keyword-data', {}, function ( out, d, load, msg ) {
			var sv = Object.keys( d.services );
			out.appendChild( h( 'p', { text: sv.length ? __( 'Connected: ' ) + sv.map( function ( k ) { return d.services[ k ]; } ).join( ', ' ) : __( 'No keyword service is connected.' ) } ) );
			if ( d.stored.length ) { out.appendChild( grid( [ __( 'Source' ), __( 'Place and language' ), __( 'Phrases' ), __( 'Newest' ), '' ], d.stored.map( function ( s ) { return [ s.provider, s.area || '-', s.n, s.newest, kit.action( __( 'Delete' ), 'keyword-data/delete', { provider: s.provider }, load, msg, '', __( 'Delete these figures?' ) ) ]; } ) ) ); }
			var file = input( '', { type: 'file', accept: '.csv,.tsv,.txt' } ), src = input( '', { placeholder: 'Google Keyword Planner' } ), date = input( new Date().toISOString().slice( 0, 10 ), { type: 'date' } ), area = input( '', {} );
			var go = btn( __( 'Import' ), 'seo-button--secondary', function () {
				if ( ! file.files.length ) { return; }
				var rd = new FileReader();
				function text( buf ) { var b = new Uint8Array( buf ); return new TextDecoder( b[ 0 ] === 255 && b[ 1 ] === 254 ? 'utf-16le' : 'utf-8' ).decode( buf ); }
				rd.onload = function () {
					api( 'keyword-data/import', 'POST', { text: text( rd.result ), source: src.value, date: date.value, area: area.value } ).then( function ( r ) { load().then( function () { setStatus( msg, fmt( __( '%d phrases saved.' ), r.saved ), 'ok' ); } ); } ).catch( function ( e ) { setStatus( msg, e.message, 'error' ); } );
				};
				rd.readAsArrayBuffer( file.files[ 0 ] );
			} );
			out.appendChild( h( 'details', null, h( 'summary', { text: __( 'Import a CSV file from another tool' ) } ), kit.field( __( 'File' ), file, __( 'The first line names the columns: keyword, volume, difficulty, position.' ) ), kit.field( __( 'Where the figures come from' ), src ), kit.field( __( 'Date of the figures' ), date ), kit.field( __( 'Place and language' ), area ), go ) );
		} );
	}

	function keywords( el ) {
		var st = { comp: '', s: '', missing: 1, strong: 1, page: 1 }, b = h( 'div', { 'class': 'seo-card', hidden: true } );
		kit.panel( el, __( 'Observed phrases' ), __( 'Phrases used on competitor pages and where. This does not show that a page ranks for them, and it is not search volume. Search Console numbers are our own.' ), 'competitors/keywords', st, function ( out, d, load, msg ) {
			var s = input( st.s, { placeholder: __( 'Search' ) } );
			out.appendChild( h( 'div', { 'class': 'seo-ai-row' }, pick( st, load, true ),
				kit.select( [ [ '1', __( 'Not found on our site' ) ], [ '0', __( 'All' ) ] ], String( st.missing ), function ( v ) { st.missing = v; st.page = 1; load(); } ),
				kit.select( [ [ '1', __( 'In titles, headings or addresses' ) ], [ '0', __( 'Anywhere' ) ] ], String( st.strong ), function ( v ) { st.strong = v; st.page = 1; load(); } ),
				s, btn( __( 'Search' ), '', function () { st.s = s.value; st.page = 1; load(); } ) ) );
			if ( ! d.items.length ) { out.appendChild( note( __( 'Nothing found with these filters.' ), 'empty' ) ); return; }
			Object.keys( d.services || {} ).forEach( function ( p ) { out.appendChild( kit.action( fmt( __( 'Get figures for this list from %s' ), d.services[ p ] ), 'keyword-data/fetch', { provider: p, phrases: d.items.map( function ( k ) { return k.term; } ) }, load, msg, '', fmt( __( 'Send %d phrases to the keyword service? It may charge for this.' ), d.items.length ) ) ); } );
			out.appendChild( grid( [ __( 'Phrase' ), __( 'Competitors' ), __( 'Pages' ), __( 'Where' ), __( 'Inferred intent' ), __( 'Our site' ), __( 'Our Search Console' ), __( 'Keyword service' ), '' ], d.items.map( function ( k ) {
				return [ k.term, k.competitors, k.pages, k.where.join( ', ' ), k.intent || '-', k.own ? h( 'span', null, k.own.edit ? h( 'a', { href: k.own.edit, text: k.own.title } ) : k.own.title, k.own.pages > 1 ? ' +' + ( k.own.pages - 1 ) : '', ' (' + k.own.where.join( ', ' ) + ')' ) : __( 'not found in our published pages' ), gsc( k.gsc ), figures( k.provider ),
					btn( __( 'Pages' ), '', function () {
						show( b, kit.query( 'competitors/keyword', { term: k.term, comp: st.comp } ), function ( x, r ) { x.appendChild( grid( [ __( 'Page' ), __( 'Where' ), __( 'In the text' ) ], r.items.map( function ( p ) { return [ ext( p.url, p.title || p.url ), p.where.join( ', ' ), p.n ]; } ) ) ); } );
					} ) ];
			} ) ) );
		} );
		el.appendChild( b );
		dataBox( el );
	}

	/* Opportunities -------------------------------------------------------------- */

	var KIND = { create: __( 'Create a page' ), improve: __( 'Improve a page' ), merge: __( 'Merge pages' ), monitor: __( 'Keep an eye on' ), price: __( 'Price' ), link: __( 'Link' ), category: __( 'Category' ), gone: __( 'Decide on a page' ) };
	function opportunities( el ) {
		var st = { status: 'new', kind: '', page: 1 };
		kit.panel( el, __( 'Opportunities' ), __( 'Found by comparing stored facts. Nothing is created, changed or published until you approve it.' ), 'opportunities', st, function ( out, d, load, msg ) {
			out.appendChild( h( 'div', { 'class': 'seo-ai-row' },
				kit.select( [ [ 'new', __( 'New' ) ], [ 'approved', __( 'Approved' ) ], [ 'done', __( 'Done' ) ], [ 'dismissed', __( 'Ignored' ) ] ], st.status, function ( v ) { st.status = v; st.page = 1; load(); } ),
				kit.select( [ [ '', __( 'All kinds' ) ] ].concat( Object.keys( KIND ).map( function ( k ) { return [ k, KIND[ k ] + ( d.counts[ k ] ? ' (' + d.counts[ k ] + ')' : '' ) ]; } ) ), st.kind, function ( v ) { st.kind = v; st.page = 1; load(); } ),
				kit.action( __( 'Compare again' ), 'opportunities/refresh', {}, load, msg ) ) );
			if ( ! d.items.length ) { out.appendChild( note( __( 'Nothing with these filters.' ), 'empty' ) ); return; }
			d.items.forEach( function ( o ) {
				var e = o.evidence || {}, acts = h( 'div', { 'class': 'seo-ai-actions' } ), lines = [];
				if ( e.competitors ) { lines.push( fmt( '%d competitors, %d pages', e.competitors, e.pages ) ); }
				if ( e.intent ) { lines.push( __( 'Inferred intent: ' ) + e.intent ); }
				if ( e.keyword ) { lines.push( __( 'Compared on: ' ) + e.keyword ); }
				if ( e.missing ) { lines.push( __( 'Not mentioned: ' ) + e.missing.map( function ( m ) { return m.term + ' (' + m.pages + ')'; } ).join( ', ' ) ); }
				if ( e.percent ) { lines.push( fmt( 'Ours %s, theirs %s (%d%% lower)', money( e.ours, e.currency ), money( e.theirs, e.currency ), e.percent ) ); }
				if ( 'gsc' in e ) { lines.push( __( 'Our Search Console for this phrase: ' ) + gsc( e.gsc ) ); }
				( e.facts || [] ).forEach( function ( f ) { lines.push( f ); } );
				if ( o.status === 'new' ) {
					acts.appendChild( kit.action( __( 'Approve' ), 'opportunities/' + o.id, { status: 'approved' }, load, msg, 'seo-button--primary' ) );
					acts.appendChild( kit.action( __( 'Ignore' ), 'opportunities/' + o.id, { status: 'dismissed' }, load, msg ) );
				} else {
					if ( o.status === 'approved' ) {
						if ( ui.cfg.contentUrl && ( o.kind === 'create' || o.kind === 'improve' ) ) { acts.appendChild( h( 'a', { 'class': 'seo-button seo-button--primary', href: ui.cfg.contentUrl + '&opportunity=' + o.id, text: __( 'Make a brief' ) } ) ); }
						acts.appendChild( kit.action( __( 'Done' ), 'opportunities/' + o.id, { status: 'done' }, load, msg ) );
					}
					acts.appendChild( kit.action( __( 'Back to new' ), 'opportunities/' + o.id, { status: 'new' }, load, msg ) );
				}
				out.appendChild( h( 'article', { 'class': 'seo-ai-prop' },
					h( 'div', { 'class': 'seo-ai-prop__head' }, h( 'span', { 'class': 'seo-ai-prop__title', text: o.title } ), kit.pill( KIND[ o.kind ] || o.kind, true ) ),
					h( 'div', { 'class': 'seo-ai-prop__meta' }, o.source + ' · ' + day( o.created ) + ' ', o.page ? kit.link( o.page ) : null ),
					e.why ? h( 'p', { text: e.why } ) : null, ui.list( lines ),
					e.examples && e.examples.length ? h( 'ul', null, e.examples.map( function ( x ) { return h( 'li', null, x.competitor ? x.competitor + ': ' : '', ext( x.url, x.title || x.url ) ); } ) ) : null,
					Array.isArray( e.pages ) ? h( 'ul', null, e.pages.map( function ( x ) { return h( 'li', null, kit.link( x ) ); } ) ) : null,
					acts ) );
			} );
		} );
	}

	kit.tabs( root, [ [ 'competitors', __( 'Competitors' ), competitors ], [ 'opportunities', __( 'Opportunities' ), opportunities ], [ 'changes', __( 'Changes' ), changes ], [ 'pages', __( 'Pages' ), pages ], [ 'products', __( 'Products' ), products ], [ 'keywords', __( 'Phrases' ), keywords ] ] );
}() );
