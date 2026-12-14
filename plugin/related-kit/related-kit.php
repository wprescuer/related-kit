<?php
/**
 * Plugin Name:       Related Kit
 * Plugin URI:        https://aamirkhan.one/
 * Description:       Related posts by title, content and taxonomy relevance, with a block, shortcode, widget and REST endpoint. Drop-in switch from YARPP.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Aamir Khan
 * Author URI:        https://aamirkhan.one/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       related-kit
 *
 * Related Kit is a fork of "Yet Another Related Posts Plugin" (YARPP) 5.30.11
 * originally by mitcho (Michael Yoshitaka Erlewine), maintained by Jeff Parker
 * and Shareaholic,
 * released under the GPLv2 or later. It is not affiliated with or endorsed by
 * the original authors.
 *
 * @package RelatedKit
 */

defined( 'ABSPATH' ) || exit;

define( 'RELKIT_VERSION', '1.0.0' );
define( 'RELKIT_FILE', __FILE__ );
define( 'RELKIT_DIR', __DIR__ );

require_once RELKIT_DIR . '/includes/class-relkit-guard.php';
require_once RELKIT_DIR . '/includes/class-relkit-settings.php';
require_once RELKIT_DIR . '/includes/class-relkit-cache.php';
require_once RELKIT_DIR . '/includes/class-relkit-engine.php';
require_once RELKIT_DIR . '/includes/class-relkit-render.php';
require_once RELKIT_DIR . '/includes/class-relkit-import.php';
require_once RELKIT_DIR . '/includes/class-relkit-block.php';
require_once RELKIT_DIR . '/includes/class-relkit-widget.php';
require_once RELKIT_DIR . '/includes/class-relkit-rest.php';
require_once RELKIT_DIR . '/includes/class-relkit-admin.php';
require_once RELKIT_DIR . '/includes/class-relkit-plugin.php';

register_activation_hook( __FILE__, array( 'RelKit_Plugin', 'activate' ) );

add_action( 'plugins_loaded', array( 'RelKit_Plugin', 'boot' ), 5 );
