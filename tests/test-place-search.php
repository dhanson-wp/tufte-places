<?php
/**
 * Tests for place search through OpenStreetMap Nominatim.
 *
 * Studio blocks outside hosts, so every request is mocked.
 *
 * @package Tufte_Places
 */

// Turning one Nominatim result into a place.
tufte_places_assert_same(
	array(
		'name'    => 'Jester Park',
		'address' => '12130 Northwest 128th Street, Granger, Iowa 50109',
		'lat'     => 41.78032,
		'lng'     => -93.7707586,
	),
	tufte_places_search_result(
		array(
			'name'         => 'Jester Park',
			'display_name' => 'Jester Park, 12130, Northwest 128th Street, Granger, Polk County, Iowa, 50109, United States',
			'lat'          => '41.78032',
			'lon'          => '-93.7707586',
			'address'      => array(
				'leisure'      => 'Jester Park',
				'house_number' => '12130',
				'road'         => 'Northwest 128th Street',
				'town'         => 'Granger',
				'county'       => 'Polk County',
				'state'        => 'Iowa',
				'postcode'     => '50109',
				'country'      => 'United States',
			),
		)
	),
	'result: short address from the parts'
);
tufte_places_assert_same(
	array(
		'name'    => 'Musée Carnavalet',
		'address' => 'Rue de Sévigné, Paris, Île-de-France 75003',
		'lat'     => 48.85754,
		'lng'     => 2.36255,
	),
	tufte_places_search_result(
		array(
			'name'         => '',
			'display_name' => 'Musée Carnavalet, Rue de Sévigné, Paris, Île-de-France, 75003, France',
			'lat'          => '48.85754',
			'lon'          => '2.36255',
			'address'      => array(
				'road'     => 'Rue de Sévigné',
				'city'     => 'Paris',
				'state'    => 'Île-de-France',
				'postcode' => '75003',
				'country'  => 'France',
			),
		)
	),
	'result: no name falls back to the first part of the full line, no house number'
);
tufte_places_assert_same(
	'Nowhere Lake, Somewhere',
	tufte_places_search_result(
		array(
			'name'         => 'Nowhere Lake',
			'display_name' => 'Nowhere Lake, Somewhere',
			'lat'          => '1',
			'lon'          => '2',
		)
	)['address'],
	'result: no address parts falls back to the full line'
);
tufte_places_assert_same( null, tufte_places_search_result( array( 'name' => 'X', 'lat' => '95', 'lon' => '2' ) ), 'result: out-of-range coordinates are dropped' );
tufte_places_assert_same( null, tufte_places_search_result( array( 'name' => 'X' ) ), 'result: missing coordinates are dropped' );

// Searching: one mocked Nominatim, which counts its requests.
$tp_search_requests = array();
$tp_search_status   = 200;
$tp_search_mock     = static function ( $pre, $args, $url ) use ( &$tp_search_requests, &$tp_search_status ) {
	if ( false === strpos( $url, 'nominatim.openstreetmap.org' ) ) {
		return $pre;
	}
	$tp_search_requests[] = array( 'url' => $url, 'args' => $args );
	if ( 0 === $tp_search_status ) {
		return new WP_Error( 'http_request_failed', 'Timed out' );
	}
	$body = array(
		array(
			'name'         => 'Jester Park',
			'display_name' => 'Jester Park, Granger, Iowa, United States',
			'lat'          => '41.78032',
			'lon'          => '-93.7707586',
			'address'      => array( 'town' => 'Granger', 'state' => 'Iowa', 'country' => 'United States' ),
		),
		array( 'name' => 'Broken', 'display_name' => 'Broken' ),
	);
	return array(
		'headers'  => array(),
		'body'     => wp_json_encode( $body ),
		'response' => array( 'code' => $tp_search_status, 'message' => '' ),
		'cookies'  => array(),
		'filename' => null,
	);
};
add_filter( 'pre_http_request', $tp_search_mock, 10, 3 );

/**
 * Forget cached searches and the last request time, so each case starts fresh.
 *
 * @param string ...$queries Queries to forget.
 */
function tufte_places_test_forget_search( string ...$queries ): void {
	foreach ( $queries as $query ) {
		delete_transient( tufte_places_search_cache_key( $query ) );
	}
	delete_option( 'tufte_places_search_last_request' );
}

