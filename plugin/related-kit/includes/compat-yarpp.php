<?php
/**
 * Compatibility layer for sites switching from YARPP.
 *
 * Themes and post content written for YARPP call these public names. Each one
 * is defined only when free, only while Related Kit is running (never while
 * YARPP itself is active), and the whole file can be switched off with the
 * "YARPP compatibility" setting.
 *
 * phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- this file deliberately provides YARPP's public function names.
 *
 * @package RelatedKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stand-in for the global $yarpp object used by older themes.
 */
class RelKit_Yarpp_Compat {

	/**
	 * Display related posts.
	 *
	 * @param int|null $reference_id Post ID.
	 * @param array    $args         Arguments.
	 * @param bool     $echo         Print.
	 * @return string|false
	 */
	public function display_related( $reference_id = null, $args = array(), $echo = true ) {
		return RelKit_Render::display( $reference_id, $args, $echo );
	}

	/**
	 * Related posts.
	 *
	 * @param int|null $reference_id Post ID.
	 * @param array    $args         Arguments.
	 * @return WP_Post[]|false
	 */
	public function get_related( $reference_id = null, $args = array() ) {
		return RelKit_Render::get_related( $reference_id, $args );
	}

	/**
	 * Whether related posts exist.
	 *
	 * @param int|null $reference_id Post ID.
	 * @param array    $args         Arguments.
	 * @return bool
	 */
	public function related_exist( $reference_id = null, $args = array() ) {
		return RelKit_Render::related_exist( $reference_id, $args );
	}

	/**
	 * Read a setting.
	 *
	 * @param string|null $option Key.
	 * @return mixed
	 */
	public function get_option( $option = null ) {
		return relkit_compat_get_option( $option );
	}

	/**
	 * Write settings.
	 *
	 * @param array|string $options Values or key.
	 * @param mixed        $value   Value.
	 */
	public function set_option( $options, $value = null ) {
		relkit_compat_set_option( $options, $value );
	}

	/**
	 * Post types that can be related.
	 *
	 * @param string $field Field.
	 * @return array
	 */
	public function get_post_types( $field = 'name' ) {
		$types = RelKit_Settings::post_types();
		return 'objects' === $field ? $types : wp_list_pluck( $types, $field );
	}
}

/**
 * Setting lookup with YARPP's "a[b][c]" path syntax.
 *
 * @param string|null $option Key or path.
 * @return mixed
 */
function relkit_compat_get_option( $option = null ) {
	$all = RelKit_Settings::get();
	if ( null === $option ) {
		return $all;
	}
	if ( 'yarpp_rest_api_cache_time' === $option ) {
		$option = 'rest_api_cache_time';
	}
	$parsed = array();
	wp_parse_str( (string) $option, $parsed );
	$path    = array();
	$flatten = function ( $arr ) use ( &$flatten, &$path ) {
		foreach ( $arr as $k => $v ) {
			$path[] = $k;
			if ( is_array( $v ) ) {
				$flatten( $v );
			}
		}
	};
	$flatten( $parsed );
	$current = $all;
	foreach ( $path as $part ) {
		if ( ! is_array( $current ) || ! isset( $current[ $part ] ) ) {
			return null;
		}
		$current = $current[ $part ];
	}
	return $current;
}

/**
 * Write settings (into Related Kit's own option).
 *
 * @param array|string $options Values or key.
 * @param mixed        $value   Value.
 * @return bool
 */
function relkit_compat_set_option( $options, $value = null ) {
	if ( ! is_array( $options ) ) {
		if ( null === $value ) {
			return false;
		}
		$options = array( $options => $value );
	}
	$known = RelKit_Settings::defaults();
	$clean = array_intersect_key( $options, $known );
	if ( $clean ) {
		RelKit_Settings::update( $clean );
	}
	return true;
}

if ( ! isset( $GLOBALS['yarpp'] ) ) {
	$GLOBALS['yarpp'] = new RelKit_Yarpp_Compat();
}

if ( ! function_exists( 'yarpp_related' ) ) {
	/**
	 * Display related posts.
	 *
	 * @param array    $args         Arguments.
	 * @param int|bool $reference_id Post ID.
	 * @param bool     $echo         Print.
	 * @return string|false
	 */
	function yarpp_related( $args = array(), $reference_id = false, $echo = true ) {
		if ( is_array( $reference_id ) ) {
			return false;
		}
		return RelKit_Render::display( $reference_id, $args, $echo );
	}
}
if ( ! function_exists( 'yarpp_related_exist' ) ) {
	/**
	 * Whether related posts exist.
	 *
	 * @param array    $args         Arguments.
	 * @param int|bool $reference_id Post ID.
	 * @return bool
	 */
	function yarpp_related_exist( $args = array(), $reference_id = false ) {
		if ( is_array( $reference_id ) ) {
			return false;
		}
		return RelKit_Render::related_exist( $reference_id, $args );
	}
}
if ( ! function_exists( 'yarpp_get_related' ) ) {
	/**
	 * Related posts.
	 *
	 * @param array    $args         Arguments.
	 * @param int|bool $reference_id Post ID.
	 * @return WP_Post[]|false
	 */
	function yarpp_get_related( $args = array(), $reference_id = false ) {
		return RelKit_Render::get_related( $reference_id, $args );
	}
}

