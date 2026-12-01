/* SEO Suite AI Agent: insights and tools (Search Console, links, FAQ, 404 redirects, title tests, agent endpoint). */
( function () {
	'use strict';

	var ui = window.seoSuiteAIUI;
	var api = window.seoSuiteApi;
	var statusEl = window.seoSuiteSetStatus;
	if ( ! ui || ! api || ui.cfg.tab !== 'insights' || ! ui.rootEl ) {
		return;
	}
	var h = ui.h, btn = ui.btn, note = ui.note, card = ui.card, busy = ui.busy, __ = ui.__, fmt = ui.fmt;
	var root = ui.rootEl;
	var cfg = ui.cfg;
	root.textContent = '';

	function td( c ) {
		return h( 'td', null, c );
	}
	function grid( head, rows ) {
		return h( 'div', { 'class': 'seo-table-wrap' }, h( 'table', { 'class': 'seo-ai-table' },
			h( 'thead', null, h( 'tr', null, head.map( function ( t ) { return h( 'th', { text: t } ); } ) ) ),
			h( 'tbody', null, rows.map( function ( r ) { return h( 'tr', null, r.map( td ) ); } ) )
		) );
	}
	function link( post ) {
		return h( 'a', { href: post.edit || post.url, text: post.title || ( '#' + post.post_id ) } );
	}
	function msgEl() {
		return h( 'span', { 'class': 'seo-form__status', role: 'status', 'aria-live': 'polite' } );
	}
	function pageSelect() {
		var sel = h( 'select', { 'class': 'seo-input', 'aria-label': __( 'Page' ) }, h( 'option', { value: '0', text: __( '(choose a page)' ) } ) );
		( cfg.pages || [] ).forEach( function ( p ) { sel.appendChild( h( 'option', { value: String( p.id ), text: p.title + ' (#' + p.id + ')' } ) ); } );
		return sel;
	}

	/** A card with a "load" button that fills `out`. */
	function loader( title, desc, label, path, render, needsGsc, method ) {
		var c = card( title, desc );
		var out = h( 'div' );
		var msg = msgEl();
		var go = btn( label, 'seo-button--primary', function () {
			busy( go, true ); out.textContent = ''; statusEl( msg, __( 'Working… this can take a minute.' ) );
			( method ? api( path, method, {} ) : api( path ) ).then( function ( d ) { statusEl( msg, '', 'ok' ); render( out, d, msg ); } )
				.catch( function ( e ) { statusEl( msg, e.message, 'error' ); } ).then( function () { busy( go, false ); } );
		} );
		c.appendChild( h( 'div', { 'class': 'seo-ai-row' }, go, msg ) );
		c.appendChild( out );
		root.appendChild( c );
		return c;
	}

	/** Table of pages with checkboxes and a "queue AI rewrite" button. */
	function selectable( out, msg, rows, head, cells, keywordOf ) {
		var boxes = rows.map( function () { return h( 'input', { type: 'checkbox', checked: true } ); } );
		var body = rows.map( function ( r, i ) { return [ boxes[ i ] ].concat( cells( r ) ); } );
		out.appendChild( grid( [ '' ].concat( head ), body ) );
		var q = btn( __( 'Queue AI rewrite of title and description for selected' ), 'seo-button--primary', function () {
			var items = [];
			rows.forEach( function ( r, i ) { if ( boxes[ i ].checked ) { items.push( { post_id: r.post_id, keyword: keywordOf ? keywordOf( r ) : '' } ); } } );
			busy( q, true );
			api( 'ai/insights/queue', 'POST', { items: items } ).then( function ( r ) {
				statusEl( msg, fmt( 'Queued %d pages. Open the dashboard and click "Process queue now".', r.queued ), 'ok' );
			} ).catch( function ( e ) { statusEl( msg, e.message, 'error' ); } ).then( function () { busy( q, false ); } );
		} );
		out.appendChild( h( 'div', { 'class': 'seo-ai-row' }, q ) );
	}

	function startTest( post, msg ) {
		if ( ! window.confirm( __( 'The AI writes a new SEO title and puts it in the review queue. Nothing changes until you apply it; after that the effect is measured under "Results & indexing". Continue?' ) ) ) { return; }
		statusEl( msg, __( 'Writing…' ) );
		api( 'ai/insights/ab/start', 'POST', { post_id: post.post_id } ).then( function ( t ) {
			statusEl( msg, fmt( 'Waiting in the review queue: %s', t.new ), 'ok' );
		} ).catch( function ( e ) { statusEl( msg, e.message, 'error' ); } );
	}

	api( 'ai/status' ).then( function ( s ) {
		var head = card( __( 'Insights & tools' ), __( 'Find the pages where SEO work pays off most, then let the AI fix them. Search Console features need the connection in Settings.' ) );
		if ( ! s.gsc ) {
			head.appendChild( note( __( 'Search Console is not connected, so opportunity finder, content decay and title tests are unavailable. Tools further down work without it.' ), 'info' ) );
			head.appendChild( h( 'p', null, h( 'a', { 'class': 'seo-button seo-button--secondary', href: cfg.settingsUrl, text: __( 'Open settings' ) } ) ) );
		} else {
			var tm = msgEl();
			var tb = btn( __( 'Test Search Console connection' ), 'seo-button--secondary', function () {
				busy( tb, true );
				api( 'ai/insights/gsc-test', 'POST', {} ).then( function () { statusEl( tm, __( 'Connected.' ), 'ok' ); } )
					.catch( function ( e ) { statusEl( tm, e.message, 'error' ); } ).then( function () { busy( tb, false ); } );
			} );
			head.appendChild( h( 'div', { 'class': 'seo-ai-row' }, tb, tm ) );
		}
		root.appendChild( head );

		if ( s.gsc ) {
			loader( __( 'Opportunity finder' ), __( 'Pages with many impressions but a click-through rate well below what this site itself gets at the same position (last 28 days). "Potential" compares with your own pages and is not a promise.' ), __( 'Find opportunities' ), 'ai/insights/opportunities', function ( out, rows, msg ) {
				if ( ! rows.length ) { out.appendChild( note( __( 'No clear opportunities right now.' ), 'empty' ) ); return; }
				selectable( out, msg, rows, [ __( 'Page' ), __( 'Impressions' ), __( 'CTR (expected)' ), __( 'Position' ), __( 'Top query' ), __( 'Potential clicks' ), '' ], function ( r ) {
					return [ link( r ), r.impressions, r.ctr + '% (' + r.expected + '%)', r.position, r.top_query, '+' + r.potential, btn( __( 'Suggest a title' ), 'seo-button--secondary', function () { startTest( r, msg ); } ) ];
				}, function ( r ) { return r.top_query; } );
			} );

			loader( __( 'Content decay' ), __( 'Pages that lost at least 30% of their clicks compared with the previous 28 days, with the cause the figures show. Rewriting a snippet only helps when people click less at the same position.' ), __( 'Find declining pages' ), 'ai/insights/decay', function ( out, rows, msg ) {
				if ( ! rows.length ) { out.appendChild( note( __( 'No pages with a clear decline.' ), 'empty' ) ); return; }
				out.appendChild( grid( [ __( 'Page' ), __( 'Clicks before → now' ), __( 'Drop' ), __( 'Impressions' ), __( 'Position' ), __( 'Cause' ), __( 'Last edited' ) ], rows.map( function ( r ) {
					return [ link( r ), r.prev_clicks + ' → ' + r.clicks, '-' + r.drop + '%', r.prev_imp + ' → ' + r.impressions, r.prev_pos + ' → ' + ( r.position === null ? '-' : r.position ), h( 'span', null, h( 'strong', { text: r.why } ), r.notes.map( function ( n ) { return h( 'div', { 'class': 'seo-ai-old', text: n } ); } ) ), r.modified ];
				} ) ) );
				var fix = rows.filter( function ( r ) { return r.cause === 'ctr' && r.post_id; } );
				if ( fix.length ) { out.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: __( 'Fewer clicks at the same position' ) } ) ); selectable( out, msg, fix, [ __( 'Page' ) ], function ( r ) { return [ link( r ) ]; } ); }
			} );
		}

		loader( __( 'Keyword cannibalization' ), s.gsc ? __( 'Queries where two or more of your pages compete in search results.' ) : __( 'Without Search Console this checks for pages that share the same focus keyphrase.' ), __( 'Check for cannibalization' ), 'ai/insights/cannibalization', function ( out, d ) {
			if ( ! d.items.length ) { out.appendChild( note( __( 'No conflicts found.' ), 'empty' ) ); return; }
			d.items.forEach( function ( g ) {
				out.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: g.query + ( g.total ? ' (' + g.total + ' ' + __( 'impressions' ) + ')' : '' ) } ) );
				if ( g.why ) { out.appendChild( h( 'p', { text: g.why } ) ); }
				out.appendChild( grid( [ __( 'Page' ), __( 'Impressions' ), __( 'Clicks' ), __( 'Position' ), '' ], g.pages.map( function ( p ) { return [ link( p ), p.impressions, p.clicks, p.position || '', g.verdict === 'real' && g.winner === p.type + ':' + p.id ? __( 'Keep this one' ) : '' ]; } ) ) );
			} );
			out.appendChild( h( 'p', { 'class': 'seo-card__desc', text: __( 'Fix: pick one page per query, point the others at a different keyphrase, merge them, or link from the weaker page to the stronger one.' ) } ) );
		} );

		if ( s.gsc ) {
			var tc = card( __( 'Title tests' ), __( 'Older tests that are still running. New titles are suggested in the review queue and measured under "Results & indexing".' ) );
			var tout = h( 'div' );
			var tmsg = msgEl();
			var tl = btn( __( 'Show tests' ), 'seo-button--primary', function () {
				busy( tl, true ); tout.textContent = ''; statusEl( tmsg, __( 'Loading…' ) );
				api( 'ai/insights/ab' ).then( function ( d ) {
					statusEl( tmsg, '', 'ok' );
					if ( ! d.items.length ) { tout.appendChild( h( 'p', { text: __( 'No older tests.' ) } ) ); return; }
					var VERDICT = { better: 'Better CTR', worse: 'Worse CTR', inconclusive: 'No clear change', not_enough_data: 'Not enough data' };
					tout.appendChild( grid( [ __( 'Page' ), __( 'Started' ), __( 'Old title' ), __( 'New title' ), __( 'CTR before → after' ), __( 'Status' ), '' ], d.items.map( function ( t ) {
						var after = t.result ? ( Math.round( t.result.ctr * 1000 ) / 10 ) + '%' : ( t.days_left ? fmt( '%d days left', t.days_left ) : '…' );
						var acts = h( 'span' );
						if ( t.status === 'running' ) {
							[ [ 'keep', __( 'Keep new' ) ], [ 'revert', __( 'Revert' ) ] ].forEach( function ( a ) {
								acts.appendChild( btn( a[ 1 ], 'seo-button--secondary', function () {
									api( 'ai/insights/ab/finish', 'POST', { post_id: t.post_id, action: a[ 0 ] } ).then( function () { tl.click(); } ).catch( function ( e ) { statusEl( tmsg, e.message, 'error' ); } );
								} ) );
								acts.appendChild( document.createTextNode( ' ' ) );
							} );
						}
						return [ link( t ), t.started, t.old, t.new, ( Math.round( t.baseline.ctr * 1000 ) / 10 ) + '% → ' + after, t.status + ( t.result ? ' · ' + __( VERDICT[ t.result.verdict ] || t.result.verdict ) : '' ), acts ];
					} ) ) );
				} ).catch( function ( e ) { statusEl( tmsg, e.message, 'error' ); } ).then( function () { busy( tl, false ); } );
			} );
			tc.appendChild( h( 'div', { 'class': 'seo-ai-row' }, tl, tmsg ) );
			tc.appendChild( tout );
			root.appendChild( tc );
		}

		/* Internal links */
		var lc = card( __( 'Internal link suggestions' ), __( 'Finds related pages and suggests anchor text that already appears in your text. You add the links yourself.' ) );
		var lsel = pageSelect(), lmsg = msgEl(), lout = h( 'div' );
		var lb = btn( __( 'Suggest links' ), 'seo-button--primary', function () {
			if ( lsel.value === '0' ) { statusEl( lmsg, __( 'Choose a page.' ), 'error' ); return; }
			busy( lb, true ); lout.textContent = ''; statusEl( lmsg, __( 'Working…' ) );
			api( 'ai/insights/links', 'POST', { post_id: Number( lsel.value ) } ).then( function ( d ) {
				statusEl( lmsg, '', 'ok' );
				if ( d.note ) { lout.appendChild( note( d.note, 'info' ) ); }
				if ( d.items.length ) {
					lout.appendChild( grid( [ __( 'Link this text' ), __( 'To page' ), __( 'Where' ), __( 'Why' ) ], d.items.map( function ( i ) {
						return [ i.anchor, h( 'a', { href: i.target_url, text: i.target_title } ), i.context, i.reason ];
					} ) ) );
				}
			} ).catch( function ( e ) { statusEl( lmsg, e.message, 'error' ); } ).then( function () { busy( lb, false ); } );
		} );
		lc.appendChild( h( 'div', { 'class': 'seo-ai-row' }, lsel, lb, lmsg ) );
		lc.appendChild( lout );
		root.appendChild( lc );

		/* FAQ */
		var fc = card( __( 'FAQ generator' ), __( 'Writes 3 to 6 questions and answers from the page text and adds them as an FAQ block (with FAQ schema) after you approve it in the review queue. Google limits FAQ rich results to a small set of sites, but readers and AI answers still benefit.' ) );
		var fsel = pageSelect(), fmsg = msgEl();
		var fb = btn( __( 'Create FAQ suggestion' ), 'seo-button--primary', function () {
			if ( fsel.value === '0' ) { statusEl( fmsg, __( 'Choose a page.' ), 'error' ); return; }
			busy( fb, true ); statusEl( fmsg, __( 'Working…' ) );
			api( 'ai/insights/faq', 'POST', { post_id: Number( fsel.value ) } ).then( function () {
				statusEl( fmsg, __( 'Added to the review queue.' ), 'ok' );
			} ).catch( function ( e ) { statusEl( fmsg, e.message, 'error' ); } ).then( function () { busy( fb, false ); } );
		} );
		fc.appendChild( h( 'div', { 'class': 'seo-ai-row' }, fsel, fb, fmsg, h( 'a', { href: cfg.reviewUrl, text: __( 'Open review queue' ) } ) ) );
		root.appendChild( fc );

		/* 404 redirects */
		loader( __( '404 → redirect suggestions' ), __( 'Takes your most frequent recent 404 errors and matches them to the closest existing page. Only confident matches are shown; you create each redirect with one click.' ), __( 'Suggest redirects' ), 'ai/insights/redirects', function ( out, d ) {
			if ( d.note ) { out.appendChild( note( d.note, 'info' ) ); }
			if ( ! d.items.length ) { return; }
			out.appendChild( grid( [ __( 'Broken URL' ), __( 'Hits' ), __( 'Redirect to' ), __( 'Confidence' ), __( 'Why' ), '' ], d.items.map( function ( i ) {
				var m = msgEl();
				var b = btn( __( 'Create 301' ), 'seo-button--secondary', function () {
					busy( b, true );
					api( 'ai/insights/redirects/apply', 'POST', { origin: i.origin, target_id: i.target_id } ).then( function () { statusEl( m, __( 'Created.' ), 'ok' ); } )
						.catch( function ( e ) { statusEl( m, e.message, 'error' ); busy( b, false ); } );
				} );
				return [ i.origin, i.hits, h( 'a', { href: i.target_url, text: i.target_title } ), i.confidence, i.reason, h( 'span', null, b, m ) ];
			} ) ) );
		}, false, 'POST' );

		/* Agent endpoint */
		var url = ( window.seoSuiteAdmin && window.seoSuiteAdmin.restUrl ? window.seoSuiteAdmin.restUrl : '' ) + 'mcp';
		var mc = card( __( 'External AI agents (MCP)' ), __( 'Let an outside agent (for example Claude Code or another MCP client) read your SEO data and propose changes. It can never publish: every proposal waits in your review queue.' ) );
		mc.appendChild( h( 'p', null, __( 'Endpoint: ' ), h( 'code', { text: url } ) ) );
		mc.appendChild( h( 'p', { text: __( 'Switch it on under Settings → Search Console and external agents. Create an Application Password for a user with SEO Suite manager rights (Users → Profile) and send it with HTTP Basic auth over HTTPS.' ) } ) );
		mc.appendChild( h( 'p', null, __( 'Example (Claude Code): ' ), h( 'code', { text: 'claude mcp add --transport http seo-suite ' + url + ' --header "Authorization: Basic BASE64(username:application-password)"' } ) ) );
		mc.appendChild( ui.list( [ 'list_pages_needing_seo', 'get_page_seo', 'propose_seo_changes', 'get_search_opportunities', 'list_pending_proposals', 'list_competitors', 'get_competitor_changes', 'get_competitor_products', 'get_competitor_phrases', 'list_opportunities', 'get_report' ] ) );
		root.appendChild( mc );
	} ).catch( function ( e ) { root.appendChild( note( e.message, 'error' ) ); } );
}() );
