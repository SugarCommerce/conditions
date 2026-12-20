<?php
/**
 * Conditions Sanitizer
 *
 * Sanitizes condition data before saving.
 *
 * @package     SugarCommerce\Conditions\Admin
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Conditions\Admin;

use WP_Error;

/**
 * Handles sanitization of condition data.
 *
 * @since 1.0.0
 */
final class Sanitizer {

	/**
	 * Condition configurations for type-aware sanitization.
	 *
	 * @var array
	 */
	private static array $conditions = [];

	/**
	 * Sanitize conditions data, or refuse it.
	 *
	 * A rule the editor never finished -- no condition chosen and no
	 * comparison -- is left out, and so is a group of nothing but those.
	 * Anything else that cannot be kept is refused, never dropped: a
	 * condition that is not offered, a comparison it does not have, a value
	 * that is missing or not a value. Dropping one used to shrink its group,
	 * and a group shrunk to nothing left the rule with no conditions -- one
	 * that then applied to every sale.
	 *
	 * @param array|mixed $conditions        Raw conditions data.
	 * @param array       $condition_configs Optional condition configurations for type-aware sanitization.
	 *                                       When given, a condition not among them is refused.
	 *
	 * @return array|WP_Error The groups, or why they cannot be saved (code `conditions_invalid`,
	 *                        data: `status`, `group`, `condition`, `reason`).
	 * @since 1.0.0
	 */
	public static function sanitize_conditions( mixed $conditions, array $condition_configs = [] ): array|WP_Error {
		if ( ! is_array( $conditions ) ) {
			return [];
		}

		self::$conditions = $condition_configs;
		$sanitized        = [];
		$number           = 0;

		foreach ( $conditions as $group_id => $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}

			++$number;

			// PHP stores an all-digit key as an int, and under strict types
			// that was a TypeError on save -- a white screen and nothing
			// saved -- for any id the editor happened to build from digits.
			$sanitized_group = self::sanitize_group( (string) $group_id, $group, $number );

			if ( $sanitized_group instanceof WP_Error ) {
				return $sanitized_group;
			}

			if ( ! empty( $sanitized_group['rules'] ) ) {
				$sanitized[] = $sanitized_group;
			}
		}

