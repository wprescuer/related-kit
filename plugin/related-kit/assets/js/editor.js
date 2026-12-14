/**
 * Related Kit: block editor sidebar panel.
 *
 * Replaces YARPP's classic meta box, whose presence makes WordPress 7.x turn
 * off Visual Revisions. It shows a "Show related posts" toggle (post meta
 * _relkit_hide) and the current related posts of a published post.
 */
( function ( wp, data ) {
	'use strict';

	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var __ = wp.i18n.__;
	var useSelect = wp.data.useSelect;
	var useDispatch = wp.data.useDispatch;
	var ToggleControl = wp.components.ToggleControl;
	var Spinner = wp.components.Spinner;
	var PluginDocumentSettingPanel = ( wp.editor && wp.editor.PluginDocumentSettingPanel ) || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );

	data = data || { restEnabled: true, limit: 4 };

	if ( ! PluginDocumentSettingPanel ) {
		return;
	}

	/**
	 * List of related posts for a published post.
	 *
	 * @param {Object} props Props with postId.
	 * @return {Object} Element.
	 */
	function RelatedList( props ) {
		var state = useState( null );
		var items = state[ 0 ];
		var setItems = state[ 1 ];

		useEffect(
			function () {
				var active = true;
				setItems( null );
				wp.apiFetch( {
					path: wp.url.addQueryArgs( '/related-kit/v1/related/' + props.postId, { limit: data.limit, context: 'embed' } ),
				} ).then(
					function ( result ) {
						if ( active ) {
							setItems( result );
						}
					},
					function () {
						if ( active ) {
							setItems( [] );
						}
					}
				);
				return function () {
					active = false;
				};
			},
			[ props.postId ]
		);

		if ( null === items ) {
			return el( Spinner, {} );
		}
		if ( ! items.length ) {
			return el( 'p', {}, __( 'No related posts yet.', 'related-kit' ) );
		}
		return el(
			'ol',
			{ className: 'relkit-editor-list' },
			items.map( function ( item ) {
				var title = item.title && item.title.rendered ? item.title.rendered.replace( /<[^>]*>/g, '' ) : String( item.id );
				return el(
					'li',
					{ key: item.id },
					el( 'a', { href: item.link, target: '_blank', rel: 'noopener noreferrer' }, title ),
					' (' + Math.round( item.score * 10 ) / 10 + ')'
				);
			} )
		);
	}

	/**
	 * The panel.
	 *
	 * @return {Object|null} Element.
	 */
	function Panel() {
		var post = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			return {
				id: editor.getCurrentPostId(),
				status: editor.getEditedPostAttribute( 'status' ),
				meta: editor.getEditedPostAttribute( 'meta' ) || {},
			};
		}, [] );
		var editPost = useDispatch( 'core/editor' ).editPost;

		if ( ! Object.prototype.hasOwnProperty.call( post.meta, '_relkit_hide' ) ) {
			return null;
		}

		return el(
			PluginDocumentSettingPanel,
			{ name: 'relkit-panel', title: __( 'Related posts', 'related-kit' ), className: 'relkit-panel' },
			el( ToggleControl, {
				label: __( 'Show related posts after the content', 'related-kit' ),
				checked: ! post.meta._relkit_hide,
				onChange: function ( show ) {
					editPost( { meta: { _relkit_hide: ! show } } );
				},
			} ),
			'publish' === post.status && data.restEnabled ? el( RelatedList, { postId: post.id } ) : null
		);
	}

	wp.plugins.registerPlugin( 'related-kit', { render: Panel, icon: 'list-view' } );
} )( window.wp, window.relkitEditorData );
