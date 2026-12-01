/* SEO Suite AI Agent: dashboard, review queue, research, settings and log. No dependencies. */
( function () {
	'use strict';

	var api = window.seoSuiteApi;
	var statusEl = window.seoSuiteSetStatus;
	if ( ! api ) {
		return;
	}
	var i18n = window.wp && wp.i18n ? wp.i18n : null;
	var __ = function ( s ) { return i18n ? i18n.__( s, 'seo-suite' ) : s; };
	var fmt = function ( s ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var n = 0;
		return __( s ).replace( /%[ds]/g, function () { return args[ n++ ]; } );
	};

	/* DOM helpers --------------------------------------------------------- */

	function add( el, c ) {
		if ( c === null || c === undefined || c === false ) {
			return;
		}
		if ( Array.isArray( c ) ) {
			c.forEach( function ( x ) { add( el, x ); } );
		} else {
			el.appendChild( c.nodeType ? c : document.createTextNode( String( c ) ) );
		}
	}
	function h( tag, props ) {
		var el = document.createElement( tag );
		props = props || {};
		Object.keys( props ).forEach( function ( k ) {
			var v = props[ k ];
			if ( v === null || v === undefined || v === false ) {
				return;
			}
			if ( k === 'class' ) {
				el.className = v;
			} else if ( k === 'text' ) {
				el.textContent = v;
			} else if ( k === 'value' ) {
				el.value = v;
			} else if ( k.slice( 0, 2 ) === 'on' ) {
				el.addEventListener( k.slice( 2 ).toLowerCase(), v );
			} else {
				el.setAttribute( k, v === true ? '' : v );
			}
		} );
		for ( var i = 2; i < arguments.length; i++ ) {
			add( el, arguments[ i ] );
		}
		return el;
	}
	function btn( label, cls, onClick ) {
		return h( 'button', { type: 'button', 'class': 'seo-button ' + ( cls || 'seo-button--secondary' ), onClick: onClick }, label );
	}
	function note( text, kind ) {
		return h( 'div', { 'class': 'seo-ai-note' + ( kind ? ' seo-ai-note--' + kind : '' ), text: text } );
	}
	function card( title, desc ) {
		return h( 'section', { 'class': 'seo-card' }, h( 'h2', { 'class': 'seo-card__title', text: title } ), desc ? h( 'p', { 'class': 'seo-card__desc', text: desc } ) : null );
	}
	function stat( n, l ) {
		return h( 'div', { 'class': 'seo-ai-stat' }, h( 'span', { 'class': 'seo-ai-stat__n', text: String( n ) } ), h( 'span', { 'class': 'seo-ai-stat__l', text: l } ) );
	}
	function busy( b, on ) {
		if ( b ) {
			b.disabled = !! on;
		}
	}
	function list( items ) {
		return h( 'ul', { 'class': 'seo-ai-list' }, items.map( function ( t ) { return h( 'li', { text: t } ); } ) );
	}

	var rootEl = document.querySelector( '[data-ai-app]' );
	var cfg = {};
	if ( rootEl ) {
		try { cfg = JSON.parse( rootEl.getAttribute( 'data-config' ) || '{}' ); } catch ( e ) { cfg = {}; }
	}

	/* Dashboard ------------------------------------------------------------ */

	function dashboard() {
		rootEl.textContent = '';
		var c = card( __( 'AI SEO Agent' ), __( 'The AI writes titles, descriptions, keyphrases and image alt text for your pages and products. You decide how much is automatic.' ) );
		rootEl.appendChild( c );
		var body = h( 'div' );
		c.appendChild( body );

		api( 'ai/status' ).then( function ( s ) {
			var counts = s.counts || {};
			var n = function ( k ) { return counts[ k ] || 0; };

			if ( ! s.configured ) {
				body.appendChild( note( __( 'Add an API key to get started.' ) ) );
				body.appendChild( h( 'p', null, h( 'a', { 'class': 'seo-button seo-button--primary', href: cfg.settingsUrl, text: __( 'Open settings' ) } ) ) );
				return;
			}
			body.appendChild( h( 'p', null, h( 'span', { 'class': 'seo-pill seo-pill--on', text: __( 'Connected' ) } ), ' ' + s.provider + ' / ' + s.model ) );
			if ( s.enabled && s.cron_off ) {
				body.appendChild( note( __( 'WP-Cron is disabled on this site (DISABLE_WP_CRON). Background runs need a real server cron job calling wp-cron.php. You can still use "Process queue now".' ) ) );
			}
			if ( s.pause ) {
				var pauseBox = h( 'div' );
				pauseBox.appendChild( note( __( 'The queue is paused.' ) + ' ' + s.pause.message + ' ' + ( s.pause.manual ? __( 'Fix this in the settings, then resume.' ) : fmt( 'It will try again after %s.', new Date( s.pause.until * 1000 ).toLocaleString() ) ), 'error' ) );
				var resumeBtn = btn( __( 'Resume now' ), 'seo-button--secondary', function () {
					busy( resumeBtn, true );
					api( 'ai/queue/resume', 'POST', {} ).then( dashboard ).catch( function ( e ) {
						busy( resumeBtn, false );
						pauseBox.appendChild( note( e.message, 'error' ) );
					} );
				} );
				pauseBox.appendChild( h( 'p', null, resumeBtn, ' ', h( 'a', { 'class': 'seo-button seo-button--secondary', href: cfg.settingsUrl, text: __( 'Open settings' ) } ) ) );
				body.appendChild( pauseBox );
			}
			var auto = s.enabled ? __( 'On' ) : __( 'Off' );
			var next = s.next_run ? new Date( s.next_run * 1000 ).toLocaleString() : '-';
			body.appendChild( h( 'div', { 'class': 'seo-ai-grid' },
				stat( n( 'queued' ) + n( 'running' ), __( 'Waiting in queue' ) ),
				stat( n( 'pending' ), __( 'Ready for your review' ) ),
				stat( n( 'applied' ), __( 'Applied' ) ),
				stat( n( 'failed' ), __( 'Failed' ) ),
				stat( s.usage + ( s.limit ? ' / ' + s.limit : '' ), __( 'AI requests today' ) ),
				stat( ( s.tokens.in + s.tokens.out ).toLocaleString(), __( 'Tokens today' ) ),
				s.month ? stat( '$' + Number( s.month.cost || 0 ).toFixed( 2 ) + ( s.month.limit ? ' / $' + s.month.limit : '' ) + ( s.month.unknown ? ' + ?' : '' ), s.month.unknown ? fmt( 'AI cost this month (%d requests without a known price)', s.month.unknown ) : __( 'AI cost this month' ) ) : null
			) );
			body.appendChild( h( 'p', { 'class': 'seo-card__desc', text: fmt( 'Background automation: %s. Next run: %s. Mode: %s.', auto, next, s.mode ) } ) );

			var msg = h( 'span', { 'class': 'seo-form__status', role: 'status', 'aria-live': 'polite' } );
			var bar = h( 'span' );
			var barWrap = h( 'div', { 'class': 'seo-ai-bar', hidden: true }, bar );
			var stop = { stop: false };

			var scanBtn = btn( __( 'Find pages that need SEO work' ), 'seo-button--secondary', function () {
				busy( scanBtn, true );
				var total = 0, queued = 0;
				api( 'ai/estimate' ).then( function ( e ) {
					var cost = e.low !== null ? fmt( 'Expected cost: %s to %s USD, based on %d earlier requests.', e.low, e.high, e.based_on ) : __( 'Expected cost: not known yet (fewer than 3 earlier requests, or no price for this model).' );
					if ( ! window.confirm( fmt( 'Up to %d pages will be checked.', e.pages ) + ' ' + cost + ' ' + __( 'Checking is free; AI cost starts when the queue is processed. Continue?' ) ) ) { busy( scanBtn, false ); return; }
					startScan();
				} ).catch( function ( e ) { statusEl( msg, e.message, 'error' ); busy( scanBtn, false ); } );
				function startScan() {
				var step = function ( reset ) {
					return api( 'ai/scan', 'POST', { reset: !! reset } ).then( function ( r ) {
						total += r.scanned; queued += r.queued;
						msg.textContent = fmt( 'Checked %d pages, added %d to the queue…', total, queued );
						return r.done ? r : step( false );
					} );
				};
				step( true ).then( function () {
					statusEl( msg, fmt( 'Done. Checked %d pages, added %d to the queue.', total, queued ), 'ok' );
				} ).catch( function ( e ) { statusEl( msg, e.message, 'error' ); } ).then( function () { busy( scanBtn, false ); } );
				}
			} );

			var runBtn = btn( __( 'Process queue now' ), 'seo-button--primary', function () {
				busy( runBtn, true ); stop.stop = false; stopBtn.hidden = false; barWrap.hidden = false;
				var done = 0, failed = 0, first = null;
				var step = function () {
					if ( stop.stop ) { return Promise.resolve( { stopped: true } ); }
					return api( 'ai/queue/run', 'POST', {} ).then( function ( r ) {
						done += r.done; failed += r.failed;
						if ( first === null ) { first = r.remaining + r.done + r.failed; }
						bar.style.width = Math.min( 100, first ? ( ( done + failed ) / first ) * 100 : 100 ) + '%';
						msg.textContent = fmt( 'Processed %d (failed %d). %d left…', done + failed, failed, r.remaining );
						if ( r.limit ) { return { limit: true, error: r.error }; }
						if ( r.paused ) { return { limit: true, error: __( 'The queue is paused.' ) + ' ' + r.error }; }
						if ( r.remaining > 0 && r.done + r.failed > 0 ) { return step(); }
						return r;
					} );
				};
				step().then( function ( r ) {
					var text = r.limit ? r.error : ( r.stopped ? __( 'Stopped.' ) : fmt( 'Done. Processed %d, failed %d.', done, failed ) );
					statusEl( msg, text, r.limit || failed ? 'error' : 'ok' );
				} ).catch( function ( e ) { statusEl( msg, e.message, 'error' ); } ).then( function () {
					busy( runBtn, false ); stopBtn.hidden = true;
				} );
			} );
			var stopBtn = btn( __( 'Stop' ), 'seo-button--secondary', function () { stop.stop = true; } );
			stopBtn.hidden = true;

			var safeBtn = btn( __( 'Apply all pending SEO fields' ), 'seo-button--secondary', function () {
				if ( ! window.confirm( __( 'Apply every pending title, description, keyphrase and alt text suggestion? Page text changes stay in the queue. You can revert each page later.' ) ) ) { return; }
				busy( safeBtn, true );
				api( 'ai/apply-safe', 'POST', {} ).then( function ( r ) {
					statusEl( msg, fmt( 'Applied %d changes.', r.applied ), 'ok' );
				} ).catch( function ( e ) { statusEl( msg, e.message, 'error' ); } ).then( function () { busy( safeBtn, false ); } );
			} );

			body.appendChild( h( 'div', { 'class': 'seo-ai-row' }, scanBtn, runBtn, stopBtn, safeBtn, h( 'a', { 'class': 'seo-button seo-button--secondary', href: cfg.reviewUrl, text: __( 'Open review queue' ) } ) ) );
			body.appendChild( barWrap );
			body.appendChild( h( 'div', { 'class': 'seo-ai-row' }, msg ) );
			body.appendChild( h( 'p', { 'class': 'seo-card__desc', text: __( 'Tip: in Posts, Pages or Products you can tick items and choose "Optimize SEO with AI" from Bulk actions.' ) } ) );
		} ).catch( function ( e ) { body.appendChild( note( e.message, 'error' ) ); } );
	}

	/* Review queue --------------------------------------------------------- */

	var WARN = {
		shortened: 'Shortened to fit',
		'long': 'Long in search results',
		'short': 'Short for a snippet',
		not_in_text: 'Keyphrase not found in the page text',
		much_shorter: 'Much shorter than the current text',
		claim: 'Says something the items of the category may not support'
	};
	var STATE_LABEL = { applied: 'Applied', rejected: 'Rejected', stale: 'Changed since the suggestion, not applied', outdated: 'Page was rewritten, suggestion is out of date', replaced: 'Replaced by a newer suggestion', kept: 'Edited after it was applied, not reverted', reverted: 'Reverted', failed: 'Failed' };

	var review = { status: 'pending', page: 1 };

	function reviewTab() {
		rootEl.textContent = '';
		var c = card( __( 'Review queue' ), __( 'Check what the AI suggests. Edit any text before applying. Applied changes can be reverted.' ) );
		rootEl.appendChild( c );
		var sel = h( 'select', { 'class': 'seo-input seo-input--short', onChange: function () { review.status = sel.value; review.page = 1; loadList(); } } );
		[ [ 'pending', 'Ready for review' ], [ 'applied', 'Applied' ], [ 'queued', 'Waiting in queue' ], [ 'failed', 'Failed / skipped / rejected' ], [ 'all', 'All' ] ].forEach( function ( o ) {
			var opt = h( 'option', { value: o[ 0 ], text: __( o[ 1 ] ) } );
			if ( o[ 0 ] === review.status ) { opt.selected = true; }
			sel.appendChild( opt );
		} );
		c.appendChild( h( 'div', { 'class': 'seo-ai-row' }, sel ) );
		var listEl = h( 'div' );
		var pager = h( 'div', { 'class': 'seo-pager' } );
		c.appendChild( listEl );
		c.appendChild( pager );

		function loadList() {
			listEl.textContent = __( 'Loading…' );
			api( 'ai/proposals?status=' + encodeURIComponent( review.status ) + '&page=' + review.page ).then( function ( d ) {
				listEl.textContent = '';
				if ( ! d.items.length ) {
					listEl.appendChild( h( 'p', { 'class': 'seo-card__desc', text: __( 'Nothing here.' ) } ) );
				}
				d.items.forEach( function ( p ) { listEl.appendChild( proposalCard( p ) ); } );
				pager.textContent = '';
				if ( d.pages > 1 ) {
					pager.appendChild( btn( '‹', 'seo-button--secondary', function () { review.page = Math.max( 1, review.page - 1 ); loadList(); } ) );
					pager.appendChild( h( 'span', { text: review.page + ' / ' + d.pages + ' · ' + d.total } ) );
					pager.appendChild( btn( '›', 'seo-button--secondary', function () { review.page = Math.min( d.pages, review.page + 1 ); loadList(); } ) );
				}
			} ).catch( function ( e ) { listEl.textContent = ''; listEl.appendChild( note( e.message, 'error' ) ); } );
		}
		loadList();
	}

	function proposalCard( p ) {
		var wrap = h( 'article', { 'class': 'seo-ai-prop' } );
		function draw( p ) {
			wrap.textContent = '';
			var pills = h( 'span' );
			pills.appendChild( h( 'span', { 'class': 'seo-pill', text: p.type || '-' } ) );
			pills.appendChild( document.createTextNode( ' ' ) );
			pills.appendChild( h( 'span', { 'class': 'seo-pill ' + ( p.status === 'applied' ? 'seo-pill--on' : 'seo-pill--off' ), text: p.status } ) );
			wrap.appendChild( h( 'div', { 'class': 'seo-ai-prop__head' },
				h( 'div', null,
					h( 'a', { 'class': 'seo-ai-prop__title', href: p.edit || p.url || '#', text: p.title } ),
					h( 'div', { 'class': 'seo-ai-prop__meta', text: ( p.created_at || '' ) + ' UTC' + ( p.model ? ' · ' + p.model : '' ) + ( p.tokens ? ' · ' + p.tokens + ' tokens' : '' ) } )
				), pills ) );
			if ( p.rationale ) { wrap.appendChild( h( 'p', { 'class': 'seo-ai-prop__meta', text: p.rationale } ) ); }
			if ( p.note ) { wrap.appendChild( h( 'p', { 'class': 'seo-ai-prop__meta', text: p.note } ) ); }

			var fields = [];
			( p.items || [] ).forEach( function ( it ) {
				var pending = it.status === 'pending';
				var long = it.key === 'post:post_content' || it.new.length > 90;
				var input = long ? h( 'textarea', { rows: it.key === 'post:post_content' ? 8 : 3, disabled: ! pending, value: it.new } ) : h( 'input', { type: 'text', disabled: ! pending, value: it.new } );
				var cb = h( 'input', { type: 'checkbox', checked: pending && ! /^(post|faq):/.test( it.key ), disabled: ! pending } );
				if ( pending ) { fields.push( { key: it.key, cb: cb, input: input, item: it } ); }
				var row = h( 'div', { 'class': 'seo-ai-item' }, cb, h( 'div', null,
					h( 'div', { 'class': 'seo-ai-item__label', text: it.label } ),
					it.old ? h( 'div', { 'class': 'seo-ai-old' }, __( 'Now: ' ), it.key === 'post:post_content' ? fmt( '%d characters', it.old.length ) : it.old ) : h( 'div', { 'class': 'seo-ai-old', text: __( 'Now: (empty)' ) } ),
					input,
					it.preview ? h( 'div', { 'class': 'seo-ai-old', text: __( 'In search results: ' ) + it.preview } ) : null,
					it.score ? h( 'div', { 'class': 'seo-ai-old', title: it.score.checks.filter( function ( c ) { return ! c.ok; } ).map( function ( c ) { return c.label; } ).join( ', ' ), text: fmt( __( '%d of %d text checks passed' ), it.score.passed, it.score.total ) } ) : null,
					pending && it.options && it.options.length > 1 ? h( 'div', { 'class': 'seo-ai-old' }, __( 'Other options: ' ), it.options.map( function ( o ) { return h( 'button', { type: 'button', 'class': 'button-link', text: ' [' + o.new + ']', onClick: function () { input.value = o.new; } } ); } ) ) : null,
					( it.warn || [] ).map( function ( w ) { return h( 'span', { 'class': 'seo-ai-warn', text: __( WARN[ w ] || w ) } ); } ),
					( it.claims || [] ).map( function ( c ) { return h( 'div', { 'class': 'seo-ai-warn', text: c.text } ); } ),
					it.held ? h( 'div', { 'class': 'seo-ai-warn', text: it.held.text } ) : null,
					pending ? null : h( 'div', { 'class': 'seo-ai-done', text: __( STATE_LABEL[ it.status ] || it.status ) } )
				) );
				wrap.appendChild( row );
			} );

			( p.checks || [] ).forEach( function ( c ) {
				if ( c.level !== 'ok' ) { wrap.appendChild( note( c.text, c.level === 'error' ? 'error' : '' ) ); }
			} );
			if ( p.meta && p.meta.prompt ) {
				var ev = p.meta.evidence || {};
				wrap.appendChild( h( 'p', { 'class': 'seo-ai-prop__meta', text: fmt( 'Inspection: prompt %s', p.meta.prompt ) + ( ev.words !== undefined ? ' · ' + fmt( '%d words read', ev.words ) : '' ) + ( p.meta.cost !== null && p.meta.cost !== undefined ? ' · $' + Number( p.meta.cost ).toFixed( 4 ) : ' · ' + __( 'cost not known' ) ) } ) );
			}
			var msg = h( 'span', { 'class': 'seo-form__status', role: 'status', 'aria-live': 'polite' } );
			var actions = h( 'div', { 'class': 'seo-ai-actions' } );
			function post( path, body, label ) {
				statusEl( msg, label || __( 'Saving…' ) );
				return api( path, 'POST', body ).then( function ( r ) {
					if ( r.proposal ) {
						draw( r.proposal );
					}
					return r;
				} ).catch( function ( e ) { statusEl( msg, e.message, 'error' ); } );
			}
			var hasPending = fields.length > 0;
			var staleKeys = ( p.items || [] ).filter( function ( i ) { return i.status === 'stale'; } ).map( function ( i ) { return i.key; } );
			var hasStale = staleKeys.length > 0;
			if ( hasPending ) {
				actions.appendChild( btn( __( 'Apply selected' ), 'seo-button--primary', function () {
					var keys = [], edits = {};
					fields.forEach( function ( f ) {
						if ( f.cb.checked ) {
							keys.push( f.key );
							if ( f.input.value !== f.item.new ) { edits[ f.key ] = f.input.value; }
						}
					} );
					if ( ! keys.length ) { statusEl( msg, __( 'Tick at least one item.' ), 'error' ); return; }
					post( 'ai/proposals/' + p.id + '/apply', { keys: keys, edits: edits } );
				} ) );
			}
			var heldKeys = fields.filter( function ( f ) { return f.item.held; } ).map( function ( f ) { return f.key; } );
			if ( heldKeys.length ) {
				actions.appendChild( btn( __( 'Apply waiting items with a reason' ), 'seo-button--secondary', function () {
					var why = window.prompt( __( 'These items are held back because the page is protected or still being measured. Why should they be applied now? The reason is kept in the history.' ) );
					if ( why && why.trim() ) {
						var edits = {};
						fields.forEach( function ( f ) { if ( f.item.held && f.input.value !== f.item.new ) { edits[ f.key ] = f.input.value; } } );
						post( 'ai/proposals/' + p.id + '/apply', { keys: heldKeys, edits: edits, reason: why.trim() } );
					}
				} ) );
			}
			if ( hasPending || hasStale ) {
				actions.appendChild( btn( __( 'Reject' ), 'seo-button--secondary', function () {
					var why = window.prompt( __( 'Why? (optional, the AI learns from it)' ), '' );
					if ( why !== null ) { post( 'ai/proposals/' + p.id + '/reject', { reason: why.trim() } ); }
				} ) );
			}
			if ( hasStale ) {
				actions.appendChild( btn( __( 'Apply anyway' ), 'seo-button--secondary', function () {
					if ( window.confirm( __( 'These values were changed after the AI made its suggestion. Overwrite them?' ) ) ) {
						post( 'ai/proposals/' + p.id + '/apply', { keys: staleKeys, force: true } );
					}
				} ) );
			}
			if ( ( p.items || [] ).some( function ( i ) { return i.status === 'applied'; } ) ) {
				actions.appendChild( btn( __( 'Revert applied changes' ), 'seo-button--secondary', function () {
					if ( window.confirm( __( 'Put the previous values back?' ) ) ) { post( 'ai/proposals/' + p.id + '/revert', {} ); }
				} ) );
			}
			if ( [ 'failed', 'skipped', 'rejected', 'outdated', 'replaced' ].indexOf( p.status ) !== -1 && cfg.manage ) {
				actions.appendChild( btn( __( 'Try again' ), 'seo-button--secondary', function () {
					statusEl( msg, __( 'Queued.' ), 'ok' );
					api( 'ai/proposals/' + p.id + '/requeue', 'POST', {} ).catch( function ( e ) { statusEl( msg, e.message, 'error' ); } );
				} ) );
			}
			actions.appendChild( msg );
			wrap.appendChild( actions );
		}
		draw( p );
		return wrap;
	}

	/* Research ------------------------------------------------------------- */

	function researchTab() {
		rootEl.textContent = '';
		var kw = card( __( 'Keyword ideas' ), __( 'Real Google autocomplete queries plus AI analysis (with web search when enabled). Search volume, difficulty and rankings: no data from these sources, so none is shown.' ) );
		var seed = h( 'input', { type: 'text', 'class': 'seo-input', placeholder: __( 'Topic or keyword, e.g. leather wallets' ) } );
		var lang = h( 'input', { type: 'text', 'class': 'seo-input seo-input--short', placeholder: __( 'Language (optional)' ) } );
		var country = h( 'input', { type: 'text', 'class': 'seo-input seo-input--short', placeholder: __( 'Country (optional)' ) } );
		var kmsg = h( 'span', { 'class': 'seo-form__status', role: 'status', 'aria-live': 'polite' } );
		var kout = h( 'div' );
		var kbtn = btn( __( 'Research keywords' ), 'seo-button--primary', function () {
			busy( kbtn, true ); kout.textContent = ''; statusEl( kmsg, __( 'Researching… this can take up to a minute.' ) );
			api( 'ai/research/keywords', 'POST', { seed: seed.value, language: lang.value, country: country.value } ).then( function ( r ) {
				statusEl( kmsg, '', 'ok' );
				renderKeywords( kout, r );
			} ).catch( function ( e ) { statusEl( kmsg, e.message, 'error' ); } ).then( function () { busy( kbtn, false ); } );
		} );
		kw.appendChild( h( 'div', { 'class': 'seo-ai-row' }, seed, lang, country, kbtn, kmsg ) );
		kw.appendChild( kout );
		rootEl.appendChild( kw );

		var cp = card( __( 'Competitor analysis' ), __( 'Reads up to three competitor pages (title, description, headings, length, schema) and compares them with your page.' ) );
		var page = h( 'select', { 'class': 'seo-input' }, h( 'option', { value: '0', text: __( '(no page of mine)' ) } ) );
		( cfg.pages || [] ).forEach( function ( p ) { page.appendChild( h( 'option', { value: String( p.id ), text: p.title + ' (#' + p.id + ')' } ) ); } );
		var ck = h( 'input', { type: 'text', 'class': 'seo-input', placeholder: __( 'Target keyword' ) } );
		var urls = h( 'textarea', { 'class': 'seo-input', rows: 3, placeholder: __( 'Competitor URLs, one per line (leave empty to let the AI find them)' ) } );
		var cmsg = h( 'span', { 'class': 'seo-form__status', role: 'status', 'aria-live': 'polite' } );
		var cout = h( 'div' );
		var cbtn = btn( __( 'Analyse competitors' ), 'seo-button--primary', function () {
			busy( cbtn, true ); cout.textContent = ''; statusEl( cmsg, __( 'Analysing… this can take up to a minute.' ) );
			api( 'ai/research/competitors', 'POST', { post_id: Number( page.value ), keyword: ck.value, urls: urls.value, auto: ! urls.value.trim() } ).then( function ( r ) {
				statusEl( cmsg, '', 'ok' );
				renderCompetitors( cout, r );
			} ).catch( function ( e ) { statusEl( cmsg, e.message, 'error' ); } ).then( function () { busy( cbtn, false ); } );
		} );
		cp.appendChild( h( 'div', { 'class': 'seo-field' }, h( 'label', { 'class': 'seo-field__label', text: __( 'Your page (optional)' ) } ), page ) );
		cp.appendChild( h( 'div', { 'class': 'seo-field' }, ck ) );
		cp.appendChild( h( 'div', { 'class': 'seo-field' }, urls ) );
		cp.appendChild( h( 'div', { 'class': 'seo-ai-row' }, cbtn, cmsg ) );
		cp.appendChild( cout );
		rootEl.appendChild( cp );
	}

	function table( head, rows ) {
		return h( 'div', { 'class': 'seo-table-wrap' }, h( 'table', { 'class': 'seo-ai-table' },
			h( 'thead', null, h( 'tr', null, head.map( function ( t ) { return h( 'th', { text: t } ); } ) ) ),
			h( 'tbody', null, rows.map( function ( r ) { return h( 'tr', null, r.map( function ( c ) { return h( 'td', { text: String( c ) } ); } ) ); } ) )
		) );
	}
	function section( out, title, node ) {
		out.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: title } ) );
		out.appendChild( node );
	}

	function renderKeywords( out, r ) {
		if ( r.metrics ) { out.appendChild( note( r.metrics ) ); }
		if ( ! r.web_search ) { out.appendChild( note( __( 'Web search was off, so there are no recent developments with sources.' ) ) ); }
		if ( r.notes ) { out.appendChild( note( r.notes, 'ok' ) ); }
		if ( r.keywords.length ) {
			section( out, __( 'Keyword ideas' ), table( [ __( 'Keyword' ), __( 'Where it comes from' ), __( 'Intent (AI reading)' ), __( 'Why' ), __( 'Content idea' ) ],
				r.keywords.map( function ( k ) { return [ k.keyword, k.source === 'autocomplete' ? __( 'Google autocomplete (real query)' ) : __( 'AI idea, not measured' ), k.intent, k.why, k.content_idea ]; } ) ) );
		}
		if ( r.news.length ) {
			section( out, __( 'Recent developments (with source)' ), table( [ __( 'Topic' ), __( 'Why now' ), __( 'Source' ) ], r.news.map( function ( t ) { return [ t.topic, t.why_now, t.source ]; } ) ) );
		}
		if ( r.questions.length ) { section( out, __( 'Questions people ask' ), list( r.questions ) ); }
		if ( r.suggestions.length ) { section( out, __( 'Google autocomplete (real queries)' ), list( r.suggestions ) ); }
	}

	function renderCompetitors( out, r ) {
		if ( r.summary ) { out.appendChild( note( r.summary, 'ok' ) ); }
		section( out, __( 'Measured data' ), table( [ __( 'Page' ), __( 'Title' ), __( 'Words in main content' ), __( 'H2 headings' ), __( 'Schema types' ) ],
			( r.own ? [ r.own ] : [] ).concat( r.competitors ).map( function ( p, i ) {
				var label = r.own && i === 0 ? ( p.measured === 'stored' ? __( 'Your page (stored text; the live page could not be read)' ) : __( 'Your page' ) ) : p.url;
				if ( p.error ) { return [ label, p.error, '', '', '' ]; }
				return [ label, p.title, p.word_count, ( p.h2 || [] ).length, ( p.schema_types || [] ).join( ', ' ) ];
			} ) ) );
		if ( r.gaps.length ) { section( out, __( 'Content gaps' ), table( [ __( 'Topic' ), __( 'Evidence' ) ], r.gaps.map( function ( g ) { return [ g.topic, g.evidence ]; } ) ) ); }
		if ( r.titles.length ) { section( out, __( 'Title ideas' ), list( r.titles ) ); }
		if ( r.descriptions.length ) { section( out, __( 'Meta description ideas' ), list( r.descriptions ) ); }
		if ( r.headings.length ) { section( out, __( 'Headings to add' ), list( r.headings ) ); }
		if ( r.schema.length ) { section( out, __( 'Schema ideas' ), list( r.schema ) ); }
		if ( r.quick_wins.length ) { section( out, __( 'Quick wins' ), list( r.quick_wins ) ); }
	}

	/* Log ------------------------------------------------------------------ */

	function logTab() {
		rootEl.textContent = '';
		var c = card( __( 'Activity log' ), __( 'The last 60 AI requests. Kept for 400 days.' ) );
		rootEl.appendChild( c );
		api( 'ai/log' ).then( function ( d ) {
			if ( ! d.items.length ) { c.appendChild( h( 'p', { text: __( 'No requests yet.' ) } ) ); return; }
			c.appendChild( table( [ __( 'Time (UTC)' ), __( 'Type' ), __( 'Page' ), __( 'Model' ), __( 'Tokens' ), __( 'Result' ) ],
				d.items.map( function ( r ) {
					return [ r.created_at, r.kind, r.post_title || '', r.model || '', ( Number( r.tokens_in ) + Number( r.tokens_out ) ), Number( r.ok ) ? 'OK' : r.error ];
				} ) ) );
		} ).catch( function ( e ) { c.appendChild( note( e.message, 'error' ) ); } );
	}

	/* Settings --------------------------------------------------------------- */

	function settingsTab( form ) {
		var msg = form.querySelector( '.seo-form__status' );
		var saveBtn = form.querySelector( 'button[type="submit"]' );
		var testBtn = form.querySelector( '[data-ai-test]' );

		function collect() {
			var values = {}, keys = {}, clear = [];
			Array.prototype.forEach.call( form.elements, function ( el ) {
				if ( ! el.name ) { return; }
				var m = /^key_([a-z]+)$/.exec( el.name );
				if ( m ) { if ( el.value.trim() ) { keys[ m[ 1 ] ] = el.value.trim(); } return; }
				m = /^clear_([a-z]+)$/.exec( el.name );
				if ( m ) { if ( el.checked ) { clear.push( m[ 1 ] ); } return; }
				var val = el.type === 'checkbox' ? el.checked : ( el.type === 'number' ? ( el.value === '' ? '' : Number( el.value ) ) : el.value );
				m = /^([^\[]+)\[([^\]]+)\]$/.exec( el.name );
				if ( m ) { values[ m[ 1 ] ] = values[ m[ 1 ] ] || {}; values[ m[ 1 ] ][ m[ 2 ] ] = val; } else { values[ el.name ] = val; }
			} );
			if ( clear.length ) { keys.clear = clear; }
			values.keys = keys;
			return values;
		}
		var sel = form.querySelector( '[name="provider"]' );
		function showProvider() {
			Array.prototype.forEach.call( form.querySelectorAll( '[data-ai-provider]' ), function ( b ) {
				b.hidden = b.getAttribute( 'data-ai-provider' ) !== sel.value;
			} );
		}
		if ( sel ) { sel.addEventListener( 'change', showProvider ); showProvider(); }

		function save() {
			statusEl( msg, __( 'Saving…' ) );
			return api( 'ai/settings', 'POST', collect() ).then( function ( r ) {
				statusEl( msg, __( 'Saved' ), 'ok' );
				Array.prototype.forEach.call( form.querySelectorAll( 'input[type="password"]' ), function ( i ) { i.value = ''; } );
				return r;
			} );
		}
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			busy( saveBtn, true );
			save().then( function () { window.setTimeout( function () { window.location.reload(); }, 600 ); } )
				.catch( function ( err ) { statusEl( msg, err.message, 'error' ); busy( saveBtn, false ); } );
		} );
		testBtn.addEventListener( 'click', function () {
			busy( testBtn, true );
			save().then( function () {
				statusEl( msg, __( 'Testing…' ) );
				return api( 'ai/test', 'POST', {} );
			} ).then( function ( r ) {
				statusEl( msg, fmt( 'Connected to %s (%s).', r.provider, r.model ), 'ok' );
			} ).catch( function ( err ) { statusEl( msg, err.message, 'error' ); } ).then( function () { busy( testBtn, false ); } );
		} );
	}

	window.seoSuiteAIUI = { h: h, btn: btn, note: note, card: card, list: list, busy: busy, fmt: fmt, __: __, cfg: cfg, rootEl: rootEl };

	/* Boot --------------------------------------------------------------------- */

	var settingsForm = document.querySelector( '[data-ai-settings]' );
	if ( settingsForm ) {
		settingsTab( settingsForm );
	} else if ( rootEl ) {
		var tab = cfg.tab || 'dashboard';
		if ( tab === 'insights' || ( cfg.ownTabs || [] ).indexOf( tab ) !== -1 ) { return; } else if ( tab === 'review' ) { reviewTab(); } else if ( tab === 'research' ) { researchTab(); } else if ( tab === 'log' ) { logTab(); } else { dashboard(); }
	}
}() );
