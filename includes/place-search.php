<?php
/**
 * Place search through OpenStreetMap Nominatim.
 *
 * The place screen searches by name or address and fills in the place from a
 * result. The request goes through the server, from a REST route only people
 * who manage places can use, so the browser never talks to Nominatim. It keeps
 * to Nominatim's usage policy: one request a second for the whole site, a
 * user agent that names the plugin, searches only on submit, and results
 * cached for a while so the same search isn't sent twice.
 *
 * @package Tufte_Places
 * @since 0.4.0
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const TUFTE_PLACES_SEARCH_URL = 'https://nominatim.openstreetmap.org/search';

/**
 * How long a search stays cached.
 */
const TUFTE_PLACES_SEARCH_CACHE_SECONDS = 15 * MINUTE_IN_SECONDS;

/**
 * The transient key for a search, the same for any spacing or case.
 *
 * @param string $query Search text.
 * @return string
 */
function tufte_places_search_cache_key( string $query ): string {
	$normalized = strtolower( preg_replace( '/\s+/', ' ', trim( $query ) ) ?? '' );
	return 'tufte_places_search_' . md5( $normalized );
}

/**
 * The short address for a result: house number and road, then town, then
 * state and postcode. County and country are left out.
 *
 * @param array $parts Nominatim address parts.
 * @return string Empty when there are no parts to use.
 */
function tufte_places_search_short_address( array $parts ): string {
	$part = static function ( string ...$keys ) use ( $parts ): string {
		foreach ( $keys as $key ) {
			if ( isset( $parts[ $key ] ) && is_string( $parts[ $key ] ) && '' !== trim( $parts[ $key ] ) ) {
				return trim( $parts[ $key ] );
			}
		}
		return '';
	};

	$street = trim( $part( 'house_number' ) . ' ' . $part( 'road', 'pedestrian', 'footway', 'path' ) );
	$town   = $part( 'city', 'town', 'village', 'hamlet', 'suburb', 'municipality' );
	$region = trim( $part( 'state', 'province', 'region' ) . ' ' . $part( 'postcode' ) );

	return implode( ', ', array_filter( array( $street, $town, $region ), 'strlen' ) );
}

/**
 * Turn one Nominatim result into a name, a short address, and coordinates.
 *
 * @param array $item One result from Nominatim's jsonv2 format.
 * @return array{name: string, address: string, lat: float, lng: float}|null Null without usable coordinates.
 */
function tufte_places_search_result( array $item ): ?array {
	$pair = tufte_places_coordinate_pair( (string) ( $item['lat'] ?? '' ), (string) ( $item['lon'] ?? '' ) );
	if ( null === $pair ) {
		return null;
	}

	$display = isset( $item['display_name'] ) && is_string( $item['display_name'] ) ? sanitize_text_field( $item['display_name'] ) : '';
	$name    = isset( $item['name'] ) && is_string( $item['name'] ) ? sanitize_text_field( $item['name'] ) : '';
	if ( '' === $name ) {
		$name = trim( explode( ',', $display )[0] );
	}

	$address = tufte_places_search_short_address( isset( $item['address'] ) && is_array( $item['address'] ) ? $item['address'] : array() );

	return array(
		'name'    => $name,
		'address' => '' === $address ? $display : sanitize_text_field( $address ),
		'lat'     => $pair[0],
		'lng'     => $pair[1],
	);
}

/**
 * Search Nominatim for places.
 *
 * @param string $query Search text, at least two characters.
 * @return array[]|WP_Error Up to five results from tufte_places_search_result(), or an error.
 */
function tufte_places_search( string $query ) {
	$query = trim( preg_replace( '/\s+/', ' ', $query ) ?? '' );
	if ( mb_strlen( $query ) < 2 ) {
		return new WP_Error( 'tufte_places_search_short', __( 'Type at least two letters to search.', 'tufte-places' ), array( 'status' => 400 ) );
	}

	$key    = tufte_places_search_cache_key( $query );
	$cached = get_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	// One request a second for the whole site, per Nominatim's usage policy.
	$last = (float) get_option( 'tufte_places_search_last_request', 0 );
	$now  = microtime( true );
	if ( $now - $last < 1.0 ) {
		return new WP_Error( 'tufte_places_search_busy', __( 'OpenStreetMap takes one search a second. Try again in a moment.', 'tufte-places' ), array( 'status' => 429 ) );
	}
	update_option( 'tufte_places_search_last_request', $now, false );

	$locale = str_replace( '_', '-', determine_locale() );
	$url    = add_query_arg(
		array(
			'q'               => rawurlencode( $query ),
			'format'          => 'jsonv2',
			'addressdetails'  => '1',
			'limit'           => '5',
			'accept-language' => rawurlencode( $locale ),
		),
		TUFTE_PLACES_SEARCH_URL
	);

	$response = wp_safe_remote_get(
		$url,
		array(
			'timeout'    => 5,
			'user-agent' => 'Tufte Places/' . TUFTE_PLACES_VERSION . ' (WordPress plugin)',
		)
	);
	$body     = is_wp_error( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true );
	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) || ! is_array( $body ) ) {
		return new WP_Error( 'tufte_places_search_failed', __( 'OpenStreetMap didn\'t answer. Try again, or paste a Google Maps link instead.', 'tufte-places' ), array( 'status' => 502 ) );
	}

	$results = array();
	foreach ( $body as $item ) {
		$result = is_array( $item ) ? tufte_places_search_result( $item ) : null;
		if ( null !== $result ) {
			$results[] = $result;
		}
	}

	set_transient( $key, $results, TUFTE_PLACES_SEARCH_CACHE_SECONDS );
	return $results;
}

