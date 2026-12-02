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
	/** rows: [ label, value, bad ]. */
	function facts( rows, cls ) {
		return h( 'dl', { 'class': 'seo-ai-facts' + ( cls ? ' ' + cls : '' ) }, rows.map( function ( r ) { return r ? h( 'div', { 'class': r[ 2 ] ? 'is-bad' : '' }, h( 'dt', { text: r[ 0 ] } ), h( 'dd', { text: String( r[ 1 ] ) } ) ) : null; } ) );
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

	function usd( n, digits ) {
		return n === null || n === undefined ? __( 'not known' ) : '$' + Number( n ).toFixed( digits || 2 );
	}

	/** What an estimate says, in one or two sentences. */
	function costText( e ) {
		var t = e.low !== null ? fmt( 'Expected cost: %s to %s, based on %d earlier requests.', usd( e.low, 3 ), usd( e.high, 3 ), e.based_on ) : __( 'Expected cost: not known yet (fewer than 3 earlier requests, or no price for this model).' );
		return t + ( e.max !== null && e.max !== undefined ? ' ' + fmt( 'Your limits allow at most %s.', usd( e.max ) ) : '' );
	}

	/** Show the expected cost of a piece of work and ask. Resolves to true or false. */
	function askCost( what, question, n ) {
		return api( 'ai/estimate?what=' + what + ( n ? '&pages=' + n : '' ) ).then( function ( e ) {
			return window.confirm( fmt( e.pages === 1 ? '%d task is waiting.' : '%d tasks are waiting.', e.pages ) + ' ' + costText( e ) + ' ' + question );
		} );
	}

	/* Dashboard ------------------------------------------------------------ */

	function dashboard() {
		rootEl.textContent = '';
		var body = h( 'section', { 'class': 'seo-card' }, h( 'p', { 'class': 'seo-card__desc', text: __( 'Loading…' ) } ) );
		rootEl.appendChild( body );

		api( 'ai/status' ).then( function ( s ) {
			var counts = s.counts || {};
			var n = function ( k ) { return counts[ k ] || 0; };
			var INTRO = __( 'The AI writes titles, descriptions, keyphrases and image alt text for your pages and products. You decide how much is automatic.' );
			function lead( text, action ) {
				return h( 'div', { 'class': 'seo-ai-lead' }, h( 'h2', { 'class': 'seo-ai-lead__text', text: text } ), action );
			}
			body.textContent = '';

			if ( ! s.configured ) {
				body.appendChild( lead( __( 'Connect an AI provider to get started' ), h( 'a', { 'class': 'seo-button seo-button--primary', href: cfg.settingsUrl, text: __( 'Open settings' ) } ) ) );
				body.appendChild( h( 'p', { 'class': 'seo-card__desc', text: INTRO } ) );
				return;
			}
			var waiting = n( 'queued' ) + n( 'running' );
			if ( s.stop ) {
				body.appendChild( note( __( 'The AI Agent is switched off.' ) + ' ' + fmt( 'Switched off by %s on %s.', s.stop.name, new Date( s.stop.at * 1000 ).toLocaleString() ) + ( s.stop.why ? ' ' + s.stop.why : '' ), 'error' ) );
			}
			( s.warn || [] ).forEach( function ( w ) {
				var NAME = { requests: __( 'AI requests today' ), day: __( 'Budget per day' ), month: __( 'Budget per month' ) };
				var show = function ( v ) { return w.what === 'requests' ? v : usd( v ); };
				body.appendChild( note( NAME[ w.what ] + ': ' + fmt( '%s of %s used or reserved.', show( w.used ), show( w.limit ) ) + ' ' + ( w.full ? __( 'Nothing more is sent.' ) : __( 'Background work has stopped; the rest is kept for you.' ) ), w.full ? 'error' : '' ) );
			} );
			if ( s.enabled && s.cron_off ) {
				body.appendChild( note( __( 'WP-Cron is disabled on this site (DISABLE_WP_CRON). Background runs need a real server cron job calling wp-cron.php. You can still use "Process queue now".' ) ) );
			}
			if ( s.pause ) {
				var pauseBox = h( 'div' );
				pauseBox.appendChild( note( __( 'The queue is paused.' ) + ' ' + s.pause.message + ' ' + ( s.pause.reason === 'held' ? fmt( 'Paused by %s. Suggestions, drafts and everything that runs by itself wait until someone resumes.', s.hold ? s.hold.name : '' ) : s.pause.manual ? __( 'Fix this in the settings, then resume.' ) : fmt( 'It will try again after %s.', new Date( s.pause.until * 1000 ).toLocaleString() ) ), 'error' ) );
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
			var auto = s.enabled ? __( 'On' ) : __( 'Off' ), MODE = { review: __( 'You review everything' ), auto_meta: __( 'SEO fields are applied by themselves, you review the rest' ) };
			var next = s.next_run ? new Date( s.next_run * 1000 ).toLocaleString() : '-';

			var msg = h( 'span', { 'class': 'seo-form__status', role: 'status', 'aria-live': 'polite' } );
			var bar = h( 'span' );
			var barWrap = h( 'div', { 'class': 'seo-ai-bar', hidden: true }, bar );
			var stop = { stop: false };

			var scanBtn = btn( __( 'Find pages that need SEO work' ), 'seo-button--secondary', function () {
				busy( scanBtn, true );
				var total = 0, queued = 0;
				api( 'ai/estimate' ).then( function ( e ) {
					if ( ! window.confirm( fmt( 'Up to %d pages will be checked.', e.pages ) + ' ' + costText( e ) + ' ' + __( 'Checking is free; AI cost starts when the queue is processed. Continue?' ) ) ) { busy( scanBtn, false ); return; }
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

			var runBtn = btn( __( 'Process queue now' ), 'seo-button--secondary', function () {
				busy( runBtn, true );
				askCost( 'queue', __( 'Process them now?' ) ).then( function ( go ) {
					if ( go ) { runNow(); } else { busy( runBtn, false ); }
				} ).catch( function ( e ) { statusEl( msg, e.message, 'error' ); busy( runBtn, false ); } );
			} );
			function runNow() {
				stop.stop = false; stopBtn.hidden = false; barWrap.hidden = false;
				var done = 0, failed = 0, first = null;
				var step = function () {
					if ( stop.stop ) { return Promise.resolve( { stopped: true } ); }
					return api( 'ai/queue/run', 'POST', {} ).then( function ( r ) {
						done += r.done; failed += r.failed;
						if ( first === null ) { first = r.remaining + r.done + r.failed; }
						bar.style.width = Math.min( 100, first ? ( ( done + failed ) / first ) * 100 : 100 ) + '%';
						msg.textContent = fmt( 'Processed %d (failed %d). %d left…', done + failed, failed, r.remaining );
						if ( r.limit || r.busy ) { return { limit: true, error: r.error }; }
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
			}
			var stopBtn = btn( __( 'Stop after this page' ), 'seo-button--secondary', function () { stop.stop = true; } );
			stopBtn.hidden = true;

			var safeBtn = btn( __( 'Apply all pending SEO fields' ), 'seo-button--secondary', function () {
				if ( ! window.confirm( __( 'Apply every pending title, description, keyphrase and alt text suggestion? Page text changes stay in the queue. You can revert each page later.' ) ) ) { return; }
				busy( safeBtn, true );
				api( 'ai/apply-safe', 'POST', {} ).then( function ( r ) {
					statusEl( msg, fmt( 'Applied %d changes.', r.applied ), 'ok' );
				} ).catch( function ( e ) { statusEl( msg, e.message, 'error' ); } ).then( function () { busy( safeBtn, false ); } );
			} );

			var review = h( 'a', { 'class': 'seo-button', href: cfg.reviewUrl, text: __( 'Review them' ) } );
			var main, say;
			if ( n( 'pending' ) ) {
				main = review;
				say = n( 'pending' ) === 1 ? __( '1 suggestion is waiting for you' ) : fmt( '%d suggestions are waiting for you', n( 'pending' ) );
			} else if ( waiting ) {
				main = runBtn;
				say = waiting === 1 ? __( '1 page is waiting for the AI' ) : fmt( '%d pages are waiting for the AI', waiting );
			} else {
				main = scanBtn;
				say = __( 'Nothing is waiting' );
			}
			main.classList.remove( 'seo-button--secondary' );
			main.classList.add( 'seo-button--primary' );
			body.appendChild( lead( say, main ) );
			body.appendChild( h( 'p', { 'class': 'seo-card__desc', text: INTRO } ) );
			body.appendChild( facts( [ [ __( 'Waiting in queue' ), waiting ], [ __( 'Applied' ), n( 'applied' ) ], [ __( 'Failed' ), n( 'failed' ), n( 'failed' ) > 0 ] ] ) );
			body.appendChild( barWrap );
			body.appendChild( h( 'div', { 'class': 'seo-ai-jobs' },
				h( 'div', { 'class': 'seo-ai-row' }, [ scanBtn, runBtn, safeBtn ].filter( function ( x ) { return x !== main && ( x !== safeBtn || n( 'pending' ) ); } ), stopBtn, msg ),
				h( 'p', { 'class': 'seo-card__desc', text: __( 'Tip: in Posts, Pages or Products you can tick items and choose "Optimize SEO with AI" from Bulk actions.' ) } ) ) );

			rootEl.appendChild( controls( s, waiting ) );

			var use = card( __( 'Use and connection' ) );
			function spent( sum ) {
				return usd( sum.cost ) + ( sum.limit ? ' ' + fmt( 'of %s', usd( sum.limit ) ) : '' ) + ( sum.unknown ? ' + ?' : '' ) + ( sum.open > 0 ? ', ' + fmt( '%s of it reserved', usd( sum.open, 3 ) ) : '' ) + ( sum.unsure > 0 ? ', ' + fmt( '%s of it uncertain', usd( sum.unsure, 3 ) ) : '' );
			}
			use.appendChild( facts( [
				[ __( 'AI provider' ), s.provider + ', ' + s.model ],
				[ __( 'AI requests today' ), fmt( '%d of %d', s.usage, s.limit ) ],
				[ __( 'Connection tests today' ), fmt( '%d of %d', s.tests.used, s.tests.limit ) ],
				[ __( 'Tokens today' ), ( s.tokens.in + s.tokens.out ).toLocaleString() ],
				[ __( 'Cost today' ), spent( s.day ) ],
				[ s.month.unknown ? fmt( 'Cost this month (%d requests without a known price)', s.month.unknown ) : __( 'Cost this month' ), spent( s.month ) ],
				[ __( 'Limit per task' ), s.limits.task ? usd( s.limits.task ) : __( 'None' ) ],
				[ __( 'AI tasks at the same time' ), s.limits.tasks ],
				s.budget ? null : [ __( 'Budget' ), __( 'Not entered yet. Automation stays off until you enter one in the settings.' ) ],
				[ __( 'Background automation' ), auto ],
				s.enabled ? [ __( 'Next run' ), next ] : null,
				[ __( 'What happens with the results' ), MODE[ s.mode ] || s.mode ]
			], 'seo-ai-facts--list' ) );
			rootEl.appendChild( use );
		} ).catch( function ( e ) { body.textContent = ''; body.appendChild( note( e.message, 'error' ) ); } );
	}

	/** What runs now, and the buttons that stop it. */
	function controls( s, waiting ) {
		var TASK = { page: __( 'A page' ), draft: __( 'A draft' ), batch: __( 'Sending a batch' ), test: __( 'Connection test' ), image: __( 'An image' ) };
		var c = card( __( 'Running now' ) );
		var msg = h( 'span', { 'class': 'seo-form__status', role: 'status', 'aria-live': 'polite' } );
		function act( label, path, body, ask, cls ) {
			var b = btn( label, cls || 'seo-button--secondary', function () {
				if ( ask && ! window.confirm( ask ) ) { return; }
				busy( b, true );
				api( path, 'POST', body ).then( dashboard ).catch( function ( e ) { statusEl( msg, e.message, 'error' ); busy( b, false ); } );
			} );
			return b;
		}
		var drafts = s.drafts || {};
		var open = ( drafts.queued || 0 ) + ( drafts.running || 0 );
		c.appendChild( s.tasks.length ? list( s.tasks.map( function ( t ) {
			return ( TASK[ t.label ] || __( 'A question to the AI' ) ) + ' (' + t.name + ', ' + fmt( 'last sign of life %s', new Date( t.alive * 1000 ).toLocaleTimeString() ) + ')';
		} ) ) : h( 'p', { 'class': 'seo-card__desc', text: __( 'No AI task is running.' ) } ) );
		if ( s.batch ) {
			c.appendChild( h( 'p', { 'class': 'seo-card__desc', text: s.batch.cancel ? fmt( 'A batch with %d pages is being cancelled. Pages that are already finished are still delivered and charged.', s.batch.pages ) : fmt( 'A batch with %d pages is at the service.', s.batch.pages ) } ) );
		}
		var row = h( 'div', { 'class': 'seo-ai-row' } );
		row.appendChild( s.stop ? act( __( 'Switch the AI Agent on' ), 'ai/stop', { on: false }, '', 'seo-button--primary' ) : act( __( 'Switch the AI Agent off' ), 'ai/stop', { on: true }, __( 'Switch the AI Agent off for everyone on this site? No AI request is sent and no AI background work runs until it is switched on again. A request that was already sent cannot be taken back and is still charged.' ) ) );
		if ( ! s.hold ) { row.appendChild( act( __( 'Pause background work' ), 'ai/pause', { on: true } ) ); } else { row.appendChild( act( __( 'Resume background work' ), 'ai/pause', { on: false } ) ); }
		if ( waiting ) { row.appendChild( act( __( 'Cancel waiting suggestions' ), 'ai/queue/cancel', { what: 'suggestions' }, __( 'Take back every page that waits for the AI? Pages in work are finished.' ) ) ); }
		if ( open ) { row.appendChild( act( __( 'Cancel waiting drafts' ), 'ai/queue/cancel', { what: 'drafts' }, __( 'Take back every draft that waits or is being written? A running draft stops before its next request.' ) ) ); }
		if ( s.batch && ! s.batch.cancel ) { row.appendChild( act( __( 'Cancel the batch' ), 'ai/queue/cancel', { what: 'batch' }, __( 'Ask the service to stop the batch? Pages it has finished are still delivered and charged.' ) ) ); }
		row.appendChild( msg );
		c.appendChild( row );
		return c;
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

	var STATUS = { queued: 'Waiting in queue', running: 'In progress', pending: 'Ready for review', applied: 'Applied', reverted: 'Reverted', failed: 'Failed', skipped: 'Skipped', rejected: 'Rejected', outdated: 'Out of date', replaced: 'Replaced', cancelled: 'Cancelled' };
	var uid = 0;
	var review = { status: 'pending', page: 1 };

	function reviewTab() {
		rootEl.textContent = '';
		var c = card( __( 'Review queue' ), __( 'Check what the AI suggests. Edit any text before applying. Applied changes can be reverted.' ) );
		rootEl.appendChild( c );
		var sel = h( 'select', { 'class': 'seo-input seo-input--short', 'aria-label': __( 'Show' ), onChange: function () { review.status = sel.value; review.page = 1; loadList(); } } );
		[ [ 'pending', 'Ready for review' ], [ 'applied', 'Applied' ], [ 'queued', 'Waiting in queue' ], [ 'failed', 'Failed, skipped, rejected or cancelled' ], [ 'all', 'All' ] ].forEach( function ( o ) {
			var opt = h( 'option', { value: o[ 0 ], text: __( o[ 1 ] ) } );
			if ( o[ 0 ] === review.status ) { opt.selected = true; }
			sel.appendChild( opt );
		} );
		c.appendChild( h( 'div', { 'class': 'seo-ai-row' }, sel ) );
		var listEl = h( 'div', { 'class': 'seo-ai-queue' } );
		var pager = h( 'div', { 'class': 'seo-pager' } );
		c.appendChild( listEl );
		c.appendChild( pager );

		function loadList() {
			listEl.textContent = __( 'Loading…' );
			api( 'ai/proposals?status=' + encodeURIComponent( review.status ) + '&page=' + review.page ).then( function ( d ) {
				listEl.textContent = '';
				if ( ! d.items.length ) {
					listEl.appendChild( note( review.status === 'pending' ? __( 'Nothing to review. Start a search for pages on the Dashboard, or open the Content screen and ask for SEO suggestions there.' ) : __( 'Nothing with this status.' ), 'empty' ) );
				}
				d.items.forEach( function ( p ) { listEl.appendChild( proposalCard( p ) ); } );
				pager.textContent = '';
				if ( d.pages > 1 ) {
					pager.appendChild( btn( __( 'Previous' ), 'seo-button--secondary', function () { review.page = Math.max( 1, review.page - 1 ); loadList(); } ) );
					pager.appendChild( h( 'span', { text: fmt( 'Page %d of %d, %d in total', review.page, d.pages, d.total ) } ) );
					pager.appendChild( btn( __( 'Next' ), 'seo-button--secondary', function () { review.page = Math.min( d.pages, review.page + 1 ); loadList(); } ) );
				}
			} ).catch( function ( e ) { listEl.textContent = ''; listEl.appendChild( note( e.message, 'error' ) ); } );
		}
		loadList();
	}

	function scoreLine( score ) {
		var miss = score.checks.filter( function ( c ) { return ! c.ok; } ).map( function ( c ) { return c.label; } );
		return h( 'div', { 'class': 'seo-ai-old', text: fmt( __( '%d of %d text checks passed' ), score.passed, score.total ) + ( miss.length ? '. ' + __( 'Not passed:' ) + ' ' + miss.join( ', ' ) : '' ) } );
	}

	/** The search result as it is now beside the suggested one. Null when neither the title nor the description is up for review. */
	function proofView( p ) {
		var KEYS = { 'meta:title': 't', 'meta:metadesc': 'd' }, items = {};
		( p.items || [] ).forEach( function ( it ) { if ( KEYS[ it.key ] && it.status === 'pending' ) { items[ it.key ] = it; } } );
		if ( ! Object.keys( items ).length ) { return null; }
		/* A title may end in template parts such as the site name. The server sent them filled in for the suggestion; the same end is used for your edit. */
		function shown( it, value ) {
			var at = it.new.indexOf( '%%' );
			if ( at < 0 || ! it.preview || it.preview.indexOf( it.new.slice( 0, at ) ) !== 0 ) { return value === it.new && it.preview ? it.preview : value; }
			var end = it.new.slice( at );
			return value.slice( -end.length ) === end ? value.slice( 0, -end.length ) + it.preview.slice( at ) : value;
		}
		var NONE = { t: __( 'No SEO title set' ), d: __( 'No meta description set' ) };
		var parts = {};
		function side( tag, value ) {
			var el = h( 'div', { 'class': 'seo-ai-proof__side' }, h( 'p', { 'class': 'seo-ai-proof__tag', text: tag } ), h( 'div', { 'class': 'seo-ai-proof__url', text: ( p.url || '' ).replace( /^https?:\/\//, '' ) } ) );
			Object.keys( KEYS ).forEach( function ( k ) {
				if ( items[ k ] ) { el.appendChild( value( items[ k ], KEYS[ k ] ) ); }
			} );
			return el;
		}
		var el = h( 'div', { 'class': 'seo-ai-proof' },
			side( __( 'Search result now' ), function ( it, k ) { return h( 'div', { 'class': 'seo-ai-proof__' + k + ( it.old ? '' : ' is-none' ), text: it.old ? shown( it, it.old ) : NONE[ k ] } ); } ),
			side( __( 'Suggested' ), function ( it, k ) { parts[ it.key ] = h( 'div', { 'class': 'seo-ai-proof__' + k + ' is-ai', text: shown( it, it.new ) } ); return parts[ it.key ]; } ) );
		return {
			el: el,
			has: function ( key ) { return !! items[ key ]; },
			set: function ( it, value, ai ) {
				var opt = ( it.options || [] ).filter( function ( o ) { return o.new === value && o.preview; } )[ 0 ];
				parts[ it.key ].textContent = opt ? opt.preview : shown( it, value );
				parts[ it.key ].classList.toggle( 'is-ai', ai );
			}
		};
	}

	function proposalCard( p ) {
		var wrap = h( 'article', { 'class': 'seo-ai-prop' } );
		function draw( p ) {
			wrap.textContent = '';
			wrap.appendChild( h( 'div', { 'class': 'seo-ai-prop__head' },
				h( 'div', null, h( 'a', { 'class': 'seo-ai-prop__title', href: p.edit || p.url || '#', text: p.title } ), p.type ? h( 'span', { 'class': 'seo-ai-prop__kind', text: p.type } ) : null ),
				p.status === 'pending' ? null : h( 'span', { 'class': 'seo-pill ' + ( p.status === 'applied' ? 'seo-pill--on' : ( p.status === 'failed' ? 'seo-pill--bad' : 'seo-pill--off' ) ), text: __( STATUS[ p.status ] || p.status ) } ) ) );
			if ( p.rationale ) { wrap.appendChild( h( 'p', { 'class': 'seo-ai-prop__why', text: __( 'Why: ' ) + p.rationale } ) ); }
			if ( p.note ) { wrap.appendChild( h( 'p', { 'class': 'seo-ai-prop__meta', text: p.note } ) ); }

			var fields = [], proof = proofView( p );
			if ( proof ) { wrap.appendChild( proof.el ); }
			( p.items || [] ).forEach( function ( it ) {
				var pending = it.status === 'pending';
				var long = it.key === 'post:post_content' || it.new.length > 90;
				var id = 'seo-ai-f' + ( ++uid );
				var inProof = proof && proof.has( it.key );
				var input = long ? h( 'textarea', { id: id, 'class': pending ? 'is-ai' : '', rows: it.key === 'post:post_content' ? 8 : 3, disabled: ! pending, value: it.new } ) : h( 'input', { id: id, 'class': pending ? 'is-ai' : '', type: 'text', disabled: ! pending, value: it.new } );
				var cb = h( 'input', { type: 'checkbox', 'aria-label': fmt( 'Apply: %s', it.label ), checked: pending && ! /^(post|faq):/.test( it.key ), disabled: ! pending, onChange: count } );
				/* Blue while it is still the suggestion of the AI, ink once it is your text. */
				var changed = function () {
					var ai = input.value === it.new || ( it.options || [] ).some( function ( o ) { return o.new === input.value; } );
					input.classList.toggle( 'is-ai', ai );
					if ( inProof ) { proof.set( it, input.value, ai ); }
				};
				input.addEventListener( 'input', changed );
				if ( pending ) { fields.push( { key: it.key, cb: cb, input: input, item: it } ); }
				wrap.appendChild( h( 'div', { 'class': 'seo-ai-item' }, cb, h( 'div', null,
					h( 'label', { 'class': 'seo-ai-item__label', 'for': id, text: it.label } ),
					inProof ? null : ( it.old ? h( 'div', { 'class': 'seo-ai-old' }, __( 'Now: ' ), it.key === 'post:post_content' ? fmt( '%d characters', it.old.length ) : it.old ) : h( 'div', { 'class': 'seo-ai-old', text: __( 'Now: (empty)' ) } ) ),
					input,
					it.preview && ! inProof ? h( 'div', { 'class': 'seo-ai-old', text: __( 'In search results: ' ) + it.preview } ) : null,
					it.score ? scoreLine( it.score ) : null,
					pending && it.options && it.options.length > 1 ? h( 'div', { 'class': 'seo-ai-opts' }, h( 'span', { 'class': 'seo-ai-old', text: __( 'Other options: ' ) } ), it.options.map( function ( o ) { return h( 'button', { type: 'button', 'class': 'button-link', text: o.new, onClick: function () { input.value = o.new; changed(); } } ); } ) ) : null,
					( it.warn || [] ).map( function ( w ) { return h( 'span', { 'class': 'seo-ai-warn', text: __( WARN[ w ] || w ) } ); } ),
					( it.claims || [] ).map( function ( c ) { return h( 'div', { 'class': 'seo-ai-warn', text: c.text } ); } ),
					it.held ? h( 'div', { 'class': 'seo-ai-warn', text: it.held.text } ) : null,
					pending ? null : h( 'div', { 'class': it.status === 'applied' ? 'seo-ai-done' : 'seo-ai-old', text: __( STATE_LABEL[ it.status ] || it.status ) } )
				) ) );
			} );

			( p.checks || [] ).forEach( function ( c ) {
				if ( c.level !== 'ok' ) { wrap.appendChild( note( c.text, c.level === 'error' ? 'error' : '' ) ); }
			} );
			var tech = [ [ __( 'Suggested' ), ( p.created_at || '-' ) + ' UTC' ] ];
			if ( p.model ) { tech.push( [ __( 'Model' ), p.model ] ); }
			if ( p.tokens ) { tech.push( [ __( 'Tokens' ), p.tokens ] ); }
			if ( p.meta && p.meta.prompt ) {
				var ev = p.meta.evidence || {};
				tech.push( [ __( 'Inspection: prompt' ), p.meta.prompt ] );
				if ( ev.words !== undefined ) { tech.push( [ __( 'Words read' ), ev.words ] ); }
				tech.push( [ __( 'Cost' ), p.meta.cost !== null && p.meta.cost !== undefined ? '$' + Number( p.meta.cost ).toFixed( 4 ) : __( 'cost not known' ) ] );
			}
			wrap.appendChild( h( 'details', null, h( 'summary', { text: __( 'How this was made' ) } ), facts( tech ) ) );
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
			var hasPending = fields.length > 0, applyBtn = null;
			function count() {
				var n = fields.filter( function ( f ) { return f.cb.checked; } ).length;
				if ( ! applyBtn ) { return; }
				applyBtn.textContent = n === 1 ? __( 'Apply 1 change' ) : ( n ? fmt( 'Apply %d changes', n ) : __( 'Apply selected' ) );
				applyBtn.disabled = ! n;
			}
			var staleKeys = ( p.items || [] ).filter( function ( i ) { return i.status === 'stale'; } ).map( function ( i ) { return i.key; } );
			var hasStale = staleKeys.length > 0;
			if ( hasPending ) {
				applyBtn = btn( __( 'Apply selected' ), 'seo-button--primary', function () {
					var keys = [], edits = {};
					fields.forEach( function ( f ) {
						if ( f.cb.checked ) {
							keys.push( f.key );
							if ( f.input.value !== f.item.new ) { edits[ f.key ] = f.input.value; }
						}
					} );
					if ( ! keys.length ) { statusEl( msg, __( 'Tick at least one item.' ), 'error' ); return; }
					post( 'ai/proposals/' + p.id + '/apply', { keys: keys, edits: edits } );
				} );
				actions.appendChild( applyBtn );
				count();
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
			if ( [ 'failed', 'skipped', 'rejected', 'outdated', 'replaced', 'cancelled' ].indexOf( p.status ) !== -1 && cfg.manage ) {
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
		var seed = h( 'input', { type: 'text', 'class': 'seo-input', placeholder: __( 'Topic or keyword, e.g. leather wallets' ), 'aria-label': __( 'Topic or keyword, e.g. leather wallets' ) } );
		var lang = h( 'input', { type: 'text', 'class': 'seo-input seo-input--short', placeholder: __( 'Language (optional)' ), 'aria-label': __( 'Language (optional)' ) } );
		var country = h( 'input', { type: 'text', 'class': 'seo-input seo-input--short', placeholder: __( 'Country (optional)' ), 'aria-label': __( 'Country (optional)' ) } );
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
		var ck = h( 'input', { type: 'text', 'class': 'seo-input', placeholder: __( 'Target keyword' ), 'aria-label': __( 'Target keyword' ) } );
		var urls = h( 'textarea', { 'class': 'seo-input', rows: 3, placeholder: __( 'Competitor URLs, one per line (leave empty to let the AI find them)' ), 'aria-label': __( 'Competitor URLs, one per line (leave empty to let the AI find them)' ) } );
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
		return h( 'div', { 'class': 'seo-table-wrap' }, h( 'table', { 'class': 'seo-ai-table' + ( head.length > 3 ? ' is-wide' : '' ) },
			h( 'thead', null, h( 'tr', null, head.map( function ( t ) { return h( 'th', { text: t } ); } ) ) ),
			h( 'tbody', null, rows.map( function ( r ) { return h( 'tr', null, r.map( function ( c ) { return h( 'td', { text: String( c ) } ); } ) ); } ) )
		) );
	}
	function section( out, title, node ) {
		out.appendChild( h( 'h3', { 'class': 'seo-ai__h3', text: title } ) );
		out.appendChild( node );
	}

	function renderKeywords( out, r ) {
		if ( r.metrics ) { out.appendChild( note( r.metrics, 'info' ) ); }
		if ( ! r.web_search ) { out.appendChild( note( __( 'Web search was off, so there are no recent developments with sources.' ), 'info' ) ); }
		if ( r.notes ) { out.appendChild( note( r.notes, 'info' ) ); }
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
		if ( r.summary ) { out.appendChild( note( r.summary, 'info' ) ); }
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
		var c = card( __( 'Activity log' ), __( 'The last 60 AI requests, each attempt on its own. Kept for 400 days.' ) );
		rootEl.appendChild( c );
		api( 'ai/log' ).then( function ( d ) {
			if ( ! d.items.length ) { c.appendChild( note( __( 'No requests yet. Each question to the AI is listed here with its model, tokens and result.' ), 'empty' ) ); return; }
			c.appendChild( table( [ __( 'Time (UTC)' ), __( 'Type' ), __( 'Page' ), __( 'Model' ), __( 'Tokens' ), __( 'Cost' ), __( 'Result' ) ],
				d.items.map( function ( r ) {
					var state = { open: __( 'Waiting for the answer' ), unsure: __( 'Outcome unknown, highest amount counted' ), free: __( 'Not charged' ) }[ r.state ];
					var cost = r.cost === null || r.cost === undefined ? ( Number( r.tokens_in ) + Number( r.tokens_out ) ? __( 'not known' ) : '' ) : ( r.state === 'open' || r.state === 'unsure' ? fmt( 'up to %s', usd( r.cost, 4 ) ) : usd( r.cost, 4 ) );
					return [ r.created_at, r.kind + ( r.mode && r.mode !== 'manual' ? ' (' + r.mode + ')' : '' ), r.post_title || '', r.model || '', ( Number( r.tokens_in ) + Number( r.tokens_out ) ) + ( Number( r.searches ) ? ' + ' + fmt( '%d searches', Number( r.searches ) ) : '' ), cost, Number( r.ok ) ? 'OK' : [ state, r.error ].filter( Boolean ).join( ': ' ) ];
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
		form.addEventListener( 'input', function () { statusEl( msg, __( 'Not saved yet' ) ); } );

		/* Mark the section in view in the list beside the form. */
		var toc = document.querySelectorAll( '.seo-ai-toc a' );
		function mark() {
			var at = toc[ 0 ];
			Array.prototype.forEach.call( toc, function ( l ) {
				var sect = document.getElementById( l.getAttribute( 'href' ).slice( 1 ) );
				if ( sect && sect.getBoundingClientRect().top < window.innerHeight / 3 ) { at = l; }
			} );
			if ( window.innerHeight + window.pageYOffset >= document.documentElement.scrollHeight - 4 ) { at = toc[ toc.length - 1 ]; }
			Array.prototype.forEach.call( toc, function ( l ) {
				if ( l === at ) { l.setAttribute( 'aria-current', 'true' ); } else { l.removeAttribute( 'aria-current' ); }
			} );
		}
		if ( toc.length ) { window.addEventListener( 'scroll', mark, { passive: true } ); mark(); }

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

	window.seoSuiteAIUI = { h: h, btn: btn, note: note, card: card, list: list, busy: busy, fmt: fmt, __: __, cfg: cfg, rootEl: rootEl, askCost: askCost, costText: costText };

	/* Boot --------------------------------------------------------------------- */

	/* On a phone the sections are one line that scrolls: bring the open one into view. */
	var here = document.querySelector( '.seo-nav__link.is-active' );
	var bar = here ? here.closest( '.seo-nav' ) : null;
	if ( bar && bar.scrollWidth > bar.clientWidth ) { bar.scrollLeft = here.getBoundingClientRect().left - bar.getBoundingClientRect().left - 12; }

	/* The master switch above the settings: off stops every AI request and all AI background work. */
	var master = document.querySelector( '[data-ai-master]' );
	if ( master ) {
		master.addEventListener( 'click', function () {
			var on = master.getAttribute( 'data-ai-master' ) === 'off';
			var why = document.querySelector( '[data-ai-master-why]' );
			var st = document.querySelector( '[data-ai-master-status]' );
			if ( on && ! window.confirm( __( 'Switch the AI Agent off for everyone on this site? No AI request is sent and no AI background work runs until it is switched on again. A request that was already sent cannot be taken back and is still charged.' ) ) ) { return; }
			busy( master, true );
			api( 'ai/stop', 'POST', { on: on, reason: why ? why.value : '' } ).then( function () {
				statusEl( st, on ? __( 'Switched off' ) : __( 'Switched on' ), 'ok' );
				window.setTimeout( function () { window.location.reload(); }, 500 );
			} ).catch( function ( err ) { statusEl( st, err.message, 'error' ); busy( master, false ); } );
		} );
	}

	var settingsForm = document.querySelector( '[data-ai-settings]' );
	if ( settingsForm ) {
		settingsTab( settingsForm );
	} else if ( rootEl ) {
		var tab = cfg.tab || 'dashboard';
		if ( tab === 'insights' || ( cfg.ownTabs || [] ).indexOf( tab ) !== -1 ) { return; } else if ( tab === 'review' ) { reviewTab(); } else if ( tab === 'research' ) { researchTab(); } else if ( tab === 'log' ) { logTab(); } else { dashboard(); }
	}
}() );
