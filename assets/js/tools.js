/* Tools: indexing, importers and file editor. */
( function () {
	'use strict';

	var api = window.seoSuiteApi;
	if ( ! api ) {
		return;
	}
	var i18n = window.wp && wp.i18n ? wp.i18n : { __: function ( s ) { return s; } };
	var __ = function ( s ) { return i18n.__( s, 'seo-suite' ); };
	var esc = function ( s ) { return String( s == null ? '' : s ).replace( /[&<>"']/g, function ( c ) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ]; } ); };

	/* Indexing ------------------------------------------------------------- */

	var idx = document.querySelector( '[data-seo-indexing]' );
	if ( idx ) {
		var statusEl = idx.querySelector( '[data-status]' );
		var bar = idx.querySelector( '[data-bar]' );
		var btn = idx.querySelector( '[data-start]' );

		var refresh = function () {
			api( 'index/status' ).then( function ( d ) {
				statusEl.innerHTML = '<li>' + __( 'Content' ) + ': ' + d.posts.indexed + ' / ' + d.posts.total + '</li><li>' + __( 'Terms' ) + ': ' + d.terms.indexed + ' / ' + d.terms.total + '</li>';
			} );
		};
		refresh();

		var run = function ( type, offset ) {
			return api( 'index/run', 'POST', { type: type, offset: offset } ).then( function ( d ) {
				var pct = d.total ? Math.min( 100, Math.round( ( d.next / d.total ) * 100 ) ) : 100;
				bar.style.width = pct + '%';
				bar.parentNode.setAttribute( 'aria-valuenow', pct );
				idx.querySelector( '[data-label]' ).textContent = ( type === 'posts' ? __( 'Indexing content' ) : __( 'Indexing terms' ) ) + ' ' + pct + '%';
				return d.done ? d : run( type, d.next );
			} );
		};

		btn.addEventListener( 'click', function () {
			btn.disabled = true;
			bar.style.width = '0';
			run( 'posts', 0 ).then( function () { return run( 'terms', 0 ); } ).then( function () {
				idx.querySelector( '[data-label]' ).textContent = __( 'Done.' );
				btn.disabled = false;
				refresh();
			} ).catch( function ( e ) {
				idx.querySelector( '[data-label]' ).textContent = e.message;
				btn.disabled = false;
			} );
		} );
	}

	/* Importers ------------------------------------------------------------ */

	var imp = document.querySelector( '[data-seo-importers]' );
	if ( imp ) {
		api( 'importers' ).then( function ( d ) {
			imp.innerHTML = Object.keys( d ).map( function ( slug ) {
				var s = d[ slug ];
				var none = ! s.posts && ! s.redirects;
				return '<div class="seo-integration" data-source="' + esc( slug ) + '"><div class="seo-integration__head"><h3 class="seo-integration__name">' + esc( s.label ) + '</h3><span class="seo-pill ' + ( none ? 'seo-pill--off' : 'seo-pill--on' ) + '">' + ( none ? __( 'No data found' ) : s.posts + ' ' + __( 'items' ) ) + '</span></div>'
					+ '<p class="seo-integration__desc">' + __( 'Imports titles, descriptions, keyphrases, robots, canonical and social data.' ) + '</p>'
					+ ( s.posts ? '<label class="seo-inline"><input type="checkbox" data-overwrite> ' + __( 'Overwrite existing SEO Suite data' ) + '</label><p><button type="button" class="seo-button seo-button--primary" data-import>' + __( 'Import' ) + '</button> <span class="seo-form__status" data-msg role="status"></span></p>' : '' )
					+ ( s.redirects ? '<p><button type="button" class="seo-button seo-button--secondary" data-import-redirects>' + __( 'Import' ) + ' ' + s.redirects + ' ' + __( 'redirects' ) + '</button> <span class="seo-form__status" data-msg2 role="status"></span></p>' : '' )
					+ '</div>';
			} ).join( '' );
		} );

		imp.addEventListener( 'click', function ( e ) {
			var card = e.target.closest( '[data-source]' );
			if ( ! card ) {
				return;
			}
			var source = card.getAttribute( 'data-source' );
			if ( e.target.closest( '[data-import]' ) ) {
				var msg = card.querySelector( '[data-msg]' );
				var overwrite = card.querySelector( '[data-overwrite]' ).checked;
				var total = 0;
				var step = function ( offset ) {
					return api( 'importers/run', 'POST', { source: source, offset: offset, overwrite: overwrite } ).then( function ( d ) {
						total += d.imported;
						msg.textContent = d.next + ' / ' + d.total;
						return d.done ? total : step( d.next );
					} );
				};
				e.target.disabled = true;
				step( 0 ).then( function ( n ) {
					msg.textContent = __( 'Imported' ) + ': ' + n;
					msg.className = 'seo-form__status is-ok';
					e.target.disabled = false;
				} ).catch( function ( err ) {
					msg.textContent = err.message;
					msg.className = 'seo-form__status is-error';
					e.target.disabled = false;
				} );
			} else if ( e.target.closest( '[data-import-redirects]' ) ) {
				var m2 = card.querySelector( '[data-msg2]' );
				api( 'importers/redirects', 'POST', {} ).then( function ( d ) {
					m2.textContent = d.created + ' ' + __( 'created' ) + ', ' + d.skipped + ' ' + __( 'skipped' );
					m2.className = 'seo-form__status is-ok';
				} ).catch( function ( err ) {
					m2.textContent = err.message;
					m2.className = 'seo-form__status is-error';
				} );
			}
		} );
	}


	/* Health check --------------------------------------------------------- */

	var health = document.querySelector( '[data-seo-health]' );
	if ( health ) {
		var hMsg = health.querySelector( '[data-msg]' );
		var hOut = health.querySelector( '[data-results]' );
		var dot = { ok: 'good', warn: 'warning', error: 'error' };

		var paint = function ( rows ) {
			hOut.innerHTML = '<div class="seo-table-wrap"><table class="seo-table"><thead><tr><th>' + __( 'Page' ) + '</th><th>' + __( 'Status' ) + '</th><th class="is-num">HTTP</th><th class="is-num">' + __( 'Time' ) + '</th><th>' + __( 'Details' ) + '</th></tr></thead><tbody>' + rows.map( function ( r ) {
				var notes = r.messages.length ? '<ul class="seo-bullets">' + r.messages.map( function ( m ) { return '<li>' + esc( m ) + '</li>'; } ).join( '' ) + '</ul>' : __( 'No problems found.' );
				var action = '';
				if ( r.id === 'robots' && r.can_static ) {
					action = '<p><button type="button" class="seo-button seo-button--secondary" data-static-robots>' + __( 'Create static robots.txt' ) + '</button></p><p class="seo-card__desc">' + __( 'A real file is served by the web server without starting WordPress, so it is instant. Later changes to crawl settings will not update it automatically.' ) + '</p>';
				}
				if ( r.id === 'robots' && r.static ) {
					action = '<p class="seo-card__desc">' + __( 'A physical robots.txt file exists and is served directly by the web server.' ) + '</p>';
				}
				if ( r.id === 'llms' && ! r.static && r.ms > 1500 ) {
					action = '<p class="seo-card__desc">' + __( 'Turn on "Write llms.txt as a static file" under Settings → llms.txt for the fastest response.' ) + '</p>';
				}
				return '<tr><td><strong>' + esc( r.label ) + '</strong><br><small><code>' + esc( r.url ) + '</code></small></td><td><span class="seo-dot seo-dot--' + dot[ r.status ] + '"></span>' + esc( r.status ) + '</td><td class="is-num">' + r.code + '</td><td class="is-num">' + r.ms + ' ms</td><td>' + notes + action + '</td></tr>';
			} ).join( '' ) + '</tbody></table></div>';
		};

		health.querySelector( '[data-run]' ).addEventListener( 'click', function ( e ) {
			e.target.disabled = true;
			hMsg.textContent = __( 'Checking… this can take up to a minute on a slow site.' );
			hMsg.className = 'seo-form__status';
			api( 'health' ).then( function ( rows ) {
				hMsg.textContent = '';
				paint( rows );
			} ).catch( function ( err ) {
				hMsg.textContent = err.message;
				hMsg.className = 'seo-form__status is-error';
			} ).then( function () { e.target.disabled = false; } );
		} );

		health.addEventListener( 'click', function ( e ) {
			if ( e.target.closest( '[data-static-robots]' ) ) {
				api( 'files/robots' ).then( function ( d ) {
					return api( 'files/robots', 'POST', { content: d.content } );
				} ).then( function () {
					hMsg.textContent = __( 'Static robots.txt created. Run the check again.' );
					hMsg.className = 'seo-form__status is-ok';
				} ).catch( function ( err ) {
					hMsg.textContent = err.message;
					hMsg.className = 'seo-form__status is-error';
				} );
			}
		} );
	}

	/* File editor ---------------------------------------------------------- */

	document.querySelectorAll( '[data-seo-file]' ).forEach( function ( box ) {
		var which = box.getAttribute( 'data-seo-file' );
		var ta = box.querySelector( 'textarea' );
		var msg = box.querySelector( '[data-msg]' );
		var note = box.querySelector( '[data-note]' );
		var save = box.querySelector( '[data-save]' );
		var reset = box.querySelector( '[data-reset]' );

		var fill = function ( d ) {
			ta.value = d.content;
			ta.disabled = ! d.allowed;
			save.disabled = ! d.allowed || ! d.writable;
			if ( reset ) {
				reset.hidden = ! d.exists;
			}
			note.textContent = ! d.allowed ? __( 'Editing is not available on this server.' ) : ( ! d.writable ? __( 'The file is not writable.' ) : ( d.virtual ? __( 'No physical file exists. This is the generated robots.txt; saving creates a real file.' ) : '' ) );
		};
		api( 'files/' + which ).then( fill ).catch( function ( e ) { note.textContent = e.message; } );

		save.addEventListener( 'click', function () {
			msg.textContent = __( 'Saving…' );
			api( 'files/' + which, 'POST', { content: ta.value } ).then( function ( d ) {
				fill( d );
				msg.textContent = __( 'Saved' );
				msg.className = 'seo-form__status is-ok';
			} ).catch( function ( e ) {
				msg.textContent = e.message;
				msg.className = 'seo-form__status is-error';
			} );
		} );
		if ( reset ) {
			reset.addEventListener( 'click', function () {
				if ( window.confirm( __( 'Delete the physical robots.txt and use the generated one?' ) ) ) {
					api( 'files/robots', 'POST', { reset: true } ).then( fill );
				}
			} );
		}
	} );
}() );
