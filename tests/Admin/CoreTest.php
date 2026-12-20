<?php
/**
 * Where the library hands a job to WordPress core: the trash notice, the
 * REST check, and reading a list from a request.
 *
 * @package SugarCommerce\Conditions
 */

declare( strict_types=1 );

namespace SugarCommerce\Conditions\Tests\Admin;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Conditions\Admin\PostType;
use SugarCommerce\Conditions\Conditions;
use SugarCommerce\Conditions\Helpers\Context;
use SugarCommerce\Conditions\Rest\Ajax;
use WP_REST_Request;

/**
 * Class CoreTest
 */
final class CoreTest extends TestCase {

	/**
	 * A clean slate.
	 */
	protected function setUp(): void {
		Conditions::reset();
		wpc_reset();
		$_GET = [];
	}

	/**
	 * And another for the next test.
	 */
	protected function tearDown(): void {
		Conditions::reset();
		wpc_reset();
		$_GET = [];
	}

	/**
	 * The trash notice is core's success notice, dismissible, with the undo
	 * link inside its paragraph.
	 */
	public function test_the_trash_notice_is_cores(): void {
		$post_type = new PostType(
			'fee_rule',
			[
				'labels' => [
					'singular' => 'Fee Rule',
					'plural'   => 'Fee Rules',
				],
			]
		);

		$_GET = [
			'fee_rule_trashed' => '1',
			'ids'              => '7',
		];

		ob_start();
		$post_type->display_trash_notice();
		$one = (string) ob_get_clean();

		$this->assertSame(
			'<div class="notice notice-success is-dismissible"><p>1 fee rule moved to the Trash. <a href="https://shop.example/wp-admin/post.php?action=untrash&amp;post=7&amp;_wpnonce=nonce">Undo</a></p></div>',
			$one
		);

		$_GET['ids'] = '7,8';

		ob_start();
		$post_type->display_trash_notice();
		$this->assertStringContainsString( '2 fee rules moved to the Trash. <a href="https://shop.example/wp-admin/edit.php?post_status=trash&amp;post_type=fee_rule">', (string) ob_get_clean() );
	}

	/**
	 * The trashed ids are read as core reads a list of ids, and as the
	 * field engine's Value::ids() does: each a positive id, each once.
	 *
	 * @param mixed      $ids    What `ids` carried.
	 * @param array<int> $expect The ids the notice is about.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'idsProvider' )]
	public function test_the_trashed_ids_are_read_the_way_core_reads_them( mixed $ids, array $expect ): void {
		$post_type = new PostType(
			'fee_rule',
			[
				'labels' => [
					'singular' => 'Fee Rule',
					'plural'   => 'Fee Rules',
				],
			]
		);

		$_GET = [
			'fee_rule_trashed' => '1',
			'ids'              => $ids,
		];

		ob_start();
		$post_type->display_trash_notice();
		$html = (string) ob_get_clean();

		if ( [] === $expect ) {
			$this->assertSame( '', $html, 'No ids, no notice.' );
		} elseif ( 1 === count( $expect ) ) {
			$this->assertStringContainsString( '1 fee rule moved to the Trash. <a href="https://shop.example/wp-admin/post.php?action=untrash&amp;post=' . $expect[0] . '&amp;', $html );
		} else {
			$this->assertStringContainsString( count( $expect ) . ' fee rules moved to the Trash.', $html );
		}
	}

	/**
	 * The one rule for a list of ids, the same table as fields' ValueTest
	 * but for its object: a query string holds only text and lists.
	 *
	 * @return array<string, array{0: mixed, 1: array<int>}>
	 */
	public static function idsProvider(): array {
		return [
			'a list'                   => [ [ 1, 2, 3 ], [ 1, 2, 3 ] ],
			'a list of strings'        => [ [ '1', '2', '3' ], [ 1, 2, 3 ] ],
			'commas'                   => [ '1,2,3', [ 1, 2, 3 ] ],
			'commas and spaces'        => [ '1, 2 3', [ 1, 2, 3 ] ],
			'one number'               => [ 7, [ 7 ] ],
			'each once'                => [ '3,3,4,3', [ 3, 4 ] ],
			'no zero'                  => [ [ 0, 4, '' ], [ 4 ] ],
			'a minus is dropped'       => [ '-5', [ 5 ] ],
			'not a number'             => [ 'abc', [] ],
			'non-scalars in a list'    => [ [ [ 1 ], 2, new \stdClass() ], [ 2 ] ],
			'empty'                    => [ '', [] ],
			'null'                     => [ null, [] ],
		];
	}

	/**
	 * Whether this is a REST request is core's answer, unless the arguments
	 * say.
	 */
	public function test_is_rest_asks_core(): void {
		$this->assertFalse( Context::is_rest() );
		$this->assertTrue( Context::is_rest( [ 'is_rest' => true ] ) );
	}

