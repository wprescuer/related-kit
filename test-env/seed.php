<?php
// Deterministic content for related-posts tests. Run with: wp eval-file /tests/seed.php
if ( get_option( 'relkit_test_seeded' ) ) { echo "already seeded\n"; return; }

$topics = array(
	'Cooking'   => array( 'recipe', 'kitchen', 'garlic', 'oven', 'pasta', 'tomato', 'simmer', 'flavour', 'butter', 'onion', 'roast', 'spices', 'sauce', 'bread', 'dough' ),
	'Travel'    => array( 'journey', 'airport', 'passport', 'hotel', 'beach', 'mountain', 'train', 'luggage', 'island', 'ferry', 'museum', 'hostel', 'itinerary', 'border', 'village' ),
	'Coding'    => array( 'python', 'compiler', 'function', 'variable', 'debugger', 'database', 'query', 'server', 'framework', 'testing', 'deploy', 'syntax', 'library', 'refactor', 'commit' ),
	'Gardening' => array( 'garden', 'compost', 'seedling', 'tomato', 'soil', 'mulch', 'pruning', 'flower', 'harvest', 'watering', 'roses', 'greenhouse', 'weeds', 'planting', 'bulbs' ),
	'Astronomy' => array( 'telescope', 'galaxy', 'planet', 'nebula', 'orbit', 'comet', 'eclipse', 'stars', 'jupiter', 'saturn', 'meteor', 'observatory', 'lens', 'cosmos', 'moon' ),
);
$filler = array( 'today', 'notes', 'simple', 'guide', 'weekend', 'first', 'practical', 'little', 'story', 'lessons' );

$cat_ids = array();
foreach ( array_keys( $topics ) as $name ) {
	$cat_ids[ $name ] = wp_insert_term( $name, 'category' )['term_id'];
}
$cat_ids['Archive'] = wp_insert_term( 'Archive', 'category' )['term_id'];

$words = function ( $list, $start, $count ) {
	$out = array();
	for ( $i = 0; $i < $count; $i++ ) {
		$out[] = $list[ ( $start + $i * 7 ) % count( $list ) ];
	}
	return $out;
};

$ids = array();
$n   = 0;
foreach ( $topics as $topic => $vocab ) {
	for ( $k = 0; $k < 8; $k++ ) {
		$n++;
		$title_words = $words( $vocab, $k * 2, 3 );
		$title       = ucfirst( implode( ' ', $title_words ) ) . ' ' . $filler[ ( $n + $k ) % count( $filler ) ];
		$body_words  = array_merge( $words( $vocab, $k, 25 ), $words( $filler, $k, 8 ), $words( $vocab, $k + 3, 15 ) );
		if ( 0 === $k % 4 ) {
			// Cross-topic posts share vocabulary with the next topic.
			$next       = array_keys( $topics )[ ( array_search( $topic, array_keys( $topics ), true ) + 1 ) % 5 ];
			$body_words = array_merge( $body_words, $words( $topics[ $next ], $k, 12 ) );
		}
		$content = '<!-- wp:paragraph --><p>' . ucfirst( implode( ' ', $body_words ) ) . '.</p><!-- /wp:paragraph -->';
		$status  = ( 20 === $n ) ? 'draft' : 'publish';
		$args    = array(
			'post_title'   => $title,
			'post_content' => $content,
			'post_status'  => $status,
			'post_date'    => sprintf( '2026-%02d-%02d 10:%02d:00', 1 + ( $n % 11 ), 1 + ( $n % 27 ), $n ),
		);
		if ( 12 === $n ) {
			$args['post_password'] = 'secret';
		}
		$id = wp_insert_post( $args );
		$cats = array( $cat_ids[ $topic ] );
		if ( 0 === $n % 5 ) {
			$cats[] = $cat_ids['Archive'];
		}
		wp_set_post_categories( $id, $cats );
		$tags = array( $topic . '-' . $title_words[0], $topic . '-tips' );
		if ( 0 === $k % 3 ) {
			$tags[] = 'weekly';
		}
		wp_set_post_tags( $id, $tags );
		$ids[ $n ] = $id;
	}
}
stick_post( $ids[5] );

