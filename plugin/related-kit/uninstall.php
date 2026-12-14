<?php
/**
 * Uninstall: always removes the cache table and runtime options. Settings,
 * per-post choices, copied widgets and the search indexes Related Kit created
 * are removed only when "Delete all Related Kit data" was ticked. Data of
 * other plugins (including YARPP's) is never touched.
 *
 * @package RelatedKit
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! defined( 'RELKIT_DIR' ) ) {
	define( 'RELKIT_DIR', __DIR__ );
}
if ( ! defined( 'RELKIT_FILE' ) ) {
	define( 'RELKIT_FILE', __DIR__ . '/related-kit.php' );
}
require_once __DIR__ . '/includes/class-relkit-settings.php';
require_once __DIR__ . '/includes/class-relkit-cache.php';
require_once __DIR__ . '/includes/class-relkit-engine.php';

/**
 * Clean one site.
 */
function relkit_uninstall_site() {
	$settings = get_option( 'relkit_settings', array() );
	RelKit_Cache::drop();
	delete_option( 'relkit_import_log' );
	delete_option( 'relkit_import_notice_seen' );
	if ( is_array( $settings ) && ! empty( $settings['delete_on_uninstall'] ) ) {
		RelKit_Engine::drop_own_indexes();
		delete_option( 'relkit_settings' );
		delete_option( 'widget_relkit_widget' );
		delete_option( 'widget_relkit_yarpp_compat' );
		delete_post_meta_by_key( '_relkit_hide' );
	}
	delete_option( 'relkit_fulltext' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $relkit_site_id ) {
		switch_to_blog( $relkit_site_id );
		relkit_uninstall_site();
		restore_current_blog();
	}
} else {
	relkit_uninstall_site();
}
