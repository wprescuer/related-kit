<?php
/**
 * Bootstrap.
 *
 * @package RelatedKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires everything together.
 */
class RelKit_Plugin {

	/**
	 * Activation: create the cache table.
	 */
	public static function activate() {
		RelKit_Cache::install();
	}

	/**
	 * Whether the YARPP compatibility layer is on. It provides YARPP's public names, so it is only
	 * on by default where YARPP was used before; elsewhere Related Kit defines nothing but its own.
	 *
	 * @return bool
	 */
	public static function compat() {
		if ( ! RelKit_Settings::exists() ) {
			// First request after the switch: YARPP's settings are imported later, on init.
			return false !== get_option( 'yarpp', false );
		}
		return (bool) RelKit_Settings::get( 'compat' );
	}

	/**
	 * Called on plugins_loaded.
	 */
	public static function boot() {
		if ( RelKit_Guard::is_dormant() ) {
			RelKit_Guard::register_dormant();
			return;
		}
		RelKit_Cache::maybe_install();
		add_action( 'init', array( 'RelKit_Import', 'maybe_auto_import' ), 0 ); // Before widgets_init (init, 1).

		if ( self::compat() ) {
			require_once RELKIT_DIR . '/includes/compat-yarpp.php';
		}

		add_action( 'init', array( __CLASS__, 'init' ) );
		add_action( 'after_setup_theme', array( __CLASS__, 'image_size' ), 20 );
		RelKit_Engine::register_hooks();
		RelKit_Render::register_hooks();
		RelKit_Block::register_hooks();
		RelKit_Widget::register_hooks();
		RelKit_Rest::register_hooks();
		if ( is_admin() ) {
			RelKit_Admin::register_hooks();
		}
	}

	/**
	 * Init: shortcode, post meta.
	 */
	public static function init() {
		add_shortcode( 'related_kit', array( __CLASS__, 'shortcode' ) );
		register_post_meta(
			'',
			'_relkit_hide',
			array(
				'type'          => 'boolean',
				'single'        => true,
				'default'       => false,
				'show_in_rest'  => true,
				'auth_callback' => function ( $allowed, $meta_key, $object_id ) {
					return current_user_can( 'edit_post', $object_id );
				},
			)
		);
	}

	/**
	 * Thumbnail image size (YARPP's name while compatibility is on, so existing crops are reused).
	 */
	public static function image_size() {
		$sizes = wp_get_registered_image_subsizes();
		$name  = self::compat() ? 'yarpp-thumbnail' : 'relkit-thumbnail';
		$add   = ! isset( $sizes[ $name ] );
		if ( self::compat() ) {
			$add = (bool) apply_filters( 'yarpp_add_image_size', $add ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- YARPP's public filter.
		}
		if ( apply_filters( 'relkit_add_image_size', $add ) ) {
			add_image_size( $name, 120, 120, true );
		}
	}

	/**
	 * Shortcode handler shared by [related_kit] and [yarpp].
	 *
	 * @param array|string $atts Attributes.
	 * @param string       $content Content.
	 * @param string       $tag Tag.
	 * @return string
	 */
	public static function shortcode( $atts, $content = '', $tag = 'related_kit' ) {
		$atts = (array) $atts;
		$clean = array();
		foreach ( (array) $atts as $key => $value ) {
			if ( ! is_scalar( $value ) ) {
				continue;
			}
			$value = trim( esc_attr( (string) $value ) );
			$lower = strtolower( $value );
			if ( 'true' === $lower ) {
				$value = true;
			} elseif ( 'false' === $lower ) {
				$value = false;
			}
			$clean[ sanitize_key( $key ) ] = $value;
		}
		// JSON options were escaped by esc_attr above; decode the entities back for them only.
		foreach ( array( 'weight', 'require_tax' ) as $key ) {
			if ( isset( $clean[ $key ] ) && is_string( $clean[ $key ] ) ) {
				$clean[ $key ] = html_entity_decode( $clean[ $key ], ENT_QUOTES );
			}
		}
		if ( isset( $clean['limit'] ) && $clean['limit'] ) {
			if ( false !== filter_var( $clean['limit'], FILTER_VALIDATE_INT ) ) {
				$clean['limit'] = max( 1, min( 100, (int) $clean['limit'] ) );
			} else {
				unset( $clean['limit'] );
			}
		}
		$clean['domain'] = 'shortcode';
		$post            = get_post( isset( $clean['reference_id'] ) ? (int) $clean['reference_id'] : null );
		unset( $clean['reference_id'] );
		if ( ! $post instanceof WP_Post || ! is_post_publicly_viewable( $post ) && ! current_user_can( 'read_post', $post->ID ) ) {
			return '<!-- ' . esc_html__( 'Related Kit: no reference post found for the shortcode.', 'related-kit' ) . ' -->';
		}
		return (string) RelKit_Render::display( $post->ID, $clean, false );
	}
}
