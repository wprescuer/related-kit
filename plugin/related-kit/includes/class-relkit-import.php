<?php
/**
 * Imports from YARPP and Contextual Related Posts. Sources are only read.
 *
 * @package RelatedKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Importer.
 */
class RelKit_Import {

	const LOG = 'relkit_import_log';

	/**
	 * First non-dormant run: import YARPP if its settings exist, else store defaults.
	 */
	public static function maybe_auto_import() {
		if ( RelKit_Settings::exists() ) {
			return;
		}
		if ( false !== get_option( 'yarpp', false ) ) {
			self::import_yarpp( true );
			return;
		}
		add_option( RelKit_Settings::OPTION, RelKit_Settings::defaults() );
		RelKit_Settings::reset_cache();
	}

	/**
	 * Which sources have data.
	 *
	 * @return array
	 */
	public static function sources() {
		return array(
			'yarpp' => false !== get_option( 'yarpp', false ),
			'crp'   => is_array( get_option( 'crp_settings', false ) ),
		);
	}

	/**
	 * YARPP settings mapped to Related Kit keys.
	 *
	 * @return array
	 */
	public static function map_yarpp() {
		$y = get_option( 'yarpp', array() );
		$y = is_array( $y ) ? $y : array();
		if ( isset( $y['yarpp_rest_api_cache_time'] ) ) {
			$y['rest_api_cache_time'] = (int) $y['yarpp_rest_api_cache_time'];
		}
		$defaults = RelKit_Settings::defaults();
		$out      = array();
		foreach ( $defaults as $key => $default ) {
			if ( in_array( $key, array( 'compat', 'delete_on_uninstall' ), true ) ) {
				continue;
			}
			if ( array_key_exists( $key, $y ) ) {
				$out[ $key ] = $y[ $key ];
			}
		}
		if ( isset( $out['include_post_type'] ) && is_array( $out['include_post_type'] ) ) {
			$out['include_post_type'] = implode( ',', array_values( $out['include_post_type'] ) );
		}
		foreach ( array( 'thumbnails_default', 'rss_thumbnails_default' ) as $key ) {
			// YARPP's own placeholder image disappears with YARPP; use ours.
			if ( isset( $out[ $key ] ) && false !== strpos( (string) $out[ $key ], '/yet-another-related-posts-plugin/' ) ) {
				$out[ $key ] = RelKit_Settings::default_image_url();
			}
		}
		if ( isset( $out['auto_display_post_types'] ) ) {
			$out['auto_display_post_types'] = array_values( (array) $out['auto_display_post_types'] );
		}
		return $out;
	}

