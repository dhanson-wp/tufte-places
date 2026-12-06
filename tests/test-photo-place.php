<?php
/**
 * Tests for tagging photos with a place from the block editor.
 *
 * @package Tufte_Places
 */

$tp_pp_prev_user = get_current_user_id();
$tp_pp_users     = array();
foreach ( array( 'administrator', 'editor', 'author', 'subscriber' ) as $tp_pp_role ) {
	$tp_pp_login = 'tp_pp_' . $tp_pp_role;
	$tp_pp_old   = get_user_by( 'login', $tp_pp_login );
	if ( $tp_pp_old ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $tp_pp_old->ID );
	}
	$tp_pp_users[ $tp_pp_role ] = (int) wp_insert_user(
		array(
			'user_login' => $tp_pp_login,
			'user_pass'  => wp_generate_password(),
			'role'       => $tp_pp_role,
		)
	);
}

$tp_pp_photo = static function ( string $title, string $owner ) use ( $tp_pp_users ): int {
	return (int) wp_insert_attachment(
		array(
			'post_title'     => $title,
			'post_mime_type' => 'image/jpeg',
			'post_status'    => 'inherit',
			'post_author'    => $tp_pp_users[ $owner ],
		)
	);
};

$tp_pp_request = static function ( string $method, array $params, string $role ) use ( $tp_pp_users ): WP_REST_Response {
	wp_set_current_user( $tp_pp_users[ $role ] );
	$request = new WP_REST_Request( $method, '/tufte-places/v1/photo-place' );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $params ) );
	return rest_do_request( $request );
};

$tp_pp_terms = static function ( int $id ): array {
	$ids = array_map( 'intval', wp_get_object_terms( $id, 'place', array( 'fields' => 'ids' ) ) );
	sort( $ids );
	return $ids;
};

$tp_pp_cleanup_terms = array();
foreach ( array( 'PP Brooklyn Bridge Park', 'PP Old Place', 'PP Home Area', 'PP Fresh Spot' ) as $tp_pp_name ) {
	$tp_pp_existing = get_term_by( 'name', $tp_pp_name, 'place' );
	if ( $tp_pp_existing ) {
		wp_delete_term( $tp_pp_existing->term_id, 'place' );
	}
}
$tp_pp_park = (int) wp_insert_term( 'PP Brooklyn Bridge Park', 'place' )['term_id'];
update_term_meta( $tp_pp_park, 'precision', 'exact' );
update_term_meta( $tp_pp_park, 'lat', 40.7003 );
update_term_meta( $tp_pp_park, 'lng', -73.9967 );
$tp_pp_old_place = (int) wp_insert_term( 'PP Old Place', 'place' )['term_id'];
$tp_pp_home      = (int) wp_insert_term( 'PP Home Area', 'place' )['term_id'];
update_term_meta( $tp_pp_home, 'precision', 'general' );
array_push( $tp_pp_cleanup_terms, $tp_pp_park, $tp_pp_old_place, $tp_pp_home );

$tp_pp_a1    = $tp_pp_photo( 'PP A1', 'administrator' );
$tp_pp_a2    = $tp_pp_photo( 'PP A2', 'administrator' );
$tp_pp_a3    = $tp_pp_photo( 'PP A3', 'administrator' );
$tp_pp_mine  = $tp_pp_photo( 'PP Author photo', 'author' );
$tp_pp_post  = wp_insert_post( array( 'post_title' => 'PP post', 'post_status' => 'publish', 'post_type' => 'post' ) );
wp_set_object_terms( $tp_pp_a1, array( $tp_pp_old_place ), 'place' );
$tp_pp_using = wp_insert_post(
	array(
		'post_title'   => 'PP uses A2',
		'post_status'  => 'publish',
		'post_content' => '<!-- wp:image {"id":' . $tp_pp_a2 . '} --><figure class="wp-block-image"><img src="x.jpg" alt="" class="wp-image-' . $tp_pp_a2 . '"/></figure><!-- /wp:image -->',
	)
);

