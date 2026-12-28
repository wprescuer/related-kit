<?php
/**
 * Blocks: "Related posts" and the legacy yarpp/yarpp-block.
 *
 * @package RelatedKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Block registration and rendering.
 */
class RelKit_Block {

	/**
	 * Register hooks.
	 */
	public static function register_hooks() {
		add_action( 'init', array( __CLASS__, 'register' ), 20 );
	}

	/**
	 * Register scripts and block types.
	 */
	public static function register() {
		wp_register_script(
			'relkit-block',
			plugins_url( 'assets/js/block.js', RELKIT_FILE ),
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n', 'wp-data' ),
			RELKIT_VERSION,
			true
		);
		wp_set_script_translations( 'relkit-block', 'related-kit' );
		$templates = array();
		foreach ( RelKit_Render::available_templates() as $value => $label ) {
			$templates[] = array(
				'value' => $value,
				'label' => $label,
			);
		}
		$data = array(
			'templates'   => $templates,
			'compat'      => RelKit_Plugin::compat(),
			'defaultSize' => (int) RelKit_Settings::get( 'limit' ),
		);
		wp_add_inline_script( 'relkit-block', 'window.relkitBlockData = ' . wp_json_encode( $data, JSON_HEX_TAG ) . ';', 'before' );
		wp_register_style( 'relkit-related', plugins_url( 'assets/css/related-kit.css', RELKIT_FILE ), array(), RELKIT_VERSION );

		register_block_type(
			'related-kit/related',
			array(
				'api_version'     => 3,
				'title'           => __( 'Related posts', 'related-kit' ),
				'description'     => __( 'Posts related to the current one by title, content and terms.', 'related-kit' ),
				'category'        => 'widgets',
				'icon'            => 'list-view',
				'keywords'        => array( __( 'related', 'related-kit' ), __( 'similar', 'related-kit' ), __( 'read next', 'related-kit' ) ),
				'editor_script'   => 'relkit-block',
				'style'           => 'relkit-related',
				'uses_context'    => array( 'postId', 'postType' ),
				'supports'        => array(
					'html'  => false,
					'align' => array( 'wide', 'full' ),
				),
				'attributes'      => array(
					'heading'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'headingLevel' => array(
						'type'    => 'number',
						'default' => 2,
					),
					'limit'        => array(
						'type'    => 'number',
						'default' => 0,
					),
					'template'     => array(
						'type'    => 'string',
						'default' => '',
					),
					'referenceId'  => array(
						'type'    => 'number',
						'default' => 0,
					),
					'showExcerpt'  => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'render_callback' => array( __CLASS__, 'render' ),
			)
		);

		if ( RelKit_Plugin::compat() && ! WP_Block_Type_Registry::get_instance()->is_registered( 'yarpp/yarpp-block' ) ) {
			$default_template = RelKit_Settings::get( 'template' );
			register_block_type(
				'yarpp/yarpp-block',
				array(
					'api_version'     => 2,
					'title'           => __( 'Related posts (from YARPP)', 'related-kit' ),
					'category'        => 'widgets',
					'editor_script'   => 'relkit-block',
					'supports'        => array(
						'inserter' => false,
						'html'     => false,
					),
					'attributes'      => array(
						'className'      => array(
							'type'    => 'string',
							'default' => '',
						),
						'reference_id'   => array(
							'type'    => 'string',
							'default' => null,
						),
						'heading'        => array(
							'type'    => 'string',
							'default' => __( 'You may also like', 'related-kit' ),
						),
						'limit'          => array(
							'type'    => 'number',
							'default' => 6,
						),
						'template'       => array(
							'type'    => 'string',
							'default' => $default_template ? (string) $default_template : 'builtin',
						),
						'domain'         => array( 'type' => 'string' ),
						'yarpp_is_admin' => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'yarpp_preview'  => array( 'type' => 'string' ),
					),
					'render_callback' => array( __CLASS__, 'render_legacy' ),
				)
			);
		}
	}

	/**
	 * Whether this is a block-renderer request from the editor.
	 *
	 * @return bool
	 */
	private static function is_editor_preview() {
		return defined( 'REST_REQUEST' ) && REST_REQUEST && current_user_can( 'edit_posts' );
	}

	/**
	 * Reference post for a block.
	 *
	 * @param int           $explicit Attribute value.
	 * @param WP_Block|null $block    Block instance.
	 * @return int
	 */
	private static function reference( $explicit, $block = null ) {
		if ( $explicit > 0 && get_post( $explicit ) ) {
			return (int) $explicit;
		}
		if ( $block instanceof WP_Block && ! empty( $block->context['postId'] ) ) {
			return (int) $block->context['postId'];
		}
		if ( self::is_editor_preview() ) {
			$p = get_post();
			return $p ? (int) $p->ID : 0;
		}
		$q = get_queried_object();
		return ( $q instanceof WP_Post ) ? (int) $q->ID : 0;
	}

	/**
	 * Render "Related posts".
	 *
	 * @param array         $attrs   Attributes.
	 * @param string        $content Inner content.
	 * @param WP_Block|null $block   Block.
	 * @return string
	 */
	public static function render( $attrs, $content = '', $block = null ) {
		$ref = self::reference( isset( $attrs['referenceId'] ) ? (int) $attrs['referenceId'] : 0, $block );
		if ( ! $ref ) {
			return self::is_editor_preview() ? self::notice( __( 'Related posts appear here on single posts.', 'related-kit' ) ) : '';
		}
		$ref_post = get_post( $ref );
		if ( ! $ref_post || ( ! is_post_publicly_viewable( $ref_post ) && ! current_user_can( 'read_post', $ref ) ) ) {
			return '';
		}
		$limit    = ! empty( $attrs['limit'] ) ? max( 1, min( 20, (int) $attrs['limit'] ) ) : (int) RelKit_Settings::get( 'limit' );
		$template = ! empty( $attrs['template'] ) ? (string) $attrs['template'] : (string) RelKit_Settings::get( 'template' );
		$level    = isset( $attrs['headingLevel'] ) ? max( 2, min( 6, (int) $attrs['headingLevel'] ) ) : 2;
		$heading  = isset( $attrs['heading'] ) && '' !== trim( $attrs['heading'] ) ? $attrs['heading'] : __( 'Related posts', 'related-kit' );
		$args     = array(
			'domain' => 'block',
			'limit'  => $limit,
		);
		RelKit_Render::enqueue_style();

		$heading_id = wp_unique_id( 'relkit-heading-' );
		$head       = sprintf( '<h%1$d id="%2$s" class="relkit-block-heading">%3$s</h%1$d>', $level, esc_attr( $heading_id ), esc_html( $heading ) );
		$wrapper    = get_block_wrapper_attributes(
			array(
				'class'           => 'relkit relkit-block',
				'aria-labelledby' => $heading_id,
			)
		);

		if ( $template && 'list' !== $template && 'thumbnails' !== $template && 'builtin' !== $template ) {
			$args['template'] = $template;
			$html             = (string) RelKit_Render::display( $ref, $args, false );
			return '<section ' . $wrapper . '>' . $head . $html . '</section>';
		}

		$posts = RelKit_Render::get_related( $ref, $args );
		if ( ! $posts ) {
			return self::is_editor_preview() ? self::notice( __( 'No related posts yet. They appear when this post shares categories, tags or words with other published posts.', 'related-kit' ) ) : '';
		}
		$thumbs = ( 'thumbnails' === $template );
		$size   = RelKit_Render::thumbnail_size();
		$items  = '';
		foreach ( $posts as $p ) {
			$title = get_the_title( $p );
			$title = '' !== $title ? $title : __( '(no title)', 'related-kit' );
			$inner = '';
			if ( $thumbs ) {
				$img = get_the_post_thumbnail( $p, $size, array( 'alt' => '' ) );
				if ( ! $img && RelKit_Settings::get( 'thumbnails_default' ) ) {
					$img = '<img src="' . esc_url( RelKit_Settings::get( 'thumbnails_default' ) ) . '" alt="" />';
				}
				$inner .= '<span class="relkit-block-image">' . $img . '</span>';
			}
			$inner .= '<span class="relkit-block-title">' . esc_html( wp_strip_all_tags( $title ) ) . '</span>';
			$items .= '<li class="relkit-block-item"><a href="' . esc_url( get_permalink( $p ) ) . '">' . $inner . '</a>';
			if ( ! empty( $attrs['showExcerpt'] ) ) {
				$items .= '<p class="relkit-block-excerpt">' . esc_html( wp_trim_words( get_the_excerpt( $p ), 20 ) ) . '</p>';
			}
			$items .= '</li>';
		}
		$list_class = $thumbs ? 'relkit-block-list relkit-block-grid' : 'relkit-block-list';
		return '<section ' . $wrapper . '>' . $head . '<ul class="' . esc_attr( $list_class ) . '">' . $items . '</ul></section>';
	}

	/**
	 * Editor-only message.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function notice( $text ) {
		return '<div class="relkit-block-notice"><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * Render the legacy yarpp/yarpp-block found in old content (YARPP's behaviour).
	 *
	 * @param array $attrs Attributes.
	 * @return string
	 */
	public static function render_legacy( $attrs ) {
		$args = array( 'domain' => ! empty( $attrs['domain'] ) ? sanitize_key( $attrs['domain'] ) : 'block' );
		if ( isset( $attrs['heading'] ) ) {
			$args['heading'] = wp_kses_post( $attrs['heading'] );
		}
		if ( isset( $attrs['limit'] ) ) {
			$args['limit'] = max( 1, min( 100, (int) $attrs['limit'] ) );
		}
		if ( isset( $attrs['template'] ) ) {
			$args['template'] = ( 'builtin' !== $attrs['template'] && 'list' !== $attrs['template'] ) ? $attrs['template'] : false;
		}
		if ( ! empty( $attrs['className'] ) ) {
			$args['extra_css_class'] = implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $attrs['className'] ) ) );
		}
		$ref = self::reference( ! empty( $attrs['reference_id'] ) ? (int) $attrs['reference_id'] : 0 );
		$out = '';
		if ( 'widget' === $args['domain'] && empty( $args['template'] ) && $ref ) {
			$out .= '<h3>' . ( isset( $args['heading'] ) ? $args['heading'] : '' ) . '</h3>';
		}
		if ( $ref ) {
			$out .= (string) RelKit_Render::display( $ref, $args, false );
		} elseif ( self::is_editor_preview() ) {
			$out .= self::notice( __( 'Related posts appear here on single posts.', 'related-kit' ) );
		}
		return $out;
	}
}
