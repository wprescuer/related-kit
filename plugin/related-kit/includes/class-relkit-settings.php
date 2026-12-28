<?php
/**
 * Settings storage. Keys follow YARPP's option so an import is a copy.
 *
 * @package RelatedKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings access and sanitising.
 */
class RelKit_Settings {

	const OPTION = 'relkit_settings';

	/**
	 * Weight used for "consider with extra weight" (YARPP_EXTRA_WEIGHT).
	 */
	const EXTRA_WEIGHT = 3;

	/**
	 * Options whose change alters stored relevance lists.
	 *
	 * @var string[]
	 */
	public static $scoring_keys = array( 'threshold', 'show_pass_post', 'past_only', 'weight', 'require_tax', 'exclude', 'recent', 'include_sticky_posts', 'cross_relate', 'include_post_type', 'limit', 'rss_limit' );

	/**
	 * Request-level copy.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Defaults (YARPP 5.30.11 defaults, minus its Pro/opt-in/promotion keys).
	 *
	 * Before after_setup_theme the labels are left untranslated, because loading translations
	 * that early is a doing_it_wrong in WordPress 6.7+; get() does not keep that early copy.
	 *
	 * @return array
	 */
	public static function defaults() {
		$early      = self::too_early();
		$related    = $early ? 'Related posts:' : __( 'Related posts:', 'related-kit' );
		$no_results = $early ? 'No related posts.' : __( 'No related posts.', 'related-kit' );
		return array(
			'threshold'                           => 1,
			'limit'                               => 4,
			'excerpt_length'                      => 10,
			'recent'                              => false,
			'before_title'                        => '<li>',
			'after_title'                         => '</li>',
			'before_post'                         => ' <small>',
			'after_post'                          => '</small>',
			'before_related'                      => '<h3>' . $related . '</h3><ol>',
			'after_related'                       => '</ol>',
			'no_results'                          => '<p>' . $no_results . '</p>',
			'order'                               => 'score DESC',
			'rss_limit'                           => 3,
			'rss_excerpt_length'                  => 10,
			'rss_before_title'                    => '<li>',
			'rss_after_title'                     => '</li>',
			'rss_before_post'                     => ' <small>',
			'rss_after_post'                      => '</small>',
			'rss_before_related'                  => '<h3>' . $related . '</h3><ol>',
			'rss_after_related'                   => '</ol>',
			'rss_no_results'                      => '<p>' . $no_results . '</p>',
			'rss_order'                           => 'score DESC',
			'past_only'                           => false,
			'show_excerpt'                        => false,
			'rss_show_excerpt'                    => false,
			'template'                            => false,
			'rss_template'                        => false,
			'show_pass_post'                      => false,
			'cross_relate'                        => false,
			'include_sticky_posts'                => true,
			'rss_display'                         => false,
			'rss_excerpt_display'                 => true,
			'exclude'                             => '', // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- a settings key (term IDs), not a query argument.
			'include_post_type'                   => implode( ',', array_keys( get_post_types( array() ) ) ),
			'weight'                              => array(
				'title' => 0,
				'body'  => 0,
				'tax'   => array(
					'category' => 1,
					'post_tag' => 1,
				),
			),
			'require_tax'                         => array(),
			'thumbnails_heading'                  => $related,
			'thumbnails_default'                  => self::default_image_url(),
			'rss_thumbnails_heading'              => $related,
			'rss_thumbnails_default'              => self::default_image_url(),
			'auto_display_archive'                => false,
			'auto_display_post_types'             => array( 'post' ),
			'rest_api_display'                    => true,
			'thumbnail_size_display'              => 0,
			'custom_theme_thumbnail_size_display' => 0,
			'thumbnail_size_feed_display'         => 0,
			'rest_api_client_side_caching'        => false,
			'rest_api_cache_time'                 => 15,
			// Related Kit additions.
			'compat'                              => false, // Switched on when YARPP was used on the site (see RelKit_Import).
			'delete_on_uninstall'                 => false,
		);
	}

	/**
	 * URL of the bundled placeholder image.
	 *
	 * @return string
	 */
	public static function default_image_url() {
		return plugins_url( 'assets/images/default.png', RELKIT_FILE );
	}

