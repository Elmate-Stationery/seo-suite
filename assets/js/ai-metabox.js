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

	function fill( item, value ) {
		var el = document.getElementById( FIELD[ item.key ] );
		if ( ! el ) { return false; }
		el.value = value === undefined ? item.new : value;
		el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		return true;
	}

	function el( tag, cls, text ) {
		var n = document.createElement( tag );
		if ( cls ) { n.className = cls; }
		if ( text !== undefined ) { n.textContent = text; }
		return n;
	}

	function warnings( list ) {
		return ( list || [] ).map( function ( w ) {
			return el( 'span', 'seo-ai-warn', w === 'not_in_text' ? __( 'Keyphrase not found in the page text' ) : ( w === 'long' ? __( 'Long in search results' ) : ( w === 'short' ? __( 'Short for a snippet' ) : __( 'Shortened to fit' ) ) ) );
		} );
	}

	function scoreEl( sc ) {
		var d = el( 'details', 'seo-ai-old' );
		d.appendChild( el( 'summary', '', i18n && i18n.sprintf ? i18n.sprintf( __( '%1$d of %2$d text checks passed' ), sc.passed, sc.total ) : sc.passed + ' / ' + sc.total ) );
		sc.checks.forEach( function ( c ) { d.appendChild( el( 'div', '', ( c.ok ? '✓ ' : '✗ ' ) + c.label ) ); } );
		return d;
	}

	/** Roughly what Google may show. Google can choose other text. */
	function snippet( holder, title, desc ) {
		holder.textContent = '';
		holder.appendChild( el( 'div', 'seo-ai-g__u', window.location.host ) );
		holder.appendChild( el( 'div', 'seo-ai-g__t', title ) );
		holder.appendChild( el( 'div', 'seo-ai-g__d', desc ) );
	}

	function current( key ) {
		var f = document.getElementById( FIELD[ key ] );
		return f ? f.value : '';
	}

	function render( items, rationale ) {
		out.textContent = '';
		if ( ! items.length ) {
			setMsg( __( 'No changes suggested. Check which fields are enabled in the AI Agent settings.' ) );
			return;
		}
		var rows = [], google = el( 'div', 'seo-ai-g' );
		function shown( key ) {
			var r = rows.filter( function ( x ) { return x.item.key === key; } )[ 0 ];
			return r && r.cb.checked ? r.option.preview || r.option.new : current( key );
		}
		function preview() { snippet( google, shown( 'meta:title' ) || editorState().title, shown( 'meta:metadesc' ) ); }
		items.forEach( function ( it ) {
			if ( ! FIELD[ it.key ] ) { return; }
			var options = it.options && it.options.length ? it.options : [ it ];
			var cb = document.createElement( 'input' );
			cb.type = 'checkbox';
			cb.checked = true;
			cb.setAttribute( 'aria-label', it.label );
			cb.addEventListener( 'change', preview );
			var row = el( 'div', 'seo-ai-s' ), bodyEl = el( 'div' ), rec = { cb: cb, item: it, option: options[ 0 ] };
			options.forEach( function ( o, n ) { if ( o.new === it.new ) { rec.option = options[ n ]; } } );
			bodyEl.appendChild( el( 'div', 'seo-ai-s__l', it.label ) );
			options.forEach( function ( o ) {
				var line = el( options.length > 1 ? 'label' : 'div', 'seo-ai-s__v' );
				if ( options.length > 1 ) {
					var rb = document.createElement( 'input' );
					rb.type = 'radio';
					rb.name = 'seo-ai-' + it.key;
					rb.checked = o === rec.option;
					rb.addEventListener( 'change', function () { rec.option = o; preview(); } );
					line.appendChild( rb );
					line.appendChild( document.createTextNode( ' ' ) );
				}
				line.appendChild( document.createTextNode( o.preview || o.new ) );
				bodyEl.appendChild( line );
				warnings( o.warn ).forEach( function ( w ) { bodyEl.appendChild( w ); } );
				if ( o.score ) { bodyEl.appendChild( scoreEl( o.score ) ); }
			} );
			row.appendChild( cb );
			row.appendChild( bodyEl );
			out.appendChild( row );
			rows.push( rec );
		} );
		if ( rationale ) { out.appendChild( el( 'p', 'description', rationale ) ); }
		out.appendChild( el( 'div', 'seo-ai-s__l', __( 'Preview in Google (Google may show other text)' ) ) );
		out.appendChild( google );
		preview();
		var use = el( 'button', 'button', __( 'Use selected' ) );
		use.type = 'button';
		use.addEventListener( 'click', function () {
			var n = 0;
			rows.forEach( function ( r ) { if ( r.cb.checked && fill( r.item, r.option.new ) ) { n++; } } );
			setMsg( n + ' ' + __( 'field(s) filled. Click Update to save.' ), 'ok' );
		} );
		out.appendChild( use );
		setMsg( '' );
	}

	/* With plain permalinks the base already has "?rest_route=", so the path's own query starts with "&". */
	function restJoin( base, path ) { return base.indexOf( '?' ) !== -1 ? base + path.replace( '?', '&' ) : base + path; }

	function post( path, data ) {
		return fetch( restJoin( cfg.restUrl, path ), {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce, 'Content-Type': 'application/json' },
			body: JSON.stringify( data )
		} ).then( function ( res ) {
			return res.json().then( function ( d ) {
				if ( ! res.ok ) { throw new Error( ( d && d.message ) || __( 'Something went wrong. Please try again.' ) ); }
				return d;
			} );
		} );
	}

	var busy = false;
	function suggest( fields ) {
		if ( busy ) { return; }
		var st = editorState();
		busy = true;
		runBtn.disabled = true;
		spin.classList.add( 'is-active' );
		out.textContent = '';
		setMsg( __( 'Thinking…' ) );
		post( 'ai/preview', { post_id: cfg.postId, keyword: kw.value, title: st.title, content: st.content, fields: fields || [] } ).then( function ( d ) {
			render( d.items || [], d.rationale || '' );
		} ).catch( function ( e ) {
			setMsg( e.message, 'error' );
		} ).then( function () {
			busy = false;
			runBtn.disabled = false;
			spin.classList.remove( 'is-active' );
		} );
	}
	runBtn.addEventListener( 'click', function () { suggest(); } );

	/* Chat ------------------------------------------------------------------------- */

	var log = box.querySelector( '[data-ai-log]' ), input = box.querySelector( '[data-ai-ask]' ), sendBtn = box.querySelector( '[data-ai-send]' );
	var history = [];

	/** Word by word, as [ kind, text ]: -1 removed, 1 added, 0 kept. */
	function diff( a, b ) {
		var x = a.split( /(\s+)/ ), y = b.split( /(\s+)/ ), i, j, t = [], res = [];
		if ( x.length * y.length > 400000 ) { return [ [ -1, a ], [ 1, b ] ]; }
		for ( i = x.length; i >= 0; i-- ) {
			t[ i ] = [];
			for ( j = y.length; j >= 0; j-- ) {
				t[ i ][ j ] = i === x.length || j === y.length ? 0 : ( x[ i ] === y[ j ] ? t[ i + 1 ][ j + 1 ] + 1 : Math.max( t[ i + 1 ][ j ], t[ i ][ j + 1 ] ) );
			}
		}
		i = 0;
		j = 0;
		while ( i < x.length || j < y.length ) {
			if ( i < x.length && j < y.length && x[ i ] === y[ j ] ) { res.push( [ 0, x[ i ] ] ); i++; j++; } else if ( j >= y.length || ( i < x.length && t[ i + 1 ][ j ] >= t[ i ][ j + 1 ] ) ) { res.push( [ -1, x[ i ] ] ); i++; } else { res.push( [ 1, y[ j ] ] ); j++; }
		}
		return res;
	}

	function diffEl( a, b ) {
		var d = el( 'div', 'seo-ai-s__v' );
		diff( a, b ).forEach( function ( p ) { d.appendChild( p[ 0 ] ? el( p[ 0 ] < 0 ? 'del' : 'ins', '', p[ 1 ] ) : document.createTextNode( p[ 1 ] ) ); } );
		return d;
	}

	function blockWith( blocks, html ) {
		var hits = [];
		( function walk( list ) {
			list.forEach( function ( b ) {
				var c = b.attributes && b.attributes.content;
				if ( c !== undefined && c !== null && String( c ) === html ) { hits.push( b ); }
				walk( b.innerBlocks || [] );
			} );
		}( blocks ) );
		return hits.length === 1 ? hits[ 0 ] : null;
	}

	function blockEditor() {
		try {
			return window.wp && wp.data && wp.blocks && wp.data.select( 'core/block-editor' ) && wp.data.select( 'core/editor' ) && wp.data.select( 'core/editor' ).getCurrentPostId() ? wp.data : null;
		} catch ( e ) { return null; }
	}

	/** Change the text in the editor. Returns false when the paragraph is no longer there. */
	function apply( e ) {
		if ( e.kind === 'field' ) { return fill( e ); }
		var data = blockEditor();
		if ( data ) {
			var sel = data.select( 'core/block-editor' ), b = blockWith( sel.getBlocks(), e.find );
			if ( ! b ) { return false; }
			if ( e.kind === 'paragraph' ) {
				data.dispatch( 'core/block-editor' ).updateBlockAttributes( b.clientId, { content: e.new } );
			} else {
				data.dispatch( 'core/block-editor' ).insertBlocks( wp.blocks.createBlock( e.tag === 'li' ? 'core/list-item' : 'core/paragraph', { content: e.new } ), sel.getBlockIndex( b.clientId ) + 1, sel.getBlockRootClientId( b.clientId ) );
			}
			return true;
		}
		var mce = window.tinyMCE && window.tinyMCE.get ? window.tinyMCE.get( 'content' ) : null, area = document.getElementById( 'content' );
		var rich = mce && ! mce.isHidden(), html = rich ? mce.getContent() : ( area ? area.value : '' );
		var at = html.indexOf( e.find );
		if ( ! e.find || at === -1 || html.indexOf( e.find, at + 1 ) !== -1 ) { return false; }
		var end = at + e.find.length, tag = e.tag === 'li' ? 'li' : 'p', close = '</' + e.tag + '>', put;
		if ( e.kind === 'paragraph' ) {
			put = html.slice( 0, at ) + e.new + html.slice( end );
		} else if ( html.substr( end, close.length ).toLowerCase() === close ) {
			put = html.slice( 0, end + close.length ) + '\n<' + tag + '>' + e.new + '</' + tag + '>' + html.slice( end + close.length );
		} else {
			put = html.slice( 0, end ) + '\n\n' + e.new + html.slice( end );
		}
		if ( rich ) {
			mce.undoManager.transact( function () { mce.setContent( put ); } );
			mce.fire( 'change' );
		} else {
			area.value = put;
			area.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		}
		return true;
	}

	function editEl( e ) {
		var row = el( 'div', 'seo-ai-edit' ), act = el( 'div' ), use = el( 'button', 'button button-small', __( 'Accept' ) ), no = el( 'button', 'button-link', __( 'Ignore' ) );
		row.appendChild( el( 'div', 'seo-ai-s__l', e.label ) );
		var now = e.kind === 'field' ? document.getElementById( FIELD[ e.key ] || '' ) : null;
		row.appendChild( diffEl( now ? now.value : ( e.old || '' ), e.kind === 'field' ? e.new : e.preview ) );
		warnings( e.warn ).forEach( function ( w ) { row.appendChild( w ); } );
		if ( e.score ) { row.appendChild( scoreEl( e.score ) ); }
		use.type = no.type = 'button';
		use.addEventListener( 'click', function () {
			act.textContent = apply( e ) ? __( 'Changed in the editor. Click Update to save.' ) : __( 'The text was changed in the meantime, so this edit no longer fits.' );
		} );
		no.addEventListener( 'click', function () { act.textContent = __( 'Ignored.' ); } );
		act.appendChild( use );
		act.appendChild( document.createTextNode( ' ' ) );
		act.appendChild( no );
		row.appendChild( act );
		return row;
	}

	function chat( text ) {
		if ( ! text || busy || ! log ) { return; }
		var st = editorState(), fields = {}, me = el( 'p', 'seo-ai-say' ), wait = el( 'p', 'seo-ai-msg', __( 'Thinking…' ) );
		Object.keys( FIELD ).forEach( function ( k ) { fields[ k ] = current( k ); } );
		me.appendChild( el( 'strong', '', text ) );
		log.appendChild( me );
		log.appendChild( wait );
		busy = true;
		sendBtn.disabled = true;
		post( 'ai/chat', { post_id: cfg.postId, message: text, history: history.slice( -6 ), title: st.title, content: st.content, fields: fields } ).then( function ( d ) {
			input.value = '';
			history.push( { role: 'user', text: text }, { role: 'ai', text: d.reply } );
			wait.className = '';
			wait.textContent = d.reply || ( d.edits.length ? '' : __( 'No edits proposed.' ) );
			d.edits.forEach( function ( e ) { log.appendChild( editEl( e ) ); } );
			d.dropped.forEach( function ( t ) { log.appendChild( el( 'p', 'description', __( 'Left out:' ) + ' ' + t ) ); } );
		} ).catch( function ( e ) {
			wait.className = 'seo-ai-msg is-error';
			wait.textContent = e.message;
		} ).then( function () {
			busy = false;
			sendBtn.disabled = false;
		} );
	}
	if ( sendBtn ) { sendBtn.addEventListener( 'click', function () { chat( input.value.trim() ); } ); }

	/* "Fix with AI" beside a failed check -------------------------------------------- */

	var FIELDS_FOR = { titleWidth: 'seo_title', inTitle: 'seo_title', metaLength: 'metadesc', inMeta: 'metadesc', keyphraseSet: 'focuskw', keyphraseLength: 'focuskw', used: 'focuskw' };
	var TELL = {
		inSlug: __( 'Change the address yourself: a new address needs a redirect, so the AI does not touch it.' ),
		outboundLinks: __( 'Add a link to a source you trust. The AI does not choose addresses of other sites.' ),
		singleH1: __( 'Change the extra heading to level 2 in the editor.' ),
		imageAlt: __( 'Describe the images in the media library, or use "Image alt text" in the AI Agent.' )
	};
	document.addEventListener( 'click', function ( ev ) {
		var b = ev.target && ev.target.closest ? ev.target.closest( '[data-seo-fix]' ) : null;
		if ( ! b ) { return; }
		ev.preventDefault();
		var id = b.getAttribute( 'data-seo-fix' ), text = b.getAttribute( 'data-seo-fix-text' );
		var holder = box.closest( '.postbox' );
		if ( holder ) { holder.classList.remove( 'closed' ); }
		box.scrollIntoView( { behavior: 'smooth', block: 'center' } );
		if ( FIELDS_FOR[ id ] ) { suggest( [ FIELDS_FOR[ id ] ] ); return; }
		out.textContent = '';
		if ( TELL[ id ] ) { setMsg( TELL[ id ] ); return; }
		if ( ( id === 'textLength' || id === 'textPresence' || id === 'internalLinks' ) ) {
			setMsg( id === 'internalLinks' ? __( 'Links are suggested on the Links screen: ' ) : __( 'Longer texts are drafted on the Content screen, with your facts: ' ) );
			var a = el( 'a', '', __( 'Open' ) );
			a.href = id === 'internalLinks' ? cfg.links : cfg.content;
			a.target = '_blank';
			msg.appendChild( a );
			return;
		}
		chat( __( 'Fix this check:' ) + ' ' + text );
	} );
}() );
