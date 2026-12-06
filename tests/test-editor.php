<?php
/**
 * Tests for the block editor script.
 *
 * @package Tufte_Places
 */

do_action( 'enqueue_block_editor_assets' );
tufte_places_assert_same( true, wp_script_is( 'tufte-places-editor', 'enqueued' ), 'editor: script enqueued in the block editor' );
tufte_places_assert_same( false, str_contains( (string) file_get_contents( WP_PLUGIN_DIR . '/tufte-places/assets/js/editor.js' ), 'import ' ), 'editor: no module imports (no build step)' );

$tp_editor_js = (string) file_get_contents( WP_PLUGIN_DIR . '/tufte-places/assets/js/editor.js' );
tufte_places_assert_same( false, str_contains( $tp_editor_js, "key: 'library-caption'" ), 'editor: no library caption sibling on the canvas' );
tufte_places_assert_same( true, str_contains( $tp_editor_js, 'DOMParser' ) && ! str_contains( $tp_editor_js, 'innerHTML' ), 'editor: captions parse without innerHTML' );

// The place picker in the block sidebar.
global $wp_scripts;
tufte_places_assert_same( true, in_array( 'wp-api-fetch', $wp_scripts->registered['tufte-places-editor']->deps ?? array(), true ), 'editor: depends on wp-api-fetch' );
tufte_places_assert_same( true, str_contains( $tp_editor_js, "'/tufte-places/v1/photo-place'" ), 'editor: saves through the photo place route' );
tufte_places_assert_same( true, str_contains( $tp_editor_js, "'/wp/v2/places?" ) || str_contains( $tp_editor_js, "path: '/wp/v2/places'" ), 'editor: searches the site\'s own places' );
tufte_places_assert_same( 1, substr_count( $tp_editor_js, '/tufte-places/v1/search' ), 'editor: one call site for the OpenStreetMap search' );
$tp_osm_fn = preg_match( '/function searchOpenStreetMap\(.*?\n\t\t\}\n/s', $tp_editor_js, $tp_osm_match ) ? $tp_osm_match[0] : '';
tufte_places_assert_same( true, str_contains( $tp_osm_fn, '/tufte-places/v1/search' ), 'editor: OpenStreetMap is searched only inside searchOpenStreetMap' );
tufte_places_assert_same( 1, substr_count( $tp_editor_js, 'searchOpenStreetMap(' ) - 1, 'editor: searchOpenStreetMap is called from one place (its button)' );
tufte_places_assert_same( true, str_contains( $tp_editor_js, "'aria-live': 'polite'" ), 'editor: status line is announced' );
tufte_places_assert_same( true, str_contains( $tp_editor_js, '© OpenStreetMap contributors' ), 'editor: OpenStreetMap credit' );
tufte_places_assert_same( true, str_contains( $tp_editor_js, 'Add a photo first to give it a place.' ), 'editor: hint when the block has no photo yet' );
tufte_places_assert_same( true, wp_style_is( 'tufte-places-editor', 'enqueued' ), 'editor: picker styles enqueued so long results wrap' );
