/**
 * Related Kit: editor code for the "Related posts" block.
 *
 * Plain ES5-compatible script, no build step. The preview is rendered on the
 * server (ServerSideRender), so the editor shows exactly what visitors see.
 */
( function ( wp, data ) {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var __ = wp.i18n.__;
	var registerBlockType = wp.blocks.registerBlockType;
	var createBlock = wp.blocks.createBlock;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var ServerSideRender = wp.serverSideRender;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var SelectControl = wp.components.SelectControl;
	var RangeControl = wp.components.RangeControl;
	var ToggleControl = wp.components.ToggleControl;
	var Disabled = wp.components.Disabled;

	data = data || { templates: [], compat: false, defaultSize: 4 };

	var templateOptions = [ { value: '', label: __( 'Default (from settings)', 'related-kit' ) } ].concat( data.templates );

	var levelOptions = [ 2, 3, 4, 5, 6 ].map( function ( level ) {
		return { value: String( level ), label: __( 'Heading', 'related-kit' ) + ' ' + level };
	} );

	/**
	 * Editor view of the block: settings in the sidebar, live server preview.
	 *
	 * @param {Object} props Block props.
	 * @return {Object} Element.
	 */
	function Edit( props ) {
		var attributes = props.attributes;
		var setAttributes = props.setAttributes;
		var blockProps = useBlockProps();
		var postId = wp.data.select( 'core/editor' ) ? wp.data.select( 'core/editor' ).getCurrentPostId() : 0;

		var controls = el(
			InspectorControls,
			{},
			el(
				PanelBody,
				{ title: __( 'Related posts settings', 'related-kit' ), initialOpen: true },
				el( TextControl, {
					label: __( 'Heading', 'related-kit' ),
					help: __( 'Leave empty for "Related posts".', 'related-kit' ),
					value: attributes.heading,
					onChange: function ( value ) {
						setAttributes( { heading: value } );
					},
				} ),
				el( SelectControl, {
					label: __( 'Heading level', 'related-kit' ),
					value: String( attributes.headingLevel ),
					options: levelOptions,
					onChange: function ( value ) {
						setAttributes( { headingLevel: parseInt( value, 10 ) } );
					},
				} ),
				el( RangeControl, {
					label: __( 'Number of posts', 'related-kit' ),
					help: __( 'Set to 0 to use the number from the settings.', 'related-kit' ),
					value: attributes.limit,
					min: 0,
					max: 20,
					onChange: function ( value ) {
						setAttributes( { limit: value || 0 } );
					},
				} ),
				el( SelectControl, {
					label: __( 'Layout', 'related-kit' ),
					value: attributes.template,
					options: templateOptions,
					onChange: function ( value ) {
						setAttributes( { template: value } );
					},
				} ),
				el( ToggleControl, {
					label: __( 'Show excerpts', 'related-kit' ),
					checked: !! attributes.showExcerpt,
					onChange: function ( value ) {
						setAttributes( { showExcerpt: value } );
					},
				} ),
				el( TextControl, {
					label: __( 'Related to post ID', 'related-kit' ),
					help: __( 'Leave empty to use the post being viewed.', 'related-kit' ),
					type: 'number',
					value: attributes.referenceId ? String( attributes.referenceId ) : '',
					onChange: function ( value ) {
						setAttributes( { referenceId: parseInt( value, 10 ) || 0 } );
					},
				} )
			)
		);

		return el(
			Fragment,
			{},
			controls,
			el(
				'div',
				blockProps,
				el(
					Disabled,
					{},
					el( ServerSideRender, {
						block: 'related-kit/related',
						attributes: attributes,
						urlQueryArgs: postId ? { post_id: postId } : {},
					} )
				)
			)
		);
	}

	registerBlockType( 'related-kit/related', {
		edit: Edit,
		save: function () {
			return null;
		},
	} );

	if ( data.compat ) {
		/**
		 * Old YARPP blocks in existing content keep rendering; they can be
		 * converted to the new block from the block toolbar.
		 */
		registerBlockType( 'yarpp/yarpp-block', {
			edit: function ( props ) {
				var blockProps = useBlockProps();
				var postId = wp.data.select( 'core/editor' ) ? wp.data.select( 'core/editor' ).getCurrentPostId() : 0;
				return el(
					'div',
					blockProps,
					el( 'p', { className: 'relkit-legacy-note' }, __( 'Related posts block from YARPP, rendered by Related Kit. Use "Transform" to switch to the Related posts block.', 'related-kit' ) ),
					el(
						Disabled,
						{},
						el( ServerSideRender, {
							block: 'yarpp/yarpp-block',
							attributes: props.attributes,
							urlQueryArgs: postId ? { post_id: postId } : {},
						} )
					)
				);
			},
			save: function () {
				return null;
			},
			transforms: {
				to: [
					{
						type: 'block',
						blocks: [ 'related-kit/related' ],
						transform: function ( attributes ) {
							var template = attributes.template && attributes.template !== 'builtin' ? attributes.template : '';
							return createBlock( 'related-kit/related', {
								heading: attributes.heading || '',
								limit: attributes.limit || 0,
								template: template,
								referenceId: parseInt( attributes.reference_id, 10 ) || 0,
							} );
						},
					},
				],
			},
		} );
	}
} )( window.wp, window.relkitBlockData );
