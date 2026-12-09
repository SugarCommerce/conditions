<?php
/**
 * The titles a saved rule's posts, terms and users are drawn with.
 *
 * @package SugarCommerce\Conditions
 */

declare( strict_types=1 );

namespace SugarCommerce\Conditions\Tests\Admin;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Conditions\Admin\Editor;
use SugarCommerce\Conditions\Admin\Labels;
use SugarCommerce\Conditions\Conditions;
use SugarCommerce\Conditions\Registry;
use WP_Post;

/**
 * A saved product reads as its title when the editor loads, not as "6045":
 * looked up for every rule at once, one query per kind.
 */
final class LabelsTest extends TestCase {

	/**
	 * The conditions a set might have: two post pickers of different post
	 * types, a term picker, a user picker and a plain text field.
	 */
	private const array CONDITIONS = [
		'product'  => [
			'type'      => 'post',
			'post_type' => 'download',
		],
		'page'     => [
			'type'      => 'post',
			'post_type' => 'page',
		],
		'category' => [
			'type'     => 'term',
			'taxonomy' => 'download_category',
		],
		'customer' => [ 'type' => 'user' ],
		'coupon'   => [ 'type' => 'text' ],
	];

	protected function setUp(): void {
		Conditions::reset();
		wpc_reset();
	}

	protected function tearDown(): void {
		Conditions::reset();
		wpc_reset();
	}

	/**
	 * Every group's posts in one query, their terms in one and their users
	 * in one, whatever the number of rules.
	 */
	public function test_saved_ids_are_named_in_one_query_per_kind(): void {
		$GLOBALS['wpc_posts']     = [ new WP_Post( 6045, 'Summer Pack', 'download' ), new WP_Post( 12, '', 'page' ) ];
		$GLOBALS['wpc_term_rows'] = [ (object) [ 'term_id' => 3, 'name' => 'Drums' ] ];
		$GLOBALS['wpc_user_rows'] = [ (object) [ 'ID' => 1, 'display_name' => 'Ann' ] ];

		$labels = Labels::for_groups(
			[
				[
					'rules' => [
						[ 'condition' => 'product', 'value' => [ '6045', '7000' ] ],
						[ 'condition' => 'coupon', 'value' => '6045' ],
						[ 'condition' => 'customer', 'value' => '1' ],
					],
				],
				[
					'rules' => [
						[ 'condition' => 'product', 'value' => '6045' ],
						[ 'condition' => 'page', 'value' => 12 ],
						[ 'condition' => 'category', 'value' => [ 3, 'not-an-id', 0 ] ],
					],
				],
			],
			self::CONDITIONS
		);

		$this->assertSame(
			[
				'post' => [
					6045 => 'Summer Pack',
					12   => '#12',
				],
				'term' => [ 3 => 'Drums' ],
				'user' => [ 1 => 'Ann' ],
			],
			$labels
		);

		$this->assertCount( 1, $GLOBALS['wpc_calls']['get_posts'] );
		$this->assertCount( 1, $GLOBALS['wpc_calls']['get_terms'] );
		$this->assertCount( 1, $GLOBALS['wpc_calls']['get_users'] );

		$posts = $GLOBALS['wpc_calls']['get_posts'][0][0];

		$this->assertSame( [ 6045, 7000, 12 ], $posts['post__in'] );
		$this->assertSame( [ 'download', 'page' ], $posts['post_type'] );
		$this->assertSame( 'any', $posts['post_status'], 'A draft product is named too.' );
		$this->assertSame( 3, $posts['posts_per_page'] );
		$this->assertSame( [ 3 ], $GLOBALS['wpc_calls']['get_terms'][0][0]['include'] );
		$this->assertSame( [ 'download_category' ], $GLOBALS['wpc_calls']['get_terms'][0][0]['taxonomy'] );
		$this->assertSame( [ 1 ], $GLOBALS['wpc_calls']['get_users'][0][0]['include'] );
	}

	/**
	 * No searched values, no queries.
	 */
	public function test_nothing_to_name_asks_nothing(): void {
		$labels = Labels::for_groups( [ [ 'rules' => [ [ 'condition' => 'coupon', 'value' => '6045' ] ] ] ], self::CONDITIONS );

		$this->assertSame(
			[
				'post' => [],
				'term' => [],
				'user' => [],
			],
			$labels
		);
		$this->assertArrayNotHasKey( 'get_posts', $GLOBALS['wpc_calls'] );
		$this->assertArrayNotHasKey( 'get_terms', $GLOBALS['wpc_calls'] );
		$this->assertArrayNotHasKey( 'get_users', $GLOBALS['wpc_calls'] );
	}

	/**
	 * The editor hands the builder the titles with the saved groups.
	 */
	public function test_the_editor_draws_the_titles_with_the_saved_rule(): void {
		Conditions::register(
			'purchase_rule',
			[
				'conditions' => [
					'product' => [
						'label'     => 'Product',
						'group'     => 'Cart',
						'type'      => 'post',
						'post_type' => 'download',
						'multiple'  => true,
					],
				],
			]
		);

		$GLOBALS['wpc_posts'] = [ new WP_Post( 6045, 'Summer Pack', 'download' ) ];
		$GLOBALS['wpc_post_meta'][7][ Registry::META_KEY ] = [
			[ 'rules' => [ [ 'condition' => 'product', 'operator' => 'any', 'value' => [ '6045' ] ] ] ],
		];

		ob_start();
		Editor::render( new WP_Post( 7, 'Rule', 'purchase_rule' ), [ 'args' => [ 'set_id' => 'purchase_rule' ] ] );
		$html = (string) ob_get_clean();

		$this->assertMatchesRegularExpression( '/data-labels=\'([^\']*)\'/', $html );
		preg_match( '/data-labels=\'([^\']*)\'/', $html, $match );

		$this->assertSame(
			[
				'post' => [ '6045' => 'Summer Pack' ],
				'term' => [],
				'user' => [],
			],
			json_decode( html_entity_decode( $match[1], ENT_QUOTES ), true )
		);
	}
}
