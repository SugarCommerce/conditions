<?php
/**
 * Condition Matcher
 *
 * Evaluates conditions against provided arguments.
 *
 * @package     SugarCommerce\Conditions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Conditions;

use WP_Post;
use SugarCommerce\Conditions\Models\MatchResult;
use SugarCommerce\Conditions\Models\MatchResults;

/**
 * Evaluates conditions and returns match results.
 *
 * @since 1.0.0
 */
final class Matcher {

	/**
	 * The condition set ID.
	 *
	 * @var string
	 */
	private string $set_id;

	/**
	 * Arguments to evaluate against.
	 *
	 * @var array
	 */
	private array $args;

	/**
	 * Query arguments for retrieving rules.
	 *
	 * @var array
	 */
	private array $query_args;

	/**
	 * Default query arguments for retrieving rules.
	 *
	 * @var array
	 */
	private const array DEFAULT_QUERY_ARGS = [
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		// The id as a tie-breaker. Every rule has a menu_order of nought until
		// somebody sets one, and "ORDER BY menu_order" alone leaves the
		// database to pick, so which rule check() returned first could change
		// between servers.
		'orderby'        => [
			'menu_order' => 'ASC',
			'ID'         => 'ASC',
		],
	];

	/**
	 * Match one condition set's rules against the given values.
	 *
	 * @param string $set_id     The condition set ID.
	 * @param array  $args       Arguments to evaluate against.
	 * @param array  $query_args Optional. Query arguments for retrieving rules.
	 *
	 * @since 1.0.0
	 */
	public function __construct( string $set_id, array $args, array $query_args = [] ) {
		$this->set_id     = $set_id;
		$this->args       = $args;
		$this->query_args = $query_args;
	}

	/**
	 * Evaluate a conditions array directly.
	 *
	 * The groups are ORed and the rules inside each group are ANDed, which is
	 * what check() does per rule post -- this is the same logic without the
	 * assumption that the conditions came from post meta. A caller storing
	 * rules in its own table, an option, or anywhere else uses this.
	 *
	 * An empty set does not match. A rule with no conditions is not a rule
	 * that applies to everything; it is a rule nobody has finished writing,
	 * and treating it as universal is how a half-built row starts matching
	 * every request.
	 *
	 * @param array $conditions Groups of rules, as stored by the admin UI.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function matches( array $conditions ): bool {
		return null !== $this->first_matching_group( $conditions );
	}

	/**
	 * The first group that matches, or null when none do.
	 *
	 * Returning the group rather than a boolean is what lets a caller log
	 * which conditions actually fired -- a verdict that cannot say why it
	 * fired is not much use in a log.
	 *
	 * @param array $conditions Groups of rules.
	 *
	 * @return array|null
	 * @since 1.0.0
	 */
	public function first_matching_group( array $conditions ): ?array {
		foreach ( $conditions as $group ) {
			if ( is_array( $group ) && $this->check_group( $group ) ) {
				return $group;
			}
		}

		return null;
	}

	/**
	 * Whether the groups match, do not, or cannot be told yet.
	 *
	 * matches() reads a rule it cannot judge -- an argument the caller does
	 * not have yet -- as passing, as long as another rule in the group was
	 * judged. That is right for a check that runs once with everything known,
	 * and wrong for one asked early: a store refusing "this product, to
	 * buyers in Russia" before it knows the buyer's country would refuse
	 * everybody. This keeps the third answer.
	 *
	 * True when some group had every rule judged and passing; false when
	 * every group had a rule judged and failing (an empty or unfinished
	 * group counts as failing, as it does in matches()); null otherwise --
	 * ask again when more is known.
	 *
	 * @param array $conditions Groups of rules.
	 *
	 * @return bool|null
	 * @since 1.0.0
	 */
	public function verdict( array $conditions ): ?bool {
		$unknown = false;

		foreach ( $conditions as $group ) {
			$result = is_array( $group ) ? $this->judge( $group['rules'] ?? [] ) : false;

			if ( true === $result ) {
				return true;
			}

			$unknown = $unknown || null === $result;
		}

		return $unknown ? null : false;
	}

