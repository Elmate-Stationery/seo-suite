/* SEO Suite admin: saves settings forms through the REST API. No dependencies. */
( function () {
	'use strict';

	var cfg = window.seoSuiteAdmin || {};
	var t = cfg.i18n || {};

	/* With plain permalinks the base already has "?rest_route=", so the path's own query starts with "&". */
	function restJoin( base, path ) { return base.indexOf( '?' ) !== -1 ? base + path.replace( '?', '&' ) : base + path; }

	function api( path, method, body ) {
		var opts = {
			method: method || 'GET',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce }
		};
		if ( body !== undefined ) {
			opts.headers[ 'Content-Type' ] = 'application/json';
			opts.body = JSON.stringify( body );
		}
		return fetch( restJoin( cfg.restUrl, path ), opts ).then( function ( res ) {
			return res.json().then( function ( data ) {
				if ( ! res.ok ) {
					var err = new Error( ( data && data.message ) || t.error );
					err.data = data;
					throw err;
				}
				return data;
			} );
		} );
	}

	function setStatus( el, text, state ) {
		if ( ! el ) {
			return;
		}
		el.textContent = text || '';
		el.classList.remove( 'is-ok', 'is-error' );
		if ( state ) {
			el.classList.add( 'is-' + state );
		}
	}

	window.seoSuiteApi = api;
	window.seoSuiteSetStatus = setStatus;

	function collect( form ) {
		var values = {};
		Array.prototype.forEach.call( form.elements, function ( el ) {
			if ( ! el.name ) {
				return;
			}
			var val;
			if ( el.type === 'checkbox' ) {
				val = el.checked;
			} else if ( el.type === 'number' ) {
				val = el.value === '' ? '' : Number( el.value );
			} else {
				val = el.value;
			}
			var m = /^([^\[]+)\[([^\]]+)\]$/.exec( el.name );
			if ( m ) {
				values[ m[ 1 ] ] = values[ m[ 1 ] ] || {};
				values[ m[ 1 ] ][ m[ 2 ] ] = val;
			} else {
				values[ el.name ] = val;
			}
		} );
		return values;
	}

	/* Settings forms ----------------------------------------------------- */

	document.querySelectorAll( '[data-seo-form]' ).forEach( function ( form ) {
		var status = form.querySelector( '.seo-form__status' );
		var button = form.querySelector( 'button[type="submit"]' );

		form.addEventListener( 'input', function () {
			setStatus( status, '' );
		} );

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			if ( button ) {
				button.disabled = true;
			}
			setStatus( status, t.saving );

			api( 'settings/' + form.getAttribute( 'data-section' ), 'POST', collect( form ) )
				.then( function () {
					setStatus( status, t.saved, 'ok' );
				} )
				.catch( function ( err ) {
					setStatus( status, err.message || t.error, 'error' );
				} )
				.then( function () {
					if ( button ) {
						button.disabled = false;
					}
				} );
		} );
	} );

	/* Export ------------------------------------------------------------- */

	var exportBtn = document.querySelector( '[data-seo-export]' );
	if ( exportBtn ) {
		exportBtn.addEventListener( 'click', function () {
			var status = document.querySelector( '[data-seo-export-status]' );
			api( 'export' )
				.then( function ( data ) {
					var blob = new Blob( [ JSON.stringify( data, null, 2 ) ], { type: 'application/json' } );
					var url = URL.createObjectURL( blob );
					var a = document.createElement( 'a' );
					a.href = url;
					a.download = 'seo-suite-settings-' + new Date().toISOString().slice( 0, 10 ) + '.json';
					document.body.appendChild( a );
					a.click();
					a.remove();
					URL.revokeObjectURL( url );
				} )
				.catch( function ( err ) {
					setStatus( status, err.message || t.error, 'error' );
				} );
		} );
	}

	/* Import ------------------------------------------------------------- */

	var importBtn = document.querySelector( '[data-seo-import]' );
	if ( importBtn ) {
		importBtn.addEventListener( 'click', function () {
			var status = document.querySelector( '[data-seo-import-status]' );
			var input = document.querySelector( '[data-seo-import-file]' );
			var file = input && input.files && input.files[ 0 ];
			if ( ! file ) {
				setStatus( status, t.importNoFile, 'error' );
				return;
			}
			var reader = new FileReader();
			reader.onload = function () {
				var payload;
				try {
					payload = JSON.parse( reader.result );
				} catch ( e ) {
					setStatus( status, t.importInvalid, 'error' );
					return;
				}
				setStatus( status, t.saving );
				api( 'import', 'POST', payload )
					.then( function () {
						setStatus( status, t.importOk, 'ok' );
						window.setTimeout( function () {
							window.location.reload();
						}, 800 );
					} )
					.catch( function ( err ) {
						setStatus( status, err.message || t.error, 'error' );
					} );
			};
			reader.onerror = function () {
				setStatus( status, t.importInvalid, 'error' );
			};
			reader.readAsText( file );
		} );
	}

	/* Reinstall tables --------------------------------------------------- */

	var tablesBtn = document.querySelector( '[data-seo-reinstall]' );
	if ( tablesBtn ) {
		tablesBtn.addEventListener( 'click', function () {
			var status = document.querySelector( '[data-seo-reinstall-status]' );
			if ( ! window.confirm( t.confirmTables ) ) {
				return;
			}
			tablesBtn.disabled = true;
			setStatus( status, t.saving );
			api( 'tools/reinstall-tables', 'POST', {} )
				.then( function () {
					setStatus( status, t.tablesOk, 'ok' );
					window.setTimeout( function () {
						window.location.reload();
					}, 800 );
				} )
				.catch( function ( err ) {
					tablesBtn.disabled = false;
					setStatus( status, err.message || t.error, 'error' );
				} );
		} );
	}

	/* Copy to clipboard -------------------------------------------------- */

	document.querySelectorAll( '[data-seo-copy]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var target = document.querySelector( btn.getAttribute( 'data-seo-copy' ) );
			var status = document.querySelector( '[data-seo-copy-status]' );
			if ( ! target ) {
				return;
			}
			target.select();
			var done = function () {
				setStatus( status, t.copied, 'ok' );
			};
			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( target.value ).then( done );
			} else {
				document.execCommand( 'copy' );
				done();
			}
		} );
	} );
}() );