	/**
	 * Post IDs on which YARPP's automatic display was switched off.
	 *
	 * @return int[]
	 */
	public static function yarpp_hidden_posts() {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( 's:27:"yarpp_display_for_this_post";i:0;' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one-off import read.
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'yarpp_meta' AND meta_value LIKE %s", $like ) );
		$ids  = array();
		foreach ( array_map( 'intval', $rows ) as $id ) {
			foreach ( (array) get_post_meta( $id, 'yarpp_meta', false ) as $value ) {
				if ( is_array( $value ) && isset( $value['yarpp_display_for_this_post'] ) && 0 === (int) $value['yarpp_display_for_this_post'] ) {
					$ids[] = $id;
					break;
				}
			}
		}
		return $ids;
	}

	/**
	 * Number of YARPP widget instances.
	 *
	 * @return int
	 */
	public static function yarpp_widget_count() {
		$w = get_option( 'widget_yarpp_widget', array() );
		return is_array( $w ) ? count( array_filter( array_keys( $w ), 'is_int' ) ) : 0;
	}

	/**
	 * What an import from YARPP would do.
	 *
	 * @return array
	 */
	public static function preview_yarpp() {
		$mapped  = self::map_yarpp();
		$current = RelKit_Settings::get();
		$changes = array();
		foreach ( $mapped as $key => $value ) {
			if ( wp_json_encode( $value ) !== wp_json_encode( isset( $current[ $key ] ) ? $current[ $key ] : null ) ) {
				$changes[ $key ] = $value;
			}
		}
		return array(
			'settings' => $changes,
			'hidden'   => count( self::yarpp_hidden_posts() ),
			'widgets'  => self::yarpp_widget_count(),
		);
	}

	/**
	 * Copy YARPP's settings, per-post flags and widgets.
	 *
	 * @param bool $auto Automatic first-run import.
	 * @return array Log entry.
	 */
	public static function import_yarpp( $auto = false ) {
		$mapped = self::map_yarpp();
		$count  = count( $mapped );
		// Existing content and themes may call YARPP's shortcode, block and functions.
		$mapped['compat'] = true;
		if ( RelKit_Settings::exists() ) {
			RelKit_Settings::update( $mapped );
		} else {
			add_option( RelKit_Settings::OPTION, array_merge( RelKit_Settings::defaults(), RelKit_Settings::clean( $mapped ) ) );
			RelKit_Settings::reset_cache();
		}

		$hidden = self::yarpp_hidden_posts();
		foreach ( $hidden as $id ) {
			update_post_meta( $id, '_relkit_hide', 1 );
		}

		$widgets = get_option( 'widget_yarpp_widget', false );
		$copied   = 0;
		$existing = get_option( RelKit_Widget_Yarpp::OPTION, array() );
		$has_own  = is_array( $existing ) && array_filter( array_keys( $existing ), 'is_int' );
		if ( is_array( $widgets ) && ( ! $auto || ! $has_own ) ) {
			update_option( RelKit_Widget_Yarpp::OPTION, RelKit_Widget_Yarpp::clean_instances( $widgets ) );
			$copied = self::yarpp_widget_count();
		}

		RelKit_Cache::flush();
		return self::log(
			array(
				'source'   => 'yarpp',
				'auto'     => $auto,
				'settings' => $count,
				'hidden'   => count( $hidden ),
				'widgets'  => $copied,
			)
		);
	}

	/**
	 * Contextual Related Posts settings mapped to Related Kit keys.
	 *
	 * @return array
	 */
	public static function map_crp() {
		$c = get_option( 'crp_settings', array() );
		$c = is_array( $c ) ? $c : array();
		$o = array();
		if ( isset( $c['limit'] ) ) {
			$o['limit'] = max( 1, min( 100, (int) $c['limit'] ) );
		}
		if ( isset( $c['post_types'] ) ) {
			$types                  = is_array( $c['post_types'] ) ? $c['post_types'] : wp_parse_list( (string) $c['post_types'] );
			$o['include_post_type'] = implode( ',', array_intersect( array_map( 'strval', $types ), array_keys( RelKit_Settings::post_types() ) ) );
		}
		if ( isset( $c['same_post_type'] ) ) {
			$o['cross_relate'] = ! $c['same_post_type'];
		}
		if ( isset( $c['daily_range'] ) ) {
			$o['recent'] = (int) $c['daily_range'] > 0 ? (int) $c['daily_range'] . ' day' : false;
		}
		if ( isset( $c['show_excerpt'] ) ) {
			$o['show_excerpt'] = (bool) $c['show_excerpt'];
		}
		if ( isset( $c['excerpt_length'] ) ) {
			$o['excerpt_length'] = max( 1, (int) $c['excerpt_length'] );
		}
		if ( isset( $c['add_to'] ) ) {
			$add   = is_array( $c['add_to'] ) ? array_keys( array_filter( $c['add_to'] ) ) : wp_parse_list( (string) $c['add_to'] );
			$types = array();
			if ( in_array( 'single', $add, true ) ) {
				$types[] = 'post';
			}
			if ( in_array( 'page', $add, true ) ) {
				$types[] = 'page';
			}
			$o['auto_display_post_types'] = $types;
			$o['auto_display_archive']    = (bool) array_intersect( $add, array( 'home', 'category_archives', 'tag_archives', 'other_archives' ) );
		}
		if ( isset( $c['title'] ) && is_string( $c['title'] ) ) {
			$o['before_related']     = wp_kses_post( $c['title'] ) . '<ol>';
			$o['thumbnails_heading'] = wp_strip_all_tags( $c['title'] );
		}
		$weight = array(
			'tax' => array(
				'category' => 1,
				'post_tag' => 1,
			),
		);
		if ( ! empty( $c['weight_title'] ) ) {
			$weight['title'] = 1;
		}
		if ( ( ! isset( $c['match_content'] ) || $c['match_content'] ) && ! empty( $c['weight_content'] ) ) {
			$weight['body'] = 1;
		}
		$o['weight'] = $weight;
		if ( ! empty( $c['exclude_cat_slugs'] ) ) {
			$tt = array();
			foreach ( wp_parse_list( (string) $c['exclude_cat_slugs'] ) as $slug ) {
				$term = get_term_by( 'slug', $slug, 'category' );
				if ( $term ) {
					$tt[] = (int) $term->term_taxonomy_id;
				}
			}
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- a settings key (term IDs), not a query argument.
			$o['exclude'] = implode( ',', $tt );
		}
		return $o;
	}

	/**
	 * Copy Contextual Related Posts' settings.
	 *
	 * @return array Log entry.
	 */
	public static function import_crp() {
		$mapped = self::map_crp();
		RelKit_Settings::update( $mapped );
		RelKit_Cache::flush();
		return self::log(
			array(
				'source'   => 'crp',
				'auto'     => false,
				'settings' => count( $mapped ),
			)
		);
	}

	/**
	 * Append to the import log.
	 *
	 * @param array $entry Entry.
	 * @return array
	 */
	private static function log( array $entry ) {
		$entry['time'] = time();
		$log           = get_option( self::LOG, array() );
		$log           = is_array( $log ) ? $log : array();
		$log[]         = $entry;
		update_option( self::LOG, array_slice( $log, -10 ), false );
		return $entry;
	}
}
