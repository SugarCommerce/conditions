<?php
/**
 * REST Posts Endpoint
 *
 * Handles searching and retrieving posts via REST API.
 *
 * @package     SugarCommerce\Conditions\Rest
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Conditions\Rest;

use SugarCommerce\Conditions\Registry;
use WP_Error;
use WP_Query;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST endpoint for searching posts.
 *
 * @since 1.0.0
 */
final class Posts {

	/**
	 * Search posts.
	 *
	 * @param WP_REST_Request $request The request object.
	 *
	 * @return WP_REST_Response|WP_Error
	 * @since 1.0.0
	 */
	public static function search( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$post_type = $request->get_param( 'post_type' );
		$search    = $request->get_param( 'search' );
		$include   = $request->get_param( 'include' );

		// Validate post type is allowed
		if ( ! Registry::is_post_type_allowed( $post_type ) ) {
			return new WP_Error(
				'forbidden',
				__( 'Post type not allowed.', 'sugarcommerce' ),
				[ 'status' => 403 ]
			);
		}

		// Build query args
		$args = [
			'post_type'      => $post_type,
			'post_status'    => 'publish',
			'posts_per_page' => 20,
			'orderby'        => 'title',
			'order'          => 'ASC',
		];

		// Search mode
		if ( ! empty( $search ) ) {
			$args['s'] = $search;
		} elseif ( ! empty( $include ) ) {
			// Lookup mode: resolve specific IDs back to labels.
			$args['post__in']       = wp_parse_id_list( $include );
			$args['posts_per_page'] = count( $args['post__in'] );
			$args['orderby']        = 'post__in';
		} else {
			// Default: return recent items
			$args['posts_per_page'] = 10;
			$args['orderby']        = 'date';
			$args['order']          = 'DESC';
		}

		$query = new WP_Query( $args );

		$results = [];
		foreach ( $query->posts as $post ) {
			$results[] = [
				'value' => (string) $post->ID,
				'label' => $post->post_title,
			];
		}

		return new WP_REST_Response( $results, 200 );
	}
}
