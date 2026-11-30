/* SEO Suite content analysis. Pure functions: no DOM access except parsing the given HTML. */
( function ( global ) {
	'use strict';

	var i18n = global.wp && global.wp.i18n ? global.wp.i18n : { __: function ( s ) { return s; }, _n: function ( a, b, n ) { return n === 1 ? a : b; }, sprintf: function ( s ) { var a = Array.prototype.slice.call( arguments, 1 ); var i = 0; return s.replace( /%(\d\$)?[sd]/g, function () { return a[ i++ ]; } ); } };
	var __ = function ( s ) { return i18n.__( s, 'seo-suite' ); };
	var _n = function ( a, b, n ) { return i18n._n( a, b, n, 'seo-suite' ); };
	var sprintf = i18n.sprintf;

	var FUNCTION_WORDS = new Set( 'a an the of in on at to for with by from and or but if as is are was were be been it its this that these those i you he she we they my your our their his her not no so than then there'.split( ' ' ) );

	/* Text helpers --------------------------------------------------------- */

	function tokens( str ) {
		// Vowel signs stay with their letter (Bengali, Hindi, Arabic); Chinese and Japanese count per character.
		var out = [];
		( String( str ).toLowerCase().match( /[\p{Script=Han}\p{Script=Hiragana}\p{Script=Katakana}]|(?:(?![\p{Script=Han}\p{Script=Hiragana}\p{Script=Katakana}])[\p{L}\p{N}][\p{M}\u200c\u200d]*)+/gu ) || [] ).forEach( function ( w ) {
			// Thai, Lao, Khmer and Burmese are written without spaces.
			if ( /[\p{Script=Thai}\p{Script=Lao}\p{Script=Khmer}\p{Script=Myanmar}]/u.test( w ) && global.Intl && global.Intl.Segmenter ) {
				Array.from( new global.Intl.Segmenter( undefined, { granularity: 'word' } ).segment( w ) ).forEach( function ( s ) { if ( s.isWordLike ) { out.push( s.segment ); } } );
			} else {
				out.push( w );
			}
		} );
		return out;
	}

	function stem( w ) {
		if ( w.length <= 4 ) {
			return w;
		}
		var rules = [ [ /ies$/, 'y' ], [ /([^aeiou])ing$/, '$1' ], [ /([^aeiou])ed$/, '$1' ], [ /ly$/, '' ], [ /([^s])es$/, '$1' ], [ /([^su])s$/, '$1' ] ];
		for ( var i = 0; i < rules.length; i++ ) {
			if ( rules[ i ][ 0 ].test( w ) ) {
				var n = w.replace( rules[ i ][ 0 ], rules[ i ][ 1 ] );
				if ( n.length >= 3 ) {
					return n;
				}
			}
		}
		return w;
	}

	function contentStems( str ) {
		return tokens( str ).filter( function ( w ) { return ! FUNCTION_WORDS.has( w ); } ).map( stem );
	}

	function parse( html ) {
		var doc = new DOMParser().parseFromString( '<body>' + ( html || '' ) + '</body>', 'text/html' );
		Array.prototype.forEach.call( doc.querySelectorAll( 'script,style,noscript' ), function ( n ) { n.remove(); } );
		var q = function ( sel ) { return Array.prototype.slice.call( doc.querySelectorAll( sel ) ); };
		return {
			paragraphs: q( 'p' ).map( function ( p ) { return p.textContent.replace( /\s+/g, ' ' ).trim(); } ).filter( Boolean ),
			headings: q( 'h1,h2,h3,h4,h5,h6' ).map( function ( h ) { return { level: +h.tagName.charAt( 1 ), text: h.textContent.trim() }; } ),
			images: q( 'img' ).map( function ( i ) { return { alt: i.getAttribute( 'alt' ) || '' }; } ),
			links: q( 'a[href]' ).map( function ( a ) { return a.getAttribute( 'href' ); } ),
			text: doc.body.textContent.replace( /\s+/g, ' ' ).trim(),
			doc: doc
		};
	}

	function sentences( paragraphs ) {
		var out = [];
		paragraphs.forEach( function ( p ) {
			( p.match( /[^.!?]+[.!?]*/g ) || [] ).forEach( function ( s ) {
				s = s.trim();
				if ( tokens( s ).length > 0 ) {
					out.push( s );
				}
			} );
		} );
		return out;
	}

	function syllables( word ) {
		word = word.toLowerCase().replace( /[^a-z]/g, '' );
		if ( ! word ) {
			return 0;
		}
		if ( word.length <= 3 ) {
			return 1;
		}
		word = word.replace( /(?:[^laeiouy]es|ed|[^laeiouy]e)$/, '' ).replace( /^y/, '' );
		var m = word.match( /[aeiouy]{1,2}/g );
		return m ? m.length : 1;
	}

	/* Keyphrase matching --------------------------------------------------- */

	function forms( keyphrase, synonyms ) {
		var list = [ keyphrase ].concat( ( synonyms || '' ).split( ',' ) );
		return list.map( function ( f ) { return contentStems( f.trim() ); } ).filter( function ( f ) { return f.length; } );
	}

	function hasAll( formStems, textStems ) {
		var set = new Set( textStems );
		return formStems.every( function ( s ) { return set.has( s ); } );
	}

	function anyForm( fs, text ) {
		var stems = contentStems( text );
		return fs.some( function ( f ) { return hasAll( f, stems ); } );
	}

	function occurrences( fs, text ) {
		var stems = contentStems( text );
		var count = 0;
		fs.forEach( function ( f ) {
			for ( var i = 0; i + f.length <= stems.length; i++ ) {
				var ok = true;
				for ( var j = 0; j < f.length; j++ ) {
					if ( stems[ i + j ] !== f[ j ] ) {
						ok = false;
						break;
					}
				}
				if ( ok ) {
					count++;
					i += f.length - 1;
				}
			}
		} );
		return count;
	}

	function r( id, rating, text ) {
		return { id: id, rating: rating, text: text };
	}

	/* SEO assessments ------------------------------------------------------ */

	function seoGeneral( c ) {
		var out = [];
		var words = tokens( c.text ).length;
		var minWords = c.cornerstone ? 900 : 300;

		if ( words >= minWords ) {
			out.push( r( 'textLength', 'good', sprintf( __( 'Text length: The text contains %d words. Good job!' ), words ) ) );
		} else if ( words >= minWords * 0.83 ) {
			out.push( r( 'textLength', 'ok', sprintf( __( 'Text length: The text contains %1$d words. This is slightly below the recommended minimum of %2$d words. Add a bit more copy.' ), words, minWords ) ) );
		} else {
			out.push( r( 'textLength', 'bad', sprintf( __( 'Text length: The text contains %1$d words. This is far below the recommended minimum of %2$d words. Add more content.' ), words, minWords ) ) );
		}

		var dl = ( c.metaDesc || '' ).length;
		if ( dl === 0 ) {
			out.push( r( 'metaLength', 'bad', __( 'Meta description length: No meta description has been specified. Search engines will display copy from the page instead. Write one!' ) ) );
		} else if ( dl < 120 ) {
			out.push( r( 'metaLength', 'ok', sprintf( __( 'Meta description length: The meta description is too short (%d characters). Up to 156 characters are available.' ), dl ) ) );
		} else if ( dl > 156 ) {
			out.push( r( 'metaLength', 'ok', sprintf( __( 'Meta description length: The meta description is over 156 characters (%d). Shorten it so it is not cut off.' ), dl ) ) );
		} else {
			out.push( r( 'metaLength', 'good', __( 'Meta description length: Well done!' ) ) );
		}

		var tw = c.titleWidth;
		if ( ! c.title ) {
			out.push( r( 'titleWidth', 'bad', __( 'SEO title width: Please create an SEO title.' ) ) );
		} else if ( tw > 600 ) {
			out.push( r( 'titleWidth', 'bad', __( 'SEO title width: The SEO title is wider than the viewable limit. Try to make it shorter.' ) ) );
		} else if ( tw < 400 ) {
			out.push( r( 'titleWidth', 'ok', __( 'SEO title width: The SEO title is too short. Use the space to add keyphrase variations or create compelling call-to-action copy.' ) ) );
		} else {
			out.push( r( 'titleWidth', 'good', __( 'SEO title width: Good job!' ) ) );
		}

		var host = c.homeHost || '';
		var internal = 0;
		var external = 0;
		c.links.forEach( function ( href ) {
			if ( /^(#|mailto:|tel:)/i.test( href ) ) {
				return;
			}
			if ( /^\//.test( href ) && ! /^\/\//.test( href ) ) {
				internal++;
				return;
			}
			try {
				var u = new URL( href, 'http://' + host );
				if ( u.hostname === host ) {
					internal++;
				} else {
					external++;
				}
			} catch ( e ) {
				internal++;
			}
		} );
		out.push( internal > 0
			? r( 'internalLinks', 'good', sprintf( _n( 'Internal links: You have %d internal link.', 'Internal links: You have %d internal links.', internal ), internal ) )
			: r( 'internalLinks', 'ok', __( 'Internal links: No internal links appear in this page. Add some.' ) ) );
		out.push( external > 0
			? r( 'outboundLinks', 'good', __( 'Outbound links: Good job!' ) )
			: r( 'outboundLinks', 'ok', __( 'Outbound links: No outbound links appear in this page. Add some.' ) ) );

		var h1 = c.headings.filter( function ( h ) { return h.level === 1; } ).length;
		out.push( h1 === 0
			? r( 'singleH1', 'good', __( 'Single title: You do not have multiple H1 headings in the content. Good job!' ) )
			: r( 'singleH1', 'bad', __( 'Single title: H1s should only be used as your main title. Find all H1s in your text that are not your main title and change them to a lower heading level.' ) ) );
		return out;
	}

	function seoKeyword( c, keyphrase, synonyms, used ) {
		var out = [];
		var fs = forms( keyphrase, synonyms );
		if ( ! fs.length ) {
			return [ r( 'keyphraseSet', 'bad', __( 'Keyphrase: No focus keyphrase was set for this page. Set a keyphrase in order to calculate your SEO score.' ) ) ];
		}
		var kwWords = tokens( keyphrase ).length;
		out.push( kwWords <= 4
			? r( 'keyphraseLength', 'good', __( 'Keyphrase length: Good job!' ) )
			: r( 'keyphraseLength', 'bad', sprintf( __( 'Keyphrase length: The keyphrase is %d words long. That is more than the recommended maximum of 4 words. Make it shorter.' ), kwWords ) ) );

		var intro = c.paragraphs[ 0 ] || '';
		out.push( anyForm( fs, intro )
			? r( 'intro', 'good', __( 'Keyphrase in introduction: Well done!' ) )
			: r( 'intro', 'bad', __( 'Keyphrase in introduction: Your keyphrase or its synonyms do not appear in the first paragraph. Make sure the topic is clear immediately.' ) ) );

		var words = tokens( c.text ).length || 1;
		var count = occurrences( fs, c.text );
		var density = ( count / words ) * 100;
		if ( count === 0 ) {
			out.push( r( 'density', 'bad', __( 'Keyphrase density: The keyphrase was found 0 times. That is less than the recommended minimum of 2 times for a text of this length. Focus on your keyphrase!' ) ) );
		} else if ( density < 0.5 ) {
			out.push( r( 'density', 'ok', sprintf( _n( 'Keyphrase density: The keyphrase was found %d time. That is a bit low. Focus on your keyphrase!', 'Keyphrase density: The keyphrase was found %d times. That is a bit low. Focus on your keyphrase!', count ), count ) ) );
		} else if ( density <= 3 ) {
			out.push( r( 'density', 'good', sprintf( _n( 'Keyphrase density: The keyphrase was found %d time. This is great!', 'Keyphrase density: The keyphrase was found %d times. This is great!', count ), count ) ) );
		} else {
			out.push( r( 'density', 'bad', sprintf( __( 'Keyphrase density: The keyphrase was found %d times. That is more than the recommended maximum. Do not overoptimize!' ), count ) ) );
		}

		var tstems = contentStems( c.title || '' );
		var inTitle = fs.some( function ( f ) { return hasAll( f, tstems ); } );
		if ( ! inTitle ) {
			out.push( r( 'inTitle', 'bad', __( 'Keyphrase in SEO title: Not all the words from your keyphrase appear in the SEO title. Try to use the exact match of your keyphrase.' ) ) );
		} else {
			var first = fs[ 0 ][ 0 ];
			var pos = tstems.indexOf( first );
			out.push( pos <= Math.max( 1, Math.floor( tstems.length / 3 ) )
				? r( 'inTitle', 'good', __( 'Keyphrase in SEO title: The exact match of the keyphrase appears at the beginning of the SEO title. Good job!' ) )
				: r( 'inTitle', 'ok', __( 'Keyphrase in SEO title: The keyphrase appears in the SEO title, but not at the beginning. Try to move it to the start.' ) ) );
		}

		out.push( anyForm( fs, c.metaDesc || '' )
			? r( 'inMeta', 'good', __( 'Keyphrase in meta description: Keyphrase or synonym appear in the meta description. Well done!' ) )
			: r( 'inMeta', 'bad', __( 'Keyphrase in meta description: The meta description does not contain the keyphrase. Add it.' ) ) );

		var slugStems = contentStems( ( c.slug || '' ).replace( /-/g, ' ' ) );
		out.push( fs.some( function ( f ) { return hasAll( f, slugStems ); } )
			? r( 'inSlug', 'good', __( 'Keyphrase in slug: More than half of your keyphrase appears in the slug. That is great!' ) )
			: r( 'inSlug', 'bad', __( 'Keyphrase in slug: (Part of) your keyphrase does not appear in the slug. Change that!' ) ) );

		var subs = c.headings.filter( function ( h ) { return h.level === 2 || h.level === 3; } );
		if ( subs.length === 0 ) {
			out.push( r( 'subheadings', 'bad', __( 'Keyphrase in subheading: You are not using any higher-level subheadings containing the keyphrase or its synonyms. Add some.' ) ) );
		} else {
			var m = subs.filter( function ( h ) { return anyForm( fs, h.text ); } ).length;
			var share = m / subs.length;
			out.push( share >= 0.3 && share <= 0.75
				? r( 'subheadings', 'good', __( 'Keyphrase in subheading: Your H2 and H3 subheadings reflect the topic of your copy. Good job!' ) )
				: ( m === 0
					? r( 'subheadings', 'bad', __( 'Keyphrase in subheading: None of your H2 or H3 subheadings contain the keyphrase. Add it to some.' ) )
					: r( 'subheadings', 'ok', __( 'Keyphrase in subheading: The keyphrase appears in a very high or very low share of your subheadings. Aim for roughly a third to three quarters.' ) ) ) );
		}

		if ( c.images.length === 0 ) {
			out.push( r( 'imageAlt', 'bad', __( 'Image keyphrase: This page does not contain any images. Add some.' ) ) );
		} else {
			var withKw = c.images.filter( function ( i ) { return anyForm( fs, i.alt ); } ).length;
			out.push( withKw > 0
				? r( 'imageAlt', 'good', __( 'Image keyphrase: Good job!' ) )
				: r( 'imageAlt', 'bad', __( 'Image keyphrase: Images on this page do not have alt attributes that reflect the topic of your text. Add your keyphrase or synonyms to the alt tags.' ) ) );
		}

		if ( typeof used === 'number' ) {
			out.push( used === 0
				? r( 'used', 'good', __( 'Previously used keyphrase: You have not used this keyphrase before. Very good.' ) )
				: r( 'used', 'ok', sprintf( _n( 'Previously used keyphrase: You have used this keyphrase %d time before. Do not use your keyphrase more than once.', 'Previously used keyphrase: You have used this keyphrase %d times before. Do not use your keyphrase more than once.', used ), used ) ) );
		}
		return out;
	}

	/* Readability ---------------------------------------------------------- */

	var TRANSITIONS = [ 'accordingly', 'additionally', 'afterward', 'afterwards', 'albeit', 'also', 'although', 'altogether', 'another', 'basically', 'because', 'before', 'besides', 'but', 'certainly', 'consequently', 'conversely', 'finally', 'first', 'firstly', 'further', 'furthermore', 'hence', 'however', 'indeed', 'instead', 'likewise', 'meanwhile', 'moreover', 'nevertheless', 'next', 'nonetheless', 'otherwise', 'overall', 'second', 'secondly', 'similarly', 'since', 'so', 'specifically', 'still', 'subsequently', 'then', 'therefore', 'third', 'thus', 'together', 'ultimately', 'whereas', 'while', 'yet', 'for example', 'for instance', 'in addition', 'in conclusion', 'in fact', 'in order to', 'in other words', 'in short', 'in summary', 'as a result', 'as well as', 'on the other hand', 'on the contrary', 'above all', 'after all', 'even though', 'for this reason', 'in the end', 'to sum up', 'such as', 'that is', 'what is more' ];
	var TRANSITION_RE = new RegExp( '(^|[^\\p{L}])(' + TRANSITIONS.join( '|' ) + ')(?=[^\\p{L}]|$)', 'iu' );
	var PASSIVE_RE = /\b(am|is|are|was|were|be|been|being)\s+(?:\w+ly\s+)?(\w+ed|\w+en|known|made|done|given|seen|taken|written|built|found|held|kept|left|told|sent|shown|born|cut|put|set|run|brought|bought|thought|taught|caught)\b/i;

	function readability( c ) {
		var out = [];
		var sents = sentences( c.paragraphs );
		var words = tokens( c.text ).length;
		if ( words < 50 || sents.length < 2 ) {
			return [ r( 'textPresence', 'bad', __( 'Not enough content: Please add some content to enable a good readability analysis.' ) ) ];
		}

		var long = sents.filter( function ( s ) { return tokens( s ).length > 20; } ).length;
		var pct = ( long / sents.length ) * 100;
		out.push( pct <= 25
			? r( 'sentenceLength', 'good', __( 'Sentence length: Great!' ) )
			: ( pct <= 30
				? r( 'sentenceLength', 'ok', sprintf( __( 'Sentence length: %s%% of the sentences contain more than 20 words, which is slightly more than the recommended maximum of 25%%. Try to shorten some.' ), Math.round( pct ) ) )
				: r( 'sentenceLength', 'bad', sprintf( __( 'Sentence length: %s%% of the sentences contain more than 20 words, which is more than the recommended maximum of 25%%. Try to shorten the sentences.' ), Math.round( pct ) ) ) ) );

		var longParas = c.paragraphs.filter( function ( p ) { return tokens( p ).length > 150; } ).length;
		out.push( longParas === 0
			? r( 'paragraphLength', 'good', __( 'Paragraph length: None of the paragraphs are too long. Great job!' ) )
			: r( 'paragraphLength', 'bad', sprintf( _n( 'Paragraph length: %d paragraph contains more than the recommended maximum of 150 words. Shorten your paragraphs!', 'Paragraph length: %d paragraphs contain more than the recommended maximum of 150 words. Shorten your paragraphs!', longParas ), longParas ) ) );

		var long_sections = ( function () {
			var body = c.doc.body;
			var count = 0;
			var run = 0;
			Array.prototype.forEach.call( body.children, function ( el ) {
				if ( /^H[1-6]$/.test( el.tagName ) ) {
					run = 0;
				} else {
					run += tokens( el.textContent ).length;
					if ( run > 300 ) {
						count++;
						run = 0;
					}
				}
			} );
			return count;
		}() );
		out.push( long_sections === 0
			? r( 'subheadingDistribution', 'good', __( 'Subheading distribution: Great job!' ) )
			: ( long_sections === 1
				? r( 'subheadingDistribution', 'ok', __( 'Subheading distribution: 1 section of your text is longer than 300 words and is not separated by any subheadings. Add subheadings to improve readability.' ) )
				: r( 'subheadingDistribution', 'bad', sprintf( __( 'Subheading distribution: %d sections of your text are longer than 300 words and are not separated by any subheadings. Add subheadings to improve readability.' ), long_sections ) ) ) );

		var passive = sents.filter( function ( s ) { return PASSIVE_RE.test( s ); } ).length;
		var ppct = ( passive / sents.length ) * 100;
		out.push( ppct <= 10
			? r( 'passive', 'good', __( 'Passive voice: You are using enough active voice. That is great!' ) )
			: ( ppct <= 15
				? r( 'passive', 'ok', sprintf( __( 'Passive voice: %s%% of the sentences contain passive voice, which is more than the recommended maximum of 10%%. Try to use their active counterparts.' ), Math.round( ppct ) ) )
				: r( 'passive', 'bad', sprintf( __( 'Passive voice: %s%% of the sentences contain passive voice, which is more than the recommended maximum of 10%%. Try to use their active counterparts.' ), Math.round( ppct ) ) ) ) );

		var withTr = sents.filter( function ( s ) { return TRANSITION_RE.test( s ); } ).length;
		var tpct = ( withTr / sents.length ) * 100;
		out.push( tpct >= 30
			? r( 'transitions', 'good', __( 'Transition words: Well done!' ) )
			: ( tpct >= 20
				? r( 'transitions', 'ok', sprintf( __( 'Transition words: Only %s%% of the sentences contain transition words, which is not enough. Use more of them.' ), Math.round( tpct ) ) )
				: r( 'transitions', 'bad', sprintf( __( 'Transition words: Only %s%% of the sentences contain transition words, which is not enough. Use more of them.' ), Math.round( tpct ) ) ) ) );

		var runs = 0;
		var streak = 1;
		for ( var i = 1; i < sents.length; i++ ) {
			var a = tokens( sents[ i - 1 ] )[ 0 ];
			var b = tokens( sents[ i ] )[ 0 ];
			if ( a && a === b ) {
				streak++;
				if ( streak === 3 ) {
					runs++;
				}
			} else {
				streak = 1;
			}
		}
		out.push( runs === 0
			? r( 'consecutive', 'good', __( 'Consecutive sentences: There is enough variety in your sentences. That is great!' ) )
			: ( runs === 1
				? r( 'consecutive', 'ok', __( 'Consecutive sentences: The text contains 3 consecutive sentences starting with the same word. Try to mix things up!' ) )
				: r( 'consecutive', 'bad', sprintf( __( 'Consecutive sentences: The text contains %d instances where three or more consecutive sentences start with the same word. Try to mix things up!' ), runs ) ) ) );

		var wordList = tokens( c.text );
		var syl = wordList.reduce( function ( s, w ) { return s + syllables( w ); }, 0 );
		var flesch = 206.835 - 1.015 * ( wordList.length / sents.length ) - 84.6 * ( syl / wordList.length );
		flesch = Math.max( 0, Math.min( 100, Math.round( flesch ) ) );
		out.push( flesch >= 60
			? r( 'flesch', 'good', sprintf( __( 'Flesch Reading Ease: The copy scores %d in the test, which is considered fairly easy to read. Good job!' ), flesch ) )
			: ( flesch >= 50
				? r( 'flesch', 'ok', sprintf( __( 'Flesch Reading Ease: The copy scores %d in the test, which is considered fairly difficult to read. Try to make shorter sentences and use less difficult words.' ), flesch ) )
				: r( 'flesch', 'bad', sprintf( __( 'Flesch Reading Ease: The copy scores %d in the test, which is considered difficult to read. Try to make shorter sentences and use less difficult words.' ), flesch ) ) ) );
		return out;
	}

	/* Inclusive language --------------------------------------------------- */

	var INCLUSIVE = [
		[ /\bguys\b/i, 'guys', 'folks, everyone, team' ],
		[ /\bmanpower\b/i, 'manpower', 'workforce, staff, personnel' ],
		[ /\bchairman\b/i, 'chairman', 'chair, chairperson' ],
		[ /\bmankind\b/i, 'mankind', 'humankind, humanity, people' ],
		[ /\bman-?made\b/i, 'man-made', 'artificial, synthetic, human-made' ],
		[ /\bpoliceman|policemen\b/i, 'policeman', 'police officer' ],
		[ /\bfireman|firemen\b/i, 'fireman', 'firefighter' ],
		[ /\bsalesman|salesmen\b/i, 'salesman', 'salesperson, sales representative' ],
		[ /\bstewardess\b/i, 'stewardess', 'flight attendant' ],
		[ /\bblacklist(?:ed|ing)?\b/i, 'blacklist', 'blocklist, denylist' ],
		[ /\bwhitelist(?:ed|ing)?\b/i, 'whitelist', 'allowlist, safelist' ],
		[ /\bmaster\/slave\b|\bslaves?\b/i, 'slave', 'secondary, replica, follower' ],
		[ /\bcrazy\b|\binsane\b/i, 'crazy / insane', 'wild, unexpected, surprising' ],
		[ /\bhandicapped\b/i, 'handicapped', 'person with a disability' ],
		[ /\bcrippl(?:e|ed|ing)\b/i, 'crippled', 'disabled, limited' ],
		[ /\bdummy\b/i, 'dummy', 'placeholder, sample, mock' ],
		[ /\bsanity check\b/i, 'sanity check', 'confidence check, quick check' ],
		[ /\bgrandfathered\b/i, 'grandfathered', 'legacy, exempt' ],
		[ /\bhe or she\b|\bhis or her\b|\bhim or her\b/i, 'he or she', 'they, their, them' ]
	];

	function inclusive( c ) {
		var hits = [];
		INCLUSIVE.forEach( function ( row ) {
			if ( row[ 0 ].test( c.text ) ) {
				hits.push( r( 'inclusive-' + row[ 1 ], 'bad', sprintf( __( 'Avoid using "%1$s" as it is potentially harmful or excluding. Consider using an alternative, such as %2$s.' ), row[ 1 ], row[ 2 ] ) ) );
			}
		} );
		return hits.length ? hits : [ r( 'inclusive-none', 'good', __( 'Great work! No potentially non-inclusive language was found.' ) ) ];
	}

	/* Scoring -------------------------------------------------------------- */

	function summarize( list ) {
		var map = { good: 9, ok: 6, bad: 3 };
		var scored = list.filter( function ( a ) { return map[ a.rating ]; } );
		if ( ! scored.length ) {
			return { score: 0, rating: 'none' };
		}
		var avg = scored.reduce( function ( s, a ) { return s + map[ a.rating ]; }, 0 ) / scored.length;
		var score = Math.round( avg * 10 );
		return { score: score, rating: score > 70 ? 'good' : ( score > 40 ? 'ok' : 'bad' ) };
	}

	function ratingFor( score ) {
		if ( score === '' || score === null || typeof score === 'undefined' ) {
			return 'none';
		}
		score = +score;
		return score > 70 ? 'good' : ( score > 40 ? 'ok' : 'bad' );
	}

	/**
	 * @param {Object} o html, title, titleWidth, metaDesc, slug, keyphrase, synonyms, extra[], used, cornerstone, homeHost, features
	 */
	function run( o ) {
		var c = parse( o.html );
		c.title = o.title;
		c.titleWidth = o.titleWidth;
		c.metaDesc = o.metaDesc;
		c.slug = o.slug;
		c.images = c.images.concat( o.extraImages || [] );
		c.cornerstone = !! o.cornerstone;
		c.homeHost = o.homeHost;
		var f = o.features || {};
		var res = {};

		if ( f.seo !== false ) {
			var general = seoGeneral( c );
			var items = seoKeyword( c, o.keyphrase || '', o.synonyms || '', o.used ).concat( general );
			res.seo = { items: items, general: general, summary: summarize( items ) };
			res.extra = ( o.extra || [] ).map( function ( e ) {
				var list = seoKeyword( c, e.keyword, e.synonyms );
				return { keyword: e.keyword, items: list, summary: summarize( list ) };
			} );
		}
		if ( f.readability !== false ) {
			var rd = readability( c );
			res.readability = { items: rd, summary: summarize( rd ) };
		}
		if ( f.inclusive ) {
			var inc = inclusive( c );
			res.inclusive = { items: inc, summary: summarize( inc ) };
		}
		return res;
	}

	global.SEOSuiteAnalysis = { run: run, ratingFor: ratingFor, summarize: summarize, tokens: tokens };
}( window ) );
