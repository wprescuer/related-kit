<?php
/**
 * Widgets: "Related Kit" and the legacy YARPP widget instances.
 *
 * @package RelatedKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Related posts widget.
 */
class RelKit_Widget extends WP_Widget {

	/**
	 * Register hooks.
	 */
	public static function register_hooks() {
		add_action( 'widgets_init', array( __CLASS__, 'register_widgets' ) );
	}

	/**
	 * Register the widgets.
	 */
	public static function register_widgets() {
		register_widget( 'RelKit_Widget' );
		if ( RelKit_Plugin::compat() ) {
			register_widget( 'RelKit_Widget_Yarpp' );
			add_filter( 'widget_types_to_hide_from_legacy_widget_block', array( __CLASS__, 'hide_legacy' ) );
		}
	}

	/**
	 * Hide the compatibility widget from the "add widget" list.
	 *
	 * @param string[] $types Types.
	 * @return string[]
	 */
	public static function hide_legacy( $types ) {
		$types[] = 'yarpp_widget';
		return $types;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'relkit_widget',
			__( 'Related Kit', 'related-kit' ),
			array(
				'description'           => __( 'Posts related to the one being viewed.', 'related-kit' ),
				'show_instance_in_rest' => true,
			)
		);
	}

	/**
	 * Front end.
	 *
	 * @param array $args     Sidebar args.
	 * @param array $instance Settings.
	 */
	public function widget( $args, $instance ) {
		if ( ! is_singular() ) {
			return;
		}
		$instance = wp_parse_args(
			(array) $instance,
			array(
				'title'    => __( 'Related posts', 'related-kit' ),
				'limit'    => 0,
				'template' => '',
			)
		);
		$display = array( 'domain' => 'widget' );
		if ( $instance['limit'] ) {
			$display['limit'] = (int) $instance['limit'];
		}
		if ( $instance['template'] ) {
			$display['template'] = $instance['template'];
		}
		$html = (string) RelKit_Render::display( null, $display, false );
		if ( '' === $html ) {
			return;
		}
		$title = apply_filters( 'widget_title', $instance['title'], $instance, $this->id_base ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
		if ( '' !== (string) $title ) {
			echo $args['before_title'] . esc_html( $title ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup around an escaped title.
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by RelKit_Render.
		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
	}

	/**
	 * Save.
	 *
	 * @param array $new_instance New.
	 * @param array $old_instance Old.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		$templates = array_keys( RelKit_Render::available_templates() );
		$template  = isset( $new_instance['template'] ) ? (string) $new_instance['template'] : '';
		return array(
			'title'    => isset( $new_instance['title'] ) ? sanitize_text_field( $new_instance['title'] ) : '',
			'limit'    => isset( $new_instance['limit'] ) ? max( 0, min( 20, (int) $new_instance['limit'] ) ) : 0,
			'template' => in_array( $template, $templates, true ) ? $template : '',
		);
	}

	/**
	 * Admin form.
	 *
	 * @param array $instance Settings.
	 * @return string
	 */
	public function form( $instance ) {
		$instance = wp_parse_args(
			(array) $instance,
			array(
				'title'    => __( 'Related posts', 'related-kit' ),
				'limit'    => 0,
				'template' => '',
			)
		);
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'related-kit' ); ?></label>
			<input class="widefat" type="text" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" value="<?php echo esc_attr( $instance['title'] ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>"><?php esc_html_e( 'Number of posts (0 = from settings):', 'related-kit' ); ?></label>
			<input class="tiny-text" type="number" min="0" max="20" id="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'limit' ) ); ?>" value="<?php echo esc_attr( (string) $instance['limit'] ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'template' ) ); ?>"><?php esc_html_e( 'Layout:', 'related-kit' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'template' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'template' ) ); ?>">
				<option value=""><?php esc_html_e( 'Simple list', 'related-kit' ); ?></option>
				<?php foreach ( RelKit_Render::available_templates() as $value => $label ) : ?>
					<?php
					if ( 'list' === $value ) {
						continue;
					}
					?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $instance['template'], $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
		return '';
	}
}

/**
 * Keeps existing YARPP widget instances (id_base "yarpp_widget") working.
 *
 * The id_base is YARPP's, so the existing sidebar entries resolve, but the
 * settings live in Related Kit's own option (copied at import), which YARPP's
 * uninstaller does not delete.
 */
class RelKit_Widget_Yarpp extends WP_Widget {

	/**
	 * Option holding the copied instances.
	 */
	const OPTION = 'widget_relkit_yarpp_compat';

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'yarpp_widget',
			__( 'Related posts (from YARPP)', 'related-kit' ),
			array(
				'description'           => __( 'Existing YARPP widget, now rendered by Related Kit.', 'related-kit' ),
				'show_instance_in_rest' => true,
			)
		);
		$this->option_name = self::OPTION;
	}

	/**
	 * Clean widget settings copied from YARPP, value by value.
	 *
	 * @param array $instances The stored option: instances by number, plus "_multiwidget".
	 * @return array
	 */
	public static function clean_instances( array $instances ) {
		$out = array();
		foreach ( $instances as $number => $instance ) {
			if ( '_multiwidget' === $number ) {
				$out[ $number ] = (int) $instance;
				continue;
			}
			if ( ! is_int( $number ) || ! is_array( $instance ) ) {
				continue;
			}
			$out[ $number ] = array();
			foreach ( $instance as $key => $value ) {
				if ( is_string( $value ) ) {
					$value = in_array( $key, array( 'title', 'heading', 'thumbnails_heading' ), true ) ? wp_kses_post( $value ) : sanitize_text_field( $value );
				} elseif ( ! is_scalar( $value ) ) {
					continue;
				}
				$out[ $number ][ sanitize_key( $key ) ] = $value;
			}
		}
		return $out;
	}

	/**
	 * Heading as YARPP chose it.
	 *
	 * @param array $instance Settings.
	 * @return string
	 */
	private function heading( $instance ) {
		$heading = __( 'You may also like', 'related-kit' );
		if ( empty( $instance ) ) {
			return $heading;
		}
		$template = isset( $instance['template'] ) ? $instance['template'] : false;
		if ( 'thumbnails' === $template && isset( $instance['thumbnails_heading'] ) ) {
			$heading = $instance['thumbnails_heading'];
		} elseif ( false === $template && isset( $instance['title'] ) ) {
			$heading = $instance['title'];
		} elseif ( ! empty( $instance['heading'] ) ) {
			$heading = $instance['heading'];
		}
		return $heading;
	}

	/**
	 * Front end (YARPP_Widget::widget behaviour).
	 *
	 * @param array $args     Sidebar args.
	 * @param array $instance Settings.
	 */
	public function widget( $args, $instance ) {
		if ( ! is_singular() ) {
			return;
		}
		$instance = (array) $instance;
		if ( isset( $instance['use_template'] ) ) {
			$instance['template'] = $instance['use_template'] ? ( isset( $instance['template_file'] ) ? $instance['template_file'] : false ) : false;
		}
		if ( ! isset( $instance['template'] ) || 'list' === $instance['template'] || 'builtin' === $instance['template'] ) {
			$instance['template'] = false;
		}
		$instance['heading'] = $this->heading( $instance );
		$heading             = apply_filters( 'widget_title', $instance['heading'], $instance, $this->id_base ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
		$display             = array(
			'domain'   => 'widget',
			'template' => $instance['template'],
			'heading'  => $instance['heading'],
		);
		$out                 = $args['before_widget'];
		if ( ! $instance['template'] ) {
			$out .= $args['before_title'] . wp_kses_post( $heading ) . $args['after_title'];
		}
		$out .= (string) RelKit_Render::display( null, $display, false );
		$out .= $args['after_widget'];
		echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup, escaped heading and RelKit_Render output.
	}

	/**
	 * Save (keeps YARPP's fields).
	 *
	 * @param array $new_instance New.
	 * @param array $old_instance Old.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		$templates = array_keys( RelKit_Render::available_templates() );
		$template  = isset( $new_instance['template'] ) ? (string) $new_instance['template'] : '';
		return array(
			'heading'  => isset( $new_instance['heading'] ) ? sanitize_text_field( $new_instance['heading'] ) : '',
			'template' => ( in_array( $template, $templates, true ) && 'list' !== $template ) ? $template : false,
		);
	}

	/**
	 * Admin form.
	 *
	 * @param array $instance Settings.
	 * @return string
	 */
	public function form( $instance ) {
		$heading  = $this->heading( (array) $instance );
		$template = isset( $instance['template'] ) && $instance['template'] ? $instance['template'] : 'list';
		?>
		<p><?php esc_html_e( 'This widget was added with YARPP and is now shown by Related Kit.', 'related-kit' ); ?></p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'heading' ) ); ?>"><?php esc_html_e( 'Heading:', 'related-kit' ); ?></label>
			<input class="widefat" type="text" id="<?php echo esc_attr( $this->get_field_id( 'heading' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'heading' ) ); ?>" value="<?php echo esc_attr( $heading ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'template' ) ); ?>"><?php esc_html_e( 'Layout:', 'related-kit' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'template' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'template' ) ); ?>">
				<?php foreach ( RelKit_Render::available_templates() as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $template, $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
		return '';
	}
}