	/**
	 * The ids an ajax picker asks to have labelled are read as core reads a
	 * list: commas or spaces, nothing empty.
	 */
	public function test_the_ajax_endpoint_reads_ids_as_a_list(): void {
		$asked = null;

		Conditions::register(
			'fee_rule',
			[
				'conditions' => [
					'product' => [
						'type' => 'ajax',
						'ajax' => static function ( $search, $ids ) use ( &$asked ): array {
							$asked = $ids;

							return [ 7 => 'Seven' ];
						},
					],
				],
			]
		);

		Ajax::handle(
			new WP_REST_Request(
				[
					'set_id'       => 'fee_rule',
					'condition_id' => 'product',
					'search'       => '',
					'include'      => ' 7, 8 ,,9 ',
				]
			)
		);

		$this->assertSame( [ '7', '8', '9' ], $asked );
	}

	/**
	 * A picker opened before anything is typed sends no search: the callback
	 * is asked with an empty string, as its type says, not a null.
	 */
	public function test_the_ajax_endpoint_searches_for_nothing_as_an_empty_string(): void {
		$asked = [];

		Conditions::register(
			'fee_rule',
			[
				'conditions' => [
					'customer' => [
						'type' => 'ajax',
						'ajax' => static function ( string $search, ?array $ids = null ) use ( &$asked ): array {
							$asked[] = [ $search, $ids ];

							return [ [ 'value' => 'a@b.c', 'label' => 'Ann' ] ];
						},
					],
				],
			]
		);

		$opened = Ajax::handle( new WP_REST_Request( [ 'set_id' => 'fee_rule', 'condition_id' => 'customer' ] ) );
		$label  = Ajax::handle( new WP_REST_Request( [ 'set_id' => 'fee_rule', 'condition_id' => 'customer', 'include' => 'a@b.c' ] ) );

		$this->assertSame( [ [ 'value' => 'a@b.c', 'label' => 'Ann' ] ], $opened );
		$this->assertSame( $opened, $label );
		$this->assertSame( [ [ '', null ], [ '', [ 'a@b.c' ] ] ], $asked );
	}

	/**
	 * A search may answer `value => label`, as its comment always said: the
	 * key is the value, and the answer is a list, so it reaches the picker
	 * as a JSON array. A plain list of strings is each its own value.
	 */
	public function test_a_search_answering_value_to_label_keeps_its_values(): void {
		Conditions::register(
			'fee_rule',
			[
				'conditions' => [
					'product' => [
						'type' => 'ajax',
						'ajax' => static fn(): array => [
							7  => 'Seven',
							12 => 'Twelve',
						],
					],
					'email'   => [
						'type' => 'ajax',
						'ajax' => static fn(): array => [ 'a@b.c', 'd@e.f' ],
					],
				],
			]
		);

		$this->assertSame(
			[
				[
					'value' => 7,
					'label' => 'Seven',
				],
				[
					'value' => 12,
					'label' => 'Twelve',
				],
			],
			Ajax::handle( new WP_REST_Request( [ 'set_id' => 'fee_rule', 'condition_id' => 'product' ] ) )
		);
		$this->assertSame(
			[
				[
					'value' => 'a@b.c',
					'label' => 'a@b.c',
				],
				[
					'value' => 'd@e.f',
					'label' => 'd@e.f',
				],
			],
			Ajax::handle( new WP_REST_Request( [ 'set_id' => 'fee_rule', 'condition_id' => 'email' ] ) )
		);
	}

	/**
	 * A number over a scope picks its scope through the same search: the
	 * route answers it as it answers an ajax picker. Any other type is
	 * still refused.
	 */
	public function test_a_number_over_a_scope_searches_its_picks(): void {
		Conditions::register(
			'fee_rule',
			[
				'conditions' => [
					'weight_of'  => [
						'type' => 'scoped_number',
						'ajax' => static fn( string $search, ?array $ids = null ): array => [ [ 'value' => 'class:3', 'label' => 'Shipping class: Bulky' ] ],
					],
					'plain_text' => [
						'type' => 'text',
						'ajax' => static fn(): array => [],
					],
				],
			]
		);

		$this->assertSame(
			[ [ 'value' => 'class:3', 'label' => 'Shipping class: Bulky' ] ],
			Ajax::handle( new WP_REST_Request( [ 'set_id' => 'fee_rule', 'condition_id' => 'weight_of', 'include' => 'class:3' ] ) )
		);
		$this->assertSame( 'invalid_ajax_type', Ajax::handle( new WP_REST_Request( [ 'set_id' => 'fee_rule', 'condition_id' => 'plain_text' ] ) )->get_error_code() );
	}
}
