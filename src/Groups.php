<?php
/**
 * Rule Groups
 *
 * Reading a rule's saved groups by which conditions they use.
 *
 * @package     SugarCommerce\Conditions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Conditions;

/**
 * Splits groups by condition.
 *
 * A rule often mixes two questions: what it is about (this product, that
 * category) and who it is about (this country, that role). A caller that has
 * to answer them separately -- "does this rule cover the product at all?"
 * before "does the buyer pass?" -- splits each group's rules on the
 * condition ids of the first question, and judges each half with
 * {@see Matcher::judge()}.
 *
 * @since 1.0.0
 */
final class Groups {

	/**
	 * Split each group's rules into those using the given conditions and the rest.
	 *
	 * The groups keep their order and their OR between them: entry n is
	 * group n, as `in` (its rules on one of `$condition_ids`) and `out`
	 * (every other rule), each keeping the rules' own order. A group that is
	 * not an array, or has no rules, comes back with both halves empty.
	 *
	 * @param array    $groups        Groups of rules, as the editor saves them.
	 * @param string[] $condition_ids The condition ids to split on.
	 *
	 * @return array<int, array{in: array, out: array}>
	 * @since 1.0.0
	 */
	public static function split( array $groups, array $condition_ids ): array {
		$ids   = array_flip( array_map( 'strval', $condition_ids ) );
		$split = [];

		foreach ( array_values( $groups ) as $group ) {
			$halves = [
				'in'  => [],
				'out' => [],
			];

			$rules = is_array( $group ) && is_array( $group['rules'] ?? null ) ? $group['rules'] : [];

			foreach ( $rules as $rule ) {
				if ( ! is_array( $rule ) ) {
					continue;
				}

				$condition = (string) ( $rule['condition'] ?? '' );

				$halves[ isset( $ids[ $condition ] ) ? 'in' : 'out' ][] = $rule;
			}

			$split[] = $halves;
		}

		return $split;
	}

	/**
	 * The condition ids a set of groups uses, each once.
	 *
	 * @param array $groups Groups of rules.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	public static function condition_ids( array $groups ): array {
		$ids = [];

		foreach ( $groups as $group ) {
			foreach ( ( is_array( $group ) && is_array( $group['rules'] ?? null ) ) ? $group['rules'] : [] as $rule ) {
				if ( is_array( $rule ) && '' !== (string) ( $rule['condition'] ?? '' ) ) {
					$ids[ (string) $rule['condition'] ] = true;
				}
			}
		}

		return array_keys( $ids );
	}
}