// The route.
$tp_pp_routes = rest_get_server()->get_routes();
tufte_places_assert_same( true, isset( $tp_pp_routes['/tufte-places/v1/photo-place'] ), 'photo place: route registered' );
$tp_pp_methods = array();
foreach ( $tp_pp_routes['/tufte-places/v1/photo-place'] ?? array() as $tp_pp_handler ) {
	$tp_pp_methods = array_merge( $tp_pp_methods, array_keys( $tp_pp_handler['methods'] ) );
}
sort( $tp_pp_methods );
tufte_places_assert_same( array( 'DELETE', 'POST' ), $tp_pp_methods, 'photo place: POST and DELETE' );

// Permissions.
tufte_places_assert_same( 403, $tp_pp_request( 'POST', array( 'attachments' => array( $tp_pp_a1 ), 'place' => $tp_pp_park ), 'subscriber' )->get_status(), 'photo place: subscriber refused' );
tufte_places_assert_same( 403, $tp_pp_request( 'POST', array( 'attachments' => array( $tp_pp_a1 ), 'place' => $tp_pp_park ), 'author' )->get_status(), 'photo place: author cannot tag someone else\'s photo' );
tufte_places_assert_same( 403, $tp_pp_request( 'POST', array( 'attachments' => array( $tp_pp_mine, $tp_pp_a1 ), 'place' => $tp_pp_park ), 'author' )->get_status(), 'photo place: one photo you cannot edit refuses the whole set' );
tufte_places_assert_same( array(), $tp_pp_terms( $tp_pp_mine ), 'photo place: a refused set tags nothing' );
tufte_places_assert_same( 200, $tp_pp_request( 'POST', array( 'attachments' => array( $tp_pp_mine ), 'place' => $tp_pp_park ), 'author' )->get_status(), 'photo place: author can tag their own photo with an existing place' );
tufte_places_assert_same(
	403,
	$tp_pp_request( 'POST', array( 'attachments' => array( $tp_pp_mine ), 'result' => array( 'name' => 'PP Fresh Spot', 'address' => '1 Main St', 'lat' => 1.5, 'lng' => 2.5 ) ), 'author' )->get_status(),
	'photo place: author cannot create a new place'
);
tufte_places_assert_same( false, get_term_by( 'name', 'PP Fresh Spot', 'place' ), 'photo place: refused create leaves no place' );

// Bad requests.
tufte_places_assert_same( 400, $tp_pp_request( 'POST', array( 'attachments' => array( $tp_pp_post ), 'place' => $tp_pp_park ), 'administrator' )->get_status(), 'photo place: a post ID is not a photo' );
tufte_places_assert_same( 400, $tp_pp_request( 'POST', array( 'attachments' => array( $tp_pp_a1 ) ), 'administrator' )->get_status(), 'photo place: needs a place or a result' );
tufte_places_assert_same(
	400,
	$tp_pp_request( 'POST', array( 'attachments' => array( $tp_pp_a1 ), 'place' => $tp_pp_park, 'result' => array( 'name' => 'X', 'lat' => 1, 'lng' => 2 ) ), 'administrator' )->get_status(),
	'photo place: not both a place and a result'
);
tufte_places_assert_same( 400, $tp_pp_request( 'POST', array( 'attachments' => array( $tp_pp_a1 ), 'place' => 999999 ), 'administrator' )->get_status(), 'photo place: unknown place' );
tufte_places_assert_same( 400, $tp_pp_request( 'POST', array( 'attachments' => array( $tp_pp_a1 ), 'result' => array( 'name' => 'PP Fresh Spot', 'lat' => 200, 'lng' => 2 ) ), 'administrator' )->get_status(), 'photo place: out-of-range coordinates' );
tufte_places_assert_same( 400, $tp_pp_request( 'POST', array( 'attachments' => array( $tp_pp_a1 ), 'result' => array( 'name' => '  ', 'lat' => 1, 'lng' => 2 ) ), 'administrator' )->get_status(), 'photo place: empty name' );
tufte_places_assert_same( false, get_term_by( 'name', 'PP Fresh Spot', 'place' ), 'photo place: bad results create nothing' );

