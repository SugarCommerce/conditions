<?php
/**
 * The save path.
 *
 * Everything an admin builds in the rule editor passes through here on its
 * way to post meta, and a sanitizer that drops, rewrites or crashes on a
 * legitimate rule is a rule that silently never fires -- or, when the rule
 * dropped was the last in its group, one that fires on everything. What
 * cannot be kept is refused, never dropped.
 *
 * @package SugarCommerce\Conditions
 */

declare( strict_types=1 );

namespace SugarCommerce\Conditions\Tests\Admin;

use SugarCommerce\Conditions\Admin\Sanitizer;
use SugarCommerce\Conditions\Admin\TypeSanitizer;
use PHPUnit\Framework\TestCase;
use WP_Error;

/**
 * Class SanitizerTest
 */
final class SanitizerTest extends TestCase {

	/**
	 * Condition configurations the rules below refer to.
	 *
	 * @return array<string, array>
	 */
	private function configs(): array {
		return [
			'email'      => [ 'type' => 'text' ],
			'total'      => [
				'type' => 'number',
				'label' => 'Order total',
				'min' => 0,
			],
			'orderTotal' => [ 'type' => 'number' ],
			'window'     => [
				'type' => 'text_unit',
				'units' => [ [ 'value' => 'days' ], [ 'value' => 'hours' ] ],
			],
			'size'       => [
				'type' => 'number_unit',
				'units' => [ [ 'value' => 'MB' ], [ 'value' => 'GB' ] ],
			],
			'note'       => [ 'type' => 'text' ],
			'inScope'    => [
				'type' => 'scoped_number',
				'units' => [ [ 'value' => 'kg' ], [ 'value' => 'lb' ] ],
			],
			'radius'     => [
				'type' => 'number',
				'operators' => [ 'within' => 'Within' ],
			],
		];
	}

	/**
	 * Sanitize one group of rules, as the form would submit it.
	 *
	 * @param array $rules Rules, keyed by id.
	 *
	 * @return array The sanitized rules of the one group, or [] if the group was dropped.
	 */
	private function save( array $rules ): array {
		$saved = Sanitizer::sanitize_conditions( [ 'g1' => [ 'rules' => $rules ] ], $this->configs() );

		$this->assertIsArray( $saved, $saved instanceof WP_Error ? $saved->get_error_message() : 'Refused.' );

		return $saved[0]['rules'] ?? [];
	}

	/**
	 * Sanitize one rule that has to be refused, and say why it was.
	 *
	 * @param array $rule The rule.
	 *
	 * @return string The refusal's reason code.
	 */
	private function refused( array $rule ): string {
		$saved = Sanitizer::sanitize_conditions( [ 'g1' => [ 'rules' => [ 'r1' => $rule ] ] ], $this->configs() );

		$this->assertInstanceOf( WP_Error::class, $saved, 'The rule was saved, or dropped, instead of refused.' );
		$this->assertSame( 'conditions_invalid', $saved->get_error_code() );

		return (string) $saved->get_error_data()['reason'];
	}

	/**
	 * An all-digit id does not crash the save.
	 *
	 * PHP stores an all-digit array key as an int, and under strict types
	 * that was a TypeError inside save_post: a white screen, and nothing
	 * saved, for any id the editor happened to build from digits alone.
	 */
	public function test_numeric_ids_are_accepted(): void {
		$saved = Sanitizer::sanitize_conditions(
			[
				123456789 => [
					'rules' => [
						987654321 => [
							'condition' => 'email',
							'operator' => '==',
							'value' => 'a@b.c',
						],
					],
				],
			],
			$this->configs()
		);

		$this->assertSame( '123456789', $saved[0]['id'] );
		$this->assertSame( '987654321', $saved[0]['rules'][0]['id'] );
	}

	/**
	 * An operator that is not a string, or not one there is, is refused, not
	 * fatal and not dropped.
	 */
	public function test_a_malformed_operator_is_refused(): void {
		$this->assertSame( 'unknown_operator', $this->refused( [
			'condition' => 'email',
			'operator' => [ '==' ],
			'value' => 'x',
		] ) );
		$this->assertSame( 'unknown_operator', $this->refused( [
			'condition' => 'email',
			'operator' => 'sideways',
			'value' => 'x',
		] ) );
		$this->assertSame( 'no_operator', $this->refused( [
			'condition' => 'email',
			'value' => 'x',
		] ) );
	}

