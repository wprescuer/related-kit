<?php
/**
 * Output: templates, automatic display, feeds.
 *
 * @package RelatedKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders related posts.
 */
class RelKit_Render {

	/**
	 * True while a template is being rendered (avoids recursion through excerpts/content).
	 *
	 * @var bool
	 */
	public static $rendering = false;

	/**
	 * Saved globals.
	 *
	 * @var array
	 */
	private static $context = array();

	/**
	 * Register front-end hooks.
	 */
	public static function register_hooks() {
		$priority = (int) apply_filters( 'relkit_content_priority', 1200 );
		$feed     = (int) apply_filters( 'relkit_feed_priority', 600 );
		$excerpt  = (int) apply_filters( 'relkit_excerpt_rss_priority', 600 );
		if ( RelKit_Plugin::compat() ) {
			// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- YARPP's public filters, kept for themes switching from YARPP.
			$priority = (int) apply_filters( 'yarpp_content_priority', $priority );
			$feed     = (int) apply_filters( 'yarpp_feed_priority', $feed );
			$excerpt  = (int) apply_filters( 'yarpp_excerpt_rss_priority', $excerpt );
			// phpcs:enable
		}
		add_filter( 'the_content', array( __CLASS__, 'the_content' ), $priority );
		add_filter( 'the_content_feed', array( __CLASS__, 'the_content_feed' ), $feed );
		add_filter( 'the_excerpt_rss', array( __CLASS__, 'the_excerpt_rss' ), $excerpt );
		add_action( 'bbp_template_after_single_topic', array( __CLASS__, 'bbpress' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_styles' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_thumbnails' ) );
	}

	/**
	 * Register the stylesheets.
	 */
	public static function register_styles() {
		wp_register_style( 'relkit-related', plugins_url( 'assets/css/related-kit.css', RELKIT_FILE ), array(), RELKIT_VERSION );
	}

