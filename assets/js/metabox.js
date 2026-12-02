/* SEO Suite post editor integration (classic and block editor). */
( function () {
	'use strict';

	var cfg = window.seoSuiteEditor || {};
	var A = window.SEOSuiteAnalysis;
	var i18n = window.wp && wp.i18n ? wp.i18n : { __: function ( s ) { return s; }, sprintf: function ( s ) { return s; }, _n: function ( a, b, n ) { return n === 1 ? a : b; } };
	var __ = function ( s ) { return i18n.__( s, 'seo-suite' ); };
	var sprintf = i18n.sprintf;

	var root = document.querySelector( '[data-seo-metabox]' );
	if ( ! root || ! A ) {
		return;
	}

	var $ = function ( sel, ctx ) { return ( ctx || root ).querySelector( sel ); };
	var $$ = function ( sel, ctx ) { return Array.prototype.slice.call( ( ctx || root ).querySelectorAll( sel ) ); };
	var field = function ( key ) { return document.getElementById( 'seo-f-' + key ); };
	var val = function ( key ) { var f = field( key ); return f ? f.value : ''; };

	/* Tabs ----------------------------------------------------------------- */

	$$( '[data-seo-tab]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var tab = btn.getAttribute( 'data-seo-tab' );
			$$( '[data-seo-tab]' ).forEach( function ( b ) {
				var on = b === btn;
				b.classList.toggle( 'is-active', on );
				b.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			} );
			$$( '[data-seo-panel]' ).forEach( function ( p ) {
				var on = p.getAttribute( 'data-seo-panel' ) === tab;
				p.hidden = ! on;
				p.classList.toggle( 'is-active', on );
			} );
		} );
	} );

	var activeAnalysis = 'seo';
	$$( '[data-seo-atab]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			activeAnalysis = btn.getAttribute( 'data-seo-atab' );
			$$( '[data-seo-atab]' ).forEach( function ( b ) { b.classList.toggle( 'is-active', b === btn ); } );
			$$( '[data-seo-apanel]' ).forEach( function ( p ) { p.classList.toggle( 'is-active', p.getAttribute( 'data-seo-apanel' ) === activeAnalysis ); } );
			if ( activeAnalysis === 'insights' ) {
				scheduleInsights( 0 );
			}
		} );
	} );
	// Show the first available analysis tab.
	( function () {
		var first = $( '[data-seo-atab]' );
		if ( first && ! $( '[data-seo-atab="seo"]' ) ) {
			first.click();
		}
	}() );

	/* Editor state --------------------------------------------------------- */

	function blockEditor() {
		if ( ! document.body.classList.contains( 'block-editor-page' ) ) {
			return null; // Classic editor: never read the block editor store.
		}
		var sel = window.wp && wp.data && wp.data.select ? wp.data.select( 'core/editor' ) : null;
		return sel && sel.getEditedPostAttribute ? sel : null;
	}

	function state() {
		var ed = blockEditor();
		var s = { title: '', content: '', slug: cfg.slug || '', excerpt: '' };
		if ( ed ) {
			s.title = ed.getEditedPostAttribute( 'title' ) || '';
			s.content = ed.getEditedPostContent ? ed.getEditedPostContent() : '';
			s.slug = ed.getEditedPostAttribute( 'slug' ) || s.slug;
			s.excerpt = ed.getEditedPostAttribute( 'excerpt' ) || '';
		} else {
			var t = document.getElementById( 'title' );
			var c = document.getElementById( 'content' );
			var ex = document.getElementById( 'excerpt' );
			var slug = document.getElementById( 'post_name' );
			s.title = t ? t.value : '';
			if ( window.tinyMCE && tinyMCE.get( 'content' ) && ! tinyMCE.get( 'content' ).isHidden() ) {
				s.content = tinyMCE.get( 'content' ).getContent();
			} else {
				s.content = c ? c.value : '';
			}
			s.excerpt = ex ? ex.value : '';
			s.slug = ( slug && slug.value ) || s.slug;
		}
		if ( cfg.extraContent ) {
			s.content += '\n' + cfg.extraContent;
		}
		return s;
	}

	function plain( html ) {
		var d = document.createElement( 'div' );
		d.innerHTML = html;
		return d.textContent.replace( /\s+/g, ' ' ).trim();
	}

	/* Exact keyphrase match (green = perfect match, orange = not) ---------- */

	function norm( s ) {
		return ' ' + ( String( s ).toLowerCase().match( /[\p{L}\p{N}]+/gu ) || [] ).join( ' ' ) + ' ';
	}

	/** True when the whole keyphrase appears as an exact word sequence (no stemming, no synonyms). */
	function exactMatch( kw, text ) {
		var k = norm( kw ).trim();
		return k !== '' && norm( text ).indexOf( ' ' + k + ' ' ) !== -1;
	}

	function matchState( kw, found ) {
		if ( ! String( kw || '' ).trim() ) {
			return { cls: 'is-none', text: '', label: '' };
		}
		return found
			? { cls: 'is-good', text: '\u2713', label: __( 'Perfect match: the exact keyphrase appears in your text.' ) }
			: { cls: 'is-ok', text: '!', label: __( 'No exact match: the exact keyphrase does not appear in your text.' ) };
	}

	function setMatch( el, kw, found ) {
		if ( ! el ) {
			return;
		}
		var m = matchState( kw, found );
		el.className = 'seo-match ' + m.cls;
		el.textContent = m.text;
		el.title = m.label;
		el.setAttribute( 'aria-label', m.label );
		el.setAttribute( 'role', 'img' );
	}

	function matchHtml( kw, found ) {
		var m = matchState( kw, found );
		return '<span class="seo-match ' + m.cls + '" role="img" title="' + escapeHtml( m.label ) + '" aria-label="' + escapeHtml( m.label ) + '">' + m.text + '</span>';
	}

	/* Replacement variables (client-side preview) -------------------------- */

	function tidy( s ) {
		s = s.replace( /\s+/g, ' ' ).trim();
		var sep = cfg.sep || '-';
		var q = sep.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
		s = s.replace( new RegExp( '(?:\\s*' + q + '\\s+){2,}', 'g' ), ' ' + sep + ' ' );
		s = s.replace( new RegExp( '^\\s*' + q + '(?=\\s|$)\\s*' ), '' ).replace( new RegExp( '(?:^|\\s)' + q + '\\s*$' ), '' );
		return s.trim();
	}

	function evaluate( tpl, st ) {
		var excerpt = st.excerpt || plain( st.content ).slice( 0, 156 );
		var map = {
			title: st.title, sitename: cfg.siteName, sitedesc: cfg.siteDesc, sep: cfg.sep, page: '', pagenumber: '', pagetotal: '',
			primary_category: cfg.primaryTerm, category: cfg.primaryTerm, excerpt: excerpt, excerpt_only: st.excerpt,
			date: new Date().toLocaleDateString(), modified: new Date().toLocaleDateString(), currentyear: cfg.currentYear, currentmonth: cfg.currentMonth,
			name: cfg.authorName, pt_single: cfg.ptSingle, pt_plural: cfg.ptPlural, focuskw: val( 'focuskw' ), id: String( cfg.postId )
		};
		return tidy( String( tpl ).replace( /%%([a-zA-Z0-9_\-]+)%%/g, function ( m, k ) { return map[ k ] || ''; } ) );
	}

	/* Text width ----------------------------------------------------------- */

	var canvas = document.createElement( 'canvas' ).getContext( '2d' );
	function textWidth( str, font ) {
		canvas.font = font || '20px Arial';
		return Math.round( canvas.measureText( str ).width );
	}

	/* SERP preview + meters ------------------------------------------------ */

	var serp = $( '[data-seo-serp]' );
	function permalink( slug ) {
		return ( cfg.permalink || cfg.home ).replace( /%(post|page)name%/, slug || '' );
	}

	function prettyUrl( url ) {
		try {
			var u = new URL( url );
			var parts = u.pathname.split( '/' ).filter( Boolean );
			return u.host + ( parts.length ? ' › ' + parts.join( ' › ' ) : '' );
		} catch ( e ) {
			return url;
		}
	}

	function setMeter( name, ratio, state ) {
		var m = $( '[data-seo-meter="' + name + '"] span' );
		if ( m ) {
			m.style.width = Math.min( 100, Math.round( ratio * 100 ) ) + '%';
			m.className = 'is-' + state;
		}
	}

	var current = { seoTitle: '', desc: '', titleWidth: 0 };

	/* Images: featured / product image, gallery and thumbnail ------------- */

	var mediaMeta = {};
	var pendingMedia = {};
	if ( cfg.thumbnailId && cfg.thumbnail ) {
		mediaMeta[ cfg.thumbnailId ] = { thumb: cfg.thumbnail, alt: cfg.thumbnailAlt || '' };
	}
	( cfg.gallery || [] ).forEach( function ( g ) {
		mediaMeta[ g.id ] = { thumb: g.thumb, alt: g.alt || '' };
	} );

	/** Featured image id: >0 set, 0 none, null when it cannot be read. */
	function featuredId() {
		var ed = blockEditor();
		if ( ed ) {
			var v = ed.getEditedPostAttribute( 'featured_media' );
			return typeof v === 'undefined' || v === null ? null : ( parseInt( v, 10 ) || 0 );
		}
		var f = document.getElementById( '_thumbnail_id' ) || document.querySelector( 'input[name="_thumbnail_id"]' );
		if ( ! f ) {
			return null;
		}
		var n = parseInt( f.value, 10 );
		return n > 0 ? n : 0;
	}

	function galleryIds() {
		var f = document.getElementById( 'product_image_gallery' );
		if ( f ) {
			return f.value.split( ',' ).map( function ( x ) { return parseInt( x, 10 ); } ).filter( Boolean );
		}
		return ( cfg.gallery || [] ).map( function ( g ) { return g.id; } );
	}

	function loadMedia( id ) {
		if ( pendingMedia[ id ] || ! cfg.wpRestUrl ) {
			return;
		}
		pendingMedia[ id ] = true;
		fetch( restJoin( cfg.wpRestUrl, 'media/' + id + '?_fields=source_url,alt_text,media_details' ), { credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce } } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( d ) {
				var sizes = d && d.media_details && d.media_details.sizes;
				mediaMeta[ id ] = {
					thumb: ( sizes && sizes.medium && sizes.medium.source_url ) || ( d && d.source_url ) || '',
					alt: ( d && d.alt_text ) || ''
				};
				schedule();
			} )
			.catch( function () { mediaMeta[ id ] = { thumb: '', alt: '' }; } );
	}

	function firstContentImage( html ) {
		var m = /<img[^>]+src=["']([^"']+)["']/i.exec( html || '' );
		return m ? m[ 1 ] : '';
	}

	/** Featured image first (the product image in WooCommerce), then the first gallery image, then the first image in the text. */
	function thumbUrl( st ) {
		var id = featuredId();
		var gal = galleryIds();
		if ( id === null ) {
			return cfg.thumbnail || ( gal.length && mediaMeta[ gal[ 0 ] ] ? mediaMeta[ gal[ 0 ] ].thumb : '' ) || firstContentImage( st.content );
		}
		if ( id > 0 ) {
			if ( mediaMeta[ id ] ) {
				return mediaMeta[ id ].thumb;
			}
			loadMedia( id );
			return '';
		}
		if ( gal.length ) {
			if ( mediaMeta[ gal[ 0 ] ] ) {
				return mediaMeta[ gal[ 0 ] ].thumb;
			}
			loadMedia( gal[ 0 ] );
		}
		return firstContentImage( st.content );
	}

	/** Images outside the text that count for the image analysis (featured + gallery). */
	function extraImages() {
		var out = [];
		var id = featuredId();
		if ( id > 0 ) {
			if ( ! mediaMeta[ id ] ) {
				loadMedia( id );
			}
			out.push( { alt: mediaMeta[ id ] ? mediaMeta[ id ].alt : '' } );
		} else if ( id === null && cfg.thumbnailId ) {
			out.push( { alt: cfg.thumbnailAlt || '' } );
		}
		galleryIds().forEach( function ( gid ) {
			if ( ! mediaMeta[ gid ] ) {
				loadMedia( gid );
			}
			out.push( { alt: mediaMeta[ gid ] ? mediaMeta[ gid ].alt : '' } );
		} );
		return out;
	}

	function renderSerp( st ) {
		var titleTpl = val( 'title' ) || cfg.titleTemplate;
		var descTpl = val( 'metadesc' ) || cfg.descTemplate;
		var title = evaluate( titleTpl, st );
		var desc = evaluate( descTpl, st ) || plain( st.content ).slice( 0, 156 );
		current.seoTitle = title;
		current.desc = evaluate( descTpl, st );
		current.titleWidth = textWidth( title, '20px Arial' );

		if ( serp ) {
			$( '[data-seo-serp-name]', serp ).textContent = cfg.siteName;
			$( '[data-seo-serp-url]', serp ).textContent = prettyUrl( permalink( st.slug ) );
			$( '[data-seo-serp-title]', serp ).textContent = title;
			$( '[data-seo-serp-desc]', serp ).textContent = desc;
			var thumb = $( '[data-seo-serp-thumb]', serp );
			var src = thumbUrl( st );
			if ( thumb ) {
				if ( src ) {
					if ( thumb.getAttribute( 'src' ) !== src ) {
						thumb.src = src;
					}
					thumb.hidden = false;
				} else {
					thumb.hidden = true;
					thumb.removeAttribute( 'src' );
				}
			}
		}
		var tw = current.titleWidth;
		setMeter( 'title', tw / 600, tw > 600 ? 'bad' : ( tw < 400 ? 'ok' : 'good' ) );
		var dl = current.desc.length;
		setMeter( 'desc', dl / 156, dl === 0 ? 'bad' : ( dl < 120 || dl > 156 ? 'ok' : 'good' ) );
	}

	var thumbEl = serp ? $( '[data-seo-serp-thumb]', serp ) : null;
	if ( thumbEl ) {
		thumbEl.addEventListener( 'error', function () { thumbEl.hidden = true; } );
	}

	$$( '[data-seo-serp-mode]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var mode = btn.getAttribute( 'data-seo-serp-mode' );
			$$( '[data-seo-serp-mode]' ).forEach( function ( b ) { b.classList.toggle( 'is-active', b === btn ); } );
			var card = $( '[data-seo-serp-card]' );
			card.classList.toggle( 'seo-serp__card--mobile', mode === 'mobile' );
			card.classList.toggle( 'seo-serp__card--desktop', mode === 'desktop' );
		} );
	} );

	/* Variable insertion --------------------------------------------------- */

	$$( '[data-seo-insert-var]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var target = field( btn.getAttribute( 'data-seo-target' ) );
			if ( ! target ) {
				return;
			}
			var v = btn.getAttribute( 'data-seo-insert-var' );
			var s = target.selectionStart || target.value.length;
			var e = target.selectionEnd || s;
			target.value = target.value.slice( 0, s ) + v + target.value.slice( e );
			target.focus();
			target.selectionStart = target.selectionEnd = s + v.length;
			schedule();
		} );
	} );

	/* Related keyphrases --------------------------------------------------- */

	var extraList = $( '[data-seo-extra-list]' );
	var extraInput = field( 'extra_kw' );
	var extra = [];
	try {
		extra = JSON.parse( extraInput ? extraInput.value || '[]' : '[]' ) || [];
	} catch ( e ) {
		extra = [];
	}

	function syncExtra() {
		if ( extraInput ) {
			extraInput.value = JSON.stringify( extra.filter( function ( e ) { return e.keyword; } ) );
		}
	}

	function renderExtra() {
		if ( ! extraList ) {
			return;
		}
		extraList.innerHTML = '';
		extra.forEach( function ( e, i ) {
			var row = document.createElement( 'div' );
			row.className = 'seo-extra';
			row.innerHTML = '<span class="seo-match is-none" data-seo-match></span><input type="text" class="widefat" placeholder="' + __( 'Related keyphrase' ) + '" /><input type="text" class="widefat" placeholder="' + __( 'Synonyms' ) + '" /><button type="button" class="button-link seo-extra__remove" aria-label="' + __( 'Remove' ) + '">&times;</button>';
			var inputs = row.querySelectorAll( 'input' );
			inputs[ 0 ].value = e.keyword || '';
			inputs[ 1 ].value = e.synonyms || '';
			inputs[ 0 ].addEventListener( 'input', function () { e.keyword = inputs[ 0 ].value; syncExtra(); schedule(); } );
			inputs[ 1 ].addEventListener( 'input', function () { e.synonyms = inputs[ 1 ].value; syncExtra(); schedule(); } );
			row.querySelector( 'button' ).addEventListener( 'click', function () { extra.splice( i, 1 ); renderExtra(); syncExtra(); schedule(); } );
			extraList.appendChild( row );
		} );
		var add = $( '[data-seo-extra-add]' );
		if ( add ) {
			add.hidden = extra.length >= 4;
		}
	}

	var addBtn = $( '[data-seo-extra-add]' );
	if ( addBtn ) {
		addBtn.addEventListener( 'click', function () {
			if ( extra.length < 4 ) {
				extra.push( { keyword: '', synonyms: '' } );
				renderExtra();
			}
		} );
	}
	renderExtra();

	/* Media picker --------------------------------------------------------- */

	root.addEventListener( 'click', function ( e ) {
		var pick = e.target.closest( '[data-seo-image-pick]' );
		var clear = e.target.closest( '[data-seo-image-clear]' );
		if ( ! pick && ! clear ) {
			return;
		}
		var wrap = e.target.closest( '[data-seo-image]' );
		var url = $( '[data-seo-image-url]', wrap );
		var id = $( '[data-seo-image-id]', wrap );
		var img = $( '[data-seo-image-preview]', wrap );
		var rm = $( '[data-seo-image-clear]', wrap );
		if ( clear ) {
			url.value = '';
			id.value = '';
			img.hidden = true;
			rm.hidden = true;
			return;
		}
		if ( ! window.wp || ! wp.media ) {
			return;
		}
		var frame = wp.media( { multiple: false, library: { type: 'image' } } );
		frame.on( 'select', function () {
			var a = frame.state().get( 'selection' ).first().toJSON();
			url.value = a.url;
			id.value = a.id;
			img.src = a.url;
			img.hidden = false;
			rm.hidden = false;
		} );
		frame.open();
	} );

	/* Match badge next to the focus keyphrase ------------------------------ */

	var focusInput = field( 'focuskw' );
	var focusBadge = null;
	if ( focusInput ) {
		focusBadge = document.createElement( 'span' );
		focusBadge.className = 'seo-match is-none';
		focusBadge.setAttribute( 'data-seo-match-focus', '' );
		focusInput.parentNode.classList.add( 'seo-has-badge' );
		focusInput.parentNode.insertBefore( focusBadge, focusInput.nextSibling );
	}

	/* Analysis ------------------------------------------------------------- */

	var used = null;
	var lastUsedKw = null;

	function dotClass( rating ) {
		return 'seo-dot seo-dot--' + ( rating || 'none' );
	}

	function listHtml( items ) {
		return '<ul class="seo-results">' + items.map( function ( a ) {
			return '<li class="seo-result"><span class="' + dotClass( a.rating ) + '"></span><span>' + escapeHtml( a.text ) + '</span>' + fixHtml( a ) + '</li>';
		} ).join( '' ) + '</ul>';
	}

	/** Button for the AI panel, which handles the click. */
	function fixHtml( a ) {
		var ai = window.seoSuiteAIEditor;
		if ( ! ai || ! a.id || ( a.rating !== 'bad' && a.rating !== 'ok' ) || ! document.querySelector( '[data-seo-ai-box]' ) ) { return ''; }
		return ' <button type="button" class="button-link" data-seo-fix="' + escapeHtml( a.id ) + '" data-seo-fix-text="' + escapeHtml( a.text ) + '">' + escapeHtml( __( 'Fix with AI' ) ) + '</button>';
	}

	function escapeHtml( s ) {
		return String( s ).replace( /[&<>"']/g, function ( c ) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ]; } );
	}

	function setDot( name, rating ) {
		var d = $( '[data-seo-score-dot="' + name + '"]' );
		if ( d ) {
			d.className = dotClass( rating );
		}
	}

	function ratingScore( list, id ) {
		var item = list.filter( function ( a ) { return a.id === id; } )[ 0 ];
		return item ? { good: 90, ok: 60, bad: 30 }[ item.rating ] : '';
	}

	function runAnalysis() {
		var st = state();
		renderSerp( st );

		var kw = val( 'focuskw' ).trim();
		var bodyText = plain( st.content );
		setMatch( focusBadge, kw, exactMatch( kw, bodyText ) );
		if ( extraList ) {
			$$( '[data-seo-match]', extraList ).forEach( function ( badge, i ) {
				var e = extra[ i ];
				setMatch( badge, e ? e.keyword : '', e ? exactMatch( e.keyword, bodyText ) : false );
			} );
		}
		if ( cfg.features.seo && kw !== lastUsedKw ) {
			lastUsedKw = kw;
			used = null;
			if ( kw ) {
				fetchUsed( kw );
			}
		}

		var res = A.run( {
			html: st.content,
			title: current.seoTitle,
			titleWidth: current.titleWidth,
			metaDesc: current.desc,
			slug: st.slug,
			keyphrase: kw,
			synonyms: val( 'kw_synonyms' ),
			extra: extra.filter( function ( e ) { return e.keyword; } ),
			used: kw ? used : undefined,
			cornerstone: field( 'cornerstone' ) ? field( 'cornerstone' ).checked : false,
			homeHost: ( function () { try { return new URL( cfg.home ).hostname; } catch ( e ) { return ''; } }() ),
			extraImages: extraImages(),
			features: cfg.features
		} );

		if ( res.seo ) {
			var html = listHtml( res.seo.items );
			res.extra.forEach( function ( e ) {
				html += '<h4 class="seo-results__heading">' + matchHtml( e.keyword, exactMatch( e.keyword, bodyText ) ) + '<span class="' + dotClass( e.summary.rating ) + '"></span>' + escapeHtml( e.keyword ) + '</h4>' + listHtml( e.items );
			} );
			var p = $( '[data-seo-apanel="seo"]' );
			if ( p ) {
				p.innerHTML = html;
			}
			var seoSummary = res.seo.summary;
			if ( res.extra.length ) {
				var all = res.seo.items.concat.apply( res.seo.items, res.extra.map( function ( e ) { return e.items; } ) );
				seoSummary = A.summarize( all );
			}
			setDot( 'seo', seoSummary.rating );
			setScore( 'seo_score', kw || res.extra.length ? seoSummary.score : '' );
			setScore( 'title_score', ratingScore( res.seo.general, 'titleWidth' ) );
			setScore( 'desc_score', ratingScore( res.seo.general, 'metaLength' ) );
		}
		if ( res.readability ) {
			var rp = $( '[data-seo-apanel="readability"]' );
			if ( rp ) {
				rp.innerHTML = listHtml( res.readability.items );
			}
			setDot( 'readability', res.readability.summary.rating );
			setScore( 'readability_score', res.readability.summary.score );
		}
		if ( res.inclusive ) {
			var ip = $( '[data-seo-apanel="inclusive"]' );
			if ( ip ) {
				ip.innerHTML = listHtml( res.inclusive.items );
			}
			setDot( 'inclusive', res.inclusive.summary.rating );
			setScore( 'inclusive_score', res.inclusive.summary.score );
		}
	}

	function setScore( key, v ) {
		var f = field( key );
		if ( f ) {
			f.value = v === '' || v === null || typeof v === 'undefined' ? '' : v;
		}
	}

	/* REST ----------------------------------------------------------------- */

	/* With plain permalinks the base already has "?rest_route=", so the path's own query starts with "&". */
	function restJoin( base, path ) { return base.indexOf( '?' ) !== -1 ? base + path.replace( '?', '&' ) : base + path; }

	function api( path, method, body ) {
		var opts = { method: method || 'GET', credentials: 'same-origin', headers: { 'X-WP-Nonce': cfg.nonce } };
		if ( body ) {
			opts.headers[ 'Content-Type' ] = 'application/json';
			opts.body = JSON.stringify( body );
		}
		return fetch( restJoin( cfg.restUrl, path ), opts ).then( function ( r ) { return r.json(); } );
	}

	var usedTimer;
	function fetchUsed( kw ) {
		window.clearTimeout( usedTimer );
		usedTimer = window.setTimeout( function () {
			api( 'editor/keyphrase-usage?post_id=' + cfg.postId + '&keyphrase=' + encodeURIComponent( kw ) ).then( function ( data ) {
				if ( kw === val( 'focuskw' ).trim() && typeof data.count === 'number' ) {
					used = data.count;
					runAnalysis();
				}
			} ).catch( function () {} );
		}, 700 );
	}

	var insightsTimer;
	function scheduleInsights( delay ) {
		if ( ! cfg.features.insights && ! cfg.features.links ) {
			return;
		}
		window.clearTimeout( insightsTimer );
		insightsTimer = window.setTimeout( loadInsights, typeof delay === 'number' ? delay : 2500 );
	}

	function loadInsights() {
		var panel = $( '[data-seo-apanel="insights"]' );
		if ( ! panel || activeAnalysis !== 'insights' ) {
			return;
		}
		var st = state();
		api( 'editor/insights', 'POST', { post_id: cfg.postId, title: st.title, content: st.content } ).then( function ( d ) {
			var html = '';
			if ( cfg.features.insights ) {
				html += '<h4 class="seo-results__heading">' + __( 'Reading time' ) + '</h4><p>' + sprintf( __( '%1$d minute(s), %2$d words' ), d.reading, d.count ) + '</p>';
				html += '<h4 class="seo-results__heading">' + __( 'Prominent words' ) + '</h4><p>' + ( d.words.length ? d.words.map( function ( w ) { return '<span class="seo-chip">' + escapeHtml( w ) + '</span>'; } ).join( ' ' ) : __( 'Write more to see prominent words.' ) ) + '</p>';
			}
			if ( cfg.features.links ) {
				html += '<h4 class="seo-results__heading">' + __( 'Related content to link to' ) + '</h4>';
				if ( d.related && d.related.length ) {
					html += '<ul class="seo-related">' + d.related.map( function ( p ) {
						return '<li><span>' + escapeHtml( p.title ) + '</span> <button type="button" class="button-link" data-seo-copy-link="' + escapeHtml( p.url ) + '">' + __( 'Copy link' ) + '</button></li>';
					} ).join( '' ) + '</ul>';
				} else {
					html += '<p>' + __( 'No related published content found yet.' ) + '</p>';
				}
			}
			panel.innerHTML = html;
		} ).catch( function () {} );
	}

	root.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '[data-seo-copy-link]' );
		if ( b && navigator.clipboard ) {
			navigator.clipboard.writeText( b.getAttribute( 'data-seo-copy-link' ) ).then( function () {
				b.textContent = __( 'Copied' );
			} );
		}
	} );

	/* Scheduling ----------------------------------------------------------- */

	var timer;
	function schedule() {
		window.clearTimeout( timer );
		timer = window.setTimeout( function () {
			runAnalysis();
			if ( activeAnalysis === 'insights' ) {
				scheduleInsights();
			}
		}, 500 );
	}

	[ 'focuskw', 'kw_synonyms', 'title', 'metadesc', 'cornerstone' ].forEach( function ( k ) {
		var f = field( k );
		if ( f ) {
			f.addEventListener( 'input', schedule );
			f.addEventListener( 'change', schedule );
		}
	} );

	[ 'title', 'content', 'excerpt', 'post_name' ].forEach( function ( id ) {
		var el = document.getElementById( id );
		if ( el ) {
			el.addEventListener( 'input', schedule );
			el.addEventListener( 'change', schedule );
		}
	} );

	if ( window.jQuery ) {
		window.jQuery( document ).on( 'tinymce-editor-init', function ( e, editor ) {
			if ( editor.id === 'content' ) {
				editor.on( 'input keyup change', schedule );
			}
		} );
	}

	[ 'postimagediv', 'woocommerce-product-images' ].forEach( function ( boxId ) {
		var box = document.getElementById( boxId );
		if ( box && window.MutationObserver ) {
			new MutationObserver( schedule ).observe( box, { childList: true, subtree: true, attributes: true } );
		}
	} );

	var ed = blockEditor();
	if ( ed && wp.data.subscribe ) {
		var last = '';
		wp.data.subscribe( function () {
			var s = blockEditor();
			if ( ! s ) {
				return;
			}
			var sig = ( s.getEditedPostAttribute( 'title' ) || '' ) + '|' + ( s.getEditedPostAttribute( 'slug' ) || '' ) + '|' + ( s.getEditedPostAttribute( 'excerpt' ) || '' ) + '|' + ( s.getEditedPostContent ? s.getEditedPostContent().length : 0 ) + '|' + ( s.getEditedPostAttribute( 'featured_media' ) || 0 );
			if ( sig !== last ) {
				last = sig;
				schedule();
			}
		} );
	}

	window.setTimeout( runAnalysis, 600 );
}() );