	/**
	 * A regular expression is stored as written.
	 *
	 * sanitize_text_field() rewrites `<`, strips anything shaped like a tag
	 * and collapses whitespace, so a lookbehind, a named group or a literal
	 * `<script` came back as a different pattern that quietly matched
	 * something else.
	 */
	public function test_a_regex_survives_the_save_intact(): void {
		foreach ( [ '/(?<=@)example\.com$/', '/^(?<user>[a-z]+)@/', '/<script/i', '/^a  b$/' ] as $pattern ) {
			$saved = $this->save( [
				'r1' => [
					'condition' => 'email',
					'operator' => 'regex',
					'value' => $pattern,
				],
			] );

			$this->assertSame( $pattern, $saved[0]['value'] ?? null, "The pattern $pattern was rewritten." );
		}

		// The control: the same string through the text path is mangled.
		$this->assertNotSame( '/(?<=@)x/', TypeSanitizer::text( '/(?<=@)x/' ) );
	}

	/**
	 * A regular expression that does not compile is refused, not stored.
	 */
	public function test_a_malformed_regex_is_refused(): void {
		$this->assertSame( 'invalid_pattern', $this->refused( [
			'condition' => 'email',
			'operator' => 'regex',
			'value' => '/unterminated',
		] ) );
		$this->assertSame( 'invalid_pattern', $this->refused( [
			'condition' => 'email',
			'operator' => 'regex',
			'value' => 'no delimiters',
		] ) );
	}

	/**
	 * The emptiness operators carry no value and can still be saved.
	 */
	public function test_emptiness_rules_survive_without_a_value(): void {
		$saved = $this->save( [
			'r1' => [
				'condition' => 'note',
				'operator' => 'empty',
				'value' => '',
			],
		] );

		$this->assertSame( 'empty', $saved[0]['operator'] ?? null );
	}

	/**
	 * A condition's own operators are accepted.
	 *
	 * A condition that declares `operators` renders them in the editor, and
	 * a save that then refused them threw the rule away.
	 */
	public function test_a_conditions_own_operator_is_accepted(): void {
		$saved = $this->save( [
			'r1' => [
				'condition' => 'radius',
				'operator' => 'within',
				'value' => '5',
			],
		] );

		$this->assertSame( 'within', $saved[0]['operator'] ?? null );
	}

	/**
	 * A number that is not a number is refused.
	 *
	 * It used to become the minimum, or nought, so "total > abc" was saved
	 * and evaluated as "total > 0".
	 */
	public function test_a_non_numeric_number_is_refused(): void {
		$this->assertSame( 'invalid_value', $this->refused( [
			'condition' => 'total',
			'operator' => '>',
			'value' => 'abc',
		] ) );
		$this->assertSame( 'invalid_value', $this->refused( [
			'condition' => 'total',
			'operator' => '>',
			'value' => '1,000',
		] ) );

		$saved = $this->save( [
			'r1' => [
				'condition' => 'total',
				'operator' => '>',
				'value' => '0',
			],
		] );

		$this->assertSame( 0, $saved[0]['value'] ?? null, 'Zero is a number.' );
	}

	/**
	 * A registered condition id keeps its case.
	 *
	 * sanitize_key() lowercases, so a developer's `orderTotal` was saved as
	 * `ordertotal`, matched no configuration, and never resolved at runtime.
	 */
	public function test_a_registered_condition_id_keeps_its_case(): void {
		$saved = $this->save( [
			'r1' => [
				'condition' => 'orderTotal',
				'operator' => '>',
				'value' => '10',
			],
		] );

		$this->assertSame( 'orderTotal', $saved[0]['condition'] ?? null );
	}

	/**
	 * A unit keeps its case, and is still checked against the allow-list.
	 */
	public function test_a_unit_keeps_its_case(): void {
		$saved = $this->save( [
			'r1' => [
				'condition' => 'size',
				'operator' => '>',
				'value' => [
					'number' => '2',
					'unit' => 'GB',
				],
			],
		] );

		$this->assertSame( 'GB', $saved[0]['value']['unit'] ?? null );

		$saved = $this->save( [
			'r1' => [
				'condition' => 'size',
				'operator' => '>',
				'value' => [
					'number' => '2',
					'unit' => 'TB',
				],
			],
		] );

		$this->assertSame( 'MB', $saved[0]['value']['unit'] ?? null, 'An unknown unit falls back to the first.' );
	}