tufte_places_test_forget_search( 'Jester Park Granger', 'Carnavalet', 'Timeout Lake', 'Server Error' );

$tp_results = tufte_places_search( '  Jester Park Granger ' );
tufte_places_assert_same( array( array( 'name' => 'Jester Park', 'address' => 'Granger, Iowa', 'lat' => 41.78032, 'lng' => -93.7707586 ) ), $tp_results, 'search: returns the usable results' );
tufte_places_assert_same( 1, count( $tp_search_requests ), 'search: one request' );

$tp_request = $tp_search_requests[0];
$tp_parts   = wp_parse_url( $tp_request['url'] );
parse_str( $tp_parts['query'] ?? '', $tp_params );
tufte_places_assert_same( 'https://nominatim.openstreetmap.org/search', $tp_parts['scheme'] . '://' . $tp_parts['host'] . $tp_parts['path'], 'search: asks the Nominatim search endpoint' );
tufte_places_assert_same( 'Jester Park Granger', $tp_params['q'] ?? null, 'search: sends the trimmed query' );
tufte_places_assert_same( 'jsonv2', $tp_params['format'] ?? null, 'search: asks for JSON' );
tufte_places_assert_same( '1', $tp_params['addressdetails'] ?? null, 'search: asks for address parts' );
tufte_places_assert_same( '5', $tp_params['limit'] ?? null, 'search: asks for five results' );
$tp_agent = (string) ( $tp_request['args']['user-agent'] ?? '' );
tufte_places_assert_same( 0, strpos( $tp_agent, 'Tufte Places/' . TUFTE_PLACES_VERSION ), 'search: names the plugin in the user agent' );
$tp_home_host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
tufte_places_assert_same( false, str_contains( $tp_agent, $tp_home_host ) || str_contains( $tp_agent, (string) get_option( 'admin_email' ) ), 'search: the user agent has no site or personal details' );

// The same search again comes from the cache, even inside the same second.
$tp_search_requests = array();
tufte_places_assert_same( $tp_results, tufte_places_search( 'jester park granger' ), 'search: a repeat search returns the cached results' );
tufte_places_assert_same( 0, count( $tp_search_requests ), 'search: a repeat search makes no request' );

// A new search within a second of the last request waits its turn.
$tp_busy = tufte_places_search( 'Carnavalet' );
tufte_places_assert_same( 'tufte_places_search_busy', is_wp_error( $tp_busy ) ? $tp_busy->get_error_code() : $tp_busy, 'search: a second request within a second is refused' );
tufte_places_assert_same( 429, is_wp_error( $tp_busy ) ? ( $tp_busy->get_error_data()['status'] ?? null ) : null, 'search: the refusal is a 429' );
tufte_places_assert_same( 0, count( $tp_search_requests ), 'search: a refused search makes no request' );

// Too short to search.
tufte_places_test_forget_search();
$tp_short = tufte_places_search( ' a ' );
tufte_places_assert_same( 'tufte_places_search_short', is_wp_error( $tp_short ) ? $tp_short->get_error_code() : $tp_short, 'search: a one-letter query is refused' );
tufte_places_assert_same( 0, count( $tp_search_requests ), 'search: a short query makes no request' );

// Failures come back as errors and aren't cached.
$tp_search_status = 0;
tufte_places_test_forget_search();
$tp_failed = tufte_places_search( 'Timeout Lake' );
tufte_places_assert_same( 'tufte_places_search_failed', is_wp_error( $tp_failed ) ? $tp_failed->get_error_code() : $tp_failed, 'search: a failed request is an error' );
tufte_places_assert_same( false, get_transient( tufte_places_search_cache_key( 'Timeout Lake' ) ), 'search: a failed request is not cached' );
$tp_search_status = 500;
tufte_places_test_forget_search();
$tp_failed = tufte_places_search( 'Server Error' );
tufte_places_assert_same( 'tufte_places_search_failed', is_wp_error( $tp_failed ) ? $tp_failed->get_error_code() : $tp_failed, 'search: a server error is an error' );
$tp_search_status = 200;