	/**
	 * Whether settings were ever saved or imported.
	 *
	 * @return bool
	 */
	public static function exists() {
		return false !== get_option( self::OPTION, false );
	}

	/**
	 * All settings, or one of them.
	 *
	 * @param string|null $key Key.
	 * @return mixed
	 */
	public static function get( $key = null ) {
		if ( null === self::$cache ) {
			$stored = get_option( self::OPTION, array() );
			$all    = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
			if ( self::too_early() ) {
				return null === $key ? $all : ( array_key_exists( $key, $all ) ? $all[ $key ] : null );
			}
			self::$cache = $all;
		}
		if ( null === $key ) {
			return self::$cache;
		}
		return array_key_exists( $key, self::$cache ) ? self::$cache[ $key ] : null;
	}

	/**
	 * Whether translations may not be loaded yet.
	 *
	 * @return bool
	 */
	public static function too_early() {
		return ! did_action( 'after_setup_theme' ) && ! doing_action( 'after_setup_theme' );
	}

	/**
	 * Merge values into the settings and save. Flushes the relevance cache when scoring changes.
	 *
	 * @param array $values Values. Every one is cleaned by clean() before it is saved.
	 */
	public static function update( array $values ) {
		$old = self::get();
		$new = array_merge( $old, self::clean( array_intersect_key( $values, self::defaults() ) ) );
		update_option( self::OPTION, $new );
		self::$cache = null;
		self::maybe_flush( $old, $new );
	}

	/**
	 * Flush the relevance cache when a scoring option changed.
	 *
	 * @param array $old Old settings.
	 * @param array $new New settings.
	 */
	public static function maybe_flush( $old, $new ) {
		foreach ( self::$scoring_keys as $k ) {
			$a = isset( $old[ $k ] ) ? $old[ $k ] : null;
			$b = isset( $new[ $k ] ) ? $new[ $k ] : null;
			if ( wp_json_encode( $a ) !== wp_json_encode( $b ) ) {
				RelKit_Cache::flush();
				return;
			}
		}
	}

	/**
	 * Forget the request copy (after a direct update_option).
	 */
	public static function reset_cache() {
		self::$cache = null;
	}

	/**
	 * Recent units allowed in the "recent" option.
	 *
	 * @return array
	 */
	public static function recent_units() {
		return array(
			'day'   => __( 'day(s)', 'related-kit' ),
			'week'  => __( 'week(s)', 'related-kit' ),
			'month' => __( 'month(s)', 'related-kit' ),
		);
	}

	/**
	 * Allowed order values.
	 *
	 * @return array
	 */
	public static function orders() {
		return array(
			'score DESC'      => __( 'Relevance, highest first', 'related-kit' ),
			'score ASC'       => __( 'Relevance, lowest first', 'related-kit' ),
			'post_date DESC'  => __( 'Date, newest first', 'related-kit' ),
			'post_date ASC'   => __( 'Date, oldest first', 'related-kit' ),
			'post_title ASC'  => __( 'Title, A to Z', 'related-kit' ),
			'post_title DESC' => __( 'Title, Z to A', 'related-kit' ),
			'rand'            => __( 'Random', 'related-kit' ),
		);
	}

	/**
	 * Casts copied values (imports, compat setters) to the types the settings form saves.
	 *
	 * @param array $values Known settings keys only.
	 * @return array
	 */
	public static function coerce( array $values ) {
		$defaults = self::defaults();
		foreach ( $values as $key => $value ) {
			if ( 'threshold' === $key && is_numeric( $value ) ) {
				$value = (float) $value;
				$values[ $key ] = ( (float) (int) $value === $value ) ? (int) $value : $value;
			} elseif ( is_int( $defaults[ $key ] ) && is_numeric( $value ) ) {
				$values[ $key ] = (int) $value;
			} elseif ( is_bool( $defaults[ $key ] ) && is_scalar( $value ) && 'recent' !== $key && 'template' !== $key && 'rss_template' !== $key ) {
				$values[ $key ] = (bool) $value;
			}
		}
		return $values;
	}

