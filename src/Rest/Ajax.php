<?php
/**
 * REST API Ajax Handler
 *
 * Handles custom AJAX search/hydrate requests for conditions.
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
use Throwable;
use WP_Error;
use WP_REST_Request;

/**
 * Handles AJAX requests for custom condition types.
 *
 * @since 1.0.0
 */
final class Ajax {

	/**
	 * Handle search/hydrate request.
	 *
	 * @param WP_REST_Request $request The request object.
	 *
	 * @return array|WP_Error
	 * @since 1.0.0
	 */
	public static function handle( WP_REST_Request $request ) {
		$include = $request->get_param( 'include' );

		return self::find(
			(string) $request->get_param( 'set_id' ),
			(string) $request->get_param( 'condition_id' ),
			// A string even when none was sent: the picker opens with an
			// empty search, and a callback typed `string $search` met a null
			// before.
			(string) $request->get_param( 'search' ),
			empty( $include ) ? null : wp_parse_list( $include )
		);
	}

	/**
	 * What a condition's own search finds: an ajax picker's choices, or the
	 * picks of a number over a scope, as value and label.
	 *
	 * @param string     $set_id       The condition set.
	 * @param string     $condition_id The condition.
	 * @param string     $search       What to look for.
	 * @param array|null $ids          Values to look up instead.
	 *
	 * @return array<int, array{value: mixed, label: mixed}>|WP_Error
	 * @since 1.0.0
	 */
	public static function find( string $set_id, string $condition_id, string $search = '', ?array $ids = null ): array|WP_Error {
		// Get the condition configuration
		$conditions = Registry::get_conditions_raw( $set_id );

		if ( ! isset( $conditions[ $condition_id ] ) ) {
			return new WP_Error(
				'invalid_condition',
				__( 'Invalid condition ID.', 'sugarcommerce' ),
				[ 'status' => 400 ]
			);
		}

		$condition = $conditions[ $condition_id ];

		// Ensure it searches: an ajax picker, or the picks of a number over
		// a scope, with a callback.
		if ( ! in_array( $condition['type'] ?? '', [ 'ajax', 'scoped_number' ], true ) || ! isset( $condition['ajax'] ) ) {
			return new WP_Error(
				'invalid_ajax_type',
				__( 'Condition is not an AJAX type.', 'sugarcommerce' ),
				[ 'status' => 400 ]
			);
		}

		$callback = $condition['ajax'];

		if ( ! is_callable( $callback ) ) {
			return new WP_Error(
				'invalid_callback',
				__( 'Invalid AJAX callback.', 'sugarcommerce' ),
				[ 'status' => 500 ]
			);
		}

		// Call the callback
		try {
			$results = call_user_func( $callback, $search, $ids );

			// Ensure results are in the correct format
			if ( ! is_array( $results ) ) {
				return [];
			}

			// Each as value and label, in a list, so it reaches the picker as
			// a JSON array. A `value => label` answer keeps its keys as the
			// values; a plain list of strings is each its own value. Keys
			// used to be dropped and kept at once: `[ 7 => 'Seven' ]` came
			// out as an object whose one choice had the value "Seven".
			$is_list = array_is_list( $results );
			$options = [];

			foreach ( $results as $key => $item ) {
				$options[] = is_array( $item ) && isset( $item['value'] )
					? [
						'value' => $item['value'],
						'label' => $item['label'] ?? $item['value'],
					]
					: [
						'value' => $is_list ? $item : $key,
						'label' => (string) $item,
					];
			}

			return $options;

		} catch ( Throwable $e ) {
			// Throwable, so a TypeError in the callback is an error response
			// rather than a blank 500. The message stays on the server unless
			// the site is debugging: it is whatever the callback's exception
			// said, which can be a query or a path.
			return new WP_Error(
				'callback_error',
				defined( 'WP_DEBUG' ) && WP_DEBUG
					? $e->getMessage()
					: __( 'The search could not be completed.', 'sugarcommerce' ),
				[ 'status' => 500 ]
			);
		}
	}
}
