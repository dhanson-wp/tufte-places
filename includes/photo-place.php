<?php
/**
 * Tag photos with a place from the block editor.
 *
 * The Place panel on image and gallery blocks finds a place among the site's
 * own places or on OpenStreetMap, then sends the pick here. This route checks
 * that the user can edit every photo, reuses a place with the same name or
 * creates an exact one from the OpenStreetMap result, and adds it to each
 * photo. It only adds; a place comes off a photo only through DELETE. An
 * existing place's details are never changed from here, so a general place
 * picked by name stays without an address or coordinates.
 *
 * @package Tufte_Places
 * @since 0.5.0
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Find a place by name, ignoring case.
 *
 * @param string $name Place name.
 * @return int Term ID, or 0 when there's no place with that name.
 */
function tufte_places_find_place_by_name( string $name ): int {
	$name = trim( $name );
	if ( '' === $name ) {
		return 0;
	}
	// Core stores &, <, and > encoded in term names, so look for that form too.
	$encoded = str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), wp_specialchars_decode( $name, ENT_QUOTES ) );
	$terms   = array();
	foreach ( array_unique( array( $name, $encoded ) ) as $like ) {
		$found = get_terms(
			array(
				'taxonomy'   => 'place',
				'hide_empty' => false,
				'name__like' => $like,
				'orderby'    => 'term_id',
				'order'      => 'ASC',
			)
		);
		if ( is_array( $found ) ) {
			$terms = array_merge( $terms, $found );
		}
	}
	usort(
		$terms,
		static function ( $a, $b ): int {
			return $a->term_id <=> $b->term_id;
		}
	);
	$wanted = mb_strtolower( wp_specialchars_decode( $name, ENT_QUOTES ) );
	foreach ( $terms as $term ) {
		if ( mb_strtolower( wp_specialchars_decode( $term->name, ENT_QUOTES ) ) === $wanted ) {
			return (int) $term->term_id;
		}
	}
	return 0;
}

/**
 * The place for an OpenStreetMap result: the one with the same name, or a new
 * exact place with the result's address and coordinates.
 *
 * @param array $result Name, address, lat, and lng, as the search route returns them.
 * @return int|WP_Error Term ID, or an error.
 */
function tufte_places_place_from_result( array $result ) {
	$name = isset( $result['name'] ) && is_scalar( $result['name'] ) ? sanitize_text_field( (string) $result['name'] ) : '';
	if ( '' === $name ) {
		return new WP_Error( 'tufte_places_photo_place_name', __( 'That result has no name to use.', 'tufte-places' ), array( 'status' => 400 ) );
	}
	$pair = tufte_places_coordinate_pair( (string) ( $result['lat'] ?? '' ), (string) ( $result['lng'] ?? '' ) );
	if ( null === $pair ) {
		return new WP_Error( 'tufte_places_photo_place_coordinates', __( 'That result has no usable coordinates.', 'tufte-places' ), array( 'status' => 400 ) );
	}

	$existing = tufte_places_find_place_by_name( $name );
	if ( $existing > 0 ) {
		return $existing;
	}

	if ( ! current_user_can( 'manage_categories' ) ) {
		return new WP_Error( 'tufte_places_photo_place_create', __( 'You can tag photos with places you already have, but only an editor can add a new place.', 'tufte-places' ), array( 'status' => 403 ) );
	}

	$inserted = wp_insert_term( $name, 'place' );
	if ( is_wp_error( $inserted ) && 'term_exists' === $inserted->get_error_code() && is_numeric( $inserted->get_error_data() ) ) {
		return (int) $inserted->get_error_data();
	}
	if ( is_wp_error( $inserted ) ) {
		$inserted->add_data( array( 'status' => 500 ) );
		return $inserted;
	}
	$term_id = (int) $inserted['term_id'];
	update_term_meta( $term_id, 'precision', 'exact' );
	$address = isset( $result['address'] ) && is_scalar( $result['address'] ) ? sanitize_text_field( (string) $result['address'] ) : '';
	if ( '' !== $address ) {
		update_term_meta( $term_id, 'address', $address );
	}
	update_term_meta( $term_id, 'lat', $pair[0] );
	update_term_meta( $term_id, 'lng', $pair[1] );

	return $term_id;
}

/**
 * Add a place to photos, or take it off, and list each photo's places after.
 *
 * @param int[] $attachment_ids Attachment IDs.
 * @param int   $term_id        Place term ID.
 * @param bool  $remove         True to take the place off instead.
 * @return array<int, array<int, array{id: int, name: string, precision: string}>> Places by attachment ID.
 */