// The REST route: only people who can manage places can search.
tufte_places_test_forget_search( 'Jester Park Granger' );
$tp_previous_user = get_current_user_id();
$tp_editor_id     = (int) wp_insert_user( array( 'user_login' => 'tp_search_editor', 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
$tp_author_id     = (int) wp_insert_user( array( 'user_login' => 'tp_search_author', 'user_pass' => wp_generate_password(), 'role' => 'author' ) );

$tp_rest = static function ( string $query ): WP_REST_Response {
	$request = new WP_REST_Request( 'GET', '/tufte-places/v1/search' );
	$request->set_param( 'q', $query );
	return rest_do_request( $request );
};

wp_set_current_user( 0 );
tufte_places_assert_same( 401, $tp_rest( 'Jester Park Granger' )->get_status(), 'rest: logged out is refused' );
wp_set_current_user( $tp_author_id );
tufte_places_assert_same( 403, $tp_rest( 'Jester Park Granger' )->get_status(), 'rest: an author is refused' );
wp_set_current_user( $tp_editor_id );
$tp_response = $tp_rest( 'Jester Park Granger' );
tufte_places_assert_same( 200, $tp_response->get_status(), 'rest: an editor can search' );
tufte_places_assert_same( 'Jester Park', $tp_response->get_data()[0]['name'] ?? null, 'rest: returns the results' );
tufte_places_assert_same( 400, $tp_rest( '' )->get_status(), 'rest: an empty query is a 400' );

wp_set_current_user( $tp_previous_user );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $tp_editor_id );
wp_delete_user( $tp_author_id );
tufte_places_test_forget_search( 'Jester Park Granger' );
remove_filter( 'pre_http_request', $tp_search_mock, 10 );

// The form: a search box that hides with the other exact fields, on both screens.
ob_start();
do_action( 'place_add_form_fields', 'place' );
$tp_add_html = ob_get_clean();
$tp_edit_id  = (int) wp_insert_term( 'Test Search Form Place', 'place' )['term_id'];
ob_start();
do_action( 'place_edit_form_fields', get_term( $tp_edit_id, 'place' ) );
$tp_edit_html = ob_get_clean();
foreach ( array( 'add' => $tp_add_html, 'edit' => $tp_edit_html ) as $tp_screen => $tp_html ) {
	tufte_places_assert_same( 1, preg_match( '/class="form-field tufte-places-exact-field tufte-places-search-field"/', $tp_html ), "form ({$tp_screen}): the search field hides with the exact fields" );
	tufte_places_assert_same( true, str_contains( $tp_html, 'id="tufte_places_search"' ), "form ({$tp_screen}): has the search box" );
	tufte_places_assert_same( false, (bool) preg_match( '/<input[^>]*id="tufte_places_search"[^>]*\sname=/', $tp_html ), "form ({$tp_screen}): the search box isn't submitted with the place" );
	tufte_places_assert_same( true, str_contains( $tp_html, 'aria-live="polite"' ), "form ({$tp_screen}): search status is announced" );
	tufte_places_assert_same( true, str_contains( $tp_html, 'OpenStreetMap contributors' ), "form ({$tp_screen}): credits OpenStreetMap" );
	tufte_places_assert_same( true, strpos( $tp_html, 'tufte_places_search' ) < strpos( $tp_html, 'tufte_places_map_url' ), "form ({$tp_screen}): the search comes before the Maps link" );
}
wp_delete_term( $tp_edit_id, 'place' );

// The script loads on the place screens only.
wp_dequeue_script( 'tufte-places-search' );
tufte_places_enqueue_search_script( 'edit-tags.php', 'category' );
tufte_places_assert_same( false, wp_script_is( 'tufte-places-search', 'enqueued' ), 'script: not on other taxonomies' );
tufte_places_enqueue_search_script( 'edit-tags.php', 'place' );
tufte_places_assert_same( true, wp_script_is( 'tufte-places-search', 'enqueued' ), 'script: on the Places screen' );
tufte_places_assert_same( true, in_array( 'wp-api-fetch', wp_scripts()->registered['tufte-places-search']->deps, true ), 'script: uses apiFetch for the nonce' );
wp_dequeue_script( 'tufte-places-search' );
tufte_places_enqueue_search_script( 'term.php', 'place' );
tufte_places_assert_same( true, wp_script_is( 'tufte-places-search', 'enqueued' ), 'script: on the Edit Place screen' );
wp_dequeue_script( 'tufte-places-search' );
