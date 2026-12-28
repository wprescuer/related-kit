<?php
/**
 * Admin screens and editor integration.
 *
 * @package RelatedKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings › Related Kit, the editor panel and the classic-editor box.
 */
class RelKit_Admin {

	const SLUG = 'related-kit';

	/**
	 * Register hooks.
	 */
	public static function register_hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
		add_action( 'admin_post_relkit_tools', array( __CLASS__, 'handle_tools' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta_box' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( RELKIT_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Capability for settings and tools.
	 *
	 * @return string
	 */
	public static function capability() {
		return (string) apply_filters( 'relkit_capability', 'manage_options' );
	}

	/**
	 * Settings page URL.
	 *
	 * @param string $tab Tab.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function url( $tab = 'settings', $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG, 'tab' => $tab ), $args ), admin_url( 'options-general.php' ) );
	}

	/**
	 * Menu entry.
	 */
	public static function menu() {
		$hook = add_options_page( __( 'Related Kit', 'related-kit' ), __( 'Related Kit', 'related-kit' ), self::capability(), self::SLUG, array( __CLASS__, 'page' ) );
		add_action( 'admin_print_styles-' . $hook, array( __CLASS__, 'page_styles' ) );
	}

	/**
	 * Settings page styles.
	 */
	public static function page_styles() {
		wp_enqueue_style( 'relkit-admin', plugins_url( 'assets/css/admin.css', RELKIT_FILE ), array(), RELKIT_VERSION );
	}

	/**
	 * Plugins list link.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'related-kit' ) . '</a>' );
		return $links;
	}

	/**
	 * Register the option.
	 */
	public static function register_setting() {
		register_setting(
			'relkit',
			RelKit_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'RelKit_Settings', 'sanitize' ),
			)
		);
	}