	/**
	 * Judge one AND list of rules, keeping "cannot tell".
	 *
	 * False as soon as a rule is judged and fails; null when none failed but
	 * one could not be judged; true when every rule was judged and passed.
	 * A list with no rules is false: nobody finished writing it.
	 *
	 * @param array $rules The rules of one group.
	 *
	 * @return bool|null
	 * @since 1.0.0
	 */
	public function judge( array $rules ): ?bool {
		if ( empty( $rules ) ) {
			return false;
		}

		$unknown = false;

		foreach ( $rules as $rule ) {
			$result = is_array( $rule ) ? $this->check_rule( $rule ) : false;

			if ( false === $result ) {
				return false;
			}

			$unknown = $unknown || null === $result;
		}

		return $unknown ? null : true;
	}

	/**
	 * Check conditions and return on first match.
	 *
	 * @return MatchResult
	 * @since 1.0.0
	 */
	public function check(): MatchResult {
		$rules = $this->get_rules();

		foreach ( $rules as $rule_post ) {
			$conditions = get_post_meta( $rule_post->ID, Registry::META_KEY, true );

			if ( empty( $conditions ) || ! is_array( $conditions ) ) {
				continue;
			}

			// OR logic between groups.
			$group = $this->first_matching_group( $conditions );

			if ( null !== $group ) {
				return new MatchResult( true, $rule_post, $group );
			}
		}

		return new MatchResult( false );
	}

	/**
	 * Check all conditions and return all matches.
	 *
	 * @return MatchResults
	 * @since 1.0.0
	 */
	public function check_all(): MatchResults {
		$rules   = $this->get_rules();
		$matches = [];

		foreach ( $rules as $rule_post ) {
			$conditions = get_post_meta( $rule_post->ID, Registry::META_KEY, true );

			if ( empty( $conditions ) || ! is_array( $conditions ) ) {
				continue;
			}

			$group = $this->first_matching_group( $conditions );

			if ( null !== $group ) {
				$matches[] = new MatchResult( true, $rule_post, $group );
			}
		}

		return new MatchResults( $matches );
	}

	/**
	 * Check a single AND group.
	 *
	 * All conditions in the group must pass.
	 *
	 * @param array $group The condition group.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function check_group( array $group ): bool {
		$rules = $group['rules'] ?? [];

		if ( empty( $rules ) ) {
			return false;
		}

		$evaluated = 0;

		foreach ( $rules as $rule ) {
			$result = is_array( $rule ) ? $this->check_rule( $rule ) : false;

			// null = an argument it needs is missing, skip
			// false = evaluated and failed, or a condition the set lacks
			// true = evaluated and passed
			if ( $result === false ) {
				return false;
			}

			if ( null !== $result ) {
				++$evaluated;
			}
		}

		// Nothing in the group could be evaluated, so the group has not been
		// satisfied -- it has not been tested. Returning true here made a rule
		// match everything the moment its conditions stopped resolving: a
		// renamed condition id, a provider without an API key, a context
		// missing an argument. A group with no rules at all already returns
		// false; this makes a group with no *evaluable* rules agree.
		return $evaluated > 0;
	}

	/**
	 * Check a single rule.
	 *
	 * @param array $rule The rule configuration.
	 *
	 * @return bool|null True if passed, false if failed -- or not a rule this set
	 *                   can judge -- and null if an argument it needs is missing.
	 * @since 1.0.0
	 */
	private function check_rule( array $rule ): ?bool {
		$condition_id = $rule['condition'] ?? '';
		$operator     = $rule['operator'] ?? '';
		$user_value   = $rule['value'] ?? null;

		// A rule that is not whole, or names a condition this set does not
		// have -- an add-on's, after the add-on was switched off -- fails.
		// It used to be skipped like a rule waiting on an argument, so the
		// rest of its group decided alone: "Country is RU and Booking type is
		// X" became "Country is RU" the day the bookings add-on went away.
		if ( ! is_string( $condition_id ) || ! is_string( $operator ) || '' === $condition_id || '' === $operator ) {
			return false;
		}

		// Get condition configuration
		$condition = Registry::get_condition( $this->set_id, $condition_id );

		if ( ! $condition ) {
			return false;
		}

		// Check required args
		$required_args = $condition['required_args'] ?? [];
		foreach ( $required_args as $arg ) {
			if ( ! array_key_exists( $arg, $this->args ) ) {
				return null;
			}
		}

		// The unit and number travel to the helper through the arguments --
		// but a copy of them. Writing into $this->args left a later rule
		// inheriting the previous rule's unit, so "orders in 3 hours" followed
		// by a plain number condition read that condition in hours too.
		$args = $this->args;
		$type = $condition['type'] ?? 'text';

		if ( 'number_unit' === $type && is_array( $user_value ) ) {
			$args['_unit']   = $user_value['unit'] ?? null;
			$args['_number'] = $user_value['number'] ?? null;
			$user_value      = $user_value['number'] ?? null;
		}

		// A number over part of the cart: which part travels as `_scope`.
		if ( 'scoped_number' === $type && is_array( $user_value ) ) {
			$args['_scope']  = $user_value['scope'] ?? [];
			$args['_unit']   = $user_value['unit'] ?? null;
			$args['_number'] = $user_value['number'] ?? null;
			$user_value      = $user_value['number'] ?? null;
		}

		if ( 'text_unit' === $type && is_array( $user_value ) ) {
			$args['_unit'] = $user_value['unit'] ?? null;
			$args['_text'] = $user_value['text'] ?? null;
			$user_value    = $user_value['text'] ?? null;
		}

		// Get compare value (passing user_value for conditions that need it)
		$compare_value = $this->get_compare_value( $condition, $user_value, $args );

		// No value is no answer. Left to the comparator, "is not 5" and "is
		// none of" pass for it; a set that pays money asks for the rule to
		// fail instead, so it never applies on something it could not read.
		if ( null === $compare_value && ! empty( Registry::get_set( $this->set_id )['unknown_fails'] ) ) {
			return false;
		}

		// A condition may reshape the rule's value before it is compared. The
		// key:value conditions need this: the helper reads the key half to
		// know what to fetch, and the comparator wants the value half. Without
		// it the observed value was compared against the whole "key:value"
		// string, and six conditions could never match.
		if ( isset( $condition['user_value'] ) && is_callable( $condition['user_value'] ) ) {
			$user_value = call_user_func( $condition['user_value'], $user_value, $args );
		}

		// Perform comparison
		return $this->compare( $condition, $operator, $user_value, $compare_value );
	}

