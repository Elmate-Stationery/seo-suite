/* SEO Suite blocks. Dynamic blocks (rendered in PHP), so save() returns null. */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var __ = function ( s ) { return wp.i18n.__( s, 'seo-suite' ); };
	var RichText = wp.blockEditor.RichText;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var Button = wp.components.Button;
	var PanelBody = wp.components.PanelBody;
	var ToggleControl = wp.components.ToggleControl;
	var TextControl = wp.components.TextControl;
	var registerBlockType = wp.blocks.registerBlockType;

	var uid = function () { return 'id-' + Math.random().toString( 36 ).slice( 2, 10 ); };

	function move( list, from, to ) {
		var copy = list.slice();
		if ( to < 0 || to >= copy.length ) {
			return copy;
		}
		var item = copy.splice( from, 1 )[ 0 ];
		copy.splice( to, 0, item );
		return copy;
	}

	function rowControls( list, i, set ) {
		return el( 'div', { className: 'seo-block__controls' },
			el( Button, { icon: 'arrow-up-alt2', label: __( 'Move up' ), disabled: i === 0, onClick: function () { set( move( list, i, i - 1 ) ); } } ),
			el( Button, { icon: 'arrow-down-alt2', label: __( 'Move down' ), disabled: i === list.length - 1, onClick: function () { set( move( list, i, i + 1 ) ); } } ),
			el( Button, { icon: 'trash', label: __( 'Remove' ), isDestructive: true, onClick: function () { set( list.filter( function ( x, n ) { return n !== i; } ) ); } } )
		);
	}

	function patch( list, i, key, value ) {
		return list.map( function ( item, n ) {
			if ( n !== i ) {
				return item;
			}
			var copy = Object.assign( {}, item );
			copy[ key ] = value;
			return copy;
		} );
	}

	/* FAQ -------------------------------------------------------------------- */

	registerBlockType( 'seo-suite/faq-block', {
		apiVersion: 2,
		title: __( 'FAQ' ),
		description: __( 'List your frequently asked questions. Adds FAQPage structured data.' ),
		category: 'seo-suite',
		icon: 'editor-help',
		attributes: { questions: { type: 'array', default: [] } },
		edit: function ( props ) {
			var q = props.attributes.questions;
			var set = function ( v ) { props.setAttributes( { questions: v } ); };
			return el( 'div', useBlockProps( { className: 'seo-block seo-block--faq' } ),
				q.map( function ( item, i ) {
					return el( 'div', { className: 'seo-block__item', key: item.id || i },
						el( RichText, { tagName: 'strong', className: 'seo-block__q', placeholder: __( 'Enter a question' ), value: item.question, allowedFormats: [ 'core/bold', 'core/italic', 'core/link' ], onChange: function ( v ) { set( patch( q, i, 'question', v ) ); } } ),
						el( RichText, { tagName: 'div', className: 'seo-block__a', placeholder: __( 'Enter the answer' ), value: item.answer, onChange: function ( v ) { set( patch( q, i, 'answer', v ) ); } } ),
						rowControls( q, i, set )
					);
				} ),
				el( Button, { variant: 'primary', onClick: function () { set( q.concat( [ { id: uid(), question: '', answer: '' } ] ) ); } }, __( 'Add question' ) )
			);
		},
		save: function () { return null; }
	} );

	/* How-to ----------------------------------------------------------------- */

	registerBlockType( 'seo-suite/how-to-block', {
		apiVersion: 2,
		title: __( 'How-to' ),
		description: __( 'Create a step-by-step guide. Adds HowTo structured data.' ),
		category: 'seo-suite',
		icon: 'editor-ol',
		attributes: {
			title: { type: 'string', default: '' },
			description: { type: 'string', default: '' },
			hasDuration: { type: 'boolean', default: false },
			days: { type: 'number', default: 0 },
			hours: { type: 'number', default: 0 },
			minutes: { type: 'number', default: 0 },
			steps: { type: 'array', default: [] }
		},
		edit: function ( props ) {
			var a = props.attributes;
			var set = function ( v ) { props.setAttributes( { steps: v } ); };
			var num = function ( key ) { return function ( v ) { var o = {}; o[ key ] = parseInt( v, 10 ) || 0; props.setAttributes( o ); }; };
			return el( Fragment, null,
				el( InspectorControls, null,
					el( PanelBody, { title: __( 'Duration' ) },
						el( ToggleControl, { label: __( 'Show the time needed' ), checked: a.hasDuration, onChange: function ( v ) { props.setAttributes( { hasDuration: v } ); } } ),
						a.hasDuration ? el( Fragment, null,
							el( TextControl, { type: 'number', label: __( 'Days' ), value: a.days, onChange: num( 'days' ) } ),
							el( TextControl, { type: 'number', label: __( 'Hours' ), value: a.hours, onChange: num( 'hours' ) } ),
							el( TextControl, { type: 'number', label: __( 'Minutes' ), value: a.minutes, onChange: num( 'minutes' ) } )
						) : null
					)
				),
				el( 'div', useBlockProps( { className: 'seo-block seo-block--howto' } ),
					el( RichText, { tagName: 'h2', placeholder: __( 'Title of the guide' ), value: a.title, allowedFormats: [], onChange: function ( v ) { props.setAttributes( { title: v } ); } } ),
					el( RichText, { tagName: 'p', placeholder: __( 'Short description' ), value: a.description, onChange: function ( v ) { props.setAttributes( { description: v } ); } } ),
					a.steps.map( function ( s, i ) {
						return el( 'div', { className: 'seo-block__item', key: s.id || i },
							el( 'span', { className: 'seo-block__num' }, i + 1 ),
							el( RichText, { tagName: 'strong', placeholder: __( 'Step title' ), value: s.name, allowedFormats: [ 'core/bold', 'core/italic' ], onChange: function ( v ) { set( patch( a.steps, i, 'name', v ) ); } } ),
							el( RichText, { tagName: 'div', placeholder: __( 'Describe the step' ), value: s.text, onChange: function ( v ) { set( patch( a.steps, i, 'text', v ) ); } } ),
							rowControls( a.steps, i, set )
						);
					} ),
					el( Button, { variant: 'primary', onClick: function () { set( a.steps.concat( [ { id: uid(), name: '', text: '' } ] ) ); } }, __( 'Add step' ) )
				)
			);
		},
		save: function () { return null; }
	} );

	/* Server-rendered helpers -------------------------------------------------- */

	function placeholderBlock( name, title, icon, text ) {
		registerBlockType( name, {
			apiVersion: 2,
			title: title,
			category: 'seo-suite',
			icon: icon,
			attributes: {},
			edit: function () {
				return el( 'div', useBlockProps( { className: 'seo-block seo-block--placeholder' } ), el( 'strong', null, title ), el( 'p', null, text ) );
			},
			save: function () { return null; }
		} );
	}

	placeholderBlock( 'seo-suite/breadcrumbs', __( 'Breadcrumbs' ), 'arrow-right-alt', __( 'The breadcrumb trail for the current page is shown on your site.' ) );
	placeholderBlock( 'seo-suite/siblings', __( 'Siblings' ), 'networking', __( 'Lists the other pages that share this page\u2019s parent.' ) );
	placeholderBlock( 'seo-suite/subpages', __( 'Subpages' ), 'category', __( 'Lists the child pages of this page.' ) );
}( window.wp ) );