/**
 * Register the search route: GET /tufte-places/v1/search?q=…
 */
function tufte_places_register_search_route(): void {
	register_rest_route(
		'tufte-places/v1',
		'/search',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => static function ( WP_REST_Request $request ) {
				$results = tufte_places_search( (string) $request['q'] );
				return is_wp_error( $results ) ? $results : rest_ensure_response( $results );
			},
			'permission_callback' => static function () {
				return current_user_can( 'manage_categories' );
			},
			'args'                => array(
				'q' => array(
					'description'       => __( 'A place name or address.', 'tufte-places' ),
					'type'              => 'string',
					'required'          => true,
					'minLength'         => 1,
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'tufte_places_register_search_route' );

/**
 * Print the search field, the first of the exact-only fields.
 *
 * @param bool $as_rows True for table rows (edit screen), false for divs (add screen).
 */
function tufte_places_print_search_field( bool $as_rows ): void {
	$label = __( 'Find the place', 'tufte-places' );
	if ( $as_rows ) {
		printf( '<tr class="form-field tufte-places-exact-field tufte-places-search-field"><th scope="row"><label for="tufte_places_search">%s</label></th><td>', esc_html( $label ) );
	} else {
		printf( '<div class="form-field tufte-places-exact-field tufte-places-search-field"><label for="tufte_places_search">%s</label>', esc_html( $label ) );
	}
	?>
	<div class="tufte-places-search-box">
		<input type="search" id="tufte_places_search" autocomplete="off" aria-describedby="tufte_places_search_help" />
		<button type="button" class="button" id="tufte_places_search_button"><?php esc_html_e( 'Search', 'tufte-places' ); ?></button>
	</div>
	<p class="tufte-places-search-status" id="tufte_places_search_status" aria-live="polite"></p>
	<ul class="tufte-places-search-results" id="tufte_places_search_results" hidden></ul>
	<p class="description" id="tufte_places_search_help">
		<?php esc_html_e( 'Search by name or address, then pick a result to fill in the address and coordinates, and the name if it\'s empty.', 'tufte-places' ); ?>
		<?php
		printf(
			/* translators: %s: "OpenStreetMap contributors", linked to the copyright page. */
			esc_html__( 'Results from %s.', 'tufte-places' ),
			'<a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">' . esc_html__( '© OpenStreetMap contributors', 'tufte-places' ) . '</a>'
		);
		?>
	</p>
	<?php
	echo $as_rows ? '</td></tr>' : '</div>';
}

/**
 * Enqueue the search script on the Places and Edit Place screens.
 *
 * @param string      $hook_suffix Admin page.
 * @param string|null $taxonomy    Taxonomy on screen; read from the current screen when null.
 */
function tufte_places_enqueue_search_script( string $hook_suffix, ?string $taxonomy = null ): void {
	if ( null === $taxonomy ) {
		$screen   = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$taxonomy = $screen ? (string) $screen->taxonomy : '';
	}
	if ( 'place' !== $taxonomy || ! in_array( $hook_suffix, array( 'edit-tags.php', 'term.php' ), true ) ) {
		return;
	}
	wp_enqueue_script(
		'tufte-places-search',
		plugins_url( 'assets/js/place-search.js', TUFTE_PLACES_PLUGIN_FILE ),
		array( 'wp-api-fetch', 'wp-i18n' ),
		TUFTE_PLACES_VERSION,
		true
	);
	wp_set_script_translations( 'tufte-places-search', 'tufte-places' );
	wp_enqueue_style(
		'tufte-places-search',
		plugins_url( 'assets/css/place-search.css', TUFTE_PLACES_PLUGIN_FILE ),
		array(),
		TUFTE_PLACES_VERSION
	);
}
add_action(
	'admin_enqueue_scripts',
	static function ( $hook_suffix ): void {
		tufte_places_enqueue_search_script( (string) $hook_suffix );
	}
);
