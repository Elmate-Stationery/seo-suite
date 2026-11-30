/* SEO Suite: "AI SEO Agent" panel in the post editor. Fills the SEO fields; nothing is saved until Update. */
( function () {
	'use strict';

	var cfg = window.seoSuiteAIEditor || {};
	var box = document.querySelector( '[data-seo-ai-box]' );
	if ( ! box || ! cfg.restUrl ) {
		return;
	}
	var i18n = window.wp && wp.i18n ? wp.i18n : null;
	var __ = function ( s ) { return i18n ? i18n.__( s, 'seo-suite' ) : s; };

	var runBtn = box.querySelector( '[data-ai-run]' );
	var spin = box.querySelector( '[data-ai-spin]' );
	var msg = box.querySelector( '[data-ai-msg]' );
	var out = box.querySelector( '[data-ai-out]' );
	var kw = box.querySelector( '[data-ai-keyword]' );

	var FIELD = { 'meta:title': 'seo-f-title', 'meta:metadesc': 'seo-f-metadesc', 'meta:focuskw': 'seo-f-focuskw', 'meta:og_title': 'seo-f-og_title', 'meta:og_desc': 'seo-f-og_desc' };

	function setMsg( text, kind ) {
		msg.textContent = text || '';
		msg.className = 'seo-ai-msg' + ( kind ? ' is-' + kind : '' );
	}

	/** Title and content as currently shown in the editor (block or classic), including unsaved edits. */
	function editorState() {
		var s = { title: '', content: '' };
		try {
			if ( window.wp && wp.data && wp.data.select( 'core/editor' ) && wp.data.select( 'core/editor' ).getEditedPostAttribute ) {
				var ed = wp.data.select( 'core/editor' );
				s.title = ed.getEditedPostAttribute( 'title' ) || '';
				s.content = ed.getEditedPostContent ? ed.getEditedPostContent() : '';
				return s;
			}
		} catch ( e ) { /* fall back to the classic editor below */ }
		var t = document.getElementById( 'title' );
		s.title = t ? t.value : '';
		if ( window.tinyMCE && window.tinyMCE.get && window.tinyMCE.get( 'content' ) && ! window.tinyMCE.get( 'content' ).isHidden() ) {
			s.content = window.tinyMCE.get( 'content' ).getContent();
		} else {
			var c = document.getElementById( 'content' );
			s.content = c ? c.value : '';
		}
		return s;
	}

	function fill( item ) {
		var el = document.getElementById( FIELD[ item.key ] );
		if ( ! el ) { return false; }
		el.value = item.new;
		el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		return true;
	}

	function render( items, rationale ) {
		out.textContent = '';
		if ( ! items.length ) {
			setMsg( __( 'No changes suggested. Check which fields are enabled in the AI Agent settings.' ) );
			return;
		}
		var rows = [];
		items.forEach( function ( it ) {
			if ( ! FIELD[ it.key ] ) { return; }
			var cb = document.createElement( 'input' );
			cb.type = 'checkbox';
			cb.checked = true;
			var row = document.createElement( 'div' );
			row.className = 'seo-ai-s';
			var body = document.createElement( 'div' );
			var l = document.createElement( 'div' );
			l.className = 'seo-ai-s__l';
			l.textContent = it.label;
			var v = document.createElement( 'div' );
			v.className = 'seo-ai-s__v';
			v.textContent = it.preview || it.new;
			body.appendChild( l );
			body.appendChild( v );
			( it.warn || [] ).forEach( function ( w ) {
				var s = document.createElement( 'span' );
				s.className = 'seo-ai-warn';
				s.textContent = w === 'not_in_text' ? __( 'Keyphrase not found in the page text' ) : ( w === 'long' ? __( 'Long in search results' ) : ( w === 'short' ? __( 'Short for a snippet' ) : __( 'Shortened to fit' ) ) );
				body.appendChild( s );
			} );
			row.appendChild( cb );
			row.appendChild( body );
			out.appendChild( row );
			rows.push( { cb: cb, item: it } );
		} );
		if ( rationale ) {
			var r = document.createElement( 'p' );
			r.className = 'description';
			r.textContent = rationale;
			out.appendChild( r );
		}
		var use = document.createElement( 'button' );
		use.type = 'button';
		use.className = 'button';
		use.textContent = __( 'Use selected' );
		use.addEventListener( 'click', function () {
			var n = 0;
			rows.forEach( function ( r ) { if ( r.cb.checked && fill( r.item ) ) { n++; } } );
			setMsg( n + ' ' + __( 'field(s) filled. Click Update to save.' ), 'ok' );
		} );
		out.appendChild( use );
		setMsg( '' );
	}

	runBtn.addEventListener( 'click', function () {
		var st = editorState();
		runBtn.disabled = true;
		spin.classList.add( 'is-active' );
		out.textContent = '';
		setMsg( __( 'Thinking…' ) );
		fetch( cfg.restUrl + 'ai/preview', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce, 'Content-Type': 'application/json' },
			body: JSON.stringify( { post_id: cfg.postId, keyword: kw.value, title: st.title, content: st.content } )
		} ).then( function ( res ) {
			return res.json().then( function ( data ) {
				if ( ! res.ok ) { throw new Error( ( data && data.message ) || __( 'Something went wrong. Please try again.' ) ); }
				return data;
			} );
		} ).then( function ( d ) {
			render( d.items || [], d.rationale || '' );
		} ).catch( function ( e ) {
			setMsg( e.message, 'error' );
		} ).then( function () {
			runBtn.disabled = false;
			spin.classList.remove( 'is-active' );
		} );
	} );
}() );