	/**
	 * Clean values that did not come from the settings form (imports from other plugins, the
	 * compatibility setters). Each known key is sanitised for the way it is used later.
	 *
	 * @param array $values Known settings keys only.
	 * @return array
	 */
	public static function clean( array $values ) {
		$html = array( 'before_title', 'after_title', 'before_post', 'after_post', 'before_related', 'after_related', 'no_results', 'rss_before_title', 'rss_after_title', 'rss_before_post', 'rss_after_post', 'rss_before_related', 'rss_after_related', 'rss_no_results', 'thumbnails_heading', 'rss_thumbnails_heading' );
		$out  = array();
		foreach ( self::coerce( array_intersect_key( $values, self::defaults() ) ) as $key => $value ) {
			if ( in_array( $key, $html, true ) ) {
				if ( ! is_scalar( $value ) ) {
					continue;
				}
				$value = wp_kses_post( (string) $value );
			} elseif ( 'thumbnails_default' === $key || 'rss_thumbnails_default' === $key ) {
				if ( ! is_scalar( $value ) ) {
					continue;
				}
				$value = esc_url_raw( (string) $value );
			} elseif ( 'order' === $key || 'rss_order' === $key ) {
				if ( ! is_string( $value ) || ! preg_match( '/^[a-z_]+( (asc|desc))?$/i', $value ) ) {
					continue;
				}
			} elseif ( 'template' === $key || 'rss_template' === $key ) {
				$value = is_string( $value ) && '' !== $value ? sanitize_file_name( $value ) : false;
			} elseif ( 'recent' === $key ) {
				$recent = self::parse_recent( $value );
				$value  = $recent ? $recent[0] . ' ' . $recent[1] : false;
			} elseif ( 'include_post_type' === $key ) {
				$value = implode( ',', array_filter( array_map( 'sanitize_key', array_filter( wp_parse_list( $value ), 'is_scalar' ) ) ) );
			} elseif ( 'auto_display_post_types' === $key ) {
				$value = array_values( array_filter( array_map( 'sanitize_key', array_filter( (array) $value, 'is_scalar' ) ) ) );
			} elseif ( 'exclude' === $key ) {
				$value = implode( ',', array_unique( array_filter( wp_parse_id_list( $value ) ) ) );
			} elseif ( 'weight' === $key ) {
				$value = self::clean_weight( $value );
			} elseif ( 'require_tax' === $key ) {
				$value = self::clean_numbers( $value );
			} elseif ( is_string( $value ) ) {
				$value = sanitize_text_field( $value );
			} elseif ( ! is_scalar( $value ) ) {
				continue;
			}
			$out[ $key ] = $value;
		}
		return $out;
	}

	/**
	 * Clean the weight setting: numbers for title and body, numbers per taxonomy under "tax".
	 *
	 * @param mixed $weight Value.
	 * @return array
	 */
	private static function clean_weight( $weight ) {
		$weight = is_array( $weight ) ? $weight : array();
		$tax    = isset( $weight['tax'] ) ? $weight['tax'] : array();
		unset( $weight['tax'] );
		$out        = array_intersect_key( self::clean_numbers( $weight ), array_flip( array( 'title', 'body' ) ) );
		$out['tax'] = self::clean_numbers( $tax );
		return $out;
	}

	/**
	 * Keep numeric entries only, with clean keys.
	 *
	 * @param mixed $values Values.
	 * @return array
	 */
	private static function clean_numbers( $values ) {
		$out = array();
		foreach ( is_array( $values ) ? $values : array() as $key => $value ) {
			if ( is_numeric( $value ) ) {
				$out[ sanitize_key( $key ) ] = $value + 0;
			}
		}
		return $out;
	}

	/**
	 * Parse a "recent" value ("3 month") into number and unit, or null.
	 *
	 * @param mixed $recent Value.
	 * @return array|null
	 */
	public static function parse_recent( $recent ) {
		if ( ! $recent || ! is_string( $recent ) ) {
			return null;
		}
		$parts = explode( ' ', trim( $recent ) );
		if ( 2 !== count( $parts ) ) {
			return null;
		}
		$unit = array_key_exists( $parts[1], self::recent_units() ) ? $parts[1] : 'day';
		return array( absint( $parts[0] ), $unit );
	}