	/**
	 * Notices: first-run import, missing indexes.
	 */
	public static function notices() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins', 'settings_page_' . self::SLUG ), true ) ) {
			return;
		}
		$log = get_option( RelKit_Import::LOG, array() );
		if ( is_array( $log ) && $log && ! get_option( 'relkit_import_notice_seen' ) ) {
			$last = end( $log );
			if ( ! empty( $last['auto'] ) && 'yarpp' === $last['source'] ) {
				$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=relkit_tools&do=dismiss_import_notice' ), 'relkit_tools' );
				echo '<div class="notice notice-success"><p>';
				printf(
					/* translators: 1: number of hidden-post flags, 2: number of widgets */
					esc_html__( 'Related Kit took over the settings of YARPP, %1$d per-post "do not show" choices and %2$d widgets. YARPP\'s own data was not changed.', 'related-kit' ),
					(int) $last['hidden'],
					(int) $last['widgets']
				);
				echo ' <a href="' . esc_url( self::url( 'import' ) ) . '">' . esc_html__( 'Details', 'related-kit' ) . '</a> | <a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'related-kit' ) . '</a></p></div>';
			}
		}
		if ( 'settings_page_' . self::SLUG === $screen->id ) {
			$weight = (array) RelKit_Settings::get( 'weight' );
			$ft     = RelKit_Engine::fulltext();
			if ( ( ! empty( $weight['title'] ) && '' === $ft['title'] ) || ( ! empty( $weight['body'] ) && '' === $ft['body'] ) ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Title or content matching is switched on, but the search indexes it needs do not exist yet, so only categories, tags and other terms are used for now. Create them on the Tools tab.', 'related-kit' ) . '</p></div>';
			}
		}
	}

	/**
	 * Admin page.
	 */
	public static function page() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tab selection only.
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings';
		$tabs = array(
			'settings' => __( 'Settings', 'related-kit' ),
			'import'   => __( 'Import', 'related-kit' ),
			'tools'    => __( 'Tools', 'related-kit' ),
		);
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'settings';
		}
		echo '<div class="wrap relkit-wrap"><h1>' . esc_html__( 'Related Kit', 'related-kit' ) . '</h1>';
		self::messages();
		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Related Kit sections', 'related-kit' ) . '">';
		foreach ( $tabs as $key => $label ) {
			$current = $key === $tab;
			echo '<a class="nav-tab' . ( $current ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( $key ) ) . '"' . ( $current ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		if ( 'import' === $tab ) {
			self::tab_import();
		} elseif ( 'tools' === $tab ) {
			self::tab_tools();
		} else {
			self::tab_settings();
		}
		echo '</div>';
	}

	/**
	 * Result messages after an action.
	 */
	private static function messages() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- message code only, mapped to fixed strings.
		$code     = isset( $_GET['relkit_msg'] ) ? sanitize_key( wp_unslash( $_GET['relkit_msg'] ) ) : '';
		$messages = array(
			'switched'     => __( 'YARPP was deactivated. Related Kit is now showing related posts with the same settings.', 'related-kit' ),
			'cleared'      => __( 'The related posts cache was emptied. Lists are rebuilt as posts are viewed.', 'related-kit' ),
			'built'        => __( 'Related posts were worked out for a batch of posts.', 'related-kit' ),
			'indexes'      => __( 'Search indexes created.', 'related-kit' ),
			'indexes_fail' => __( 'The search indexes could not be created. Your database may not support FULLTEXT indexes on this table.', 'related-kit' ),
			'imported'     => __( 'Import finished. The source plugin\'s data was only read.', 'related-kit' ),
		);
		if ( isset( $messages[ $code ] ) ) {
			$type = 'indexes_fail' === $code ? 'notice-error' : 'notice-success';
			echo '<div class="notice ' . esc_attr( $type ) . '"><p>' . esc_html( $messages[ $code ] ) . '</p></div>';
		}
	}

	/**
	 * Field name helper.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function name( $key ) {
		return RelKit_Settings::OPTION . '[' . $key . ']';
	}

	/**
	 * Checkbox row.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param bool   $checked Checked.
	 * @param string $help  Help.
	 */
	private static function checkbox( $key, $label, $checked, $help = '' ) {
		$id = 'relkit-' . $key;
		echo '<p><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( $key ) ) . '" value="1" ' . checked( (bool) $checked, true, false ) . ( $help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '' ) . ' /> <label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		if ( $help ) {
			echo '<br /><span class="description" id="' . esc_attr( $id ) . '-help">' . esc_html( $help ) . '</span>';
		}
		echo '</p>';
	}

	/**
	 * Text / number input row (table).
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param string $type  Input type.
	 * @param string $help  Help.
	 * @param string $extra Extra attributes (fixed strings only).
	 */
	private static function input_row( $key, $label, $type = 'text', $help = '', $extra = '' ) {
		$id    = 'relkit-' . $key;
		$value = RelKit_Settings::get( $key );
		$class = 'number' === $type ? 'small-text' : 'large-text code';
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<input type="' . esc_attr( $type ) . '" class="' . esc_attr( $class ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( $key ) ) . '" value="' . esc_attr( is_scalar( $value ) ? (string) $value : '' ) . '" ' . $extra . ( $help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '' ) . ' />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $extra is a fixed attribute string from this class.
		if ( $help ) {
			echo '<p class="description" id="' . esc_attr( $id ) . '-help">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Select for a weight.
	 *
	 * @param string $name    Field name.
	 * @param string $id      ID.
	 * @param string $current Current choice.
	 * @param bool   $is_tax  Taxonomy (offers "require").
	 */
	private static function weight_select( $name, $id, $current, $is_tax ) {
		$choices = array(
			'no'             => __( 'Do not use', 'related-kit' ),
			'consider'       => __( 'Use', 'related-kit' ),
			'consider_extra' => __( 'Use, with extra weight', 'related-kit' ),
		);
		if ( $is_tax ) {
			$choices['require_one']  = __( 'Require at least one shared term', 'related-kit' );
			$choices['require_more'] = __( 'Require at least two shared terms', 'related-kit' );
		}
		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $choices as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Current choice for a weight.
	 *
	 * @param mixed $weight  Weight.
	 * @param mixed $require Require count.
	 * @return string
	 */
	private static function weight_choice( $weight, $require = 0 ) {
		if ( 2 <= (int) $require ) {
			return 'require_more';
		}
		if ( 1 === (int) $require ) {
			return 'require_one';
		}
		if ( (int) $weight > 1 ) {
			return 'consider_extra';
		}
		return (int) $weight > 0 ? 'consider' : 'no';
	}

	/**
	 * Settings tab.
	 */
	private static function tab_settings() {
		$s       = RelKit_Settings::get();
		$types   = RelKit_Settings::post_types();
		$taxes   = RelKit_Settings::taxonomies();
		$weight  = (array) $s['weight'];
		$require = (array) $s['require_tax'];
		$pool    = wp_parse_list( (string) $s['include_post_type'] );
		$exclude = wp_parse_id_list( $s['exclude'] );
		$recent  = RelKit_Settings::parse_recent( $s['recent'] );

		echo '<form method="post" action="options.php" class="relkit-settings">';
		settings_fields( 'relkit' );
		echo '<input type="hidden" name="' . esc_attr( self::name( '_form' ) ) . '" value="1" />';

		// Matching.
		echo '<h2>' . esc_html__( 'How posts are matched', 'related-kit' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="relkit-weight-title">' . esc_html__( 'Titles', 'related-kit' ) . '</label></th><td>';
		self::weight_select( self::name( 'weight' ) . '[title]', 'relkit-weight-title', self::weight_choice( isset( $weight['title'] ) ? $weight['title'] : 0 ), false );
		echo '</td></tr>';
		echo '<tr><th scope="row"><label for="relkit-weight-body">' . esc_html__( 'Content', 'related-kit' ) . '</label></th><td>';
		self::weight_select( self::name( 'weight' ) . '[body]', 'relkit-weight-body', self::weight_choice( isset( $weight['body'] ) ? $weight['body'] : 0 ), false );
		echo '</td></tr>';
		foreach ( $taxes as $tax ) {
			$id = 'relkit-weight-tax-' . $tax->name;
			echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $tax->labels->name ) . '</label></th><td>';
			self::weight_select( self::name( 'weight' ) . '[tax][' . $tax->name . ']', $id, self::weight_choice( isset( $weight['tax'][ $tax->name ] ) ? $weight['tax'][ $tax->name ] : 0, isset( $require[ $tax->name ] ) ? $require[ $tax->name ] : 0 ), true );
			echo '</td></tr>';
		}
		self::input_row( 'threshold', __( 'Match threshold', 'related-kit' ), 'number', __( 'Minimum score a post needs to be listed. Higher means fewer, closer matches.', 'related-kit' ), 'step="0.1" min="0.1"' );
		echo '</tbody></table>';

		// Which posts.
		echo '<h2>' . esc_html__( 'Which posts can be listed', 'related-kit' ) . '</h2>';
		echo '<fieldset class="relkit-fieldset"><legend>' . esc_html__( 'Post types to pick related posts from', 'related-kit' ) . '</legend>';
		foreach ( $types as $type ) {
			$id = 'relkit-pool-' . $type->name;
			echo '<label for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( 'include_post_type' ) ) . '[]" value="' . esc_attr( $type->name ) . '" ' . checked( in_array( $type->name, $pool, true ), true, false ) . ' /> ' . esc_html( $type->labels->name ) . '</label> ';
		}
		echo '</fieldset>';
		self::checkbox( 'same_post_type', __( 'Only relate posts of the same type', 'related-kit' ), ! $s['cross_relate'] );
		self::checkbox( 'show_pass_post', __( 'Include password-protected posts', 'related-kit' ), $s['show_pass_post'] );
		self::checkbox( 'include_sticky_posts', __( 'Include sticky posts', 'related-kit' ), $s['include_sticky_posts'] );
		self::checkbox( 'past_only', __( 'Only posts published before the current one', 'related-kit' ), $s['past_only'] );
		echo '<p><input type="checkbox" id="relkit-recent" name="' . esc_attr( self::name( 'recent_only' ) ) . '" value="1" ' . checked( (bool) $recent, true, false ) . ' /> <label for="relkit-recent">' . esc_html__( 'Only posts from the last', 'related-kit' ) . '</label> ';
		echo '<label class="screen-reader-text" for="relkit-recent-number">' . esc_html__( 'Number', 'related-kit' ) . '</label><input type="number" min="1" class="small-text" id="relkit-recent-number" name="' . esc_attr( self::name( 'recent_number' ) ) . '" value="' . esc_attr( $recent ? (string) $recent[0] : '12' ) . '" /> ';
		echo '<label class="screen-reader-text" for="relkit-recent-units">' . esc_html__( 'Unit', 'related-kit' ) . '</label><select id="relkit-recent-units" name="' . esc_attr( self::name( 'recent_units' ) ) . '">';
		foreach ( RelKit_Settings::recent_units() as $unit => $label ) {
			echo '<option value="' . esc_attr( $unit ) . '" ' . selected( $recent ? $recent[1] : 'month', $unit, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';

		echo '<fieldset class="relkit-fieldset relkit-exclude"><legend>' . esc_html__( 'Never list posts in these terms', 'related-kit' ) . '</legend>';
		$shown = array();
		foreach ( $taxes as $tax ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $tax->name,
					'hide_empty' => false,
					'number'     => 200,
				)
			);
			if ( ! $terms || is_wp_error( $terms ) ) {
				continue;
			}
			echo '<div class="relkit-exclude-group"><strong>' . esc_html( $tax->labels->name ) . '</strong><br />';
			foreach ( $terms as $term ) {
				$shown[] = (int) $term->term_taxonomy_id;
				$id      = 'relkit-ex-' . (int) $term->term_taxonomy_id;
				echo '<label for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( 'exclude' ) ) . '[]" value="' . (int) $term->term_taxonomy_id . '" ' . checked( in_array( (int) $term->term_taxonomy_id, $exclude, true ), true, false ) . ' /> ' . esc_html( $term->name ) . '</label> ';
			}
			echo '</div>';
		}
		$hidden_ids = array_diff( $exclude, $shown );
		echo '<p><label for="relkit-exclude-ids">' . esc_html__( 'Other excluded term IDs (term_taxonomy_id, comma separated)', 'related-kit' ) . '</label><br /><input type="text" class="regular-text" id="relkit-exclude-ids" name="' . esc_attr( self::name( 'exclude_ids' ) ) . '" value="' . esc_attr( implode( ',', $hidden_ids ) ) . '" /></p>';
		echo '</fieldset>';

		// Display.
		echo '<h2>' . esc_html__( 'Display on your site', 'related-kit' ) . '</h2>';
		echo '<fieldset class="relkit-fieldset"><legend>' . esc_html__( 'Show automatically after the content of', 'related-kit' ) . '</legend>';
		foreach ( $types as $type ) {
			$id = 'relkit-auto-' . $type->name;
			echo '<label for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( 'auto_display_post_types' ) ) . '[]" value="' . esc_attr( $type->name ) . '" ' . checked( in_array( $type->name, (array) $s['auto_display_post_types'], true ), true, false ) . ' /> ' . esc_html( $type->labels->name ) . '</label> ';
		}
		echo '</fieldset>';
		self::checkbox( 'auto_display_archive', __( 'Also show on archive and blog pages', 'related-kit' ), $s['auto_display_archive'] );
		echo '<table class="form-table" role="presentation"><tbody>';
		self::input_row( 'limit', __( 'Number of related posts', 'related-kit' ), 'number', '', 'min="1" max="100"' );
		echo '<tr><th scope="row"><label for="relkit-order">' . esc_html__( 'Order', 'related-kit' ) . '</label></th><td><select id="relkit-order" name="' . esc_attr( self::name( 'order' ) ) . '">';
		foreach ( RelKit_Settings::orders() as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $s['order'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th scope="row"><label for="relkit-template">' . esc_html__( 'Layout', 'related-kit' ) . '</label></th><td><select id="relkit-template" name="' . esc_attr( self::name( 'template' ) ) . '" aria-describedby="relkit-template-help">';
		foreach ( RelKit_Render::available_templates() as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $s['template'] ? $s['template'] : 'list', $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><p class="description" id="relkit-template-help">' . esc_html__( 'Theme templates are files named related-kit-template-*.php or yarpp-template-*.php in your theme folder.', 'related-kit' ) . '</p></td></tr>';
		self::input_row( 'before_related', __( 'List: before the list (HTML)', 'related-kit' ) );
		self::input_row( 'after_related', __( 'List: after the list (HTML)', 'related-kit' ) );
		self::input_row( 'before_title', __( 'List: before each item (HTML)', 'related-kit' ) );
		self::input_row( 'after_title', __( 'List: after each item (HTML)', 'related-kit' ) );
		self::input_row( 'no_results', __( 'When nothing is related (HTML)', 'related-kit' ) );
		echo '<tr><th scope="row">' . esc_html__( 'Excerpts', 'related-kit' ) . '</th><td>';
		self::checkbox( 'show_excerpt', __( 'Show an excerpt under each title (list layout)', 'related-kit' ), $s['show_excerpt'] );
		echo '</td></tr>';
		self::input_row( 'excerpt_length', __( 'Excerpt length (words)', 'related-kit' ), 'number', '', 'min="1" max="500"' );
		self::input_row( 'before_post', __( 'Before each excerpt (HTML)', 'related-kit' ) );
		self::input_row( 'after_post', __( 'After each excerpt (HTML)', 'related-kit' ) );
		self::input_row( 'thumbnails_heading', __( 'Thumbnails: heading', 'related-kit' ) );
		self::input_row( 'thumbnails_default', __( 'Thumbnails: image for posts without one (URL)', 'related-kit' ), 'url' );
		echo '</tbody></table>';

		// Feeds and REST.
		echo '<h2>' . esc_html__( 'Feeds and REST API', 'related-kit' ) . '</h2>';
		self::checkbox( 'rss_display', __( 'Add related posts to feed items', 'related-kit' ), $s['rss_display'] );
		self::checkbox( 'rss_excerpt_display', __( 'Also add them to feed excerpts', 'related-kit' ), $s['rss_excerpt_display'] );
		echo '<table class="form-table" role="presentation"><tbody>';
		self::input_row( 'rss_limit', __( 'Number of related posts in feeds', 'related-kit' ), 'number', '', 'min="1" max="100"' );
		echo '</tbody></table>';
		self::checkbox( 'rest_api_display', __( 'Offer the REST endpoint /wp-json/related-kit/v1/related/{id}', 'related-kit' ), $s['rest_api_display'] );
		self::checkbox( 'rest_api_client_side_caching', __( 'Let browsers cache REST responses', 'related-kit' ), $s['rest_api_client_side_caching'] );
		echo '<table class="form-table" role="presentation"><tbody>';
		self::input_row( 'rest_api_cache_time', __( 'Browser cache time (minutes)', 'related-kit' ), 'number', '', 'min="0" max="10080"' );
		echo '</tbody></table>';

		// Advanced.
		echo '<h2>' . esc_html__( 'Advanced', 'related-kit' ) . '</h2>';
		self::checkbox( 'compat', __( 'YARPP compatibility', 'related-kit' ), $s['compat'], __( 'Keeps the [yarpp] shortcode, the YARPP block and widget, theme functions such as yarpp_related() and related_posts(), the yarpp/v1 REST route and YARPP\'s CSS classes working. Only needed on sites that used YARPP; it is switched on when YARPP\'s settings are imported.', 'related-kit' ) );
		self::checkbox( 'delete_on_uninstall', __( 'Delete all Related Kit data when the plugin is deleted', 'related-kit' ), $s['delete_on_uninstall'], __( 'Settings, per-post choices and the search indexes Related Kit created. The cache table is always removed. Data of other plugins is never touched.', 'related-kit' ) );

		submit_button();
		echo '</form>';
	}

	/**
	 * A tools form button.
	 *
	 * @param string $do      Action.
	 * @param string $label   Label.
	 * @param bool   $primary Primary button.
	 */
	private static function tool_button( $do, $label, $primary = false ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="relkit-inline-form">';
		echo '<input type="hidden" name="action" value="relkit_tools" /><input type="hidden" name="do" value="' . esc_attr( $do ) . '" />';
		wp_nonce_field( 'relkit_tools' );
		submit_button( $label, $primary ? 'primary' : 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Import tab.
	 */
	private static function tab_import() {
		$sources = RelKit_Import::sources();
		echo '<h2>' . esc_html__( 'YARPP', 'related-kit' ) . '</h2>';
		if ( $sources['yarpp'] ) {
			$p = RelKit_Import::preview_yarpp();
			echo '<p>' . esc_html__( 'Copies YARPP\'s settings, the posts where you switched the list off, and YARPP widgets. YARPP\'s own data is only read, so you can switch back.', 'related-kit' ) . '</p>';
			echo '<ul class="ul-disc">';
			/* translators: %d: number of settings */
			echo '<li>' . esc_html( sprintf( _n( '%d setting differs from the current one', '%d settings differ from the current ones', count( $p['settings'] ), 'related-kit' ), count( $p['settings'] ) ) ) . ( $p['settings'] ? ': <code>' . esc_html( implode( ', ', array_keys( $p['settings'] ) ) ) . '</code>' : '' ) . '</li>';
			/* translators: %d: number of posts */
			echo '<li>' . esc_html( sprintf( _n( '%d post with the list switched off', '%d posts with the list switched off', $p['hidden'], 'related-kit' ), $p['hidden'] ) ) . '</li>';
			/* translators: %d: number of widgets */
			echo '<li>' . esc_html( sprintf( _n( '%d widget', '%d widgets', $p['widgets'], 'related-kit' ), $p['widgets'] ) ) . '</li>';
			echo '</ul>';
			self::tool_button( 'import_yarpp', __( 'Import from YARPP', 'related-kit' ), true );
		} else {
			echo '<p>' . esc_html__( 'No YARPP settings found.', 'related-kit' ) . '</p>';
		}

		echo '<h2>' . esc_html__( 'Contextual Related Posts', 'related-kit' ) . '</h2>';
		if ( $sources['crp'] ) {
			$map = RelKit_Import::map_crp();
			echo '<p>' . esc_html__( 'Copies the number of posts, post types, date range, excerpt, heading, display places, excluded categories and which signals to use. Contextual Related Posts scores posts differently, so the lists will not be identical.', 'related-kit' ) . '</p>';
			echo '<p><code>' . esc_html( implode( ', ', array_keys( $map ) ) ) . '</code></p>';
			self::tool_button( 'import_crp', __( 'Import from Contextual Related Posts', 'related-kit' ) );
		} else {
			echo '<p>' . esc_html__( 'No Contextual Related Posts settings found.', 'related-kit' ) . '</p>';
		}

		$log = get_option( RelKit_Import::LOG, array() );
		if ( is_array( $log ) && $log ) {
			echo '<h2>' . esc_html__( 'Import history', 'related-kit' ) . '</h2><table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Date', 'related-kit' ) . '</th><th scope="col">' . esc_html__( 'Source', 'related-kit' ) . '</th><th scope="col">' . esc_html__( 'Details', 'related-kit' ) . '</th></tr></thead><tbody>';
			foreach ( array_reverse( $log ) as $entry ) {
				$details = array();
				foreach ( array( 'settings', 'hidden', 'widgets' ) as $k ) {
					if ( isset( $entry[ $k ] ) ) {
						$details[] = $k . ': ' . (int) $entry[ $k ];
					}
				}
				if ( ! empty( $entry['auto'] ) ) {
					$details[] = __( 'automatic', 'related-kit' );
				}
				echo '<tr><td>' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $entry['time'] ) ) . '</td><td>' . esc_html( 'yarpp' === $entry['source'] ? 'YARPP' : 'Contextual Related Posts' ) . '</td><td>' . esc_html( implode( ', ', $details ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
	}

	/**
	 * Tools tab.
	 */
	private static function tab_tools() {
		$stats = RelKit_Cache::stats();
		$ft    = RelKit_Engine::fulltext( true );
		echo '<h2>' . esc_html__( 'Cache', 'related-kit' ) . '</h2>';
		/* translators: 1: number of posts, 2: number of related pairs */
		echo '<p>' . esc_html( sprintf( __( 'Related posts are stored for %1$d posts (%2$d links). Lists are rebuilt automatically when posts are published, changed, re-categorised or removed.', 'related-kit' ), $stats['references'], $stats['pairs'] ) ) . '</p>';
		self::tool_button( 'build_cache', __( 'Work out the next 50 posts now', 'related-kit' ), true );
		self::tool_button( 'clear_cache', __( 'Empty the cache', 'related-kit' ) );

		echo '<h2>' . esc_html__( 'Search indexes', 'related-kit' ) . '</h2>';
		echo '<p>' . esc_html__( 'Title and content matching uses FULLTEXT indexes on the posts table. Existing ones (for example those YARPP created) are used as they are.', 'related-kit' ) . '</p><ul class="ul-disc">';
		/* translators: %s: index name or "missing" */
		echo '<li>' . esc_html( sprintf( __( 'Titles: %s', 'related-kit' ), '' !== $ft['title'] ? $ft['title'] : __( 'missing', 'related-kit' ) ) ) . '</li>';
		/* translators: %s: index name or "missing" */
		echo '<li>' . esc_html( sprintf( __( 'Content: %s', 'related-kit' ), '' !== $ft['body'] ? $ft['body'] : __( 'missing', 'related-kit' ) ) ) . '</li></ul>';
		if ( '' === $ft['title'] || '' === $ft['body'] ) {
			echo '<p class="description">' . esc_html__( 'Creating the indexes changes the posts table and can take a while on large sites.', 'related-kit' ) . '</p>';
			self::tool_button( 'create_indexes', __( 'Create search indexes', 'related-kit' ) );
		}
	}

	/**
	 * Tools form handler.
	 */
	public static function handle_tools() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'related-kit' ), 403 );
		}
		check_admin_referer( 'relkit_tools' );
		$do  = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : '';
		$tab = 'tools';
		$msg = '';
		switch ( $do ) {
			case 'clear_cache':
				RelKit_Cache::flush();
				$msg = 'cleared';
				break;
			case 'build_cache':
				RelKit_Engine::build_batch( 50 );
				$msg = 'built';
				break;
			case 'create_indexes':
				$msg = RelKit_Engine::create_indexes() ? 'indexes' : 'indexes_fail';
				break;
			case 'import_yarpp':
				RelKit_Import::import_yarpp( false );
				$tab = 'import';
				$msg = 'imported';
				break;
			case 'import_crp':
				RelKit_Import::import_crp();
				$tab = 'import';
				$msg = 'imported';
				break;
			case 'dismiss_import_notice':
				update_option( 'relkit_import_notice_seen', 1, false );
				$back = wp_get_referer();
				wp_safe_redirect( $back ? $back : admin_url() );
				exit;
			default:
				wp_die( esc_html__( 'Unknown action.', 'related-kit' ), 400 );
		}
		wp_safe_redirect( self::url( $tab, array( 'relkit_msg' => $msg ) ) );
		exit;
	}

	/**
	 * Block editor sidebar panel (no classic meta box in the block editor).
	 */
	public static function editor_assets() {
		$screen = get_current_screen();
		if ( ! $screen || ! $screen->post_type || ! post_type_supports( $screen->post_type, 'custom-fields' ) ) {
			return;
		}
		if ( ! in_array( $screen->post_type, (array) RelKit_Settings::get( 'auto_display_post_types' ), true ) ) {
			return;
		}
		wp_enqueue_script(
			'relkit-editor',
			plugins_url( 'assets/js/editor.js', RELKIT_FILE ),
			array( 'wp-plugins', 'wp-element', 'wp-components', 'wp-data', 'wp-i18n', 'wp-api-fetch', 'wp-url', 'wp-editor' ),
			RELKIT_VERSION,
			true
		);
		wp_set_script_translations( 'relkit-editor', 'related-kit' );
		wp_add_inline_script(
			'relkit-editor',
			'window.relkitEditorData = ' . wp_json_encode(
				array(
					'restEnabled' => (bool) RelKit_Settings::get( 'rest_api_display' ),
					'limit'       => (int) RelKit_Settings::get( 'limit' ),
				),
				JSON_HEX_TAG
			) . ';',
			'before'
		);
	}

	/**
	 * Classic editor only: "Show related posts" box.
	 *
	 * @param string $post_type Post type.
	 */
	public static function meta_box( $post_type ) {
		if ( ! in_array( $post_type, (array) RelKit_Settings::get( 'auto_display_post_types' ), true ) ) {
			return;
		}
		add_meta_box(
			'relkit-related',
			__( 'Related posts', 'related-kit' ),
			array( __CLASS__, 'render_meta_box' ),
			$post_type,
			'side',
			'default',
			array( '__back_compat_meta_box' => true )
		);
	}

	/**
	 * Classic editor box content.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render_meta_box( $post ) {
		wp_nonce_field( 'relkit_meta_' . $post->ID, 'relkit_meta_nonce' );
		$show = ! get_post_meta( $post->ID, '_relkit_hide', true );
		echo '<p><input type="checkbox" id="relkit-show" name="relkit_show" value="1" ' . checked( $show, true, false ) . ' /> <label for="relkit-show">' . esc_html__( 'Show related posts after the content', 'related-kit' ) . '</label></p>';
		if ( 'publish' === $post->post_status ) {
			$related = RelKit_Render::get_related( $post->ID );
			if ( $related ) {
				echo '<ol class="relkit-meta-list">';
				foreach ( $related as $p ) {
					echo '<li><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a> <span class="description">(' . esc_html( (string) round( (float) $p->score, 1 ) ) . ')</span></li>';
				}
				echo '</ol>';
			} else {
				echo '<p class="description">' . esc_html__( 'No related posts yet.', 'related-kit' ) . '</p>';
			}
		}
	}

	/**
	 * Save the classic editor box.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save_meta_box( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST['relkit_meta_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['relkit_meta_nonce'] ) ), 'relkit_meta_' . $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( empty( $_POST['relkit_show'] ) ) {
			update_post_meta( $post_id, '_relkit_hide', 1 );
		} else {
			delete_post_meta( $post_id, '_relkit_hide' );
		}
	}
}
