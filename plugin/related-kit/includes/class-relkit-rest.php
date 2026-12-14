<?php
/**
 * REST endpoint: GET related-kit/v1/related/{id} (and yarpp/v1/related/{id}).
 *
 * @package RelatedKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST routes.
 */
class RelKit_Rest {

	/**
	 * Register hooks.
	 */
	public static function register_hooks() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Register routes.
	 */
	public static function routes() {
		if ( ! RelKit_Settings::get( 'rest_api_display' ) ) {
			return;
		}
		$namespaces = array( 'related-kit/v1' );
		if ( RelKit_Plugin::compat() ) {
			$namespaces[] = 'yarpp/v1';
		}
		$max = (int) apply_filters( 'relkit_rest_limit_maximum', 20 );
		if ( RelKit_Plugin::compat() ) {
			$max = (int) apply_filters( 'yarpp_rest_api_get_related_posts_args_limit_maximum', $max ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- YARPP's public filter.
		}
		foreach ( $namespaces as $ns ) {
			register_rest_route(
				$ns,
				'/related/(?P<id>[\d]+)',
				array(
					array(
						'methods'             => WP_REST_Server::READABLE,
						'callback'            => array( __CLASS__, 'get_related' ),
						'permission_callback' => array( __CLASS__, 'permission' ),
						'args'                => array(
							'id'       => array(
								'description' => __( 'Post ID.', 'related-kit' ),
								'type'        => 'integer',
								'required'    => true,
							),
							'limit'    => array(
								'description'       => __( 'Number of posts.', 'related-kit' ),
								'type'              => 'integer',
								'default'           => (int) RelKit_Settings::get( 'limit' ),
								'minimum'           => 1,
								'maximum'           => max( 1, $max ),
								'sanitize_callback' => 'absint',
								'validate_callback' => 'rest_validate_request_arg',
							),
							'context'  => array(
								'type'    => 'string',
								'enum'    => array( 'view', 'embed', 'edit' ),
								'default' => 'embed',
							),
							'password' => array(
								'description' => __( 'The password of a password-protected post.', 'related-kit' ),
								'type'        => 'string',
							),
						),
					),
				)
			);
		}
	}

	/**
	 * Reference post must exist and be readable by the requester.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function permission( $request ) {
		$post = get_post( (int) $request['id'] );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'rest_post_invalid_id', __( 'Invalid post ID.', 'related-kit' ), array( 'status' => 404 ) );
		}
		$controller = new WP_REST_Posts_Controller( $post->post_type );
		if ( ! $controller->check_read_permission( $post ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to read this post.', 'related-kit' ), array( 'status' => rest_authorization_required_code() ) );
		}
		if ( 'edit' === $request['context'] && ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error( 'rest_forbidden_context', __( 'Sorry, you are not allowed to edit this post.', 'related-kit' ), array( 'status' => rest_authorization_required_code() ) );
		}
		if ( '' !== $post->post_password && ! current_user_can( 'edit_post', $post->ID ) ) {
			$given = (string) $request['password'];
			if ( '' === $given || ! hash_equals( $post->post_password, $given ) ) {
				return new WP_Error( 'rest_post_incorrect_password', __( 'Incorrect post password.', 'related-kit' ), array( 'status' => rest_authorization_required_code() ) );
			}
		}
		return true;
	}

	/**
	 * Response: the posts endpoint's items for the related posts, in relevance order, with a score.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_related( $request ) {
		$id      = (int) $request['id'];
		$limit   = (int) $request['limit'];
		$related = RelKit_Render::get_related( $id, array( 'limit' => $limit ) );
		$related = is_array( $related ) ? $related : array();
		$items   = array();
		foreach ( $related as $p ) {
			$controller = new WP_REST_Posts_Controller( $p->post_type );
			if ( ! $controller->check_read_permission( $p ) ) {
				continue;
			}
			$sub = new WP_REST_Request( 'GET', '/wp/v2/posts/' . $p->ID );
			$sub->set_param( 'context', 'edit' === $request['context'] ? 'view' : $request['context'] );
			$response = $controller->prepare_item_for_response( $p, $sub );
			$item     = $controller->prepare_response_for_collection( $response );
			$links    = isset( $item['_links'] ) ? $item['_links'] : null;
			unset( $item['_links'] );
			$item['score'] = (float) $p->score;
			if ( $links ) {
				$item['_links'] = $links;
			}
			$items[] = $item;
		}
		$response = rest_ensure_response( $items );
		if ( RelKit_Settings::get( 'rest_api_client_side_caching' ) ) {
			$seconds = max( 0, (int) RelKit_Settings::get( 'rest_api_cache_time' ) * MINUTE_IN_SECONDS );
			$response->header( 'Expires', gmdate( 'D, d M Y H:i:s', time() + $seconds ) . ' GMT' );
			$response->header( 'Cache-Control', 'public, max-age=' . $seconds );
		}
		return $response;
	}
}
