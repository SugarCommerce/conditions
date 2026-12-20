<?php
/**
 * REST Terms Endpoint
 *
 * Handles searching and retrieving terms via REST API.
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
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST endpoint for searching terms.
 *
 * @since 1.0.0
 */
final class Terms {

	/**
	 * Search terms.
	 *
	 * @param WP_REST_Request $request The request object.
	 *
	 * @return WP_REST_Response|WP_Error
	 * @since 1.0.0
	 */
	public static function search( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$include = $request->get_param( 'include' );
		$found   = self::find(
			(string) $request->get_param( 'taxonomy' ),
			(string) $request->get_param( 'search' ),
			empty( $include ) ? null : wp_parse_list( $include )
		);

		return $found instanceof WP_Error ? $found : new WP_REST_Response( $found, 200 );
	}

	/**
	 * Terms of a taxonomy the pickers may search: those matching a search,
	 * the ones asked for by id, or the first few.
	 *
	 * @param string          $taxonomy The taxonomy.
	 * @param string          $search   What to look for.
	 * @param array|null      $wanted  Ids to look up instead.
	 *
	 * @return array<int, array{value: string, label: string}>|WP_Error
	 * @since 1.0.0
	 */
	public static function find( string $taxonomy, string $search = '', ?array $wanted = null ): array|WP_Error {
		// Validate taxonomy is allowed
		if ( ! Registry::is_taxonomy_allowed( $taxonomy ) ) {
			return new WP_Error(
				'forbidden',
				__( 'Taxonomy not allowed.', 'sugarcommerce' ),
				[ 'status' => 403 ]
			);
		}

		// Validate taxonomy exists
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return new WP_Error(
				'not_found',
				__( 'Taxonomy not found.', 'sugarcommerce' ),
				[ 'status' => 404 ]
			);
		}

		// Build query args
		$args = [
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'number'     => 20,
			'orderby'    => 'name',
			'order'      => 'ASC',
		];

		// Search mode
		if ( ! empty( $search ) ) {
			$args['search'] = $search;
		} elseif ( ! empty( $wanted ) ) {
			// Lookup mode: resolve specific IDs back to labels.
			$args['include'] = wp_parse_id_list( $wanted );
			$args['number']  = 0; // No limit when looking up specific IDs
			$args['orderby'] = 'include';
		} else {
			// Default: return some terms
			$args['number'] = 10;
		}

		$terms = get_terms( $args );

		if ( is_wp_error( $terms ) ) {
			return new WP_Error(
				'query_error',
				$terms->get_error_message(),
				[ 'status' => 500 ]
			);
		}

		$results = [];
		foreach ( $terms as $term ) {
			$results[] = [
				'value' => (string) $term->term_id,
				'label' => self::get_term_label( $term ),
			];
		}

		return $results;
	}

	/**
	 * Get a label for a term.
	 *
	 * @param \WP_Term $term The term object.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function get_term_label( \WP_Term $term ): string {
		$label = $term->name;

		// Add hierarchy indicator if term has parent
		if ( $term->parent ) {
			$ancestors = get_ancestors( $term->term_id, $term->taxonomy );
			$depth     = count( $ancestors );
			$label     = str_repeat( '— ', $depth ) . $label;
		}

		// Add count if available
		if ( $term->count > 0 ) {
			$label .= ' (' . $term->count . ')';
		}

		return $label;
	}
}
