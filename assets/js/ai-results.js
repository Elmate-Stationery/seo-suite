/* SEO Suite AI Agent: results, index status, alerts, audit log. Shows observed data only. */
( function () {
	'use strict';

	var ui = window.seoSuiteAIUI, kit = window.seoSuiteAIKit, api = window.seoSuiteApi;
	if ( ! ui || ! kit || ! api || ui.cfg.tab !== 'results' || ! ui.rootEl ) { return; }
	var h = ui.h, btn = ui.btn, note = ui.note, __ = ui.__, fmt = ui.fmt, grid = kit.grid;
	var root = ui.rootEl, SEV = { 1: __( 'Note' ), 2: __( 'Important' ), 3: __( 'Urgent' ) };
	root.textContent = '';

	function day( s ) { return s ? String( s ).slice( 0, 10 ) : '-'; }
	function num( v, pct ) { return v === null || v === undefined ? __( 'No data' ) : pct ? ( Math.round( v * 1000 ) / 10 ) + '%' : Math.round( v * 10 ) / 10; }
	function period( w ) {
		return ! w || w.clicks === undefined ? __( 'No data' ) : fmt( '%d clicks, %d impressions, CTR %s, position %s', Math.round( w.clicks ), Math.round( w.impressions ), num( w.ctr !== undefined ? w.ctr : w.impressions ? w.clicks / w.impressions : null, true ), num( w.position ) );
	}

	function detail( out, id ) {
		api( 'evidence/changes/' + id ).then( function ( c ) {
			out.textContent = '';
			var b = c.baseline || {};
			out.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: c.page.title + ': ' + c.label } ) );
			if ( c.override ) { out.appendChild( note( __( 'Applied despite a hold. Reason: ' ) + c.override ) ); }
			if ( c.disturbed ) { out.appendChild( note( __( 'Something else changed while this was measured: ' ) + c.disturbed ) ); }
			out.appendChild( h( 'p', { text: __( 'Before, 28 days: ' ) + period( b.d28 || b[ '28' ] ) } ) );
			out.appendChild( h( 'p', { text: __( 'Before, 56 days: ' ) + period( b.d56 || b[ '56' ] ) } ) );
			if ( c.results && c.results.length ) {
				out.appendChild( grid( [ __( 'After' ), __( 'Finding' ), __( 'Confidence' ), __( 'Details' ) ], c.results.map( function ( r ) {
					return [ fmt( '%d days', r.checkpoint ), r.verdict, r.confidence, h( 'details', null, h( 'summary', { text: __( 'Numbers' ) } ), h( 'pre', { text: JSON.stringify( r.data, null, 1 ) } ) ) ];
				} ) ) );
			}
			Object.keys( c.snapshot || {} ).forEach( function ( k ) {
				var s = c.snapshot[ k ];
				out.appendChild( h( 'div', { 'class': 'seo-ai-item__label', text: k } ) );
				if ( s && typeof s === 'object' && 'new' in s ) {
					out.appendChild( h( 'div', { 'class': 'seo-ai-old' }, __( 'Before: ' ), s.old || __( '(empty)' ) ) );
					out.appendChild( h( 'div', { 'class': 'seo-ai-old' }, __( 'After: ' ), s.new || __( '(empty)' ) ) );
				} else {
					out.appendChild( h( 'div', { 'class': 'seo-ai-old', text: typeof s === 'string' ? s.slice( 0, 2000 ) : JSON.stringify( s ) } ) );
				}
			} );
		} ).catch( function ( e ) { out.textContent = e.message; } );
	}

	function results( el ) {
		var st = { verdict: '', page: 1 }, box = h( 'div', { 'class': 'seo-card', hidden: true } );
		kit.panel( el, __( 'Changes and their results' ), __( 'Each applied change is compared with the 28 and 56 days before it and with similar pages that were not changed. "Insufficient data" is a normal answer for pages with few visits.' ), 'evidence/changes', st, function ( out, d, load ) {
			if ( ! d.gsc ) { out.appendChild( note( __( 'Search Console is not connected, so changes are recorded but not measured.' ), 'info' ) ); }
			out.appendChild( h( 'div', { 'class': 'seo-ai-row' }, kit.select( [ [ '', __( 'All' ) ], [ 'running', __( 'Being measured' ) ] ].concat( Object.keys( d.counts ).filter( function ( k ) { return k !== 'running' && k !== 'none'; } ).map( function ( k ) { return [ k, k.replace( /_/g, ' ' ) + ' (' + d.counts[ k ] + ')' ]; } ) ), st.verdict, function ( v ) { st.verdict = v; st.page = 1; load(); } ) ) );
			if ( ! d.items.length ) { out.appendChild( note( __( 'No changes recorded yet. They appear here as soon as you apply a suggestion in the review queue.' ), 'empty' ) ); return; }
			out.appendChild( grid( [ __( 'Page' ), __( 'Change' ), __( 'Applied' ), __( 'Seen by Google' ), __( 'Result' ), '' ], d.items.map( function ( c ) {
				return [ kit.link( c.page ), c.summary || c.strategy, day( c.applied ) + ( c.user ? ', ' + c.user : '' ), day( c.recrawled ), c.label + ( c.disturbed ? ' *' : '' ) + ( c.reverted ? ', ' + __( 'reverted' ) : '' ),
					btn( __( 'Details' ), '', function () { box.hidden = false; box.textContent = __( 'Loading…' ); detail( box, c.id ); box.scrollIntoView(); } ) ];
			} ) ) );
		} );
		el.appendChild( box );
		kit.panel( el, __( 'Search Console data' ), __( 'Imported once a day. Google publishes the last days with a delay.' ), 'evidence/import', {}, function ( out, d, load, msg ) {
			var s = d.state;
			if ( ! d.gsc ) { out.appendChild( note( __( 'Search Console is not connected. Add the service account in Settings to import its figures.' ), 'empty' ) ); return; }
			out.appendChild( h( 'p', { text: fmt( 'Days stored: %s to %s.', s.oldest || '-', s.newest || '-' ) } ) );
			if ( s.error ) { out.appendChild( note( s.error, 'error' ) ); }
			out.appendChild( h( 'div', { 'class': 'seo-ai-row' }, kit.action( __( 'Import now' ), 'evidence/import', {}, load, msg ) ) );
			if ( d.google.items.length ) {
				out.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: __( 'Google ranking updates' ) } ) );
				out.appendChild( grid( [ __( 'Update' ), __( 'Start' ), __( 'End' ) ], d.google.items.slice( 0, 8 ).map( function ( g ) { return [ g.name, g.begin, g.end || __( 'running' ) ]; } ) ) );
			}
		} );
	}

	function indexing( el ) {
		var st = { status: '', page: 1 };
		kit.panel( el, __( 'Index status' ), __( 'As reported by Google for each address at the time of the check. Opening Search Console or submitting an address is not proof that Google has indexed it.' ), 'evidence/index', st, function ( out, d, load, msg ) {
			d.per = 30;
			if ( ! d.gsc ) { out.appendChild( note( __( 'Search Console is not connected. No index status is shown without it. Add the service account in Settings.' ), 'empty' ) ); return; }
			out.appendChild( h( 'p', { text: fmt( '%d checks left today.', d.left ) } ) );
			out.appendChild( h( 'div', { 'class': 'seo-ai-row' }, kit.select( [ [ '', __( 'All' ) ] ].concat( Object.keys( d.counts ).map( function ( k ) { return [ k, ( d.labels[ k ] || __( 'Not checked yet' ) ) + ' (' + d.counts[ k ] + ')' ]; } ) ), st.status, function ( v ) { st.status = v; st.page = 1; load(); } ) ) );
			out.appendChild( grid( [ __( 'Address' ), __( 'Status' ), __( 'Google says' ), __( 'Last crawl' ), __( 'Checked' ), '' ], d.items.map( function ( i ) {
				return [ h( 'a', { href: i.url, text: i.url } ), i.label, i.error || i.coverage || '-', day( i.last_crawl ), day( i.checked_at ), h( 'span', null,
					kit.action( __( 'Check now' ), 'evidence/index/check', { url: i.url }, load, msg ), ' ',
					btn( __( 'Open in Search Console' ), '', function () {
						var w = window.open( '', '_blank' );
						api( 'evidence/index/console', 'POST', { url: i.url } ).then( function ( r ) { if ( w ) { w.opener = null; w.location = r.url; } } ).catch( function ( e ) { if ( w ) { w.close(); } window.seoSuiteSetStatus( msg, e.message, 'error' ); } );
					} ) ) ];
			} ) ) );
		} );
		kit.panel( el, __( 'IndexNow log' ), __( 'Addresses sent to IndexNow (Bing, Yandex and others; Google does not take part). "Sent" means received, not indexed.' ), 'evidence/indexnow', {}, function ( out, d, load, msg ) {
			if ( ! d.items.length ) { out.appendChild( note( __( 'Nothing sent yet.' ), 'empty' ) ); return; }
			out.appendChild( grid( [ __( 'Address' ), __( 'Why' ), __( 'Status' ), __( 'Sent' ), '' ], d.items.map( function ( i ) {
				return [ i.url, i.reason, i.status + ( Number( i.code ) ? ' (' + i.code + ')' : '' ) + ( i.note ? ' ' + i.note : '' ), i.sent_at || '-', i.status === 'failed' ? kit.action( __( 'Retry' ), 'evidence/indexnow/' + i.id + '/retry', {}, load, msg ) : '' ];
			} ) ) );
		} );
	}

	function alerts( el ) {
		var st = { status: 'new', source: '', page: 1 };
		kit.panel( el, __( 'Alerts' ), '', 'evidence/alerts', st, function ( out, d, load, msg ) {
			out.appendChild( h( 'div', { 'class': 'seo-ai-row' },
				kit.select( [ [ 'new', __( 'New' ) ], [ 'watch', __( 'Watching' ) ], [ 'acted', __( 'Acted on' ) ], [ 'dismissed', __( 'Dismissed' ) ], [ 'all', __( 'All' ) ] ], st.status, function ( v ) { st.status = v; st.page = 1; load(); } ),
				kit.select( [ [ '', __( 'All sources' ) ], [ 'index', __( 'Index' ) ], [ 'competitor', __( 'Competitors' ) ], [ 'links', __( 'Links' ) ], [ 'content', __( 'Content' ) ], [ 'gsc', __( 'Search Console' ) ] ], st.source, function ( v ) { st.source = v; st.page = 1; load(); } ) ) );
			if ( ! d.items.length ) { out.appendChild( note( __( 'No alerts with this status.' ), 'empty' ) ); }
			d.items.forEach( function ( a ) {
				var acts = h( 'div', { 'class': 'seo-ai-actions' } );
				[ [ 'acted', __( 'Acted on' ) ], [ 'watch', __( 'Watch' ) ], [ 'dismissed', __( 'Dismiss' ) ] ].forEach( function ( x ) { if ( a.status !== x[ 0 ] ) { acts.appendChild( kit.action( x[ 1 ], 'evidence/alerts/' + a.id, { status: x[ 0 ] }, load, msg ) ); } } );
				acts.appendChild( kit.action( __( 'Mute this kind for 30 days' ), 'evidence/alerts/mute', { source: a.source, kind: a.kind, ref: a.ref, days: 30 }, load, msg ) );
				out.appendChild( h( 'article', { 'class': 'seo-ai-prop' },
					h( 'div', { 'class': 'seo-ai-prop__head' }, h( 'span', { 'class': 'seo-ai-prop__title', text: a.title } ), kit.pill( SEV[ a.severity ], a.severity < 3 ) ),
					h( 'div', { 'class': 'seo-ai-prop__meta' }, a.created + ' UTC, ' + a.source + ( a.hits > 1 ? ', ' + fmt( 'seen %d times', a.hits ) : '' ) + ' ', a.page && a.page.title ? kit.link( a.page ) : null ),
					ui.list( Object.keys( a.detail ).filter( function ( k ) { return typeof a.detail[ k ] !== 'object' && a.detail[ k ] !== ''; } ).map( function ( k ) { return k.replace( /_/g, ' ' ) + ': ' + a.detail[ k ]; } ) ),
					acts ) );
			} );
			if ( d.muted.length ) {
				out.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: __( 'Muted' ) } ) );
				d.muted.forEach( function ( m ) { out.appendChild( h( 'div', { 'class': 'seo-ai-row' }, m.key + ( m.until ? ', ' + m.until : '' ), kit.action( __( 'Unmute' ), 'evidence/alerts/unmute', { key: m.key }, load, msg ) ) ); } );
			}
		} );
	}

	function audit( el ) {
		var st = { page: 1 };
		kit.panel( el, __( 'Audit log' ), __( 'Who changed what. Kept for two years.' ), 'evidence/audit', st, function ( out, d ) {
			d.per = 50;
			if ( ! d.items.length ) { out.appendChild( note( __( 'Nothing logged yet.' ), 'empty' ) ); return; }
			out.appendChild( grid( [ __( 'When (UTC)' ), __( 'Who' ), __( 'What' ), __( 'Page' ), __( 'Details' ) ], d.items.map( function ( a ) { return [ a.created_at, a.user, a.action, a.name || '-', a.detail || '' ]; } ) ) );
		} );
	}

	/* Reports ------------------------------------------------------------------ */

	function reportView( box, r, redraw ) {
		var d = r.data, msg = kit.msgEl();
		function kv( o ) { return o === null || o === undefined ? __( 'No data' ) : Object.keys( o ).map( function ( k ) { return k.replace( /_/g, ' ' ) + ': ' + o[ k ]; } ).join( ', ' ) || __( 'none' ); }
		function who( m ) { return [ h( 'a', { href: m.url, text: m.title } ), m.before, m.after ]; }
		box.hidden = false;
		box.textContent = '';
		box.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: ( r.kind === 'monthly' ? __( 'Monthly report' ) : __( 'Weekly report' ) ) + ' ' + r.start + ' – ' + r.end } ) );
		if ( r.ai && ( r.ai.summary || r.ai.next.length ) ) {
			box.appendChild( h( 'p', { text: r.ai.summary } ) );
			if ( r.ai.attention.length ) { box.appendChild( h( 'strong', { text: __( 'Needs attention' ) } ) ); box.appendChild( ui.list( r.ai.attention ) ); }
			if ( r.ai.next.length ) { box.appendChild( h( 'strong', { text: __( 'Suggested next' ) } ) ); box.appendChild( ui.list( r.ai.next ) ); }
			box.appendChild( h( 'div', { 'class': 'seo-ai-old', text: __( 'Written by AI from the figures below. Sentences with other figures were removed.' ) } ) );
		}
		box.appendChild( grid( [ __( 'Search Console, your pages together' ), '' ], [ [ __( 'This period' ), period( d.search || null ) ], [ fmt( '%s – %s', d.compared[ 0 ], d.compared[ 1 ] ), period( d.previous || null ) ] ] ) );
		if ( d.movers ) {
			if ( d.movers.up.length ) { box.appendChild( grid( [ __( 'More clicks' ), __( 'Before' ), __( 'Now' ) ], d.movers.up.map( who ) ) ); }
			if ( d.movers.down.length ) { box.appendChild( grid( [ __( 'Fewer clicks' ), __( 'Before' ), __( 'Now' ) ], d.movers.down.map( who ) ) ); }
		}
		box.appendChild( grid( [ __( 'Subject' ), '' ], [
			[ __( 'Changes applied' ), kv( d.changes ) ], [ __( 'Measured results of earlier changes' ), kv( d.verdicts ) ], [ __( 'Index status as Google reported it' ), kv( d.index ) ], [ __( 'Drafts' ), kv( d.drafts ) ],
			[ __( 'Opportunities' ), kv( d.opportunities ) ], [ __( 'Alerts' ), kv( d.alerts ) ], [ __( 'Links' ), kv( d.links ) ],
			[ __( 'AI' ), fmt( __( '%d requests' ), d.ai.requests ) + ', ' + ( d.ai.cost === null ? __( 'cost: No data' ) : '$' + d.ai.cost ) + ( d.ai.unknown ? ' ' + __( '(some requests without a known price)' ) : '' ) ]
		].concat( ( d.extra || [] ).map( function ( x ) { return [ x[ 0 ], x[ 1 ] ]; } ) ) ) );
		if ( d.competitors && d.competitors.top.length ) { box.appendChild( grid( [ __( 'Competitor' ), __( 'Change' ), __( 'Page' ) ], d.competitors.top.map( function ( c ) { return [ c.competitor, h( 'span', null, c.title, c.note ? h( 'div', { 'class': 'seo-ai-old', text: c.note } ) : null ), h( 'a', { href: /^https?:/.test( c.url ) ? c.url : '#', rel: 'noopener noreferrer nofollow', target: '_blank', text: c.page || c.url } ) ]; } ) ) ); }
		if ( d.next.length ) {
			box.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: __( 'To decide' ) } ) );
			box.appendChild( grid( [ __( 'Opportunity' ), __( 'Why' ), '' ], d.next.map( function ( n ) {
				var cell = h( 'div', { 'class': 'seo-ai-row' } );
				function done( txt, brief ) { return function () { cell.textContent = txt; if ( brief && ui.cfg.contentUrl && ( n.kind === 'create' || n.kind === 'improve' ) ) { cell.appendChild( h( 'a', { 'class': 'seo-button seo-button--primary', href: ui.cfg.contentUrl + '&opportunity=' + n.id, text: __( 'Make a brief' ) } ) ); } }; }
				cell.appendChild( kit.action( __( 'Approve' ), 'opportunities/' + n.id, { status: 'approved' }, done( __( 'Approved.' ) + ' ', true ), msg, 'seo-button--primary' ) );
				cell.appendChild( kit.action( __( 'Ignore' ), 'opportunities/' + n.id, { status: 'dismissed' }, done( __( 'Ignored.' ) ), msg ) );
				return [ n.kind + ': ' + n.title, n.why || '-', cell ];
			} ) ) );
		}
		if ( ui.cfg.configured ) { box.appendChild( kit.action( __( 'Summary by AI' ), 'reports/' + r.id + '/write', {}, function ( x ) { reportView( box, x ); }, msg ) ); }
		box.appendChild( msg );
	}
	function reports( el ) {
		var st = { kind: '', page: 1 }, box = h( 'div', { 'class': 'seo-card', hidden: true } );
		kit.panel( el, __( 'Reports' ), __( 'Figures come from the database. What is not known is shown as "No data".' ), 'reports', st, function ( out, d, load, msg ) {
			function made( r ) { load(); reportView( box, r ); }
			out.appendChild( h( 'div', { 'class': 'seo-ai-row' }, kit.select( [ [ '', __( 'All' ) ], [ 'weekly', __( 'Weekly' ) ], [ 'monthly', __( 'Monthly' ) ] ], st.kind, function ( v ) { st.kind = v; st.page = 1; load(); } ),
				kit.action( __( 'Make last week' ), 'reports', { kind: 'weekly' }, made, msg ), kit.action( __( 'Make last month' ), 'reports', { kind: 'monthly' }, made, msg ) ) );
			if ( ! d.items.length ) { out.appendChild( note( __( 'No reports yet. They are made by themselves after each week and month.' ), 'empty' ) ); return; }
			out.appendChild( grid( [ __( 'Report' ), __( 'Period' ), __( 'Made' ), '' ], d.items.map( function ( r ) {
				return [ r.kind === 'monthly' ? __( 'Monthly' ) : __( 'Weekly' ), r.start + ' – ' + r.end, day( r.created ), btn( __( 'Open' ), '', function () { api( 'reports/' + r.id ).then( function ( x ) { reportView( box, x ); box.scrollIntoView(); } ).catch( function ( e ) { window.alert( e.message ); } ); } ) ];
			} ) ) );
		} );
		el.appendChild( box );
	}

	/* Link clicks --------------------------------------------------------------- */

	function clicks( el ) {
		var st = { days: '28', kind: '', page: 1 };
		kit.panel( el, __( 'Link clicks' ), __( 'Clicks counted on your own site. Editors, visitors who object to tracking and visitors without JavaScript are not counted, so the figures are approximate.' ), 'clicks', st, function ( out, d, load, msg ) {
			if ( ! d.on ) { out.appendChild( note( __( 'Counting is off. Turn it on in the settings under "Search Console and external agents".' ), 'info' ) ); }
			function set( k ) { return function ( v ) { st[ k ] = v; st.page = 1; load(); }; }
			out.appendChild( h( 'div', { 'class': 'seo-ai-row' },
				kit.select( [ [ '7', __( '7 days' ) ], [ '28', __( '28 days' ) ], [ '90', __( '90 days' ) ] ], st.days, set( 'days' ) ),
				kit.select( [ [ '', __( 'All links' ) ], [ 'internal', __( 'Own pages' ) ], [ 'outbound', __( 'Other sites' ) ], [ 'file', __( 'Files' ) ], [ 'phone', __( 'Phone' ) ], [ 'mail', __( 'Email' ) ] ], st.kind, set( 'kind' ) ),
				kit.action( __( 'Delete all counts' ), 'clicks/clear', {}, load, msg, '', __( 'Delete all counted clicks?' ) ) ) );
			if ( d.ga4 ) { out.appendChild( note( d.ga4.error ? __( 'Google Analytics: No data.' ) + ' ' + d.ga4.error : fmt( __( 'Google Analytics, organic search %s – %s: %d sessions, %d engaged, %s key events' ), d.ga4.start, d.ga4.end, d.ga4.sessions, d.ga4.engaged, String( d.ga4.events ) ), d.ga4.error ? '' : 'info' ) ); }
			if ( d.first && d.first > d.start ) { out.appendChild( note( fmt( __( 'Counted since %s.' ), d.first ), 'info' ) ); }
			if ( ! d.items.length ) { out.appendChild( note( __( 'No data' ), 'empty' ) ); return; }
			out.appendChild( h( 'p', { text: Object.keys( d.totals ).map( function ( k ) { return k + ': ' + d.totals[ k ]; } ).join( ', ' ) } ) );
			out.appendChild( grid( [ __( 'Page' ), __( 'Link to' ), __( 'Kind' ), __( 'Clicks' ) ], d.items.map( function ( r ) { return [ r.page, r.target, r.kind, r.clicks ]; } ) ) );
		} );
	}

	kit.tabs( root, [ [ 'results', __( 'Results' ), results ], [ 'indexing', __( 'Indexing' ), indexing ], [ 'reports', __( 'Reports' ), reports ], [ 'alerts', __( 'Alerts' ), alerts ], [ 'clicks', __( 'Link clicks' ), clicks ], [ 'audit', __( 'Audit log' ), audit ] ] );
}() );
