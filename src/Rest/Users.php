<?php
/**
 * REST Users Endpoint
 *
 * Handles searching and retrieving users via REST API.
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
use WP_User;

/**
 * REST endpoint for searching users.
 *
 * @since 1.0.0
 */
final class Users {

	/**
	 * Search users.
	 *
	 * @param WP_REST_Request $request The request object.
	 *
	 * @return WP_REST_Response|WP_Error
	 * @since 1.0.0
	 */
	public static function search( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$include = $request->get_param( 'include' );
		$found   = self::find(
			(string) $request->get_param( 'role' ),
			(string) $request->get_param( 'search' ),
			empty( $include ) ? null : wp_parse_list( $include )
		);

		return $found instanceof WP_Error ? $found : new WP_REST_Response( $found, 200 );
	}

	/**
	 * Users the pickers may search: those matching a search, the ones asked
	 * for by id, or the newest few.
	 *
	 * @param string     $role    Roles to keep to, separated by commas; every role the pickers may search when empty.
	 * @param string     $search  What to look for.
	 * @param array|null $wanted Ids to look up instead.
	 *
	 * @return array<int, array{value: string, label: string}>|WP_Error
	 * @since 1.0.0
	 */
	public static function find( string $role = '', string $search = '', ?array $wanted = null ): array|WP_Error {
		// Build query args
		$args = [
			'number'  => 20,
			'orderby' => 'display_name',
			'order'   => 'ASC',
		];

		// Filter by role if specified and allowed
		if ( ! empty( $role ) ) {
			$roles = wp_parse_list( $role );

			// Validate roles are allowed
			foreach ( $roles as $r ) {
				if ( ! Registry::is_role_allowed( $r ) ) {
					return new WP_Error(
						'forbidden',
						/* translators: %s: role slug the request asked for. */
						sprintf( __( 'Role "%s" not allowed.', 'sugarcommerce' ), $r ),
						[ 'status' => 403 ]
					);
				}
			}

			$args['role__in'] = $roles;
		} elseif ( [] !== Registry::allowed_roles() ) {
			// No role asked for is every role the pickers may search, not
			// every account: without this, leaving the role out searched
			// administrators on a picker limited to customers.
			$args['role__in'] = Registry::allowed_roles();
		}

		// Search mode
		if ( ! empty( $search ) ) {
			$args['search']         = '*' . $search . '*';
			// Email addresses only for someone who may list users, as core's
			// users route: anyone else searching `@example.com` would learn
			// whose addresses are on the site.
			$args['search_columns'] = current_user_can( 'list_users' )
				? [ 'user_login', 'user_email', 'display_name' ]
				: [ 'user_login', 'display_name' ];
		} elseif ( ! empty( $wanted ) ) {
			// Lookup mode: resolve specific IDs back to labels.
			$args['include'] = wp_parse_id_list( $wanted );
			$args['number']  = count( $args['include'] );
			$args['orderby'] = 'include';
		} else {
			// Default: return recent users
			$args['number']  = 10;
			$args['orderby'] = 'registered';
			$args['order']   = 'DESC';
		}

		$users = get_users( $args );

		$results = [];
		foreach ( $users as $user ) {
			$results[] = [
				'value' => (string) $user->ID,
				'label' => $user->display_name,
			];
		}

		return $results;
	}
}