// Tagging with an existing place adds, never replaces.
$tp_pp_response = $tp_pp_request( 'POST', array( 'attachments' => array( (string) $tp_pp_a1 ), 'place' => $tp_pp_park ), 'administrator' );
tufte_places_assert_same( 200, $tp_pp_response->get_status(), 'photo place: string IDs work' );
$tp_pp_expected = array( $tp_pp_park, $tp_pp_old_place );
sort( $tp_pp_expected );
tufte_places_assert_same( $tp_pp_expected, $tp_pp_terms( $tp_pp_a1 ), 'photo place: adds the place and keeps the old one' );
tufte_places_assert_same( $tp_pp_park, $tp_pp_response->get_data()['place']['id'] ?? null, 'photo place: response has the place' );
$tp_pp_listed = array_column( $tp_pp_response->get_data()['attachments'][ $tp_pp_a1 ] ?? array(), 'name' );
sort( $tp_pp_listed );
tufte_places_assert_same( array( 'PP Brooklyn Bridge Park', 'PP Old Place' ), $tp_pp_listed, 'photo place: response lists each photo\'s places' );

// A result creates an exact place.
$tp_pp_response = $tp_pp_request( 'POST', array( 'attachments' => array( $tp_pp_a2, $tp_pp_a3 ), 'result' => array( 'name' => 'PP Fresh Spot', 'address' => '1 Main St, Des Moines', 'lat' => 41.5868, 'lng' => -93.625 ) ), 'administrator' );
$tp_pp_fresh    = (int) ( $tp_pp_response->get_data()['place']['id'] ?? 0 );
$tp_pp_cleanup_terms[] = $tp_pp_fresh;
$tp_pp_place    = tufte_places_get_place( $tp_pp_fresh );
tufte_places_assert_same( array( 'exact', '1 Main St, Des Moines', 41.5868, -93.625 ), array( $tp_pp_place['precision'] ?? null, $tp_pp_place['address'] ?? null, $tp_pp_place['lat'] ?? null, $tp_pp_place['lng'] ?? null ), 'photo place: result creates an exact place with address and coordinates' );
tufte_places_assert_same( array( array( $tp_pp_fresh ), array( $tp_pp_fresh ) ), array( $tp_pp_terms( $tp_pp_a2 ), $tp_pp_terms( $tp_pp_a3 ) ), 'photo place: a gallery is tagged in one call' );
tufte_places_assert_same( true, in_array( $tp_pp_fresh, tufte_places_sorted_terms( $tp_pp_using ), true ), 'photo place: a post using the photo gets the place' );

// Reuse by name, in any case, never touches the existing place.
$tp_pp_response = $tp_pp_request( 'POST', array( 'attachments' => array( $tp_pp_a3 ), 'result' => array( 'name' => 'pp brooklyn bridge park', 'address' => 'Somewhere else', 'lat' => 10, 'lng' => 20 ) ), 'administrator' );
tufte_places_assert_same( $tp_pp_park, $tp_pp_response->get_data()['place']['id'] ?? null, 'photo place: same name in another case reuses the place' );
tufte_places_assert_same( array( 40.7003, -73.9967, '' ), array( tufte_places_get_place( $tp_pp_park )['lat'], tufte_places_get_place( $tp_pp_park )['lng'], tufte_places_get_place( $tp_pp_park )['address'] ), 'photo place: reuse keeps the existing coordinates and address' );
$tp_pp_response = $tp_pp_request( 'POST', array( 'attachments' => array( $tp_pp_a3 ), 'result' => array( 'name' => 'PP Home Area', 'address' => '5 Private Ln', 'lat' => 10, 'lng' => 20 ) ), 'administrator' );
tufte_places_assert_same( $tp_pp_home, $tp_pp_response->get_data()['place']['id'] ?? null, 'photo place: a general place is reused by name' );
tufte_places_assert_same( array( '', '', '' ), array( get_term_meta( $tp_pp_home, 'lat', true ), get_term_meta( $tp_pp_home, 'lng', true ), get_term_meta( $tp_pp_home, 'address', true ) ), 'photo place: a general place stays without coordinates or address' );

