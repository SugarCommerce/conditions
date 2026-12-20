<?php
/**
 * The cheap checks on a billing form: boxes, door numbers and names.
 *
 * @package SugarCommerce\Conditions
 */

declare( strict_types=1 );

namespace SugarCommerce\Conditions\Tests\Helpers;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SugarCommerce\Conditions\Helpers\Address;

/**
 * Class AddressTest
 */
final class AddressTest extends TestCase {

	/**
	 * A box in the languages a shop sees most, wherever it sits in the line.
	 *
	 * @param string $address The address line.
	 * @param bool   $box     Whether it is a box.
	 */
	#[DataProvider( 'boxes' )]
	public function test_a_post_office_box_is_found( string $address, bool $box ): void {
		$this->assertSame( $box, Address::is_po_box( $address ) );
	}

	/**
	 * Address lines and whether each is a box.
	 *
	 * @return array<string, array{string, bool}>
	 */
	public static function boxes(): array {
		return [
			'P.O. Box'           => [ 'P.O. Box 123', true ],
			'PO Box, lower case' => [ 'po box 9', true ],
			'POBox'              => [ 'POBox 12', true ],
			'Post Office Box'    => [ 'Post Office Box 4', true ],
			'Dutch'              => [ 'Postbus 1200', true ],
			'German'             => [ 'Postfach 10 20 30', true ],
			'Spanish'            => [ 'Apartado 55', true ],
			'after a comma'      => [ 'Unit 4, PO Box 7', true ],
			'a street'           => [ '12 Box Lane', false ],
			'a word containing'  => [ 'Shipbox House, 3 Quay Road', false ],
		];
	}

	/**
	 * A door number is any digit, in any script.
	 */
	public function test_a_street_number_is_any_digit(): void {
		$this->assertTrue( Address::has_street_number( '221B Baker Street' ) );
		$this->assertTrue( Address::has_street_number( 'Flat ٣, Main Road' ) );
		$this->assertFalse( Address::has_street_number( 'Rose Cottage, Mill Lane' ) );
	}

	/**
	 * The same name twice, case, spaces and marks ignored; an empty name is
	 * not a repeated one.
	 */
	public function test_identical_names(): void {
		$this->assertTrue( Address::names_identical( 'Test', 'test' ) );
		$this->assertTrue( Address::names_identical( 'Mary-Jo', 'mary jo' ) );
		$this->assertFalse( Address::names_identical( 'Mary', 'Smith' ) );
		$this->assertFalse( Address::names_identical( '', '' ) );
	}

	/**
	 * A name of three letters or more in the email's local part, or the
	 * first initial and the surname.
	 */
	public function test_a_name_in_the_email(): void {
		$this->assertTrue( Address::name_matches_email( 'Sarah', 'Jones', 'sarah.j@example.com' ) );
		$this->assertTrue( Address::name_matches_email( 'Sarah', 'Jones', 'jones1990@example.com' ) );
		$this->assertTrue( Address::name_matches_email( 'Sarah', 'Jones', 'sjones@example.com' ) );
		$this->assertFalse( Address::name_matches_email( 'Al', 'Wu', 'alwu@example.com' ), 'Two letters are too few to say.' );
		$this->assertFalse( Address::name_matches_email( 'Sarah', 'Jones', 'xk29@example.com' ) );
		$this->assertFalse( Address::name_matches_email( 'Sarah', 'Jones', 'not-an-email' ) );
	}
}