	/**
	 * Enqueue the base stylesheet unless filtered off.
	 */
	public static function enqueue_style() {
		if ( ! wp_style_is( 'relkit-related', 'registered' ) ) {
			self::register_styles();
		}
		$enqueue = apply_filters( 'relkit_enqueue_related_style', true );
		if ( RelKit_Plugin::compat() ) {
			$enqueue = apply_filters( 'yarpp_enqueue_related_style', $enqueue ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- YARPP's public filter.
		}
		if ( true === $enqueue ) {
			wp_enqueue_style( 'relkit-related' );
		}
	}

	/**
	 * Inline sizes for the thumbnails template.
	 */
	public static function enqueue_thumbnails_style() {
		self::enqueue_style();
		$enqueue = apply_filters( 'relkit_enqueue_thumbnails_style', true );
		if ( RelKit_Plugin::compat() ) {
			$enqueue = apply_filters( 'yarpp_enqueue_thumbnails_style', $enqueue ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- YARPP's public filter.
		}
		static $done = false;
		if ( true !== $enqueue || $done || ! wp_style_is( 'relkit-related', 'registered' ) ) {
			return;
		}
		$done = true;
		$dim  = self::thumbnail_dimensions();
		$w    = (int) $dim['width'];
		$h    = (int) $dim['height'];
		$css  = '.relkit-thumbnails-horizontal .relkit-thumbnail{width:' . ( $w + 10 ) . 'px;min-height:' . ( $h + 50 ) . 'px}'
			. '.relkit-thumbnail>img,.relkit-thumbnail-default{width:' . $w . 'px;height:' . $h . 'px}'
			. '.relkit-thumbnails-horizontal .relkit-thumbnail-title{width:' . $w . 'px}';
		wp_add_inline_style( 'relkit-related', $css );
	}

	/**
	 * On singular pages of auto-display types using thumbnails, load the CSS in the head.
	 */
	public static function maybe_enqueue_thumbnails() {
		if ( is_feed() || 'thumbnails' !== RelKit_Settings::get( 'template' ) ) {
			return;
		}
		if ( ! in_array( get_post_type(), (array) RelKit_Settings::get( 'auto_display_post_types' ), true ) ) {
			return;
		}
		if ( ! is_singular() && ! ( RelKit_Settings::get( 'auto_display_archive' ) && ( is_archive() || is_home() ) ) ) {
			return;
		}
		self::enqueue_thumbnails_style();
	}

	/**
	 * Image size used for thumbnails.
	 *
	 * @return string
	 */
	public static function thumbnail_size() {
		if ( is_feed() ) {
			$key = 'thumbnail_size_feed_display';
		} elseif ( 'thumbnails' === RelKit_Settings::get( 'template' ) ) {
			$key = 'thumbnail_size_display';
		} else {
			$key = 'custom_theme_thumbnail_size_display';
		}
		$chosen = RelKit_Settings::get( $key );
		$sizes  = wp_get_registered_image_subsizes();
		if ( $chosen && isset( $sizes[ $chosen ] ) ) {
			return $chosen;
		}
		foreach ( array( 'yarpp-thumbnail', 'relkit-thumbnail' ) as $size ) {
			if ( isset( $sizes[ $size ] ) ) {
				return $size;
			}
		}
		return 'thumbnail';
	}

	/**
	 * Width/height of the thumbnail size.
	 *
	 * @return array
	 */
	public static function thumbnail_dimensions() {
		$size  = self::thumbnail_size();
		$sizes = wp_get_registered_image_subsizes();
		$dim   = isset( $sizes[ $size ] ) ? $sizes[ $size ] : array(
			'width'  => 120,
			'height' => 120,
			'crop'   => true,
		);
		$dim['size']   = $size;
		$dim['width']  = (int) $dim['width'];
		$dim['height'] = (int) $dim['height'];
		return $dim;
	}

	/**
	 * Custom template files in the child theme and the parent theme.
	 *
	 * @return array basename => array( name, file )
	 */
	public static function custom_templates() {
		static $found = null;
		if ( null !== $found ) {
			return $found;
		}
		$found = array();
		$dirs  = array_unique( array( get_stylesheet_directory(), get_template_directory() ) );
		foreach ( $dirs as $dir ) {
			foreach ( array( 'related-kit-template-*.php', 'yarpp-template-*.php' ) as $pattern ) {
				$files = glob( trailingslashit( $dir ) . $pattern );
				foreach ( $files ? $files : array() as $file ) {
					$base = basename( $file );
					if ( isset( $found[ $base ] ) ) {
						continue;
					}
					$data           = get_file_data(
						$file,
						array(
							'relkit' => 'Related Kit Template',
							'yarpp'  => 'YARPP Template',
						)
					);
					$name           = $data['relkit'] ? $data['relkit'] : ( $data['yarpp'] ? $data['yarpp'] : $base );
					$found[ $base ] = array(
						'name' => $name,
						'file' => $file,
					);
				}
			}
		}
		return $found;
	}

	/**
	 * Template choices for settings, block and widget.
	 *
	 * @return array value => label
	 */
	public static function available_templates() {
		$out = array(
			'list'       => __( 'List', 'related-kit' ),
			'thumbnails' => __( 'Thumbnails', 'related-kit' ),
		);
		foreach ( self::custom_templates() as $base => $t ) {
			/* translators: %s: template name from the theme file header */
			$out[ $base ] = sprintf( __( 'Theme template: %s', 'related-kit' ), $t['name'] );
		}
		return $out;
	}

	/**
	 * Resolve a custom template name to a file in the theme, or ''.
	 *
	 * @param string $template Template name.
	 * @return string
	 */
	public static function locate_custom( $template ) {
		$template = sanitize_file_name( (string) $template );
		if ( '.php' !== substr( $template, -4 ) ) {
			return '';
		}
		$all = self::custom_templates();
		return isset( $all[ $template ] ) ? $all[ $template ]['file'] : '';
	}

	/**
	 * Normalise a template argument.
	 *
	 * @param mixed $template Value.
	 * @return string|false
	 */
	public static function normalize_template( $template ) {
		if ( ! $template || 'list' === $template || 'builtin' === $template ) {
			return false;
		}
		$template = (string) $template;
		if ( 'thumbnail' === $template ) {
			return 'thumbnails';
		}
		foreach ( array( 'yarpp-template-', 'related-kit-template-' ) as $prefix ) {
			if ( 0 === strpos( $template, $prefix ) && false === strpos( $template, '.php' ) ) {
				$template .= '.php';
			}
		}
		return $template;
	}

	/**
	 * Reference post ID from an argument or the loop.
	 *
	 * @param mixed $reference_id Value.
	 * @return int
	 */
	public static function reference( $reference_id ) {
		$id     = is_numeric( $reference_id ) ? (int) $reference_id : (int) get_the_ID();
		$parent = wp_is_post_revision( $id );
		return $parent ? (int) $parent : $id;
	}

	/**
	 * Whether nothing may be looked up right now.
	 *
	 * @return bool
	 */
	public static function busy() {
		return self::$rendering || RelKit_Engine::$discovering;
	}

	/**
	 * Build the WP_Query holding the related posts, each with a ->score.
	 *
	 * @param int   $reference_id Post ID.
	 * @param array $args         Arguments.
	 * @param int   $limit        Count.
	 * @param string $order       Order ("score DESC"...).
	 * @return WP_Query
	 */
	public static function query( $reference_id, $args, $limit, $order ) {
		$list  = RelKit_Engine::related_ids( $reference_id, $args );
		$query = new WP_Query();
		if ( ! $list ) {
			return $query;
		}
		$scores = array();
		foreach ( $list as $row ) {
			$scores[ (int) $row['ID'] ] = $row['score'];
		}
		$parts   = explode( ' ', (string) $order );
		$orderby = $parts[0];
		$dir     = ( isset( $parts[1] ) && 'ASC' === strtoupper( $parts[1] ) ) ? 'ASC' : 'DESC';
		$ids     = array_keys( $scores );
		$qargs   = array(
			'post__in'            => $ids,
			'post_type'           => RelKit_Engine::query_post_types( $reference_id, $args ),
			'post_status'         => 'publish',
			'posts_per_page'      => max( 1, (int) $limit ),
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
			'suppress_filters'    => false,
		);
		if ( 'score' === $orderby ) {
			if ( 'ASC' === $dir ) {
				uksort(
					$scores,
					function ( $a, $b ) use ( $scores ) {
						$d = (float) $scores[ $a ] <=> (float) $scores[ $b ];
						return 0 !== $d ? $d : ( $a <=> $b );
					}
				);
				$qargs['post__in'] = array_keys( $scores );
			}
			$qargs['orderby'] = 'post__in';
		} elseif ( 'post_date' === $orderby ) {
			$qargs['orderby'] = array(
				'date' => $dir,
				'ID'   => 'ASC',
			);
		} elseif ( 'post_title' === $orderby ) {
			$qargs['orderby'] = array(
				'title' => $dir,
				'ID'    => 'ASC',
			);
		} else {
			$qargs['orderby'] = 'rand';
		}
		$query->query( $qargs );
		foreach ( $query->posts as $p ) {
			$p->score = isset( $scores[ $p->ID ] ) ? $scores[ $p->ID ] : 0;
		}
		return $query;
	}

	/**
	 * Apply the results filters.
	 *
	 * @param WP_Post[] $posts        Posts.
	 * @param string    $function     Caller.
	 * @param array     $args         Arguments.
	 * @param int       $reference_id Post ID.
	 * @return WP_Post[]
	 */
	private static function filter_results( $posts, $function, $args, $reference_id ) {
		$ctx   = array(
			'function'   => $function,
			'args'       => $args,
			'related_ID' => $reference_id,
		);
		$posts = apply_filters( 'relkit_results', $posts, $ctx );
		if ( RelKit_Plugin::compat() ) {
			$posts = apply_filters( 'yarpp_results', $posts, $ctx ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- YARPP's public filter.
		}
		return (array) $posts;
	}

	/**
	 * Related posts as WP_Post objects with ->score.
	 *
	 * @param int|null $reference_id Post ID (default: current post).
	 * @param array    $args         Arguments.
	 * @return WP_Post[]|false
	 */
	public static function get_related( $reference_id = null, $args = array() ) {
		if ( self::busy() ) {
			return false;
		}
		$reference_id = self::reference( $reference_id );
		$args         = RelKit_Engine::normalize_args( $args );
		$p            = RelKit_Engine::parse_args( $args, array( 'limit', 'order' ) );
		$q            = self::query( $reference_id, $args, $p['limit'], $p['order'] );
		return self::filter_results( $q->posts, 'get_related', $args, $reference_id );
	}

	/**
	 * Whether a post has related posts.
	 *
	 * @param int|null $reference_id Post ID.
	 * @param array    $args         Arguments.
	 * @return bool
	 */
	public static function related_exist( $reference_id = null, $args = array() ) {
		if ( self::busy() ) {
			return false;
		}
		$reference_id = self::reference( $reference_id );
		$args         = RelKit_Engine::normalize_args( $args );
		$q            = self::query( $reference_id, $args, 1, 'score DESC' );
		return (bool) self::filter_results( $q->posts, 'related_exist', $args, $reference_id );
	}

	/**
	 * Render related posts (YARPP::display_related semantics).
	 *
	 * @param int|null $reference_id Post ID (default: current post).
	 * @param array    $args         Arguments (domain, template, limit, order, any setting...).
	 * @param bool     $echo         Print as well as return.
	 * @return string|false
	 */
	public static function display( $reference_id = null, $args = array(), $echo = true ) {
		if ( self::busy() ) {
			return false;
		}
		$args = RelKit_Engine::normalize_args( $args );
		if ( isset( $args['template'] ) ) {
			$args['template'] = self::normalize_template( $args['template'] );
		}
		self::enqueue_style();
		$reference_id = self::reference( $reference_id );
		$p            = RelKit_Engine::parse_args( $args, array( 'limit', 'order' ) );

		global $wp_query, $post;
		$is_feed         = $wp_query instanceof WP_Query ? $wp_query->is_feed : false;
		self::$context[] = array(
			'query' => $wp_query,
			'post'  => $post,
		);
		$related              = self::query( $reference_id, $args, $p['limit'], $p['order'] );
		$related->in_the_loop = true;
		$related->is_feed     = $is_feed;
		$related->is_single   = false;
		$related->posts       = self::filter_results( $related->posts, 'display_related', $args, $reference_id );
		$related->post_count  = count( $related->posts );
		$wp_query             = $related; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run a normal loop on the related posts, as with YARPP.

		self::$rendering = true;
		$output          = self::template_content( $reference_id, $args, $related );
		self::$rendering = false;

		$saved    = array_pop( self::$context );
		$wp_query = $saved['query']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restoring the global saved above.
		if ( $saved['post'] instanceof WP_Post ) {
			$post = $saved['post']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restoring the global saved above.
			setup_postdata( $post );
		}
		if ( $echo ) {
			echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by the templates below; HTML snippets come from sanitised settings.
		}
		return $output;
	}

	/**
	 * CSS classes in both naming schemes while compatibility is on.
	 *
	 * @param string $name Suffix.
	 * @return string
	 */
	public static function cls( $name ) {
		return RelKit_Plugin::compat() ? 'relkit-' . $name . ' yarpp-' . $name : 'relkit-' . $name;
	}

	/**
	 * Wrapper + template output.
	 *
	 * @param int      $reference_id Post ID.
	 * @param array    $args         Arguments.
	 * @param WP_Query $related      Query.
	 * @return string
	 */
	private static function template_content( $reference_id, $args, $related ) {
		$o        = RelKit_Engine::parse_args( $args, array( 'domain', 'template', 'extra_css_class' ) );
		$domain   = isset( $args['domain'] ) ? sanitize_key( $args['domain'] ) : 'website';
		$template = self::normalize_template( $o['template'] );
		$file     = ( $template && 'thumbnails' !== $template ) ? self::locate_custom( $template ) : '';
		if ( $template && 'thumbnails' !== $template && ! $file ) {
			$template = false; // Unknown template: use the built-in list.
		}
		$classes  = array( 'relkit', 'relkit-related', 'relkit-related-' . $domain );
		if ( RelKit_Plugin::compat() ) {
			$classes = array_merge( $classes, array( 'yarpp', 'yarpp-related', 'yarpp-related-' . $domain ) );
		}
		if ( $related->post_count < 1 ) {
			$classes[] = self::cls( 'related-none' );
		}
		$suffix    = $template ? preg_replace( '/\.php$/', '', sanitize_file_name( $template ) ) : 'list';
		$classes[] = self::cls( 'template-' . $suffix );
		if ( ! empty( $args['extra_css_class'] ) ) {
			$classes[] = $args['extra_css_class'];
		}
		$output = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '">' . "\n";

		if ( 'thumbnails' === $template ) {
			$output .= self::template_thumbnails( $args, $domain );
		} elseif ( $template ) {
			$output .= self::include_template( $file, $reference_id, $args, $related, $domain, $template );
		} elseif ( 'widget' === $domain ) {
			$output .= self::template_widget();
		} else {
			$output .= self::template_list( $args, $domain );
		}
		return trim( $output ) . "\n</div>\n";
	}

	/**
	 * Include a theme template with YARPP's variables in scope.
	 *
	 * @param string   $file         File.
	 * @param int      $reference_id Post ID.
	 * @param array    $args         Arguments.
	 * @param WP_Query $related      Query.
	 * @param string   $domain       Domain.
	 * @param string   $template     Template name.
	 * @return string
	 */
	private static function include_template( $file, $reference_id, $args, $related, $domain, $template ) {
		// Variables below are in scope for the included template, as in YARPP.
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- names used by existing YARPP templates.
		$related_query = $related;
		$related_count = $related->post_count;
		$reference_ID  = $reference_id;
		// phpcs:enable
		global $post;
		ob_start();
		include $file;
		return (string) ob_get_clean();
	}

	/**
	 * Built-in list template.
	 *
	 * @param array  $args   Arguments.
	 * @param string $domain Domain.
	 * @return string
	 */
	private static function template_list( $args, $domain ) {
		$o   = RelKit_Engine::parse_args( $args, array( 'before_title', 'after_title', 'show_excerpt', 'excerpt_length', 'before_post', 'after_post', 'before_related', 'after_related', 'no_results' ) );
		$out = '';
		if ( have_posts() ) {
			$out .= $o['before_related'] . "\n";
			while ( have_posts() ) {
				the_post();
				$title = wp_kses_post( get_the_title() );
				$score = '';
				if ( current_user_can( 'manage_options' ) && 'rss' !== $domain && ! is_admin() ) {
					$round = round( (float) self::score(), 1 );
					/* translators: %s: relevance score */
					$tip   = sprintf( __( '%s is the relevance score between this post and the related post. Only administrators see it.', 'related-kit' ), $round );
					$score = ' (<abbr title="' . esc_attr( $tip ) . '">' . esc_html( (string) $round ) . '</abbr>)';
				}
				$out .= $o['before_title'] . '<a href="' . esc_url( get_permalink() ) . '" rel="bookmark">' . ( '' !== $title ? $title : (string) get_the_ID() ) . '</a>' . $score;
				if ( $o['show_excerpt'] ) {
					$excerpt = wp_strip_all_tags( (string) get_the_excerpt() );
					$excerpt = implode( ' ', array_slice( preg_split( '/\s+/', $excerpt ), 0, max( 1, (int) $o['excerpt_length'] ) ) ) . '...';
					$out    .= $o['before_post'] . esc_html( $excerpt ) . $o['after_post'];
				}
				$out .= $o['after_title'] . "\n";
			}
			$out .= $o['after_related'] . "\n";
		} else {
			$out .= $o['no_results'];
		}
		return $out;
	}

	/**
	 * Built-in thumbnails template.
	 *
	 * @param array  $args   Arguments.
	 * @param string $domain Domain.
	 * @return string
	 */
	private static function template_thumbnails( $args, $domain ) {
		$o       = RelKit_Engine::parse_args( $args, array( 'thumbnails_heading', 'thumbnails_default', 'no_results' ) );
		$heading = isset( $args['heading'] ) ? $args['heading'] : $o['thumbnails_heading'];
		$default = $o['thumbnails_default'] ? $o['thumbnails_default'] : get_header_image();
		$dim     = self::thumbnail_dimensions();
		$out     = '<h3>' . wp_kses_post( $heading ) . '</h3>' . "\n";
		if ( have_posts() ) {
			$out .= '<div class="' . esc_attr( self::cls( 'thumbnails-horizontal' ) ) . '">' . "\n";
			while ( have_posts() ) {
				the_post();
				$out .= '<a class="' . esc_attr( self::cls( 'thumbnail' ) ) . '" href="' . esc_url( get_permalink() ) . '">' . "\n";
				$img  = has_post_thumbnail() ? get_the_post_thumbnail(
					null,
					$dim['size'],
					array(
						'alt'            => '',
						'data-pin-nopin' => 'true',
					)
				) : '';
				if ( '' !== trim( $img ) ) {
					$out .= $img;
				} elseif ( $default ) {
					$out .= '<span class="' . esc_attr( self::cls( 'thumbnail-default' ) ) . '"><img src="' . esc_url( $default ) . '" alt="" data-pin-nopin="true" /></span>';
				}
				$out .= '<span class="' . esc_attr( self::cls( 'thumbnail-title' ) ) . '">' . wp_kses_post( get_the_title() ) . '</span>';
				$out .= '</a>' . "\n";
			}
			$out .= "</div>\n";
		} else {
			$out .= $o['no_results'];
		}
		if ( 'rss' !== $domain ) {
			self::enqueue_thumbnails_style();
		}
		return $out;
	}

	/**
	 * Built-in widget template.
	 *
	 * @return string
	 */
	private static function template_widget() {
		if ( ! have_posts() ) {
			return '<p><em>' . esc_html__( 'No related posts.', 'related-kit' ) . '</em></p>';
		}
		$out = '<ol>';
		while ( have_posts() ) {
			the_post();
			$out .= '<li><a href="' . esc_url( get_permalink() ) . '" rel="bookmark">' . wp_kses_post( get_the_title() ) . '</a></li>';
		}
		return $out . '</ol>';
	}

	/**
	 * Score of the current post in a related loop.
	 *
	 * @return mixed
	 */
	public static function score() {
		$p     = get_post();
		$score = ( $p && isset( $p->score ) ) ? $p->score : null;
		return apply_filters( 'relkit_the_score', $score );
	}

	/**
	 * Whether automatic display is switched off for a post.
	 *
	 * @param string $content Content.
	 * @return bool
	 */
	public static function is_hidden( $content = '' ) {
		$p      = get_post();
		$hidden = false;
		if ( $p instanceof WP_Post ) {
			if ( get_post_meta( $p->ID, '_relkit_hide', true ) ) {
				$hidden = true;
			} else {
				$legacy = get_post_meta( $p->ID, 'yarpp_meta', true );
				if ( is_array( $legacy ) && isset( $legacy['yarpp_display_for_this_post'] ) && 0 === (int) $legacy['yarpp_display_for_this_post'] ) {
					$hidden = true;
				}
			}
		}
		if ( false !== strpos( (string) $content, '<!--norelkit-->' ) || false !== strpos( (string) $content, '<!--noyarpp-->' ) ) {
			$hidden = true;
		}
		$hidden = (bool) apply_filters( 'relkit_hide', $hidden, $content );
		if ( RelKit_Plugin::compat() ) {
			$hidden = (bool) apply_filters( 'noyarpp', $hidden, $content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- YARPP's public filter.
		}
		return $hidden;
	}

	/**
	 * Automatic display for the current post, or ''.
	 *
	 * @return string
	 */
	public static function display_basic() {
		if ( ! in_array( get_post_type(), (array) RelKit_Settings::get( 'auto_display_post_types' ), true ) ) {
			return '';
		}
		if ( ! is_singular() && ! ( RelKit_Settings::get( 'auto_display_archive' ) && ( is_archive() || is_home() ) ) ) {
			return '';
		}
		global $page, $pages;
		if ( is_singular() && is_int( $page ) && is_array( $pages ) && $page < count( $pages ) ) {
			return '';
		}
		return (string) self::display( null, array( 'domain' => 'website' ), false );
	}

	/**
	 * The_content filter.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function the_content( $content ) {
		if ( is_feed() || self::busy() || self::is_hidden( $content ) ) {
			return $content;
		}
		return $content . self::display_basic();
	}

	/**
	 * Feed content filter.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function the_content_feed( $content ) {
		if ( ! RelKit_Settings::get( 'rss_display' ) || self::busy() || self::is_hidden( $content ) ) {
			return $content;
		}
		return $content . self::display( null, array( 'domain' => 'rss' ), false );
	}

	/**
	 * Feed excerpt filter.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function the_excerpt_rss( $content ) {
		if ( ! RelKit_Settings::get( 'rss_excerpt_display' ) || ! RelKit_Settings::get( 'rss_display' ) || self::busy() || self::is_hidden( $content ) ) {
			return $content;
		}
		$html = (string) self::display( null, array( 'domain' => 'rss' ), false );
		return $content . str_replace( array( '<pre>', '</pre>' ), '', $html );
	}

	/**
	 * BbPress topics.
	 */
	public static function bbpress() {
		echo self::display_basic(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by display().
	}
}