function tufte_places_tag_photos( array $attachment_ids, int $term_id, bool $remove = false ): array {
	$places = array();
	foreach ( $attachment_ids as $id ) {
		$id = (int) $id;
		if ( $remove ) {
			wp_remove_object_terms( $id, $term_id, 'place' );
			// Removing fires no set_object_terms, so resync the posts here.
			tufte_places_resync_for_attachment( $id, array(), array(), 'place' );
		} else {
			wp_set_object_terms( $id, $term_id, 'place', true );
		}
		$terms         = wp_get_object_terms( $id, 'place' );
		$places[ $id ] = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$places[ $id ][] = array(
				'id'        => (int) $term->term_id,
				'name'      => wp_specialchars_decode( $term->name, ENT_QUOTES ),
				'precision' => tufte_places_sanitize_precision( get_term_meta( (int) $term->term_id, 'precision', true ) ),
			);
		}
	}
	return $places;
}

/**
 * Whether the user may change the places on every photo in the request.
 *
 * @param WP_REST_Request $request Request.
 * @return bool|WP_Error
 */
function tufte_places_photo_place_permission( WP_REST_Request $request ) {
	$taxonomy = get_taxonomy( 'place' );
	if ( ! $taxonomy || ! current_user_can( $taxonomy->cap->assign_terms ) ) {
		return false;
	}
	foreach ( (array) $request['attachments'] as $id ) {
		if ( ! current_user_can( 'edit_post', (int) $id ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You can\'t change the places on one of these photos.', 'tufte-places' ), array( 'status' => rest_authorization_required_code() ) );
		}
	}
	return true;
}

/**
 * Handle POST and DELETE on /tufte-places/v1/photo-place.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function tufte_places_photo_place_handler( WP_REST_Request $request ) {
	$ids = array_values( array_unique( array_map( 'intval', (array) $request['attachments'] ) ) );
	foreach ( $ids as $id ) {
		if ( 'attachment' !== get_post_type( $id ) ) {
			return new WP_Error( 'tufte_places_photo_place_not_photo', __( 'One of these isn\'t a photo in the media library.', 'tufte-places' ), array( 'status' => 400 ) );
		}
	}

	$remove     = 'DELETE' === $request->get_method();
	$has_place  = null !== $request['place'];
	$has_result = null !== $request['result'];
	if ( $remove ? ! $has_place : $has_place === $has_result ) {
		return new WP_Error( 'tufte_places_photo_place_pick', __( 'Pick one place.', 'tufte-places' ), array( 'status' => 400 ) );
	}

	if ( $has_place ) {
		$term = get_term( (int) $request['place'], 'place' );
		if ( ! ( $term instanceof WP_Term ) ) {
			return new WP_Error( 'tufte_places_photo_place_unknown', __( 'That place doesn\'t exist anymore.', 'tufte-places' ), array( 'status' => 400 ) );
		}
		$term_id = (int) $term->term_id;
	} else {
		$term_id = tufte_places_place_from_result( (array) $request['result'] );
		if ( is_wp_error( $term_id ) ) {
			return $term_id;
		}
	}

	return rest_ensure_response(
		array(
			'place'       => tufte_places_get_place( $term_id ),
			'attachments' => tufte_places_tag_photos( $ids, $term_id, $remove ),
		)
	);
}

/**
 * Register the route: POST and DELETE /tufte-places/v1/photo-place.
 */
function tufte_places_register_photo_place_route(): void {
	$attachments = array(
		'description' => __( 'Attachment IDs of the photos.', 'tufte-places' ),
		'type'        => 'array',
		'items'       => array( 'type' => 'integer' ),
		'minItems'    => 1,
		'maxItems'    => 100,
		'required'    => true,
	);
	$place       = array(
		'description' => __( 'An existing place term ID.', 'tufte-places' ),
		'type'        => 'integer',
	);

	register_rest_route(
		'tufte-places/v1',
		'/photo-place',
		array(
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => 'tufte_places_photo_place_handler',
				'permission_callback' => 'tufte_places_photo_place_permission',
				'args'                => array(
					'attachments' => $attachments,
					'place'       => $place,
					'result'      => array(
						'description' => __( 'An OpenStreetMap result from the search route: name, address, lat, and lng.', 'tufte-places' ),
						'type'        => 'object',
					),
				),
			),
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => 'tufte_places_photo_place_handler',
				'permission_callback' => 'tufte_places_photo_place_permission',
				'args'                => array(
					'attachments' => $attachments,
					'place'       => $place,
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'tufte_places_register_photo_place_route' );