	/**
	 * Two text_unit rules with swapped halves are two rules.
	 *
	 * The duplicate check sorted the halves, so { days, hours } and
	 * { hours, days } collided and the second was dropped.
	 */
	public function test_swapped_text_unit_rules_are_not_duplicates(): void {
		$saved = $this->save( [
			'r1' => [
				'condition' => 'window',
				'operator' => '==',
				'value' => [
					'text' => 'days',
					'unit' => 'hours',
				],
			],
			'r2' => [
				'condition' => 'window',
				'operator' => '==',
				'value' => [
					'text' => 'hours',
					'unit' => 'days',
				],
			],
		] );

		$this->assertCount( 2, $saved );
	}

	/**
	 * A value that is not text where text is expected is refused, not "Array".
	 */
	public function test_an_array_where_text_is_expected_is_refused(): void {
		$this->assertSame( 'invalid_value', $this->refused( [
			'condition' => 'note',
			'operator' => '==',
			'value' => [ 'a', 'b' ],
		] ) );
		$this->assertSame( '', TypeSanitizer::text( [ 'a' ] ) );
	}

	/**
	 * The tag "0" is a tag.
	 */
	public function test_a_zero_tag_is_kept(): void {
		$this->assertSame( [ '0', 'a' ], TypeSanitizer::tags( [ '0', '', 'a' ] ) );
	}

	/**
	 * Units given as a callable are resolved when a rule is saved.
	 *
	 * The editor resolves them to draw the unit picker; the save read the raw
	 * configuration and handed the Closure to array_column() -- a TypeError
	 * and a white screen for every save of a set with a UTM condition in it.
	 */
	public function test_callable_units_are_resolved_on_save(): void {
		$config = [
			'type'  => 'text_unit',
			'units' => static fn(): array => [ [ 'value' => 'source' ], [ 'value' => 'campaign' ] ],
		];

		$this->assertSame(
			[
				'text' => 'spring',
				'unit' => 'campaign',
			],
			TypeSanitizer::sanitize( [ 'text' => 'spring', 'unit' => 'campaign' ], $config )
		);
		$this->assertSame( 'source', TypeSanitizer::sanitize( [ 'text' => 'x', 'unit' => 'nope' ], $config )['unit'] );

		$config['type'] = 'number_unit';
		$this->assertSame( 'campaign', TypeSanitizer::sanitize( [ 'number' => 3, 'unit' => 'campaign' ], $config )['unit'] );
	}

	/**
	 * A number over a scope keeps the scope as a clean list of picks, the
	 * number, and a unit from the allow-list (none when there are no units).
	 */
	public function test_a_number_over_a_scope_is_cleaned(): void {
		$config = [
			'type'  => 'scoped_number',
			'step'  => 0.01,
			'units' => [ [ 'value' => 'kg' ], [ 'value' => 'lb' ] ],
		];

		$this->assertSame(
			[
				'scope'  => [ 'product_cat:12', 'class:3' ],
				'number' => 2.5,
				'unit'   => 'lb',
			],
			TypeSanitizer::sanitize(
				[
					'scope'  => [ ' product_cat:12 ', 'class:3', '', 'product_cat:12', [ 'x' ], '<b>class:3</b>' ],
					'number' => '2.5',
					'unit'   => 'lb',
				],
				$config
			)
		);
		$this->assertSame( 'kg', TypeSanitizer::sanitize( [ 'scope' => [ 'a' ], 'number' => 1, 'unit' => 'stone' ], $config )['unit'] );
		$this->assertSame( [], TypeSanitizer::sanitize( 'nonsense', $config )['scope'] );
		$this->assertSame( '', TypeSanitizer::sanitize( [ 'scope' => [ 'a' ], 'number' => 1 ], [ 'type' => 'scoped_number' ] )['unit'] );
	}

	/**
	 * A number over a scope with no scope, or no number, is not a rule yet:
	 * the save is refused, as for any value it cannot compare. Two that
	 * differ only in scope are two rules, not one twice.
	 */
	public function test_a_number_over_a_scope_needs_both_halves(): void {
		foreach ( [ [ [], 3 ], [ [ 'class:1' ], '' ] ] as [ $scope, $number ] ) {
			$this->assertSame(
				'invalid_value',
				$this->refused(
					[
						'condition' => 'inScope',
						'operator'  => '>=',
						'value'     => [ 'scope' => $scope, 'number' => $number, 'unit' => 'kg' ],
					]
				)
			);
		}

		$saved = $this->save(
			[
				'r1' => [
					'condition' => 'inScope',
					'operator'  => '>=',
					'value'     => [ 'scope' => [ 'class:1' ], 'number' => 3, 'unit' => 'kg' ],
				],
				'r2' => [
					'condition' => 'inScope',
					'operator'  => '>=',
					'value'     => [ 'scope' => [ 'class:2' ], 'number' => 3, 'unit' => 'kg' ],
				],
				'r3' => [
					'condition' => 'inScope',
					'operator'  => '>=',
					'value'     => [ 'scope' => [ 'class:2' ], 'number' => 3, 'unit' => 'kg' ],
				],
			]
		);

		$this->assertCount( 2, $saved, 'The same scope twice is one rule; another scope is another.' );
	}

