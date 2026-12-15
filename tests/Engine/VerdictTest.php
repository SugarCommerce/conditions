<?php
/**
 * Asking a rule early: match, no match, or not yet.
 *
 * matches() lets a rule it cannot judge pass, so long as another rule in
 * the group was judged. A check asked before everything is known -- at
 * add-to-cart, before the buyer's country -- needs the third answer, and a
 * caller judging "which product" apart from "who" needs a rule's groups
 * split by condition.
 *
 * @package SugarCommerce\Conditions
 */

declare( strict_types=1 );

namespace SugarCommerce\Conditions\Tests\Engine;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Conditions\Conditions;
use SugarCommerce\Conditions\Groups;
use SugarCommerce\Conditions\Matcher;
use SugarCommerce\Conditions\Registry;

/**
 * Class VerdictTest
 */
final class VerdictTest extends TestCase {

	/**
	 * A set with a condition that needs a country and one that needs nothing.
	 */
	protected function setUp(): void {
		wpc_reset();
		Registry::reset();

		Registry::register_set( 'verdict_test', [
			'conditions' => [
				'buyer_country' => [
					'type'          => 'text',
					'arg'           => 'country',
					'required_args' => [ 'country' ],
				],
				'product'       => [
					'type' => 'number',
					'arg'  => 'product_id',
				],
			],
		] );
	}

	/**
	 * A rule.
	 *
	 * @param string $condition The condition.
	 * @param mixed  $value     The value.
	 *
	 * @return array
	 */
	private function rule( string $condition, $value ): array {
		return [
			'condition' => $condition,
			'operator'  => '==',
			'value'     => $value,
		];
	}

	/**
	 * The regression: a product rule ANDed with a country nobody knows yet
	 * matched, because the country was skipped -- so "block this product in
	 * Russia" blocked it everywhere until the country was known.
	 */
	public function test_an_unknown_rule_is_not_a_pass(): void {
		$groups = [ [ 'rules' => [ $this->rule( 'product', 5 ), $this->rule( 'buyer_country', 'RU' ) ] ] ];

		$this->assertTrue( Conditions::matches( 'verdict_test', $groups, [ 'product_id' => 5 ] ), 'matches() keeps its old reading.' );
		$this->assertNull( Conditions::verdict( 'verdict_test', $groups, [ 'product_id' => 5 ] ) );
	}

	/**
	 * Known answers are answers.
	 */
	public function test_known_rules_answer(): void {
		$groups = [ [ 'rules' => [ $this->rule( 'product', 5 ), $this->rule( 'buyer_country', 'RU' ) ] ] ];

		$this->assertTrue( Conditions::verdict( 'verdict_test', $groups, [ 'product_id' => 5, 'country' => 'RU' ] ) );
		$this->assertFalse( Conditions::verdict( 'verdict_test', $groups, [ 'product_id' => 5, 'country' => 'IE' ] ) );
	}

	/**
	 * A rule judged and failing decides the group, whatever else is unknown.
	 */
	public function test_a_failure_beats_an_unknown(): void {
		$groups = [ [ 'rules' => [ $this->rule( 'buyer_country', 'RU' ), $this->rule( 'product', 5 ) ] ] ];

		$this->assertFalse( Conditions::verdict( 'verdict_test', $groups, [ 'product_id' => 6 ] ) );
	}

	/**
	 * Groups are ORed: one true group is enough, an unknown one keeps the
	 * answer open only when nothing passed.
	 */
	public function test_groups_are_ored(): void {
		$unknown = [ 'rules' => [ $this->rule( 'buyer_country', 'RU' ) ] ];
		$passing = [ 'rules' => [ $this->rule( 'product', 5 ) ] ];
		$failing = [ 'rules' => [ $this->rule( 'product', 9 ) ] ];

		$this->assertTrue( Conditions::verdict( 'verdict_test', [ $unknown, $passing ], [ 'product_id' => 5 ] ) );
		$this->assertNull( Conditions::verdict( 'verdict_test', [ $failing, $unknown ], [ 'product_id' => 5 ] ) );
		$this->assertFalse( Conditions::verdict( 'verdict_test', [ $failing ], [ 'product_id' => 5 ] ) );
	}

	/**
	 * Nothing written is a no, as in matches().
	 */
	public function test_empty_groups_do_not_match(): void {
		$this->assertFalse( Conditions::verdict( 'verdict_test', [] ) );
		$this->assertFalse( Conditions::verdict( 'verdict_test', [ [ 'rules' => [] ] ] ) );
		$this->assertFalse( ( new Matcher( 'verdict_test', [] ) )->judge( [] ) );
	}

	/**
	 * A rule's groups split on condition ids, order and groups kept.
	 */
	public function test_groups_split_by_condition(): void {
		$groups = [
			[ 'rules' => [ $this->rule( 'product', 5 ), $this->rule( 'buyer_country', 'RU' ) ] ],
			[ 'rules' => [ $this->rule( 'buyer_country', 'IE' ) ] ],
			'not a group',
		];

		$split = Groups::split( $groups, [ 'product' ] );

		$this->assertCount( 3, $split );
		$this->assertSame( [ $this->rule( 'product', 5 ) ], $split[0]['in'] );
		$this->assertSame( [ $this->rule( 'buyer_country', 'RU' ) ], $split[0]['out'] );
		$this->assertSame( [], $split[1]['in'] );
		$this->assertSame( [ 'in' => [], 'out' => [] ], $split[2] );
		$this->assertSame( [ 'product', 'buyer_country' ], Groups::condition_ids( $groups ) );
	}

	/**
	 * A stored condition the set no longer has -- an add-on's, after the
	 * add-on was switched off -- fails its group: in matches(), and as a
	 * "no" rather than "not yet" in verdict().
	 *
	 * It used to be skipped, so the group's other rules decided alone and
	 * "product 5 and a booking type" matched every sale of product 5.
	 */
	public function test_a_condition_the_set_lacks_fails_its_group(): void {
		$groups = [ [ 'rules' => [ $this->rule( 'product', 5 ), $this->rule( 'booking_type', 'class' ) ] ] ];

		$this->assertFalse( Conditions::matches( 'verdict_test', $groups, [ 'product_id' => 5 ] ) );
		$this->assertFalse( Conditions::verdict( 'verdict_test', $groups, [ 'product_id' => 5 ] ) );
		$this->assertFalse( ( new Matcher( 'verdict_test', [ 'product_id' => 5 ] ) )->judge( $groups[0]['rules'] ) );

		// Another group can still match on its own.
		$groups[] = [ 'rules' => [ $this->rule( 'product', 5 ) ] ];

		$this->assertTrue( Conditions::verdict( 'verdict_test', $groups, [ 'product_id' => 5 ] ) );
	}

	/**
	 * A rule that is not whole fails its group, even beside a passing one.
	 */
	public function test_a_broken_rule_fails_its_group(): void {
		foreach ( [ [ 'condition' => 'product' ], [ 'operator' => '==' ], [ 'condition' => [ 'product' ], 'operator' => '==' ], 'junk' ] as $broken ) {
			$rules = [ $this->rule( 'product', 5 ), $broken ];

			$this->assertFalse( Conditions::matches( 'verdict_test', [ [ 'rules' => $rules ] ], [ 'product_id' => 5 ] ) );
			$this->assertFalse( Conditions::verdict( 'verdict_test', [ [ 'rules' => $rules ] ], [ 'product_id' => 5 ] ) );
		}
	}
}