	/**
	 * Post types that can be related (public, or flagged yarpp_support / relkit_support).
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$out = array();
		foreach ( get_post_types( array(), 'objects' ) as $pt ) {
			if ( class_exists( 'bbPress', false ) && in_array( $pt->name, array( 'forum', 'reply' ), true ) ) {
				continue;
			}
			if ( isset( $pt->relkit_support ) ) {
				$ok = (bool) $pt->relkit_support;
			} elseif ( isset( $pt->yarpp_support ) ) {
				$ok = (bool) $pt->yarpp_support;
			} else {
				$ok = (bool) $pt->public;
			}
			if ( $ok ) {
				$out[ $pt->name ] = $pt;
			}
		}
		return $out;
	}

	/**
	 * Taxonomies attached to relatable post types and shown in the UI.
	 *
	 * @return WP_Taxonomy[]
	 */
	public static function taxonomies() {
		$types = array_keys( self::post_types() );
		$out   = array();
		foreach ( get_taxonomies( array(), 'objects' ) as $tax ) {
			if ( ! array_intersect( (array) $tax->object_type, $types ) ) {
				continue;
			}
			if ( isset( $tax->relkit_support ) ) {
				$ok = (bool) $tax->relkit_support;
			} elseif ( isset( $tax->yarpp_support ) ) {
				$ok = (bool) $tax->yarpp_support;
			} else {
				$ok = (bool) $tax->show_ui;
			}
			if ( $ok ) {
				$out[ $tax->name ] = $tax;
			}
		}
		return $out;
	}