	/**
	 * An IP rule keeps addresses, ranges and wildcards with a literal part.
	 */
	public function test_ip_patterns_are_checked_on_save(): void {
		$this->assertSame(
			[ '203.0.113.9', '203.0.113.0/24', '2001:db8::/32', '203.0.113.*' ],
			TypeSanitizer::ip( [ '203.0.113.9', '203.0.113.0/24', '*.*.*.*', 'nonsense', '2001:db8::/32', '10.0.0.0/40', '203.0.113.*', [ 'x' ] ] )
		);
		$this->assertSame( '', TypeSanitizer::ip( 'evil.*' ) );
	}

	/**
	 * The regression: a group whose only rule could not be kept used to be
	 * dropped whole, the rule saved with no conditions, and a rule with no
	 * conditions applies to every sale. Now the save is refused, naming the
	 * group and the condition.
	 */
	public function test_a_group_is_never_emptied(): void {
		$saved = Sanitizer::sanitize_conditions(
			[
				'g1' => [
					'rules' => [
						'r1' => [
							'condition' => 'email',
							'operator' => '==',
							'value' => 'a@b.c',
						],
					],
				],
				'g2' => [
					'rules' => [
						'r1' => [
							'condition' => 'total',
							'operator' => 'roughly',
							'value' => '5',
						],
					],
				],
			],
			$this->configs()
		);

		$this->assertInstanceOf( WP_Error::class, $saved );
		$this->assertSame( 2, $saved->get_error_data()['group'] );
		$this->assertSame( 'total', $saved->get_error_data()['condition'] );
		$this->assertSame( 400, $saved->get_error_data()['status'] );
		$this->assertStringContainsString( 'Group 2', $saved->get_error_message() );
		$this->assertStringContainsString( '"Order total" cannot be compared with "roughly"', $saved->get_error_message() );
	}

	/**
	 * A condition the set does not offer -- one from an add-on that is
	 * switched off -- is refused, by its id.
	 */
	public function test_an_unknown_condition_is_refused(): void {
		$this->assertSame( 'unknown_condition', $this->refused( [
			'condition' => 'booking_type',
			'operator' => '==',
			'value' => 'x',
		] ) );

		// A comparison with no condition is not an empty row.
		$this->assertSame( 'no_condition', $this->refused( [
			'condition' => '',
			'operator' => '==',
			'value' => 'x',
		] ) );
	}

	/**
	 * A rule with nothing to compare is refused.
	 */
	public function test_a_missing_value_is_refused(): void {
		$this->assertSame( 'invalid_value', $this->refused( [
			'condition' => 'email',
			'operator' => '==',
			'value' => '',
		] ) );
		$this->assertSame( 'invalid_value', $this->refused( [
			'condition' => 'size',
			'operator' => '>',
			'value' => [ 'number' => '', 'unit' => 'GB' ],
		] ) );
	}

	/**
	 * A row nobody filled in is no rule and no refusal: the editor posts one
	 * for every "+ Add Condition" left at "Select condition...". A group of
	 * nothing else is left out, and the other rows are kept.
	 */
	public function test_an_empty_row_is_left_out(): void {
		$saved = Sanitizer::sanitize_conditions(
			[
				'g1' => [
					'rules' => [
						'r1' => [ 'condition' => '' ],
						'r2' => [
							'condition' => 'email',
							'operator' => '==',
							'value' => 'a@b.c',
						],
					],
				],
				'g2' => [ 'rules' => [ 'r1' => [ 'condition' => '', 'value' => '' ] ] ],
			],
			$this->configs()
		);

		$this->assertIsArray( $saved );
		$this->assertCount( 1, $saved );
		$this->assertCount( 1, $saved[0]['rules'] );
	}

	/**
	 * The same rule twice in a group is kept once: the group is not emptied.
	 */
	public function test_a_duplicate_rule_is_kept_once(): void {
		$rule = [
			'condition' => 'email',
			'operator' => '==',
			'value' => 'a@b.c',
		];

		$this->assertCount( 1, $this->save( [ 'r1' => $rule, 'r2' => $rule ] ) );
	}
}
