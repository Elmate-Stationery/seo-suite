/* First-time configuration wizard. Saves each step through the settings REST API. */
( function () {
	'use strict';

	var root = document.querySelector( '[data-seo-wizard]' );
	var api = window.seoSuiteApi;
	if ( ! root || ! api ) {
		return;
	}
	var i18n = window.wp && wp.i18n ? wp.i18n : { __: function ( s ) { return s; } };
	var __ = function ( s ) { return i18n.__( s, 'seo-suite' ); };
	var steps = root.querySelectorAll( '[data-step]' );
	var labels = root.querySelectorAll( '[data-step-label]' );
	var back = root.querySelector( '[data-back]' );
	var next = root.querySelector( '[data-next]' );
	var finish = root.querySelector( '[data-finish]' );
	var msg = root.querySelector( '[data-msg]' );
	var current = 1;

	function show( n ) {
		current = n;
		steps.forEach( function ( s ) {
			var on = +s.getAttribute( 'data-step' ) === n;
			s.hidden = ! on;
			s.classList.toggle( 'is-active', on );
		} );
		labels.forEach( function ( l ) {
			var i = +l.getAttribute( 'data-step-label' );
			l.classList.toggle( 'is-active', i === n );
			l.classList.toggle( 'is-done', i < n );
		} );
		back.hidden = n === 1;
		next.hidden = n === steps.length;
		finish.hidden = n !== steps.length;
		msg.textContent = '';
	}

	function collect( step ) {
		var bySection = {};
		step.querySelectorAll( '[data-wsection]' ).forEach( function ( w ) {
			var section = w.getAttribute( 'data-wsection' );
			bySection[ section ] = bySection[ section ] || {};
			w.querySelectorAll( 'input,select,textarea' ).forEach( function ( el ) {
				if ( ! el.name ) {
					return;
				}
				bySection[ section ][ el.name ] = el.type === 'checkbox' ? el.checked : ( el.type === 'number' ? ( el.value === '' ? '' : Number( el.value ) ) : el.value );
			} );
		} );
		return bySection;
	}

	function save( step ) {
		var data = collect( step );
		return Object.keys( data ).reduce( function ( chain, section ) {
			return chain.then( function () { return api( 'settings/' + section, 'POST', data[ section ] ); } );
		}, Promise.resolve() );
	}

	function fail( err ) {
		msg.textContent = err.message || __( 'Something went wrong. Please try again.' );
		msg.className = 'seo-form__status is-error';
		next.disabled = false;
		finish.disabled = false;
	}

	next.addEventListener( 'click', function () {
		next.disabled = true;
		msg.textContent = __( 'Saving…' );
		save( steps[ current - 1 ] ).then( function () {
			next.disabled = false;
			show( current + 1 );
		} ).catch( fail );
	} );

	back.addEventListener( 'click', function () {
		show( Math.max( 1, current - 1 ) );
	} );

	finish.addEventListener( 'click', function () {
		finish.disabled = true;
		api( 'settings/tools', 'POST', { wizard_completed: true } ).then( function () {
			window.location.href = root.getAttribute( 'data-finish-url' );
		} ).catch( fail );
	} );

	show( 1 );
}() );
