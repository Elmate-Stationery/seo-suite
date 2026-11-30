/* Redirect manager and 404 log UI. */
( function () {
	'use strict';

	var root = document.querySelector( '[data-seo-redirects]' );
	var api = window.seoSuiteApi;
	if ( ! root || ! api ) {
		return;
	}
	var i18n = window.wp && wp.i18n ? wp.i18n : { __: function ( s ) { return s; } };
	var __ = function ( s ) { return i18n.__( s, 'seo-suite' ); };
	var esc = function ( s ) { return String( s == null ? '' : s ).replace( /[&<>"']/g, function ( c ) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ]; } ); };
	var mode = root.getAttribute( 'data-mode' );
	var defaultType = root.getAttribute( 'data-default-type' ) || '301';
	var state = { page: 1, search: '', total: 0, per: 20 };

	var TYPES = { 301: '301 Moved permanently', 302: '302 Found', 307: '307 Temporary', 308: '308 Permanent', 410: '410 Content deleted', 451: '451 Unavailable for legal reasons' };

	function typeOptions( selected ) {
		return Object.keys( TYPES ).map( function ( t ) { return '<option value="' + t + '"' + ( String( selected ) === t ? ' selected' : '' ) + '>' + esc( TYPES[ t ] ) + '</option>'; } ).join( '' );
	}

	function msg( text, kind ) {
		var el = root.querySelector( '[data-msg]' );
		if ( el ) {
			el.textContent = text || '';
			el.className = 'seo-form__status' + ( kind ? ' is-' + kind : '' );
		}
	}

	function pager( total, per ) {
		var pages = Math.max( 1, Math.ceil( total / per ) );
		return '<div class="seo-pager"><button type="button" class="seo-button seo-button--secondary" data-prev ' + ( state.page <= 1 ? 'disabled' : '' ) + '>&lsaquo;</button><span>' + state.page + ' / ' + pages + ' &middot; ' + total + '</span><button type="button" class="seo-button seo-button--secondary" data-next ' + ( state.page >= pages ? 'disabled' : '' ) + '>&rsaquo;</button></div>';
	}

	/* Redirects ------------------------------------------------------------ */

	function renderRedirects( data ) {
		state.total = data.total;
		var rows = data.rows.map( function ( r ) {
			return '<tr data-id="' + r.id + '">'
				+ '<td><input type="checkbox" data-check value="' + r.id + '" aria-label="' + __( 'Select' ) + '"></td>'
				+ '<td><code>' + esc( r.origin ) + '</code></td>'
				+ '<td>' + ( r.target ? '<code>' + esc( r.target ) + '</code>' : '&ndash;' ) + '</td>'
				+ '<td>' + esc( r.type ) + '</td><td>' + esc( r.format ) + '</td>'
				+ '<td class="is-num">' + esc( r.hits ) + '</td>'
				+ '<td class="seo-actions"><button type="button" class="seo-linkbtn" data-edit>' + __( 'Edit' ) + '</button> <button type="button" class="seo-linkbtn is-danger" data-del>' + __( 'Delete' ) + '</button></td></tr>';
		} ).join( '' );
		root.querySelector( '[data-list]' ).innerHTML = '<div class="seo-table-wrap"><table class="seo-table"><thead><tr><th></th><th>' + __( 'Old URL' ) + '</th><th>' + __( 'New URL' ) + '</th><th>' + __( 'Type' ) + '</th><th>' + __( 'Format' ) + '</th><th class="is-num">' + __( 'Hits' ) + '</th><th></th></tr></thead><tbody>'
			+ ( rows || '<tr><td colspan="7">' + __( 'No redirects yet.' ) + '</td></tr>' ) + '</tbody></table></div>' + pager( data.total, state.per );
	}

	function loadRedirects() {
		api( 'redirects?page=' + state.page + '&per_page=' + state.per + '&search=' + encodeURIComponent( state.search ) ).then( renderRedirects ).catch( function ( e ) { msg( e.message, 'error' ); } );
	}

	function setupRedirects() {
		root.innerHTML =
			'<section class="seo-card"><h2 class="seo-card__title">' + __( 'Add a redirect' ) + '</h2>'
			+ '<div class="seo-grid">'
			+ '<div class="seo-field"><label class="seo-field__label">' + __( 'Old URL' ) + '</label><input class="seo-input" data-f="origin" placeholder="/old-page/"></div>'
			+ '<div class="seo-field"><label class="seo-field__label">' + __( 'New URL' ) + '</label><input class="seo-input" data-f="target" placeholder="/new-page/ or https://..."></div>'
			+ '<div class="seo-field"><label class="seo-field__label">' + __( 'Type' ) + '</label><select class="seo-input" data-f="type">' + typeOptions( defaultType ) + '</select></div>'
			+ '<div class="seo-field"><label class="seo-field__label">' + __( 'Format' ) + '</label><select class="seo-input" data-f="format"><option value="plain">' + __( 'Plain' ) + '</option><option value="regex">' + __( 'Regex' ) + '</option></select></div></div>'
			+ '<p><button type="button" class="seo-button seo-button--primary" data-add>' + __( 'Add redirect' ) + '</button> <span data-msg class="seo-form__status" role="status"></span></p></section>'
			+ '<section class="seo-card"><div class="seo-toolbar"><input type="search" class="seo-input seo-input--short" data-search placeholder="' + __( 'Search' ) + '"> '
			+ '<button type="button" class="seo-button seo-button--secondary" data-bulk-del>' + __( 'Delete selected' ) + '</button>'
			+ '<span class="seo-toolbar__spacer"></span>'
			+ '<button type="button" class="seo-button seo-button--secondary" data-export="csv">CSV</button> <button type="button" class="seo-button seo-button--secondary" data-export="htaccess">.htaccess</button> <button type="button" class="seo-button seo-button--secondary" data-export="nginx">Nginx</button> '
			+ '<label class="seo-button seo-button--secondary">' + __( 'Import CSV' ) + '<input type="file" accept=".csv,text/csv" data-import hidden></label></div>'
			+ '<div data-list></div></section>';

		root.addEventListener( 'click', function ( e ) {
			var t = e.target;
			if ( t.closest( '[data-add]' ) ) {
				var body = {};
				root.querySelectorAll( '[data-f]' ).forEach( function ( el ) { body[ el.getAttribute( 'data-f' ) ] = el.value; } );
				api( 'redirects', 'POST', body ).then( function () {
					root.querySelectorAll( '[data-f="origin"],[data-f="target"]' ).forEach( function ( el ) { el.value = ''; } );
					msg( __( 'Redirect added' ), 'ok' );
					state.page = 1;
					loadRedirects();
				} ).catch( function ( err ) { msg( err.message, 'error' ); } );
			} else if ( t.closest( '[data-del]' ) ) {
				var id = t.closest( 'tr' ).getAttribute( 'data-id' );
				if ( window.confirm( __( 'Delete this redirect?' ) ) ) {
					api( 'redirects/' + id, 'DELETE' ).then( loadRedirects );
				}
			} else if ( t.closest( '[data-edit]' ) ) {
				editRow( t.closest( 'tr' ) );
			} else if ( t.closest( '[data-save]' ) ) {
				saveRow( t.closest( 'tr' ) );
			} else if ( t.closest( '[data-cancel]' ) ) {
				loadRedirects();
			} else if ( t.closest( '[data-prev]' ) ) {
				state.page = Math.max( 1, state.page - 1 );
				loadRedirects();
			} else if ( t.closest( '[data-next]' ) ) {
				state.page++;
				loadRedirects();
			} else if ( t.closest( '[data-bulk-del]' ) ) {
				var ids = Array.prototype.map.call( root.querySelectorAll( '[data-check]:checked' ), function ( c ) { return c.value; } );
				if ( ids.length && window.confirm( __( 'Delete the selected redirects?' ) ) ) {
					api( 'redirects/bulk-delete', 'POST', { ids: ids } ).then( loadRedirects );
				}
			} else if ( t.closest( '[data-export]' ) ) {
				api( 'redirects/export?format=' + t.closest( '[data-export]' ).getAttribute( 'data-export' ) ).then( function ( d ) {
					var a = document.createElement( 'a' );
					a.href = URL.createObjectURL( new Blob( [ d.content ], { type: 'text/plain' } ) );
					a.download = d.filename;
					document.body.appendChild( a );
					a.click();
					a.remove();
				} );
			}
		} );

		root.addEventListener( 'change', function ( e ) {
			if ( e.target.matches( '[data-import]' ) && e.target.files[ 0 ] ) {
				var reader = new FileReader();
				reader.onload = function () {
					api( 'redirects/import', 'POST', { content: reader.result } ).then( function ( d ) {
						msg( d.created + ' ' + __( 'created' ) + ', ' + d.skipped + ' ' + __( 'skipped' ) + ( d.errors.length ? ', ' + d.errors.length + ' ' + __( 'errors' ) + ': ' + d.errors[ 0 ] : '' ), d.errors.length ? 'error' : 'ok' );
						loadRedirects();
					} ).catch( function ( err ) { msg( err.message, 'error' ); } );
				};
				reader.readAsText( e.target.files[ 0 ] );
			}
		} );

		var timer;
		root.addEventListener( 'input', function ( e ) {
			if ( e.target.matches( '[data-search]' ) ) {
				window.clearTimeout( timer );
				timer = window.setTimeout( function () { state.search = e.target.value; state.page = 1; loadRedirects(); }, 300 );
			}
		} );
		loadRedirects();
	}

	function editRow( tr ) {
		var id = tr.getAttribute( 'data-id' );
		var cells = tr.children;
		var origin = cells[ 1 ].textContent;
		var target = cells[ 2 ].textContent === '–' ? '' : cells[ 2 ].textContent;
		var type = cells[ 3 ].textContent;
		var format = cells[ 4 ].textContent;
		tr.innerHTML = '<td></td><td><input class="seo-input" data-e="origin" value="' + esc( origin ) + '"></td><td><input class="seo-input" data-e="target" value="' + esc( target ) + '"></td>'
			+ '<td><select class="seo-input" data-e="type">' + typeOptions( type ) + '</select></td>'
			+ '<td><select class="seo-input" data-e="format"><option value="plain"' + ( format === 'plain' ? ' selected' : '' ) + '>plain</option><option value="regex"' + ( format === 'regex' ? ' selected' : '' ) + '>regex</option></select></td><td></td>'
			+ '<td class="seo-actions"><button type="button" class="seo-linkbtn" data-save>' + __( 'Save' ) + '</button> <button type="button" class="seo-linkbtn" data-cancel>' + __( 'Cancel' ) + '</button></td>';
		tr.setAttribute( 'data-id', id );
	}

	function saveRow( tr ) {
		var body = {};
		tr.querySelectorAll( '[data-e]' ).forEach( function ( el ) { body[ el.getAttribute( 'data-e' ) ] = el.value; } );
		api( 'redirects/' + tr.getAttribute( 'data-id' ), 'POST', body ).then( function () {
			msg( __( 'Saved' ), 'ok' );
			loadRedirects();
		} ).catch( function ( err ) { msg( err.message, 'error' ); } );
	}

	/* 404 log -------------------------------------------------------------- */

	function loadLogs() {
		api( 'logs?page=' + state.page + '&search=' + encodeURIComponent( state.search ) ).then( function ( d ) {
			state.total = d.total;
			state.per = d.per_page;
			var rows = d.rows.map( function ( r ) {
				return '<tr data-id="' + r.id + '" data-url="' + esc( r.url ) + '"><td><code>' + esc( r.url ) + '</code></td><td>' + ( r.referrer ? esc( r.referrer ) : '&ndash;' ) + '</td><td class="is-num">' + esc( r.hits ) + '</td><td>' + esc( r.last_seen_at ) + ' UTC</td>'
					+ '<td class="seo-actions"><button type="button" class="seo-linkbtn" data-redirect>' + __( 'Create redirect' ) + '</button> <button type="button" class="seo-linkbtn is-danger" data-del-log>' + __( 'Delete' ) + '</button></td></tr>';
			} ).join( '' );
			root.querySelector( '[data-list]' ).innerHTML = '<div class="seo-table-wrap"><table class="seo-table"><thead><tr><th>' + __( 'URL' ) + '</th><th>' + __( 'Referrer' ) + '</th><th class="is-num">' + __( 'Hits' ) + '</th><th>' + __( 'Last seen' ) + '</th><th></th></tr></thead><tbody>'
				+ ( rows || '<tr><td colspan="5">' + __( 'No 404 errors logged.' ) + '</td></tr>' ) + '</tbody></table></div>' + pager( d.total, d.per_page );
		} ).catch( function ( e ) { msg( e.message, 'error' ); } );
	}

	function setupLogs() {
		root.innerHTML = '<section class="seo-card"><div class="seo-toolbar"><input type="search" class="seo-input seo-input--short" data-search placeholder="' + __( 'Search' ) + '"> <span class="seo-toolbar__spacer"></span><button type="button" class="seo-button seo-button--secondary" data-clear>' + __( 'Clear log' ) + '</button></div><p data-msg class="seo-form__status" role="status"></p><div data-list></div></section>';
		root.addEventListener( 'click', function ( e ) {
			var t = e.target;
			var tr = t.closest( 'tr' );
			if ( t.closest( '[data-redirect]' ) ) {
				var target = window.prompt( __( 'Redirect "' ) + tr.getAttribute( 'data-url' ) + __( '" to which URL?' ), '/' );
				if ( target ) {
					api( 'redirects', 'POST', { origin: tr.getAttribute( 'data-url' ), target: target, type: defaultType, format: 'plain' } ).then( function () {
						msg( __( 'Redirect created' ), 'ok' );
						return api( 'logs/' + tr.getAttribute( 'data-id' ), 'DELETE' );
					} ).then( loadLogs ).catch( function ( err ) { msg( err.message, 'error' ); } );
				}
			} else if ( t.closest( '[data-del-log]' ) ) {
				api( 'logs/' + tr.getAttribute( 'data-id' ), 'DELETE' ).then( loadLogs );
			} else if ( t.closest( '[data-clear]' ) ) {
				if ( window.confirm( __( 'Clear the whole 404 log?' ) ) ) {
					api( 'logs/clear', 'POST', {} ).then( loadLogs );
				}
			} else if ( t.closest( '[data-prev]' ) ) {
				state.page = Math.max( 1, state.page - 1 );
				loadLogs();
			} else if ( t.closest( '[data-next]' ) ) {
				state.page++;
				loadLogs();
			}
		} );
		var timer;
		root.addEventListener( 'input', function ( e ) {
			if ( e.target.matches( '[data-search]' ) ) {
				window.clearTimeout( timer );
				timer = window.setTimeout( function () { state.search = e.target.value; state.page = 1; loadLogs(); }, 300 );
			}
		} );
		loadLogs();
	}

	if ( mode === 'logs' ) {
		setupLogs();
	} else {
		setupRedirects();
	}
}() );
