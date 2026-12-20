<?php
/**
 * A condition's name where it is read outside the editor's grouped list.
 *
 * @package SugarCommerce\Conditions
 */

declare( strict_types=1 );

namespace SugarCommerce\Conditions\Tests;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Conditions\Conditions;
use SugarCommerce\Conditions\Registry;

/**
 * Class NamesTest
 */
final class NamesTest extends TestCase {

	/**
	 * Two addresses with a country each, and a total.
	 */
	protected function setUp(): void {
		Conditions::reset();
		wpc_reset();

		$address = static fn( string $group ): array => [
			'label'   => 'Country',
			'group'   => $group,
			'type'    => 'select',
			'options' => static fn(): array => [ 'GB' => 'United Kingdom' ],
		];

		Conditions::register(
			'fee_rule',
			[
				'conditions' => [
					'shipping_country' => $address( 'Shipping Address' ),
					'billing_country'  => $address( 'Billing Address' ),
					'total'            => [
						'label' => 'Total',
						'group' => 'Cart',
						'type'  => 'number',
					],
				],
			]
		);
	}

	public function test_a_label_two_groups_share_carries_its_group(): void {
		$this->assertSame( 'Shipping Address: Country', Registry::name( 'fee_rule', 'shipping_country' ) );
		$this->assertSame( 'Billing Address: Country', Registry::name( 'fee_rule', 'billing_country' ) );
	}

	public function test_a_label_of_its_own_is_the_label(): void {
		$this->assertSame( 'Total', Registry::name( 'fee_rule', 'total' ) );
	}

	public function test_a_condition_no_longer_there_is_its_id(): void {
		$this->assertSame( 'gone', Registry::name( 'fee_rule', 'gone' ) );
		$this->assertSame( 'total', Registry::name( 'no_such_set', 'total' ) );
	}
}
