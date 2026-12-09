<?php
/**
 * Labels
 *
 * The titles of the posts, terms and users a saved rule holds.
 *
 * @package     SugarCommerce\Conditions\Admin
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Conditions\Admin;

/**
 * A searched value field stores ids. Drawn from those alone, a saved rule
 * reads "6045" until something asks what 6045 is. The editor asks here
 * first, for every rule at once: one query for the posts, one for the terms
 * and one for the users, whatever the number of rules, and the builder
 * draws each saved value with its title.
 *
 * Drafts and private posts are named too -- a rule may well point at a
 * product not yet published -- and an id nothing answers for (a post
 * since deleted) is left out, so it shows as the id it is and is saved as
 * it was.
 *
 * @since 1.0.0
 */
final class Labels {

	/**
	 * The condition types whose values are ids, and what they are ids of.
	 *
	 * @since 1.0.0
	 */
	private const array TYPES = [ 'post', 'term', 'user' ];

	/**
	 * The titles of the ids the groups hold.
	 *
	 * @param array                $groups     The groups, as the editor saves them.
	 * @param array<string, array> $conditions The set's conditions, by id.
	 *
	 * @return array{post: array<int, string>, term: array<int, string>, user: array<int, string>}
	 *         Id => title, by the kind of thing the id is.
	 * @since 1.0.0
	 */
	public static function for_groups( array $groups, array $conditions ): array {
		$wanted = self::wanted( $groups, $conditions );

		return [
			'post' => self::posts( $wanted['post']['ids'], $wanted['post']['within'] ),
			'term' => self::terms( $wanted['term']['ids'], $wanted['term']['within'] ),
			'user' => self::users( $wanted['user']['ids'] ),
		];
	}

	/**
	 * The ids each kind needs labelling, and the post types or taxonomies
	 * they are from.
	 *
	 * @param array                $groups     The groups.
	 * @param array<string, array> $conditions The conditions.
	 *
	 * @return array<string, array{ids: int[], within: string[]}>
	 * @since 1.0.0
	 */
	private static function wanted( array $groups, array $conditions ): array {
		$wanted = array_fill_keys(
			self::TYPES,
			[
				'ids'    => [],
				'within' => [],
			]
		);

		foreach ( $groups as $group ) {
			foreach ( (array) ( $group['rules'] ?? [] ) as $rule ) {
				$condition = $conditions[ (string) ( $rule['condition'] ?? '' ) ] ?? null;
				$type      = (string) ( $condition['type'] ?? '' );

				if ( ! in_array( $type, self::TYPES, true ) ) {
					continue;
				}

				$value = $rule['value'] ?? [];

				foreach ( is_array( $value ) ? $value : [ $value ] as $id ) {
					if ( is_numeric( $id ) && (int) $id > 0 ) {
						$wanted[ $type ]['ids'][] = (int) $id;
					}
				}

				$within = match ( $type ) {
					'post'  => $condition['post_type'] ?? 'post',
					'term'  => $condition['taxonomy'] ?? 'category',
					default => [],
				};

				foreach ( (array) $within as $name ) {
					$wanted[ $type ]['within'][] = (string) $name;
				}
			}
		}

		foreach ( $wanted as $type => $kind ) {
			$wanted[ $type ] = [
				'ids'    => array_values( array_unique( $kind['ids'] ) ),
				'within' => array_values( array_unique( $kind['within'] ) ),
			];
		}

		return $wanted;
	}

	/**
	 * Post titles, in one query.
	 *
	 * @param int[]    $ids        The posts.
	 * @param string[] $post_types The post types they are from.
	 *
	 * @return array<int, string>
	 * @since 1.0.0
	 */
	private static function posts( array $ids, array $post_types ): array {
		if ( [] === $ids ) {
			return [];
		}

		$posts = get_posts(
			[
				'post_type'              => $post_types,
				'post__in'               => $ids,
				'post_status'            => 'any',
				'posts_per_page'         => count( $ids ),
				'orderby'                => 'post__in',
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			]
		);

		$labels = [];

		foreach ( $posts as $post ) {
			$labels[ (int) $post->ID ] = '' !== $post->post_title ? $post->post_title : '#' . $post->ID;
		}

		return $labels;
	}

	/**
	 * Term names, in one query.
	 *
	 * @param int[]    $ids        The terms.
	 * @param string[] $taxonomies The taxonomies they are from.
	 *
	 * @return array<int, string>
	 * @since 1.0.0
	 */
	private static function terms( array $ids, array $taxonomies ): array {
		if ( [] === $ids ) {
			return [];
		}

		$terms = get_terms(
			[
				'taxonomy'               => $taxonomies,
				'include'                => $ids,
				'hide_empty'             => false,
				'update_term_meta_cache' => false,
			]
		);

		$labels = [];

		foreach ( is_array( $terms ) ? $terms : [] as $term ) {
			$labels[ (int) $term->term_id ] = (string) $term->name;
		}

		return $labels;
	}

	/**
	 * User display names, in one query.
	 *
	 * @param int[] $ids The users.
	 *
	 * @return array<int, string>
	 * @since 1.0.0
	 */
	private static function users( array $ids ): array {
		if ( [] === $ids ) {
			return [];
		}

		$users = get_users(
			[
				'include' => $ids,
				'fields'  => [ 'ID', 'display_name' ],
			]
		);

		$labels = [];

		foreach ( $users as $user ) {
			$labels[ (int) $user->ID ] = (string) $user->display_name;
		}

		return $labels;
	}
}
