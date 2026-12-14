<?php
/**
 * Test-only: a "book" post type with a "genre" taxonomy, and a widget area.
 */
add_action( 'init', function () {
	register_post_type( 'book', array( 'public' => true, 'label' => 'Books', 'show_in_rest' => true, 'supports' => array( 'title', 'editor', 'custom-fields', 'thumbnail' ) ) );
	register_taxonomy( 'genre', 'book', array( 'public' => true, 'label' => 'Genres', 'show_ui' => true, 'show_in_rest' => true, 'hierarchical' => true ) );
} );
add_action( 'widgets_init', function () {
	register_sidebar( array( 'id' => 'test-sidebar', 'name' => 'Test sidebar', 'before_widget' => '<div class="tw">', 'after_widget' => '</div>', 'before_title' => '<h2 class="twt">', 'after_title' => '</h2>' ) );
} );
