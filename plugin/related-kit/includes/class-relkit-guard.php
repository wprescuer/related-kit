<?php
/**
 * Co-existence guard: stay dormant while YARPP is running.
 *
 * @package RelatedKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Detects YARPP and offers a one-click deactivation.
 */
class RelKit_Guard {

	/**
	 * Whether Related Kit must not register any behaviour.
	 *
	 * @return bool
	 */
	public static function is_dormant() {
		$yarpp = defined( 'YARPP_VERSION' ) || class_exists( 'YARPP', false ) || self::yarpp_being_activated();
		return (bool) apply_filters( 'relkit_is_dormant', $yarpp );
	}

	/**
	 * Whether this request activates YARPP.
	 *
	 * WordPress loads the plugin being activated after every active plugin has run. If the
	 * compatibility functions (yarpp_related() etc.) were already declared, YARPP would stop
	 * with "Cannot redeclare" and could not be switched back on. So Related Kit stays dormant
	 * for that one request. Only the plugin name is read; nothing is changed here, and
	 * WordPress itself checks the capability and nonce of the activation.
	 *
	 * @return bool
	 */
	public static function yarpp_being_activated() {
		$wanted = array();
		if ( defined( 'WP_CLI' ) && WP_CLI && isset( $GLOBALS['argv'] ) && is_array( $GLOBALS['argv'] ) ) {
			$argv = array_map( 'strval', $GLOBALS['argv'] );
			if ( in_array( 'plugin', $argv, true ) && ( in_array( 'activate', $argv, true ) || in_array( '--activate', $argv, true ) || in_array( '--activate-network', $argv, true ) ) ) {
				$wanted = in_array( '--all', $argv, true ) ? array( 'yarpp.php' ) : $argv;
			}
		} elseif ( is_admin() ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only: decides whether to stay dormant; core verifies the activation nonce.
			$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
			$action = ( '' === $action || '-1' === $action ) && isset( $_REQUEST['action2'] ) ? sanitize_key( wp_unslash( $_REQUEST['action2'] ) ) : $action;
			if ( in_array( $action, array( 'activate', 'activate-selected', 'error_scrape' ), true ) ) {
				if ( isset( $_REQUEST['plugin'] ) ) {
					$wanted[] = sanitize_text_field( wp_unslash( $_REQUEST['plugin'] ) );
				}
				if ( isset( $_REQUEST['checked'] ) && is_array( $_REQUEST['checked'] ) ) {
					$wanted = array_merge( $wanted, array_map( 'sanitize_text_field', wp_unslash( $_REQUEST['checked'] ) ) );
				}
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
		} elseif ( isset( $_SERVER['REQUEST_URI'] ) ) {
			$uri = rawurldecode( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
			if ( false !== strpos( $uri, 'wp/v2/plugins' ) ) {
				$wanted[] = $uri;
			}
		}
		foreach ( $wanted as $item ) {
			if ( false !== strpos( (string) $item, 'yet-another-related-posts-plugin' ) || false !== strpos( (string) $item, 'yarpp.php' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Active plugin files that look like YARPP.
	 *
	 * @return string[]
	 */
	public static function conflicting_plugin_files() {
		$files  = array();
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		foreach ( $active as $file ) {
			if ( 'yarpp.php' === basename( (string) $file ) ) {
				$files[] = (string) $file;
			}
		}
		return array_values( array_unique( $files ) );
	}

	/**
	 * Hooks used while dormant.
	 */
	public static function register_dormant() {
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_relkit_deactivate_conflict', array( __CLASS__, 'deactivate_conflict' ) );
	}

	/**
	 * Admin notice with a deactivate button.
	 */
	public static function notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		// Dashboard and Plugins screens only.
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
			return;
		}
		$files = self::conflicting_plugin_files();
		echo '<div class="notice notice-warning relkit-dormant-notice"><p><strong>' . esc_html__( 'Related Kit is paused.', 'related-kit' ) . '</strong> ';
		esc_html_e( 'YARPP (Yet Another Related Posts Plugin) is active, so Related Kit does nothing to avoid showing related posts twice. Deactivate YARPP to switch: its settings, per-post choices and widgets are copied automatically and its own data is left untouched.', 'related-kit' );
		echo '</p>';
		if ( $files && self::can_deactivate( $files ) ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=relkit_deactivate_conflict' ), 'relkit_deactivate_conflict' );
			echo '<p><a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Deactivate YARPP and switch to Related Kit', 'related-kit' ) . '</a></p>';
		}
		echo '</div>';
	}

	/**
	 * Whether the user may deactivate these plugins: network-active ones need a network administrator.
	 *
	 * @param string[] $files Plugin files.
	 * @return bool
	 */
	private static function can_deactivate( array $files ) {
		$network = is_multisite() ? array_intersect( $files, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) ) : array();
		return current_user_can( 'activate_plugins' ) && ( ! $network || current_user_can( 'manage_network_plugins' ) );
	}

	/**
	 * Handler for the deactivate button.
	 */
	public static function deactivate_conflict() {
		$files = self::conflicting_plugin_files();
		if ( ! self::can_deactivate( $files ) ) {
			wp_die( esc_html__( 'You are not allowed to deactivate plugins.', 'related-kit' ), 403 );
		}
		check_admin_referer( 'relkit_deactivate_conflict' );
		if ( $files ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			deactivate_plugins( $files ); // Covers network-active plugins too; the capability was checked above.
		}
		wp_safe_redirect( admin_url( 'options-general.php?page=related-kit&relkit_msg=switched' ) );
		exit;
	}
}