// Removing.
$tp_pp_response = $tp_pp_request( 'DELETE', array( 'attachments' => array( $tp_pp_a1 ), 'place' => $tp_pp_park ), 'administrator' );
tufte_places_assert_same( 200, $tp_pp_response->get_status(), 'photo place: DELETE works' );
tufte_places_assert_same( array( $tp_pp_old_place ), $tp_pp_terms( $tp_pp_a1 ), 'photo place: DELETE removes only that place' );
tufte_places_assert_same( 400, $tp_pp_request( 'DELETE', array( 'attachments' => array( $tp_pp_a1 ) ), 'administrator' )->get_status(), 'photo place: DELETE needs a place' );

// Names with an ampersand are stored encoded and still reuse.
foreach ( array( 'PP Barnes & Noble', "PP Mom & Dad's" ) as $tp_pp_name ) {
	$tp_pp_existing = get_term_by( 'name', $tp_pp_name, 'place' );
	if ( $tp_pp_existing ) {
		wp_delete_term( $tp_pp_existing->term_id, 'place' );
	}
}
$tp_pp_amp   = (int) wp_insert_term( 'PP Barnes & Noble', 'place' )['term_id'];
$tp_pp_child = (int) wp_insert_term( "PP Mom & Dad's", 'place', array( 'parent' => $tp_pp_park ) )['term_id'];
array_push( $tp_pp_cleanup_terms, $tp_pp_child, $tp_pp_amp );
$tp_pp_response = $tp_pp_request( 'POST', array( 'attachments' => array( $tp_pp_a3 ), 'result' => array( 'name' => 'pp barnes & noble', 'lat' => 1, 'lng' => 2 ) ), 'administrator' );
tufte_places_assert_same( array( 200, $tp_pp_amp ), array( $tp_pp_response->get_status(), $tp_pp_response->get_data()['place']['id'] ?? null ), 'photo place: a name with & reuses the place' );
$tp_pp_response = $tp_pp_request( 'POST', array( 'attachments' => array( $tp_pp_mine ), 'result' => array( 'name' => 'PP Barnes & Noble', 'lat' => 1, 'lng' => 2 ) ), 'author' );
tufte_places_assert_same( 200, $tp_pp_response->get_status(), 'photo place: an author can reuse a place with & by name' );
$tp_pp_response = $tp_pp_request( 'POST', array( 'attachments' => array( $tp_pp_a3 ), 'result' => array( 'name' => "PP Mom & Dad's", 'lat' => 1, 'lng' => 2 ) ), 'administrator' );
tufte_places_assert_same( $tp_pp_child, $tp_pp_response->get_data()['place']['id'] ?? null, 'photo place: a child place with & is reused, not duplicated at the top' );

// Removing a place resyncs the posts that use the photo.
$tp_pp_request( 'DELETE', array( 'attachments' => array( $tp_pp_a2 ), 'place' => $tp_pp_fresh ), 'administrator' );
tufte_places_assert_same( false, in_array( $tp_pp_fresh, tufte_places_sorted_terms( $tp_pp_using ), true ), 'photo place: DELETE takes the place off posts using the photo' );

// Clean up.
wp_set_current_user( $tp_pp_prev_user );
wp_delete_post( $tp_pp_post, true );
wp_delete_post( $tp_pp_using, true );
foreach ( array( $tp_pp_a1, $tp_pp_a2, $tp_pp_a3, $tp_pp_mine ) as $tp_pp_id ) {
	wp_delete_attachment( $tp_pp_id, true );
}
foreach ( array_filter( $tp_pp_cleanup_terms ) as $tp_pp_id ) {
	wp_delete_term( $tp_pp_id, 'place' );
}
require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ( $tp_pp_users as $tp_pp_id ) {
	wp_delete_user( $tp_pp_id );
}