	/**
	 * Sanitise the settings form (options.php submission).
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$old = self::get();
		if ( ! is_array( $input ) ) {
			return $old;
		}
		if ( empty( $input['_form'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only checks whether this is an options.php post; options.php verified the nonce.
			if ( isset( $_POST['option_page'] ) ) {
				return $old;
			}
			// Programmatic update_option() (imports, compat setters).
			return self::clean( array_intersect_key( $input, self::defaults() ) );
		}
		$out = $old;

		$int = function ( $key, $min, $max ) use ( $input, &$out ) {
			if ( isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) && '' !== $input[ $key ] ) {
				$out[ $key ] = max( $min, min( $max, (int) $input[ $key ] ) );
			}
		};
		$int( 'limit', 1, 100 );
		$int( 'rss_limit', 1, 100 );
		$int( 'excerpt_length', 1, 500 );
		$int( 'rss_excerpt_length', 1, 500 );
		$int( 'rest_api_cache_time', 0, 10080 );

		if ( isset( $input['threshold'] ) && is_numeric( $input['threshold'] ) ) {
			$out['threshold'] = max( 0.1, min( 100.0, (float) $input['threshold'] ) );
			if ( (float) (int) $out['threshold'] === (float) $out['threshold'] ) {
				$out['threshold'] = (int) $out['threshold'];
			}
		}

		foreach ( array( 'show_excerpt', 'rss_show_excerpt', 'past_only', 'show_pass_post', 'include_sticky_posts', 'rss_display', 'rss_excerpt_display', 'auto_display_archive', 'rest_api_display', 'rest_api_client_side_caching', 'compat', 'delete_on_uninstall' ) as $key ) {
			$out[ $key ] = ! empty( $input[ $key ] );
		}
		$out['cross_relate'] = empty( $input['same_post_type'] );

		foreach ( array( 'before_title', 'after_title', 'before_post', 'after_post', 'before_related', 'after_related', 'no_results', 'rss_before_title', 'rss_after_title', 'rss_before_post', 'rss_after_post', 'rss_before_related', 'rss_after_related', 'rss_no_results', 'thumbnails_heading', 'rss_thumbnails_heading' ) as $key ) {
			if ( isset( $input[ $key ] ) && is_string( $input[ $key ] ) ) {
				$out[ $key ] = wp_kses_post( $input[ $key ] );
			}
		}
		foreach ( array( 'thumbnails_default', 'rss_thumbnails_default' ) as $key ) {
			if ( isset( $input[ $key ] ) && is_string( $input[ $key ] ) ) {
				$out[ $key ] = esc_url_raw( $input[ $key ] );
			}
		}

		$orders = array_keys( self::orders() );
		foreach ( array( 'order', 'rss_order' ) as $key ) {
			if ( isset( $input[ $key ] ) && in_array( $input[ $key ], $orders, true ) ) {
				$out[ $key ] = $input[ $key ];
			}
		}

		$templates = array_keys( RelKit_Render::available_templates() );
		foreach ( array( 'template', 'rss_template' ) as $key ) {
			if ( isset( $input[ $key ] ) && is_string( $input[ $key ] ) ) {
				$value       = $input[ $key ];
				$out[ $key ] = ( 'list' === $value || ! in_array( $value, $templates, true ) ) ? false : $value;
			}
		}

		$sizes = get_intermediate_image_sizes();
		foreach ( array( 'thumbnail_size_display', 'custom_theme_thumbnail_size_display', 'thumbnail_size_feed_display' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$out[ $key ] = in_array( $input[ $key ], $sizes, true ) ? $input[ $key ] : 0;
			}
		}

		// Post types.
		$types                          = array_keys( self::post_types() );
		$out['auto_display_post_types'] = array_values( array_intersect( $types, isset( $input['auto_display_post_types'] ) ? (array) $input['auto_display_post_types'] : array() ) );
		$pool                           = array_values( array_intersect( $types, isset( $input['include_post_type'] ) ? (array) $input['include_post_type'] : array() ) );
		$out['include_post_type']       = implode( ',', $pool );

		// Recent.
		if ( ! empty( $input['recent_only'] ) ) {
			$n             = isset( $input['recent_number'] ) ? max( 1, absint( $input['recent_number'] ) ) : 12;
			$unit          = ( isset( $input['recent_units'] ) && array_key_exists( $input['recent_units'], self::recent_units() ) ) ? $input['recent_units'] : 'day';
			$out['recent'] = $n . ' ' . $unit;
		} else {
			$out['recent'] = false;
		}

		// Weights (same encoding as YARPP: 1 = consider, 3 = extra, require_tax 1/2).
		$weight  = array( 'tax' => array() );
		$require = array();
		$map     = array(
			'consider'       => 1,
			'consider_extra' => self::EXTRA_WEIGHT,
		);
		foreach ( array( 'title', 'body' ) as $k ) {
			$v = isset( $input['weight'][ $k ] ) ? $input['weight'][ $k ] : 'no';
			if ( isset( $map[ $v ] ) ) {
				$weight[ $k ] = $map[ $v ];
			}
		}
		$taxes = array_keys( self::taxonomies() );
		foreach ( $taxes as $tax ) {
			$v = isset( $input['weight']['tax'][ $tax ] ) ? $input['weight']['tax'][ $tax ] : 'no';
			if ( isset( $map[ $v ] ) ) {
				$weight['tax'][ $tax ] = $map[ $v ];
			} elseif ( 'require_one' === $v ) {
				$weight['tax'][ $tax ] = 1;
				$require[ $tax ]       = 1;
			} elseif ( 'require_more' === $v ) {
				$weight['tax'][ $tax ] = 1;
				$require[ $tax ]       = 2;
			}
		}
		// Keep weights for taxonomies not registered right now.
		if ( isset( $old['weight']['tax'] ) && is_array( $old['weight']['tax'] ) ) {
			foreach ( $old['weight']['tax'] as $tax => $w ) {
				if ( ! in_array( $tax, $taxes, true ) ) {
					$weight['tax'][ $tax ] = (int) $w;
				}
			}
		}
		$out['weight']      = $weight;
		$out['require_tax'] = $require;

		// Excluded terms (term_taxonomy_ids).
		$exclude = isset( $input['exclude'] ) ? wp_parse_id_list( (array) $input['exclude'] ) : array();
		if ( isset( $input['exclude_ids'] ) && is_string( $input['exclude_ids'] ) ) {
			$exclude = array_merge( $exclude, wp_parse_id_list( $input['exclude_ids'] ) );
		}
		// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- a settings key (term IDs), not a query argument.
		$out['exclude'] = implode( ',', array_unique( array_filter( $exclude ) ) );

		self::reset_cache();
		self::maybe_flush( $old, $out );
		return $out;
	}
}
