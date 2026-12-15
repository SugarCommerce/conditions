<?php
/**
 * A set whose rules the caller keeps: no post type, the builder drawn in the
 * caller's own form, the groups read back from it.
 *
 * @package SugarCommerce\Conditions
 */

declare( strict_types=1 );

namespace SugarCommerce\Conditions\Tests\Admin;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Conditions\Admin\Editor;
use SugarCommerce\Conditions\Conditions;
use SugarCommerce\Conditions\Registry;
use SugarCommerce\Plugin\Assets as PackageAssets;
use WP_Error;

/**
 * Class KeptElsewhereTest
 */
final class KeptElsewhereTest extends TestCase {

	protected function setUp(): void {
		Conditions::reset();
		wpc_reset();
		PackageAssets::clear_cache();
		$GLOBALS['wpc_caps'] = [ 'manage_shop_discounts' ];

		Conditions::use_prefix( 'shop' );
		Conditions::register(
			'auto_discount',
			[
				'post_type'  => false,
				'capability' => 'manage_shop_discounts',
				'conditions' => [ 'user_agent' ],
			]
		);
	}

	protected function tearDown(): void {
		$_POST = [];
		Conditions::reset();
		wpc_reset();
		PackageAssets::clear_cache();
	}

	/**
	 * No post type, no meta box: the caller has its own screen.
	 */
	public function test_no_post_type_is_registered(): void {
		$this->assertEmpty( $GLOBALS['wpc_calls']['register_post_type'] ?? [] );
		$this->assertNull( Registry::get_post_type_instance( 'auto_discount' ) );
		$this->assertNull( Registry::get_meta_box_instance( 'auto_discount' ) );
		$this->assertNotNull( Registry::get_condition( 'auto_discount', 'user_agent' ), 'The conditions are still the set\'s.' );
	}

	/**
	 * The builder draws with the groups handed to it and the set's nonce.
	 */
	public function test_the_builder_draws_the_groups_given(): void {
		$groups = [ [ 'rules' => [ [ 'condition' => 'user_agent', 'operator' => '==', 'value' => 'curl' ] ] ] ];

		ob_start();
		Conditions::editor( 'auto_discount', $groups );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'data-set-id="auto_discount"', $html );
		$this->assertStringContainsString( 'data-build="shop-conditions-admin"', $html );
		$this->assertStringContainsString( 'name="conditions_nonce"', $html );
		$this->assertStringContainsString( htmlspecialchars( (string) json_encode( $groups ), ENT_QUOTES ), $html );
	}

	/**
	 * The scripts load on whatever screen asks, keyed by the set.
	 */
	public function test_the_scripts_load_where_asked(): void {
		Conditions::enqueue_editor( 'auto_discount' );

		$this->assertSame( [ 'shop-conditions-select2', 'shop-conditions-admin' ], array_column( $GLOBALS['wpc_calls']['wp_enqueue_script'], 0 ) );
		$this->assertStringContainsString( '["shop-conditions-admin"]["auto_discount"]={', $GLOBALS['wpc_calls']['wp_add_inline_script'][0][1] );
	}

	/**
	 * Posted groups come back sanitized and unslashed, with the set's nonce.
	 */
	public function test_posted_groups_are_read_back(): void {
		$_POST = wp_slash(
			[
				'conditions_nonce' => wp_create_nonce( Editor::nonce_action( 'auto_discount' ) ),
				'_conditions'      => [
					'g1' => [
						'rules' => [
							'r1' => [
								'condition' => 'user_agent',
								'operator'  => 'regex',
								'value'     => '/^curl\/\d+$/i',
							],
						],
					],
				],
			]
		);

		$groups = Conditions::posted( 'auto_discount', 12 );

		$this->assertSame( '/^curl\/\d+$/i', $groups[0]['rules'][0]['value'] );
	}

	/**
	 * Another set's nonce, or no capability, reads nothing.
	 */
	public function test_posted_needs_the_nonce_and_capability(): void {
		$_POST = [
			'conditions_nonce' => wp_create_nonce( Editor::nonce_action( 'other_set' ) ),
			'_conditions'      => [ 'g1' => [ 'rules' => [ 'r1' => [ 'condition' => 'user_agent', 'operator' => '==', 'value' => 'x' ] ] ] ],
		];

		$this->assertNull( Conditions::posted( 'auto_discount' ) );

		$_POST['conditions_nonce'] = wp_create_nonce( Editor::nonce_action( 'auto_discount' ) );
		$GLOBALS['wpc_caps']       = [];

		$this->assertNull( Conditions::posted( 'auto_discount' ) );
	}

	/**
	 * A condition that cannot be saved comes back as a refusal naming it,
	 * not as fewer groups; submitted() hands over what was typed.
	 */
	public function test_posted_refuses_what_cannot_be_saved(): void {
		$_POST = wp_slash(
			[
				'conditions_nonce' => wp_create_nonce( Editor::nonce_action( 'auto_discount' ) ),
				'_conditions'      => [
					'g1' => [
						'rules' => [
							'r1' => [
								'condition' => 'from_a_switched_off_add_on',
								'operator'  => '==',
								'value'     => "O'Brien",
							],
						],
					],
				],
			]
		);

		$refused = Conditions::posted( 'auto_discount', 12 );

		$this->assertInstanceOf( WP_Error::class, $refused );
		$this->assertSame( 'from_a_switched_off_add_on', $refused->get_error_data()['condition'] );
		$this->assertSame( 'unknown_condition', $refused->get_error_data()['reason'] );

		$typed = Conditions::submitted( 'auto_discount', 12 );

		$this->assertSame( "O'Brien", $typed['g1']['rules']['r1']['value'] );
	}
}
