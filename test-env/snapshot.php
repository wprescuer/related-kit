<?php
// Snapshot of what the site shows for related posts, through YARPP's public API
// (provided by YARPP itself, or by Related Kit's compatibility layer after the switch).
// wp eval-file /tests/snapshot.php > file.json
global $wpdb;
$out   = array( 'active' => array_values( (array) get_option( 'active_plugins' ) ) );
$refs  = get_posts( array( 'post_type' => array( 'post', 'page', 'book' ), 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC', 'has_password' => null ) );
$links = array();
foreach ( get_posts( array( 'post_type' => 'any', 'post_status' => 'any', 'numberposts' => -1 ) ) as $p ) {
	$links[ untrailingslashit( get_permalink( $p ) ) ] = $p->ID;
}
$ids_in = function ( $html ) use ( $links ) {
	preg_match_all( '/href=["\']([^"\']+)["\']/', (string) $html, $m );
	$ids = array();
	foreach ( $m[1] as $href ) {
		$key = untrailingslashit( html_entity_decode( $href ) );
		if ( isset( $links[ $key ] ) ) {
			$ids[] = $links[ $key ];
		}
	}
	return $ids;
};
$related_part = function ( $html ) {
	$pos = strpos( (string) $html, 'yarpp-related' );
	if ( false === $pos ) {
		return '';
	}
	$start = strrpos( substr( $html, 0, $pos ), '<div' );
	return substr( $html, false === $start ? $pos : $start );
};
$singular = function ( $id ) {
	global $wp_query, $wp_the_query, $post;
	$wp_query     = new WP_Query( array( 'p' => $id, 'post_type' => 'any' ) );
	$wp_the_query = $wp_query;
	$post         = $wp_query->post;
	setup_postdata( $post );
};

$ft = array();
foreach ( (array) $wpdb->get_results( "SHOW INDEX FROM {$wpdb->posts} WHERE Index_type = 'FULLTEXT'", ARRAY_A ) as $row ) {
	$ft[] = $row['Key_name'] . ':' . $row['Column_name'];
}
sort( $ft );
$out['fulltext_indexes'] = $ft;
$out['yarpp_option_md5'] = md5( maybe_serialize( get_option( 'yarpp' ) ) );
$out['yarpp_option']     = get_option( 'yarpp', null );
$out['posts_rows']       = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts}" );
$out['yarpp_meta_rows']  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = 'yarpp_meta'" );
$out['relkit_hide_rows'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_relkit_hide'" );
$out['widget_options']   = array(
	'widget_yarpp_widget'        => get_option( 'widget_yarpp_widget', null ),
	'widget_relkit_yarpp_compat' => get_option( 'widget_relkit_yarpp_compat', null ),
);
$out['links'] = $links;
$out['api'] = array( 'yarpp_related' => function_exists( 'yarpp_related' ), 'shortcode' => shortcode_exists( 'yarpp' ), 'block' => WP_Block_Type_Registry::get_instance()->is_registered( 'yarpp/yarpp-block' ) );

foreach ( $refs as $ref ) {
	$id  = $ref->ID;
	$key = $id . ' ' . $ref->post_title;
	$singular( $id );
	$r = array();
	$related = function_exists( 'yarpp_get_related' ) ? (array) yarpp_get_related( array(), $id ) : array();
	$r['related'] = array_map( function ( $p ) { return array( $p->ID, round( (float) $p->score, 4 ) ); }, $related );
	$r['exist']   = function_exists( 'yarpp_related_exist' ) ? (bool) yarpp_related_exist( array(), $id ) : null;
	$html         = function_exists( 'yarpp_related' ) ? (string) yarpp_related( array(), $id, false ) : '';
	$r['display'] = $ids_in( $html );
	$r['display_heading'] = preg_match( '/<h3>(.*?)<\/h3>/', $html, $m ) ? $m[1] : null;
	$html         = function_exists( 'yarpp_related' ) ? (string) yarpp_related( array( 'template' => 'thumbnails' ), $id, false ) : '';
	$r['thumbs']  = $ids_in( $html );
	$r['thumbs_imgs'] = preg_match_all( '/<img /', $html );
	$html         = function_exists( 'yarpp_related' ) ? (string) yarpp_related( array( 'template' => 'yarpp-template-test.php' ), $id, false ) : '';
	$r['custom']  = $ids_in( $html );
	preg_match_all( '/tpl-score">([^<]*)</', $html, $m );
	$r['custom_scores'] = $m[1];
	preg_match_all( '/tpl-ref">([^<]*)</', $html, $m );
	$r['custom_ref'] = array_values( array_unique( $m[1] ) );
	$r['custom_none'] = false !== strpos( $html, 'tpl-none' );
	$r['shortcode'] = $ids_in( do_shortcode( '[yarpp reference_id="' . $id . '" limit="6"]' ) );
	$r['shortcode_tpl'] = $ids_in( do_shortcode( '[yarpp reference_id="' . $id . '" template="thumbnails"]' ) );
	$r['related_posts_fn'] = function_exists( 'related_posts' ) ? $ids_in( (string) @related_posts( array(), $id, false ) ) : null; // phpcs:ignore -- deprecated in YARPP.
	$r['content'] = $ids_in( $related_part( apply_filters( 'the_content', $ref->post_content ) ) );
	ob_start();
	dynamic_sidebar( 'test-sidebar' );
	$wh = ob_get_clean();
	$r['widget'] = $ids_in( $wh );
	$r['widget_heading'] = preg_match( '/<h2 class="twt">(.*?)<\/h2>/', $wh, $m ) ? $m[1] : null;
	$r['block'] = $ids_in( do_blocks( '<!-- wp:yarpp/yarpp-block {"limit":3} /-->' ) );
	$res = rest_do_request( new WP_REST_Request( 'GET', '/yarpp/v1/related/' . $id ) );
	$r['rest_status'] = $res->get_status();
	$r['rest'] = 200 === $res->get_status() ? array_map( function ( $i ) { return array( $i['id'], round( (float) $i['score'], 4 ) ); }, (array) $res->get_data() ) : null;
	$r['permalink'] = get_permalink( $id );
	$out['posts'][ $key ] = $r;
}
wp_reset_postdata();
echo wp_json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
