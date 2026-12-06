<?php
/**
 * Tests for the post's own places as the place line, when its photos have none.
 *
 * @package Tufte_Places
 */

// Clear this file's own fixtures, left behind if an earlier run stopped partway.
foreach ( array( 'Post places gallery', 'Post places image', 'Post places photo wins', 'Post places bare', 'Post places untagged one', 'Post places untagged two', 'Post places tagged' ) as $tp_pp_title ) {
	foreach ( get_posts( array( 'post_type' => array( 'post', 'attachment' ), 'post_status' => 'any', 'title' => $tp_pp_title, 'numberposts' => -1, 'fields' => 'ids' ) ) as $tp_pp_stale ) {
		wp_delete_post( $tp_pp_stale, true );
	}
}
foreach ( array( 'Post places hood', 'Post places city', 'Post places photo spot', 'Post places elsewhere' ) as $tp_pp_name ) {
	$tp_pp_stale = get_term_by( 'name', $tp_pp_name, 'place' );
	if ( $tp_pp_stale ) {
		wp_delete_term( $tp_pp_stale->term_id, 'place' );
	}
}

$tp_pp_city    = (int) wp_insert_term( 'Post places city', 'place' )['term_id'];
$tp_pp_hood    = (int) wp_insert_term( 'Post places hood', 'place', array( 'parent' => $tp_pp_city ) )['term_id'];
$tp_pp_photo   = (int) wp_insert_term( 'Post places photo spot', 'place' )['term_id'];
$tp_pp_other   = (int) wp_insert_term( 'Post places elsewhere', 'place' )['term_id'];

$tp_pp_plain_a = wp_insert_attachment( array( 'post_title' => 'Post places untagged one', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ) );
$tp_pp_plain_b = wp_insert_attachment( array( 'post_title' => 'Post places untagged two', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ) );
$tp_pp_tagged  = wp_insert_attachment( array( 'post_title' => 'Post places tagged', 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ) );
wp_set_object_terms( $tp_pp_tagged, array( $tp_pp_photo ), 'place' );

$tp_pp_image = static function ( int $id ): string {
	return '<!-- wp:image {"id":' . $id . ',"sizeSlug":"large"} --><figure class="wp-block-image size-large"><img src="https://example.org/' . $id . '.jpg" alt="" class="wp-image-' . $id . '"/></figure><!-- /wp:image -->';
};
$tp_pp_gallery = str_replace( array( '6162', '6191' ), array( (string) $tp_pp_plain_a, (string) $tp_pp_plain_b ), tufte_places_fixture( 'gallery.html' ) );

/**
 * Render a post's content the way a template does, with the post as the global post.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function tufte_places_test_render_post( int $post_id ): string {
	global $post;
	$previous = $post;
	$post     = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	setup_postdata( $post );
	$out = do_blocks( $post->post_content );
	$post = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	if ( $previous ) {
		setup_postdata( $previous );
	}
	return $out;
}

// A gallery post whose photos have no places, tagged with a neighborhood and its city.
$tp_pp_post = wp_insert_post( array( 'post_title' => 'Post places gallery', 'post_status' => 'publish', 'post_content' => $tp_pp_gallery . "\n\n" . $tp_pp_image( $tp_pp_plain_a ) ) );
wp_set_object_terms( $tp_pp_post, array( $tp_pp_city, $tp_pp_hood ), 'place' );
$tp_pp_out = tufte_places_test_render_post( $tp_pp_post );
tufte_places_assert_same( 1, substr_count( $tp_pp_out, 'class="tufte-places-line"' ), 'post places: the post\'s places show once, under the first gallery' );
tufte_places_assert_same( true, strpos( $tp_pp_out, 'tufte-places-line' ) < strpos( $tp_pp_out, 'wp-image-' . $tp_pp_plain_a . '"/></figure>' . "\n\n" ) || 1 === substr_count( $tp_pp_out, 'tufte-places-group' ), 'post places: the line belongs to the first media block' );
tufte_places_assert_same( 1, substr_count( $tp_pp_out, 'class="tufte-places-place"' ), 'post places: a parent tagged with its child folds into the locality' );
tufte_places_assert_same( true, str_contains( $tp_pp_out, '>Post places hood</span>' ) && str_contains( $tp_pp_out, '>Post places city</span>' ), 'post places: the line reads the neighborhood, then the city' );

// A lone image post.
$tp_pp_image_post = wp_insert_post( array( 'post_title' => 'Post places image', 'post_status' => 'publish', 'post_content' => $tp_pp_image( $tp_pp_plain_a ) ) );
wp_set_object_terms( $tp_pp_image_post, array( $tp_pp_other ), 'place' );
tufte_places_assert_same( true, str_contains( tufte_places_test_render_post( $tp_pp_image_post ), '>Post places elsewhere</span>' ), 'post places: a lone image shows the post\'s place' );

// Photo places win: a post with a tagged photo shows only the photo's place.
$tp_pp_photo_post = wp_insert_post( array( 'post_title' => 'Post places photo wins', 'post_status' => 'publish', 'post_content' => $tp_pp_image( $tp_pp_plain_a ) . "\n\n" . $tp_pp_image( $tp_pp_tagged ) ) );
wp_set_object_terms( $tp_pp_photo_post, array( $tp_pp_other, $tp_pp_photo ), 'place' );
$tp_pp_photo_out = tufte_places_test_render_post( $tp_pp_photo_post );
tufte_places_assert_same( false, str_contains( $tp_pp_photo_out, '>Post places elsewhere</span>' ), 'post places: when any photo has a place, the post\'s own places stay off the line' );
tufte_places_assert_same( 1, substr_count( $tp_pp_photo_out, 'class="tufte-places-line"' ), 'post places: the tagged photo keeps its own line' );

// No places anywhere, no line.
$tp_pp_bare = wp_insert_post( array( 'post_title' => 'Post places bare', 'post_status' => 'publish', 'post_content' => $tp_pp_gallery ) );
tufte_places_assert_same( 0, substr_count( tufte_places_test_render_post( $tp_pp_bare ), 'tufte-places-line' ), 'post places: no places on the post or its photos, no line' );

// Outside a post (a pattern, a widget), nothing to fall back on.
global $post;
$tp_pp_saved_post = $post;
$post             = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
tufte_places_assert_same( 0, substr_count( do_blocks( $tp_pp_gallery ), 'tufte-places-line' ), 'post places: with no current post, no line' );
$post = $tp_pp_saved_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

// Folding works on its own.
tufte_places_assert_same( array( $tp_pp_hood, $tp_pp_other ), tufte_places_fold_ancestors( array( $tp_pp_city, $tp_pp_hood, $tp_pp_other ) ), 'post places: ancestors of another place are dropped, order kept' );

foreach ( array( $tp_pp_post, $tp_pp_image_post, $tp_pp_photo_post, $tp_pp_bare ) as $tp_pp_id ) {
	wp_delete_post( $tp_pp_id, true );
}
foreach ( array( $tp_pp_plain_a, $tp_pp_plain_b, $tp_pp_tagged ) as $tp_pp_id ) {
	wp_delete_attachment( $tp_pp_id, true );
}
foreach ( array( $tp_pp_hood, $tp_pp_city, $tp_pp_photo, $tp_pp_other ) as $tp_pp_id ) {
	wp_delete_term( $tp_pp_id, 'place' );
}