// A post using the YARPP shortcode and one using the YARPP block, both in Cooking.
$sc = wp_insert_post( array( 'post_title' => 'Garlic butter sauce with shortcode', 'post_status' => 'publish', 'post_date' => '2026-06-15 09:00:00', 'post_content' => '<!-- wp:paragraph --><p>Garlic butter sauce recipe for pasta, simmer the onion and tomato.</p><!-- /wp:paragraph --><!-- wp:shortcode -->[yarpp limit="3"]<!-- /wp:shortcode -->' ) );
wp_set_post_categories( $sc, array( $cat_ids['Cooking'] ) );
wp_set_post_tags( $sc, array( 'Cooking-tips' ) );
$bl = wp_insert_post( array( 'post_title' => 'Oven roast tomato with block', 'post_status' => 'publish', 'post_date' => '2026-06-16 09:00:00', 'post_content' => '<!-- wp:paragraph --><p>Oven roast tomato with garlic and spices, a simple kitchen recipe.</p><!-- /wp:paragraph --><!-- wp:yarpp/yarpp-block {"limit":3,"heading":"More recipes"} /-->' ) );
wp_set_post_categories( $bl, array( $cat_ids['Cooking'] ) );
wp_set_post_tags( $bl, array( 'Cooking-tips', 'weekly' ) );

// Pages.
foreach ( array( 'About our kitchen recipes', 'Travel planning guide', 'Coding resources', 'Garden calendar' ) as $i => $t ) {
	wp_insert_post( array( 'post_type' => 'page', 'post_title' => $t, 'post_status' => 'publish', 'post_content' => '<!-- wp:paragraph --><p>' . $t . ' ' . implode( ' ', $words( array_values( $topics )[ $i ], $i, 20 ) ) . '</p><!-- /wp:paragraph -->' ) );
}

// Books with genres.
$genres = array();
foreach ( array( 'Fiction', 'Science', 'Food' ) as $g ) {
	$genres[ $g ] = wp_insert_term( $g, 'genre' )['term_id'];
}
$book_topics = array( 'Science' => 'Astronomy', 'Food' => 'Cooking', 'Fiction' => 'Travel' );
$b = 0;
foreach ( $book_topics as $g => $topic ) {
	for ( $k = 0; $k < 3; $k++ ) {
		$b++;
		$id = wp_insert_post( array( 'post_type' => 'book', 'post_title' => 'Book ' . ucfirst( $topics[ $topic ][ $k ] ) . ' ' . $b, 'post_status' => 'publish', 'post_date' => sprintf( '2025-%02d-10 12:00:00', $b ), 'post_content' => '<p>' . implode( ' ', $words( $topics[ $topic ], $k, 20 ) ) . '</p>' ) );
		wp_set_object_terms( $id, array( $genres[ $g ] ), 'genre' );
	}
}

// Featured images on three Cooking posts (copies of a bundled PNG).
require_once ABSPATH . 'wp-admin/includes/image.php';
$src     = WP_CONTENT_DIR . '/plugins/related-kit/assets/images/default.png';
$uploads = wp_upload_dir();
for ( $i = 1; $i <= 3; $i++ ) {
	$file = trailingslashit( $uploads['path'] ) . 'test-image-' . $i . '.png';
	copy( $src, $file );
	$att = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'Test image ' . $i, 'post_status' => 'inherit' ), $file, $ids[ $i ] );
	wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $file ) );
	set_post_thumbnail( $ids[ $i ], $att );
}

update_option( 'relkit_test_ids', array( 'posts' => $ids, 'shortcode' => $sc, 'block' => $bl ) );
update_option( 'relkit_test_seeded', 1 );
echo "seeded " . count( $ids ) . " posts\n";
