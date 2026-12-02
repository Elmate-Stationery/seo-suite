/* global seoSuiteAIImage */
/**
 * AI image texts: review box on the image edit screen, and the "Suggest SEO texts" button in the media window.
 * Every text is saved only when a person accepts it.
 */
( function () {
	'use strict';

	var cfg = window.seoSuiteAIImage;
	if ( ! cfg ) { return; }
	var __ = ( window.wp && wp.i18n ) ? function ( s ) { return wp.i18n.__( s, 'seo-suite' ); } : function ( s ) { return s; };
	var sprintf = ( window.wp && wp.i18n ) ? wp.i18n.sprintf : function ( s ) { return s; };

	/* With plain permalinks the base already has "?rest_route=", so the path's own query starts with "&". */
	function restJoin( base, path ) { return base.indexOf( '?' ) !== -1 ? base + path.replace( '?', '&' ) : base + path; }

	function call( path, method, data ) {
		var opts = { method: method || 'GET', credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce } };
		if ( data ) {
			opts.headers[ 'Content-Type' ] = 'application/json';
			opts.body = JSON.stringify( data );
		}
		return fetch( restJoin( cfg.restUrl, path ), opts ).then( function ( res ) {
			return res.json().then( function ( d ) {
				if ( ! res.ok ) { throw new Error( ( d && d.message ) || __( 'Something went wrong. Please try again.' ) ); }
				return d;
			} );
		} );
	}

	function el( tag, attrs, text ) {
		var n = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			if ( 'class' === k ) { n.className = attrs[ k ]; } else { n.setAttribute( k, attrs[ k ] ); }
		} );
		if ( undefined !== text && null !== text ) { n.textContent = text; }
		return n;
	}

	/* The page's own fields, so a later "Update" keeps the accepted texts instead of writing the old ones back. */
	function pageField( key ) {
		if ( 'post:post_title' === key ) { return document.getElementById( 'title' ); }
		if ( 'post:post_excerpt' === key ) { return document.getElementById( 'attachment_caption' ); }
		if ( 'post:post_content' === key ) { return document.getElementById( 'attachment_content' ); }
		if ( 0 === key.indexOf( 'alt:' ) ) { return document.getElementById( 'attachment_alt' ); }
		return null;
	}
	function setPageField( key, value ) {
		var f = pageField( key );
		if ( f ) {
			f.value = value;
			f.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		}
	}

	/* Review box (image edit screen) --------------------------------------- */

	var box = document.querySelector( '[data-seo-ai-image]' );
	if ( box && cfg.id ) {
		var id = cfg.id;
		var btnSuggest = box.querySelector( '[data-img-suggest]' );
		var btnAgain = box.querySelector( '[data-img-again]' );
		var spin = box.querySelector( '[data-img-spin]' );
		var msg = box.querySelector( '[data-img-msg]' );
		var out = box.querySelector( '[data-img-out]' );
		var state = null;
		var busy = false;

		var say = function ( text, kind ) {
			msg.textContent = text || '';
			msg.classList.remove( 'is-error', 'is-ok' );
			if ( kind ) { msg.classList.add( 'is-' + kind ); }
		};
		var working = function ( on ) {
			busy = on;
			spin.classList.toggle( 'is-active', on );
			box.querySelectorAll( 'button' ).forEach( function ( b ) { b.disabled = on; } );
		};
		var fail = function ( e ) { working( false ); say( e.message, 'error' ); };

		var load = function () {
			return call( 'ai/images/' + id ).then( function ( s ) { state = s; draw(); return s; } );
		};

		var suggest = function ( again ) {
			if ( busy ) { return; }
			if ( again && ! window.confirm( __( 'This sends a new paid request to the AI provider, even though an answer for this image is kept. Continue?' ) ) ) { return; }
			working( true );
			say( __( 'Looking at the image…' ) );
			call( 'ai/images/' + id + '/suggest', 'POST', { again: !! again } ).then( function ( s ) {
				working( false );
				state = s;
				draw();
				if ( s.nothing ) {
					say( __( 'The kept answer matches the texts this image already has. Nothing to review.' ), 'ok' );
				} else if ( s.cached ) {
					say( __( 'Shown from the answer kept for this image. No new request was sent.' ), 'ok' );
				} else if ( s.proposal && 'queued' === s.proposal.status ) {
					say( __( 'The AI Agent is busy with another task. This image waits in the queue; check back in a minute.' ) );
				} else {
					say( '' );
				}
			} ).catch( fail );
		};

		var act = function ( path, data, after ) {
			if ( busy || ! state || ! state.proposal ) { return; }
			working( true );
			call( 'ai/proposals/' + state.proposal.id + '/' + path, 'POST', data ).then( function ( d ) {
				working( false );
				if ( after ) { after( d ); }
				return load();
			} ).catch( fail );
		};

		/* Accept: only the given keys, with the person's edits. */
		var accept = function ( keys, force ) {
			var edits = {};
			keys.forEach( function ( k ) {
				var t = out.querySelector( 'textarea[data-key="' + k + '"]' );
				if ( t ) { edits[ k ] = t.value; }
			} );
			act( 'apply', { keys: keys, edits: edits, force: !! force }, function ( d ) {
				var saved = 0, stale = 0;
				( d.result && d.result.items || [] ).forEach( function ( it ) {
					if ( -1 === keys.indexOf( it.key ) ) { return; }
					if ( 'applied' === it.status ) { saved++; setPageField( it.key, it.new ); }
					if ( 'stale' === it.status ) { stale++; }
				} );
				if ( stale ) {
					say( __( 'Some texts changed after the AI made its suggestion. Check them and use "Accept anyway" if you still want the suggestion.' ), 'error' );
				} else {
					/* translators: %d: number of texts */
					say( sprintf( __( 'Saved %d text(s) to the image.' ), saved ), 'ok' );
				}
			} );
		};

		var reject = function ( keys ) {
			act( 'reject', { keys: keys }, function () { say( __( 'Suggestion rejected. The image texts were not changed.' ), 'ok' ); } );
		};

		var takeBack = function () {
			var before = ( state.proposal.items || [] ).filter( function ( it ) { return 'applied' === it.status; } );
			act( 'revert', {}, function () {
				before.forEach( function ( it ) { setPageField( it.key, it.old ); } );
				say( __( 'The earlier texts are back.' ), 'ok' );
			} );
		};

		var count = function ( t, max, n ) {
			var len = t.value.length;
			/* translators: 1: characters used, 2: limit */
			n.textContent = sprintf( __( '%1$d / %2$d characters' ), len, max );
			n.classList.toggle( 'seo-ai-warn', len > max );
		};

		var item = function ( it, canAccept ) {
			var wrap = el( 'div', { 'class': 'seo-ai-item' } );
			wrap.appendChild( el( 'div', { 'class': 'seo-ai-item__label' }, it.label ) );
			var old = el( 'p', { 'class': 'seo-ai-old' } );
			old.appendChild( el( 'strong', {}, __( 'Now:' ) + ' ' ) );
			old.appendChild( document.createTextNode( '' === it.old ? __( '(empty)' ) : it.old ) );
			wrap.appendChild( old );

			var open = 'pending' === it.status || 'stale' === it.status;
			if ( ! open ) {
				var done = { applied: __( 'Accepted and saved.' ), rejected: __( 'Rejected.' ), failed: __( 'Could not be saved.' ), reverted: __( 'Taken back.' ) };
				var p = el( 'p', { 'class': 'seo-ai-done' } );
				p.appendChild( el( 'strong', {}, __( 'Suggested:' ) + ' ' ) );
				p.appendChild( document.createTextNode( it.new + ' — ' + ( done[ it.status ] || it.status ) ) );
				wrap.appendChild( p );
				return wrap;
			}

			var lbl = sprintf( /* translators: %s: field name */ __( 'Suggested %s' ), it.label.toLowerCase() );
			var t = el( 'textarea', { rows: 'description' === it.field ? '4' : '2', 'data-key': it.key, 'aria-label': lbl } );
			t.value = it.new;
			if ( ! canAccept ) { t.readOnly = true; }
			wrap.appendChild( t );
			var n = el( 'p', { 'class': 'description' } );
			if ( it.max ) {
				count( t, it.max, n );
				t.addEventListener( 'input', function () { count( t, it.max, n ); } );
			}
			wrap.appendChild( n );
			if ( 'stale' === it.status ) {
				wrap.appendChild( el( 'p', { 'class': 'seo-ai-warn' }, __( 'This text was changed after the AI made its suggestion. Accepting replaces the current text.' ) ) );
			}
			if ( canAccept ) {
				var row = el( 'p', { 'class': 'seo-ai-actions' } );
				var a = el( 'button', { type: 'button', 'class': 'button button-primary' }, 'stale' === it.status ? __( 'Accept anyway' ) : __( 'Accept' ) );
				a.addEventListener( 'click', function () { accept( [ it.key ], 'stale' === it.status ); } );
				var r = el( 'button', { type: 'button', 'class': 'button' }, __( 'Reject' ) );
				r.addEventListener( 'click', function () { reject( [ it.key ] ); } );
				row.appendChild( a );
				row.appendChild( document.createTextNode( ' ' ) );
				row.appendChild( r );
				wrap.appendChild( row );
			}
			return wrap;
		};

		var note = function ( text, kind ) {
			out.appendChild( el( 'p', { 'class': 'seo-ai-note' + ( kind ? ' seo-ai-note--' + kind : '' ) }, text ) );
		};

		var draw = function () {
			var s = state;
			out.textContent = '';
			btnAgain.hidden = true;
			btnSuggest.hidden = false;
			if ( ! s.on ) { btnSuggest.hidden = true; note( __( 'The AI Agent is switched off.' ) ); return; }
			if ( ! s.feature ) { btnSuggest.hidden = true; note( __( 'AI image texts are switched off.' ) ); return; }
			if ( ! s.configured ) { btnSuggest.hidden = true; note( __( 'Connect an AI provider first.' ) ); return; }
			if ( ! s.vision && ! s.cache ) {
				btnSuggest.hidden = true;
				note( __( 'The chosen AI provider cannot look at images. Choose a provider and model that can read images under AI Agent > Settings.' ), 'error' );
				return;
			}

			var p = s.proposal;
			if ( s.cache && s.vision ) { btnAgain.hidden = false; }
			if ( ! p ) {
				note( s.cache ? __( 'The AI has seen this image before. "Suggest texts" shows that answer again for free.' ) : __( 'No suggestions yet. "Suggest texts" sends one request to your AI provider.' ) );
				return;
			}

			if ( 'queued' === p.status || 'running' === p.status ) {
				note( __( 'This image is waiting in the AI Agent queue. "Suggest texts" takes its turn now when the agent is free.' ) );
				if ( cfg.queue ) {
					var q = el( 'p' );
					q.appendChild( el( 'a', { href: cfg.queue }, __( 'Open the AI Agent dashboard' ) ) );
					out.appendChild( q );
				}
				return;
			}

			var items = p.items || [];
			var open = items.filter( function ( it ) { return 'pending' === it.status || 'stale' === it.status; } );
			var canAccept = !! s.review;

			if ( open.length ) {
				btnSuggest.hidden = true;
				var head = el( 'p' );
				head.appendChild( el( 'strong', {}, __( 'Suggestions' ) ) );
				if ( p.model ) { head.appendChild( document.createTextNode( ' · ' + p.model ) ); }
				out.appendChild( head );
				if ( p.rationale ) { out.appendChild( el( 'p', { 'class': 'description' }, p.rationale ) ); }
				if ( ! canAccept ) {
					note( __( 'A reviewer accepts or rejects these suggestions.' ) );
				}
				if ( 'outdated' === p.status ) {
					note( __( 'The image file changed after this suggestion was made. Ask the AI again for texts that match the new file.' ), 'error' );
				}
			}

			items.forEach( function ( it ) { out.appendChild( item( it, canAccept ) ); } );

			if ( open.length && canAccept ) {
				var pend = open.filter( function ( it ) { return 'pending' === it.status; } ).map( function ( it ) { return it.key; } );
				var all = el( 'p', { 'class': 'seo-ai-actions' } );
				if ( pend.length > 1 ) {
					var aa = el( 'button', { type: 'button', 'class': 'button button-primary' }, __( 'Accept all' ) );
					aa.addEventListener( 'click', function () { accept( pend, false ); } );
					all.appendChild( aa );
					all.appendChild( document.createTextNode( ' ' ) );
				}
				var ra = el( 'button', { type: 'button', 'class': 'button' }, __( 'Reject all' ) );
				ra.addEventListener( 'click', function () { reject( open.map( function ( it ) { return it.key; } ) ); } );
				all.appendChild( ra );
				out.appendChild( all );
			}

			if ( 'applied' === p.status && canAccept ) {
				var tb = el( 'p', { 'class': 'seo-ai-actions' } );
				var b = el( 'button', { type: 'button', 'class': 'button' }, __( 'Take back' ) );
				b.addEventListener( 'click', takeBack );
				tb.appendChild( b );
				out.appendChild( tb );
			}
			if ( ! open.length && p.note && -1 !== [ 'failed', 'skipped', 'cancelled' ].indexOf( p.status ) ) {
				note( p.note, 'error' );
			}
		};

		btnSuggest.addEventListener( 'click', function () { suggest( false ); } );
		btnAgain.addEventListener( 'click', function () { suggest( true ); } );
		load().catch( function ( e ) { say( e.message, 'error' ); } );
	}

	/* Media window button -------------------------------------------------- */

	document.addEventListener( 'click', function ( ev ) {
		var b = ev.target.closest && ev.target.closest( '[data-img-modal-ask]' );
		if ( ! b ) { return; }
		var wrap = b.closest( '[data-seo-ai-image-modal]' );
		var out = wrap && wrap.querySelector( '[data-img-modal-msg]' );
		var mid = wrap ? parseInt( wrap.getAttribute( 'data-seo-ai-image-modal' ), 10 ) : 0;
		if ( ! mid || b.disabled ) { return; }
		ev.preventDefault();
		b.disabled = true;
		out.textContent = __( 'Looking at the image…' );
		call( 'ai/images/' + mid + '/suggest', 'POST', { again: false } ).then( function ( s ) {
			b.disabled = false;
			var n = s.proposal ? ( s.proposal.items || [] ).filter( function ( it ) { return 'pending' === it.status || 'stale' === it.status; } ).length : 0;
			if ( s.nothing ) {
				out.textContent = __( 'The texts already match the AI answer.' );
			} else if ( s.proposal && 'queued' === s.proposal.status ) {
				out.textContent = __( 'Waiting in the AI queue. Check back in a minute.' );
			} else if ( n ) {
				/* translators: %d: number of suggestions */
				out.textContent = sprintf( __( '%d suggestion(s) ready. Open "Review suggestions" to accept or reject them.' ), n );
			} else {
				out.textContent = s.proposal && s.proposal.note ? s.proposal.note : __( 'No new suggestions for this image.' );
			}
		} ).catch( function ( e ) {
			b.disabled = false;
			out.textContent = e.message;
		} );
	} );
}() );
