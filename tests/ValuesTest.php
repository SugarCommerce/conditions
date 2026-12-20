<?php
/**
 * What a condition's value looks like, and the values it can take, for
 * whoever writes a rule without the editor.
 *
 * @package SugarCommerce\Conditions
 */

declare( strict_types=1 );

namespace SugarCommerce\Conditions\Tests;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Conditions\Conditions;
use SugarCommerce\Conditions\Registry;
use SugarCommerce\Conditions\Rest\Ajax;
use SugarCommerce\Conditions\Values;
use WP_REST_Request;

/**
 * Class ValuesTest
 */
final class ValuesTest extends TestCase {

	/**
	 * A set with one condition of each kind of list.
	 */
	protected function setUp(): void {
		Conditions::reset();
		wpc_reset();

		Conditions::register(
			'fee_rule',
			[
				'conditions' => [
					'country'   => [
						'type'     => 'select',
						'multiple' => true,
						'options'  => static fn(): array => [
							'GB' => 'United Kingdom',
							'IE' => 'Ireland',
							'DE' => 'Germany',
						],
					],
					'method'    => [
						'type'    => 'select',
						'options' => [
							[
								'value' => 'flat_rate',
								'label' => 'Flat rate',
							],
						],
					],
					'product'   => [
						'type' => 'ajax',
						'ajax' => static fn( string $search, ?array $ids = null ): array => [
							[
								'value' => 7,
								'label' => 'Seven: ' . $search . implode( ',', (array) $ids ),
							],
						],
					],
					'weight_of' => [
						'type'  => 'scoped_number',
						'units' => [
							[
								'value' => 'kg',
								'label' => 'kg',
							],
						],
						'ajax'  => static fn(): array => [
							[
								'value' => 'class:3',
								'label' => 'Shipping Class: Bulky',
							],
						],
					],
					'customer'  => [
						'type'     => 'user',
						'role'     => [ 'customer' ],
						'multiple' => true,
					],
					'total'     => [ 'type' => 'number' ],
					'logged_in' => [ 'type' => 'boolean' ],
				],
			]
		);
	}

	/**
	 * And a clean slate after.
	 */
	protected function tearDown(): void {
		Conditions::reset();
		wpc_reset();
	}

	/**
	 * Each type says how its value is written; a short select lists its
	 * options, and units are named.
	 */
	public function test_the_shape_says_how_a_value_is_written(): void {
		$conditions = Registry::get_conditions_raw( 'fee_rule' );

		$country = Values::shape( $conditions['country'] );

		$this->assertTrue( $country['multiple'] );
		$this->assertTrue( $country['search'] );
		$this->assertSame( [ 'value' => 'GB', 'label' => 'United Kingdom' ], $country['options'][0] );
		$this->assertSame( [ 'kg' ], Values::shape( $conditions['weight_of'] )['units'] );
		$this->assertStringContainsString( '"scope"', Values::shape( $conditions['weight_of'] )['value'] );
		$this->assertSame( 'a number', Values::shape( $conditions['total'] )['value'] );
		$this->assertArrayNotHasKey( 'search', Values::shape( $conditions['total'] ) );
		$this->assertStringStartsWith( 'none', Values::shape( $conditions['logged_in'] )['value'] );
	}

	/**
	 * A select is searched by label or value, looked up by value, or
	 * listed from the top; options given either way read the same.
	 */
	public function test_a_select_is_searched_in_its_options(): void {
		$this->assertSame( [ [ 'value' => 'IE', 'label' => 'Ireland' ] ], Values::search( 'fee_rule', 'country', 'irel' ) );
		$this->assertSame( [ [ 'value' => 'DE', 'label' => 'Germany' ] ], Values::search( 'fee_rule', 'country', 'de' ) );
		$this->assertSame( [ 'GB', 'DE' ], array_column( Values::search( 'fee_rule', 'country', '', [ 'DE', 'GB' ] ), 'value' ) );
		$this->assertCount( 3, Values::search( 'fee_rule', 'country' ) );
		$this->assertSame( [ [ 'value' => 'flat_rate', 'label' => 'Flat rate' ] ], Values::search( 'fee_rule', 'method' ) );
	}

	/**
	 * A condition with its own search answers as the editor's route does.
	 */
	public function test_its_own_search_answers_as_the_route_does(): void {
		$this->assertSame( [ [ 'value' => 7, 'label' => 'Seven: shoe' ] ], Values::search( 'fee_rule', 'product', 'shoe' ) );
		$this->assertSame( 'Seven: 7', Values::search( 'fee_rule', 'product', '', [ 7 ] )[0]['label'] );
		$this->assertSame(
			Ajax::handle( new WP_REST_Request( [ 'set_id' => 'fee_rule', 'condition_id' => 'weight_of' ] ) ),
			Values::search( 'fee_rule', 'weight_of' )
		);
	}

	/**
	 * A user picker searches the roles the condition names.
	 */
	public function test_a_user_picker_keeps_to_its_roles(): void {
		$this->assertSame( [], Values::search( 'fee_rule', 'customer', 'ann' ) );
		$this->assertSame( [ 'customer' ], $GLOBALS['wpc_user_query']['role__in'] );
		$this->assertSame( '*ann*', $GLOBALS['wpc_user_query']['search'] );
	}

	/**
	 * A value somebody writes has no list, and an unknown condition is
	 * refused.
	 */
	public function test_a_written_value_has_no_list(): void {
		$this->assertSame( 'not_listed', Values::search( 'fee_rule', 'total' )->code );
		$this->assertSame( 'invalid_condition', Values::search( 'fee_rule', 'nothing' )->code );
	}
}
