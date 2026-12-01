/* SEO Suite AI Agent: assistant, strategy notes, learning and AI search. */
( function () {
	'use strict';

	var ui = window.seoSuiteAIUI, kit = window.seoSuiteAIKit, api = window.seoSuiteApi;
	if ( ! ui || ! kit || ! api || ui.cfg.tab !== 'assistant' || ! ui.rootEl ) { return; }
	var h = ui.h, btn = ui.btn, note = ui.note, card = ui.card, busy = ui.busy, __ = ui.__, fmt = ui.fmt, grid = kit.grid, root = ui.rootEl;
	var statusEl = window.seoSuiteSetStatus;

	/* Ask ----------------------------------------------------------------------- */

	function ask( el ) {
		var c = card( __( 'Ask about your site' ), __( 'Answers use only the figures stored in this plugin. A proposed step runs only when you press its button.' ) );
		var log = h( 'div', { role: 'log', 'aria-live': 'polite' } ), msg = kit.msgEl(), history = [];
		var input = h( 'textarea', { 'class': 'seo-input', rows: 3, maxlength: 1000, 'aria-label': __( 'Your question' ), placeholder: __( 'For example: what changed last month, and what should I look at first?' ) } );
		function step( a ) {
			var label = a.type === 'queue' ? fmt( __( 'Ask AI for suggestions for "%s"' ), a.title ) : ( a.type === 'idea' ? fmt( __( 'Add to opportunities: %s' ), a.title ) : fmt( __( 'Keep as a note: %s' ), a.body ) );
			var row = h( 'div', { 'class': 'seo-ai-row' }, h( 'span', null, label, a.why ? h( 'div', { 'class': 'seo-ai-old', text: a.why } ) : null ) );
			row.appendChild( kit.action( __( 'Do this' ), 'assistant/act', a, function () { row.lastChild.remove(); row.appendChild( kit.pill( __( 'Done' ), true ) ); }, msg ) );
			return row;
		}
		var send = btn( __( 'Ask' ), 'seo-button--primary', function () {
			var q = input.value.trim();
			if ( ! q ) { return; }
			busy( send, true );
			statusEl( msg, __( 'Thinking…' ) );
			api( 'assistant/ask', 'POST', { question: q, history: history.slice( -6 ) } ).then( function ( d ) {
				statusEl( msg, '', 'ok' );
				input.value = '';
				history.push( { role: 'user', text: q }, { role: 'ai', text: d.answer } );
				var b = h( 'div', { 'class': 'seo-ai-prop' }, h( 'p', null, h( 'strong', { text: q } ) ) );
				d.answer.split( '\n' ).forEach( function ( l ) { b.appendChild( h( 'p', { text: l } ) ); } );
				d.actions.forEach( function ( a ) { b.appendChild( step( a ) ); } );
				b.appendChild( h( 'div', { 'class': 'seo-ai-old', text: fmt( __( 'From data of %s to %s, read %s UTC. Sentences with other figures were removed.' ), d.period[ 0 ], d.period[ 1 ], d.made ) } ) );
				log.appendChild( b );
			} ).catch( function ( e ) { statusEl( msg, e.message, 'error' ); } ).then( function () { busy( send, false ); } );
		} );
		if ( ! ui.cfg.configured ) { c.appendChild( note( __( 'Add an API key in the settings first.' ) ) ); send.disabled = true; }
		c.appendChild( log );
		c.appendChild( h( 'p', null, input ) );
		c.appendChild( h( 'div', { 'class': 'seo-ai-actions' }, send, msg ) );
		el.appendChild( c );
	}

	/* Strategy notes -------------------------------------------------------------- */

	var KINDS = [ [ 'goal', __( 'Goal' ) ], [ 'rule', __( 'Rule' ) ], [ 'fact', __( 'Fact' ) ], [ 'decision', __( 'Decision' ) ] ];
	function kindName( k ) { return ( KINDS.filter( function ( x ) { return x[ 0 ] === k; } )[ 0 ] || [ k, k ] )[ 1 ]; }

	function notes( el ) {
		kit.panel( el, __( 'Strategy notes' ), __( 'Active notes are given to the AI with every request. Suggested notes are not used until you approve them. Write only facts that are true.' ), 'memory', {}, function ( out, d, load, msg ) {
			var kind = kit.select( KINDS, 'goal' ), body = h( 'input', { type: 'text', 'class': 'seo-input', maxlength: 400, 'aria-label': __( 'Note' ) } );
			out.appendChild( h( 'div', { 'class': 'seo-ai-row' }, kind, body, kit.action( __( 'Add' ), 'memory', function () { return { kind: kind.value, body: body.value }; }, load, msg, 'seo-button--primary' ),
				ui.cfg.configured ? kit.action( __( 'Suggest from my reviews' ), 'memory/suggest', {}, function ( r ) { load().then( function () { statusEl( msg, fmt( __( '%d suggested' ), r.added ), 'ok' ); } ); }, msg ) : null ) );
			if ( ! d.items.length ) { out.appendChild( note( __( 'No notes yet. Write the first one above, for example a goal for this year or a word that must not be used.' ), 'empty' ) ); return; }
			out.appendChild( grid( [ __( 'Kind' ), __( 'Note' ), __( 'State' ), '' ], d.items.map( function ( n ) {
				var act = h( 'div', { 'class': 'seo-ai-row' } );
				if ( n.status !== 'active' ) { act.appendChild( kit.action( __( 'Approve' ), 'memory/' + n.id, { status: 'active' }, load, msg ) ); }
				if ( n.status === 'active' ) { act.appendChild( kit.action( __( 'Turn off' ), 'memory/' + n.id, { status: 'off' }, load, msg ) ); }
				act.appendChild( btn( __( 'Edit' ), 'seo-button--secondary', function () {
					var v = window.prompt( __( 'Note' ), n.body );
					if ( v && v.trim() ) { api( 'memory/' + n.id, 'POST', { body: v.trim() } ).then( load ).catch( function ( e ) { statusEl( msg, e.message, 'error' ); } ); }
				} ) );
				act.appendChild( kit.action( __( 'Delete' ), 'memory/' + n.id + '/delete', {}, load, msg, '', __( 'Delete this note?' ) ) );
				return [ kindName( n.kind ), h( 'span', null, n.body, h( 'div', { 'class': 'seo-ai-old', text: n.source + ', ' + n.updated_at.slice( 0, 10 ) } ) ), kit.pill( n.status === 'active' ? __( 'Active' ) : ( n.status === 'off' ? __( 'Off' ) : __( 'Suggested' ) ), n.status === 'active' ), act ];
			} ) ) );
		} );
	}

	/* Learning ----------------------------------------------------------------------- */

	function learning( el ) {
		kit.panel( el, __( 'What reviewers decided' ), __( 'Your edits and rejections are shown to the AI as examples, so later suggestions fit better.' ), 'learning', {}, function ( out, d, load, msg ) {
			if ( ! d.on ) { out.appendChild( note( __( 'Learning is off in the settings.' ), 'info' ) ); }
			if ( ! d.stats.rows.length ) { out.appendChild( note( __( 'No reviews yet. They are counted as soon as you apply, edit or reject suggestions in the review queue.' ), 'empty' ) ); return; }
			out.appendChild( h( 'p', { 'class': 'seo-card__desc', text: fmt( __( 'The last %d days. A share is shown from %d reviews on.' ), d.stats.days, d.stats.min ) } ) );
			out.appendChild( grid( [ __( 'Kind' ), __( 'Field' ), __( 'Approved as is' ), __( 'Edited' ), __( 'Rejected' ), __( 'Taken back later' ), __( 'Approved as is, share' ) ], d.stats.rows.map( function ( r ) { return [ r.kind, r.field, r.approved, r.edited, r.rejected, r.reverted, r.rate === null ? __( 'No data' ) : Math.round( r.rate * 100 ) + '%' ]; } ) ) );
			if ( d.recent.length ) {
				out.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: __( 'Edited or rejected' ) } ) );
				out.appendChild( grid( [ __( 'Date' ), __( 'Field' ), __( 'Decision' ), __( 'AI' ), __( 'Reviewer' ) ], d.recent.map( function ( r ) { return [ r.created_at.slice( 0, 10 ), r.kind + ' ' + r.field, r.decision, r.before_v, h( 'span', null, r.after_v || '-', r.reason ? h( 'div', { 'class': 'seo-ai-old', text: r.reason } ) : null ) ]; } ) ) );
			}
			out.appendChild( kit.action( __( 'Forget all reviews' ), 'learning/clear', {}, load, msg, '', __( 'Delete the record of all reviews?' ) ) );
		} );
	}

	/* AI search --------------------------------------------------------------------------- */

	function search( el ) {
		kit.panel( el, __( 'AI search' ), __( 'Each check is one answer of one model on one day. It is a sample, not a ranking, and other people may get other answers.' ), 'visibility', {}, function ( out, d, load, msg ) {
			var a = d.access, use = { train: __( 'Training' ), search: __( 'AI search results' ), visit: __( 'Visit on request of a user' ) };
			out.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: __( 'May AI crawlers read the site?' ) } ) );
			if ( ! a.public ) { out.appendChild( note( __( 'WordPress asks search engines not to index this site.' ), 'error' ) ); }
			if ( a.robots !== 200 && a.robots !== 404 ) { out.appendChild( note( __( 'robots.txt could not be read, so access is unknown.' ) ) ); }
			out.appendChild( grid( [ __( 'Crawler' ), __( 'Used for' ), __( 'robots.txt' ) ], a.bots.map( function ( b ) { return [ b.name, use[ b.use ], b.blocked === null ? __( 'Unknown' ) : kit.pill( b.blocked ? __( 'Home page blocked' ) : __( 'Allowed' ), ! b.blocked ) ]; } ) ) );
			out.appendChild( h( 'p', { text: __( 'llms.txt:' ) + ' ' + ( a.llms ? __( 'on' ) : __( 'off' ) ) + ' · ' + __( 'XML sitemap:' ) + ' ' + ( a.sitemap ? __( 'on' ) : __( 'off' ) ) + ' · ' + __( 'A firewall or CDN can still block crawlers; that is not checked here.' ) } ) );
			out.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: __( 'Questions of your customers' ) } ) );
			if ( ! d.web ) { out.appendChild( note( __( 'The selected AI provider has no web search. Choose Claude, OpenAI or Gemini.' ) ) ); }
			out.appendChild( h( 'p', { 'class': 'seo-card__desc', text: d.weekly ? __( 'Up to 10 questions are checked once a week.' ) : __( 'Weekly checks are off; they can be turned on in the settings.' ) } ) );
			var q = h( 'input', { type: 'text', 'class': 'seo-input', maxlength: 250, 'aria-label': __( 'Question' ) } );
			out.appendChild( h( 'div', { 'class': 'seo-ai-row' }, q, kit.action( __( 'Add question' ), 'visibility/questions', function () { return { question: q.value }; }, load, msg, 'seo-button--primary' ) ) );
			if ( ! d.questions.length ) { out.appendChild( note( __( 'No questions yet. Add one that your customers ask, then check whether AI answers name your site.' ), 'empty' ) ); return; }
			out.appendChild( grid( [ __( 'Question' ), __( 'Latest sample' ), __( 'Earlier' ), '' ], d.questions.map( function ( x ) {
				var c = x.checks[ 0 ], cell = __( 'Not checked yet' );
				if ( c ) {
					cell = h( 'div', null, kit.pill( c.cited ? __( 'Your site was a source' ) : __( 'Your site was not a source' ), c.cited ), ' ', kit.pill( c.mentioned ? __( 'Named in the answer' ) : __( 'Not named' ), c.mentioned ),
						h( 'div', { 'class': 'seo-ai-old', text: c.at.slice( 0, 10 ) + ', ' + c.model + ( c.rivals.length ? ' · ' + __( 'Competitors among the sources:' ) + ' ' + c.rivals.join( ', ' ) : '' ) } ),
						h( 'details', null, h( 'summary', { text: fmt( __( 'Answer and %d sources' ), c.sources.length ) } ), h( 'p', { text: c.answer } ), ui.list( c.sources.map( function ( s ) { return s.host + ( s.title ? ' – ' + s.title : '' ); } ) ) ) );
				}
				var act = h( 'div', { 'class': 'seo-ai-row' } );
				if ( d.web && ui.cfg.configured ) { act.appendChild( kit.action( __( 'Check now' ), 'visibility/questions/' + x.id + '/check', {}, load, msg ) ); }
				act.appendChild( kit.action( __( 'Delete' ), 'visibility/questions/' + x.id + '/delete', {}, load, msg, '', __( 'Delete this question and its samples?' ) ) );
				var past = x.checks.length > 1 ? fmt( __( 'a source in %d of %d samples' ), x.checks.filter( function ( k ) { return k.cited; } ).length, x.checks.length ) : '-';
				return [ x.question, cell, past, act ];
			} ) ) );
		} );
	}

	root.textContent = '';
	kit.tabs( root, [ [ 'ask', __( 'Ask' ), ask ], [ 'notes', __( 'Strategy notes' ), notes ], [ 'learning', __( 'Learning' ), learning ], [ 'search', __( 'AI search' ), search ] ] );
}() );