/**
 * Post types for the old related_* helpers.
 *
 * @param string $default Default type.
 * @return string[]
 */
function relkit_compat_legacy_types( $default ) {
	if ( 'any' === $default || RelKit_Settings::get( 'cross_relate' ) ) {
		return array_keys( RelKit_Settings::post_types() );
	}
	return array( $default );
}

if ( ! function_exists( 'related_posts' ) ) {
	/**
	 * Old YARPP helper.
	 *
	 * @param array    $args         Arguments.
	 * @param int|bool $reference_id Post ID.
	 * @param bool     $echo         Print.
	 * @return string|false
	 */
	function related_posts( $args = array(), $reference_id = false, $echo = true ) {
		$args              = (array) $args;
		$args['post_type'] = relkit_compat_legacy_types( 'post' );
		return RelKit_Render::display( is_bool( $reference_id ) ? null : $reference_id, $args, $echo );
	}
}
if ( ! function_exists( 'related_pages' ) ) {
	/**
	 * Old YARPP helper.
	 *
	 * @param array    $args         Arguments.
	 * @param int|bool $reference_id Post ID.
	 * @param bool     $echo         Print.
	 * @return string|false
	 */
	function related_pages( $args = array(), $reference_id = false, $echo = true ) {
		$args              = (array) $args;
		$args['post_type'] = relkit_compat_legacy_types( 'page' );
		return RelKit_Render::display( is_bool( $reference_id ) ? null : $reference_id, $args, $echo );
	}
}
if ( ! function_exists( 'related_entries' ) ) {
	/**
	 * Old YARPP helper.
	 *
	 * @param array    $args         Arguments.
	 * @param int|bool $reference_id Post ID.
	 * @param bool     $echo         Print.
	 * @return string|false
	 */
	function related_entries( $args = array(), $reference_id = false, $echo = true ) {
		$args              = (array) $args;
		$args['post_type'] = relkit_compat_legacy_types( 'any' );
		return RelKit_Render::display( is_bool( $reference_id ) ? null : $reference_id, $args, $echo );
	}
}
if ( ! function_exists( 'related_posts_exist' ) ) {
	/**
	 * Old YARPP helper.
	 *
	 * @param array    $args         Arguments.
	 * @param int|bool $reference_id Post ID.
	 * @return bool
	 */
	function related_posts_exist( $args = array(), $reference_id = false ) {
		$args              = (array) $args;
		$args['post_type'] = relkit_compat_legacy_types( 'post' );
		return RelKit_Render::related_exist( is_bool( $reference_id ) ? null : $reference_id, $args );
	}
}
if ( ! function_exists( 'related_pages_exist' ) ) {
	/**
	 * Old YARPP helper.
	 *
	 * @param array    $args         Arguments.
	 * @param int|bool $reference_id Post ID.
	 * @return bool
	 */
	function related_pages_exist( $args = array(), $reference_id = false ) {
		$args              = (array) $args;
		$args['post_type'] = relkit_compat_legacy_types( 'page' );
		return RelKit_Render::related_exist( is_bool( $reference_id ) ? null : $reference_id, $args );
	}
}
if ( ! function_exists( 'related_entries_exist' ) ) {
	/**
	 * Old YARPP helper.
	 *
	 * @param array    $args         Arguments.
	 * @param int|bool $reference_id Post ID.
	 * @return bool
	 */
	function related_entries_exist( $args = array(), $reference_id = false ) {
		$args              = (array) $args;
		$args['post_type'] = relkit_compat_legacy_types( 'any' );
		return RelKit_Render::related_exist( is_bool( $reference_id ) ? null : $reference_id, $args );
	}
}
if ( ! function_exists( 'yarpp_get_option' ) ) {
	/**
	 * Read a setting.
	 *
	 * @param string|null $option Key.
	 * @return mixed
	 */
	function yarpp_get_option( $option = null ) {
		return relkit_compat_get_option( $option );
	}
}
if ( ! function_exists( 'yarpp_set_option' ) ) {
	/**
	 * Write settings (into Related Kit's option).
	 *
	 * @param array|string $options Values or key.
	 * @param mixed        $value   Value.
	 */
	function yarpp_set_option( $options, $value = null ) {
		relkit_compat_set_option( $options, $value );
	}
}
if ( ! function_exists( 'the_score' ) ) {
	/**
	 * Print the relevance score inside a related-posts template loop.
	 */
	function the_score() {
		echo esc_html( (string) get_the_score() );
	}
}
if ( ! function_exists( 'get_the_score' ) ) {
	/**
	 * Relevance score inside a related-posts template loop.
	 *
	 * @return mixed
	 */
	function get_the_score() {
		return apply_filters( 'get_the_score', RelKit_Render::score() );
	}
}

add_action(
	'init',
	function () {
		if ( ! shortcode_exists( 'yarpp' ) ) {
			add_shortcode( 'yarpp', array( 'RelKit_Plugin', 'shortcode' ) );
		}
	}
);