	/**
	 * Get the compare value for a condition.
	 *
	 * @param array $condition  The condition configuration.
	 * @param mixed $user_value The value configured by the user in the admin UI.
	 * @param array $args       The evaluation context, with any unit for this rule.
	 *
	 * @return mixed
	 * @since 1.0.0
	 */
	private function get_compare_value( array $condition, mixed $user_value, array $args ): mixed {
		// If condition has an instance (class-based), use its method
		if ( isset( $condition['instance'] ) && $condition['instance'] instanceof Condition ) {
			return $condition['instance']->get_compare_value( $args, $user_value );
		}

		// If there's a compare_value callback
		if ( isset( $condition['compare_value'] ) && is_callable( $condition['compare_value'] ) ) {
			return call_user_func( $condition['compare_value'], $args, $user_value );
		}

		// Simple arg reference
		if ( isset( $condition['arg'] ) ) {
			return $args[ $condition['arg'] ] ?? null;
		}

		return null;
	}

	/**
	 * Perform comparison.
	 *
	 * @param array  $condition     The condition configuration.
	 * @param string $operator      The operator.
	 * @param mixed  $user_value    The value configured by the user.
	 * @param mixed  $compare_value The actual value to compare against.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function compare( array $condition, string $operator, mixed $user_value, mixed $compare_value ): bool {
		// If condition has an instance (class-based), use its compare method
		if ( isset( $condition['instance'] ) && $condition['instance'] instanceof Condition ) {
			return $condition['instance']->compare( $operator, $user_value, $compare_value );
		}

		// Use the comparator. compare_as lets a condition render one way and
		// compare another: a "meta_key:5" rule needs a text input and a
		// numeric comparison.
		$type     = $condition['compare_as'] ?? $condition['type'] ?? 'text';
		$multiple = $condition['multiple'] ?? false;

		$comparator = new Comparator( $type, $multiple );

		return $comparator->compare( $operator, $user_value, $compare_value );
	}

	/**
	 * Get rule posts for this condition set.
	 *
	 * Merges user-provided query arguments with defaults. The post_type
	 * is always forced to the set_id and cannot be overridden.
	 *
	 * @return WP_Post[]
	 * @since 1.0.0
	 */
	private function get_rules(): array {
		$args = wp_parse_args( $this->query_args, self::DEFAULT_QUERY_ARGS );

		// Force post_type to the set_id (cannot be overridden)
		$args['post_type'] = $this->set_id;

		return get_posts( $args );
	}
}