		return $sanitized;
	}

	/**
	 * Sanitize a condition group.
	 *
	 * @param string $group_id The group ID.
	 * @param array  $group    The group data.
	 * @param int    $number   The group's place, from one, for the refusal.
	 *
	 * @return array|WP_Error
	 * @since 1.0.0
	 */
	private static function sanitize_group( string $group_id, array $group, int $number ): array|WP_Error {
		$sanitized = [
			'id'    => sanitize_key( $group_id ),
			'match' => 'all', // AND logic within group
			'rules' => [],
		];

		$rules = $group['rules'] ?? [];

		if ( ! is_array( $rules ) ) {
			return $sanitized;
		}

		$seen_signatures = [];

		foreach ( $rules as $rule_id => $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}

			// A row nobody filled in: no condition, so the editor never
			// enabled its comparison either. It was never a rule.
			if ( self::is_blank( $rule ) ) {
				continue;
			}

			$sanitized_rule = self::sanitize_rule( (string) $rule_id, $rule );
			$refusal        = self::refusal( $rule, $sanitized_rule );

			if ( null !== $refusal ) {
				return self::refuse( $number, $sanitized_rule['condition'], $refusal[0], $refusal[1] );
			}

			// The same rule twice in one group is one rule: the group keeps it.
			$signature = self::get_rule_signature( $sanitized_rule );

			if ( in_array( $signature, $seen_signatures, true ) ) {
				continue;
			}

			$seen_signatures[]    = $signature;
			$sanitized['rules'][] = $sanitized_rule;
		}

		return $sanitized;
	}

	/**
	 * Whether a posted rule is an empty row: no condition and no comparison.
	 *
	 * @param array $rule The rule as posted.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private static function is_blank( array $rule ): bool {
		$condition = $rule['condition'] ?? '';
		$operator  = $rule['operator'] ?? '';

		return ( '' === $condition || null === $condition ) && ( '' === $operator || null === $operator );
	}

	/**
	 * Why a sanitized rule cannot be saved, or null when it can.
	 *
	 * @param array $raw  The rule as posted.
	 * @param array $rule The rule sanitized.
	 *
	 * @return array{0: string, 1: string}|null The reason's code and its words.
	 * @since 1.0.0
	 */
	private static function refusal( array $raw, array $rule ): ?array {
		$condition = $rule['condition'];
		$label     = self::label( $condition );

		if ( '' === $condition ) {
			return [ 'no_condition', __( 'A condition has a comparison but no condition chosen.', 'sugarcommerce' ) ];
		}

		if ( ! empty( self::$conditions ) && ! isset( self::$conditions[ $condition ] ) ) {
			/* translators: %s: a condition's id. */
			return [ 'unknown_condition', sprintf( __( 'There is no condition called "%s". It may belong to an add-on that is switched off.', 'sugarcommerce' ), $condition ) ];
		}

		if ( '' === $rule['operator'] ) {
			$given = $raw['operator'] ?? '';

			if ( '' === $given || null === $given ) {
				/* translators: %s: a condition's name. */
				return [ 'no_operator', sprintf( __( '"%s" has no comparison chosen.', 'sugarcommerce' ), $label ) ];
			}

			return [
				'unknown_operator',
				/* translators: 1: a condition's name, 2: the comparison given. */
				sprintf( __( '"%1$s" cannot be compared with "%2$s".', 'sugarcommerce' ), $label, is_scalar( $given ) ? (string) $given : gettype( $given ) ),
			];
		}

		// The emptiness operators ask about the observed value and carry
		// none of their own; a boolean condition needs none either.
		if ( in_array( $rule['operator'], [ 'empty', 'not_empty' ], true ) ) {
			return null;
		}

		$type = self::$conditions[ $condition ]['type'] ?? 'text';

		if ( ! TypeSanitizer::is_empty( $rule['value'], $type ) ) {
			return null;
		}

		if ( 'regex' === $rule['operator'] ) {
			/* translators: %s: a condition's name. */
			return [ 'invalid_pattern', sprintf( __( '"%s" needs a regular expression that works, such as /^vip@/i.', 'sugarcommerce' ), $label ) ];
		}

		/* translators: %s: a condition's name. */
		return [ 'invalid_value', sprintf( __( '"%s" needs a value it can compare.', 'sugarcommerce' ), $label ) ];
	}

	/**
	 * The refusal of a save.
	 *
	 * @param int    $group     The group's place, from one.
	 * @param string $condition The condition's id.
	 * @param string $reason    The reason's code.
	 * @param string $words     The reason in words.
	 *
	 * @return WP_Error
	 * @since 1.0.0
	 */
	private static function refuse( int $group, string $condition, string $reason, string $words ): WP_Error {
		return new WP_Error(
			'conditions_invalid',
			/* translators: 1: a group's number, 2: why one of its conditions cannot be saved. */
			sprintf( __( 'The conditions were not saved. Group %1$d: %2$s', 'sugarcommerce' ), $group, $words ),
			[
				'status'    => 400,
				'group'     => $group,
				'condition' => $condition,
				'reason'    => $reason,
			]
		);
	}

	/**
	 * A condition's name, or its id when it has none.
	 *
	 * @param string $condition The condition's id.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function label( string $condition ): string {
		$label = self::$conditions[ $condition ]['label'] ?? '';

		return is_string( $label ) && '' !== $label ? $label : $condition;
	}

	/**
	 * Generate a unique signature for a rule to detect duplicates.
	 *
	 * @param array $rule The sanitized rule.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function get_rule_signature( array $rule ): string {
		$condition = $rule['condition'] ?? '';
		$operator  = $rule['operator'] ?? '';
		$value     = $rule['value'] ?? '';

		return $condition . '|' . $operator . '|' . self::normalize_value_for_signature( $value );
	}

	/**
	 * Normalize a value for signature comparison.
	 *
	 * Arrays are sorted and deduped (order shouldn't matter for duplicates).
	 * Strings are kept case-sensitive (user may intentionally have different cases).
	 *
	 * @param mixed $value The value to normalize.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function normalize_value_for_signature( mixed $value ): string {
		if ( is_null( $value ) ) {
			return '';
		}

		// Handle number_unit and text_unit types. Without the second branch a
		// text_unit value fell through to the sorted-array case, where
		// { text: days, unit: hours } and { text: hours, unit: days } collide
		// and the second rule was dropped as a duplicate.
		// A number over a scope: the scope is part of the rule, in any order.
		if ( is_array( $value ) && isset( $value['scope'] ) && is_array( $value['scope'] ) ) {
			$scope = array_map( 'strval', $value['scope'] );
			sort( $scope );

			return ( $value['number'] ?? '' ) . ':' . ( $value['unit'] ?? '' ) . ':' . implode( ',', $scope );
		}

		if ( is_array( $value ) && isset( $value['number'] ) ) {
			return $value['number'] . ':' . ( $value['unit'] ?? '' );
		}

		if ( is_array( $value ) && isset( $value['text'] ) ) {
			return $value['text'] . ':' . ( $value['unit'] ?? '' );
		}

		// Handle arrays (multi-select values)
		if ( is_array( $value ) ) {
			$normalized = array_unique( $value );
			sort( $normalized, SORT_STRING );

			return implode( ',', $normalized );
		}

		// Strings: keep case-sensitive
		return (string) $value;
	}

	/**
	 * Sanitize a single rule.
	 *
	 * @param string $rule_id The rule ID.
	 * @param array  $rule    The rule data.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private static function sanitize_rule( string $rule_id, array $rule ): array {
		$raw = $rule['condition'] ?? '';
		$raw = is_scalar( $raw ) ? (string) $raw : '';

		// A registered id is taken as written. sanitize_key() lowercases, so
		// a developer's `orderTotal` was saved as `ordertotal`, matched no
		// configuration, and never resolved at runtime.
		$condition_id = isset( self::$conditions[ $raw ] ) ? $raw : sanitize_key( $raw );
		$config       = self::$conditions[ $condition_id ] ?? [];
		$operator     = self::sanitize_operator( $rule['operator'] ?? '', $config );
		$value        = $rule['value'] ?? null;

		// A regular expression is kept as written, if it compiles. Every
		// other value is sanitized for its type.
		$value = 'regex' === $operator
			? self::sanitize_pattern( $value )
			: TypeSanitizer::sanitize( $value, $config );

		return [
			'id'        => sanitize_key( $rule_id ),
			'condition' => $condition_id,
			'operator'  => $operator,
			'value'     => $value,
		];
	}

	/**
	 * Keep a regular expression as it was written, if it compiles.
	 *
	 * sanitize_text_field() rewrites `<`, strips anything shaped like a tag,
	 * collapses whitespace and removes %xx sequences -- so a lookbehind, a
	 * named group or a literal `<script` came back as a different pattern
	 * that quietly matched something else. A pattern that does not compile
	 * comes back empty, and the save is refused rather than storing it.
	 *
	 * @param mixed $value The pattern as submitted.
	 *
	 * @return string The pattern, or '' if it is not one.
	 * @since 1.0.0
	 */
	private static function sanitize_pattern( mixed $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$value = trim( wp_check_invalid_utf8( (string) $value ) );

		if ( '' === $value ) {
			return '';
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a malformed pattern is an admin typo, not a warning to log.
		return false === @preg_match( $value, '' ) ? '' : $value;
	}

	/**
	 * Sanitize an operator.
	 *
	 * The condition's own operators are accepted alongside the built-in
	 * list: a condition that declares `operators` renders them in the editor,
	 * and a save that then refused them threw the rule away.
	 *
	 * @param mixed $operator The operator to sanitize.
	 * @param array $config   The condition configuration.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function sanitize_operator( mixed $operator, array $config = [] ): string {
		if ( ! is_string( $operator ) ) {
			return '';
		}

		$custom = $config['operators'] ?? null;

		if ( is_array( $custom ) && array_key_exists( $operator, $custom ) ) {
			return $operator;
		}

		$allowed = [
			// Comparison
			'==',
			'!=',
			'>',
			'<',
			'>=',
			'<=',
			// Text
			'contains',
			'not_contains',
			'starts_with',
			'ends_with',
			'empty',
			'not_empty',
			'regex',
			// Array
			'any',
			'none',
			'all',
			// Tags
			'any_ends',
			'none_ends',
			'any_starts',
			'none_starts',
			'any_contains',
			'none_contains',
			'any_exact',
			'none_exact',
			// IP
			'ip_match',
			'ip_not_match',
			// Email
			'email_match',
			'email_not_match',
			// Boolean
			'yes',
			'no',
		];

		return in_array( $operator, $allowed, true ) ? $operator : '';
	}
}
