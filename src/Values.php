<?php
/**
 * Values
 *
 * @package     SugarCommerce\Conditions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Conditions;

use SugarCommerce\Conditions\Rest\Ajax;
use SugarCommerce\Conditions\Rest\Posts;
use SugarCommerce\Conditions\Rest\Terms;
use SugarCommerce\Conditions\Rest\Users;
use WP_Error;

/**
 * What a condition's value looks like, and the values it can take, for
 * whoever writes a rule without the editor: an AI agent, the command line.
 *
 * shape() says how to write a value, as the sanitizer stores it. search()
 * finds the values a picker would offer -- the condition's own options, its
 * own search, or the posts, terms or users it picks from -- through the
 * same queries as the editor's search routes, so both see the same choices.
 *
 * @since 1.0.0
 */
final class Values {

	/**
	 * The types whose values come from a list that search() can read.
	 *
	 * @since 1.0.0
	 */
	public const array LISTED = [ 'select', 'ajax', 'scoped_number', 'post', 'term', 'user' ];

	/**
	 * How a condition's value is written.
	 *
	 * @param array<string, mixed> $config The condition.
	 *
	 * @return array<string, mixed> `value` in words; `multiple`; `options`
	 *                              for a short select; `units`; `search` when
	 *                              search() finds its values.
	 * @since 1.0.0
	 */
	public static function shape( array $config ): array {
		$type     = (string) ( $config['type'] ?? 'text' );
		$multiple = ! empty( $config['multiple'] );
		$itemsed   = in_array( $type, self::LISTED, true );
		$one      = $multiple ? 'a list of values, as search finds them' : 'one value, as search finds it';

		$value = match ( $type ) {
			'boolean'       => 'none: the operator says yes or no',
			'number'        => 'a number',
			'number_unit'   => '{"number": a number, "unit": one of units}',
			'scoped_number' => '{"scope": [picks, as search finds them; empty for everything], "number": a number, "unit": one of units}',
			'text_unit'     => '{"text": text, "unit": one of units}',
			'date'          => 'a date, YYYY-MM-DD',
			'time'          => 'a time, HH:MM on the site’s clock',
			'email'         => 'a list of email addresses or patterns (@example.com, .edu)',
			'ip'            => 'an IP address, a range (192.168.1.0/24) or a wildcard (192.168.1.*), or a list of them',
			'tags'          => 'a list of text',
			'select', 'post', 'term', 'user', 'ajax' => $one,
			default         => 'text',
		};

		$shape = [
			'value'    => $value,
			'multiple' => $multiple,
		];

		$units = self::resolve( $config['units'] ?? [] );

		if ( [] !== $units ) {
			$shape['units'] = array_values( array_map( 'strval', array_column( $units, 'value' ) ) );
		}

		if ( 'select' === $type ) {
			$options = self::options( $config );

			// A short list is given whole; a long one (every country) is
			// searched, as its picker is.
			if ( count( $options ) <= 30 ) {
				$shape['options'] = $options;
			}
		}

		if ( $itemsed ) {
			$shape['search'] = true;
		}

		return $shape;
	}

	/**
	 * The values a condition can take: those matching a search, the ones
	 * asked for by value, or the first few.
	 *
	 * @param string     $set_id       The condition set.
	 * @param string     $condition_id The condition.
	 * @param string     $search       What to look for.
	 * @param array|null $wanted       Values to look up instead.
	 *
	 * @return array<int, array{value: mixed, label: mixed}>|WP_Error
	 * @since 1.0.0
	 */
	public static function search( string $set_id, string $condition_id, string $search = '', ?array $wanted = null ): array|WP_Error {
		$config = Registry::get_conditions_raw( $set_id )[ $condition_id ] ?? null;

		if ( ! is_array( $config ) ) {
			return new WP_Error( 'invalid_condition', __( 'Invalid condition ID.', 'sugarcommerce' ), [ 'status' => 400 ] );
		}

		$wanted = null === $wanted ? null : array_values( array_map( 'strval', $wanted ) );

		return match ( (string) ( $config['type'] ?? 'text' ) ) {
			'ajax', 'scoped_number' => Ajax::find( $set_id, $condition_id, $search, $wanted ),
			'post'                  => Posts::find( (string) ( $config['post_type'] ?? 'post' ), $search, $wanted ),
			'term'                  => Terms::find( (string) ( $config['taxonomy'] ?? 'category' ), $search, $wanted ),
			'user'                  => Users::find( implode( ',', (array) ( $config['role'] ?? [] ) ), $search, $wanted ),
			'select'                => self::matching( self::options( $config ), $search, $wanted ),
			default                 => new WP_Error( 'not_listed', __( 'This condition takes a value you write: there is no list to look in.', 'sugarcommerce' ), [ 'status' => 400 ] ),
		};
	}

	/**
	 * A select's options as value and label, whichever way they were given.
	 *
	 * @param array<string, mixed> $config The condition.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	public static function options( array $config ): array {
		$options = [];

		foreach ( self::resolve( $config['options'] ?? [] ) as $key => $option ) {
			$options[] = is_array( $option )
				? [
					'value' => (string) ( $option['value'] ?? $key ),
					'label' => (string) ( $option['label'] ?? $option['value'] ?? $key ),
				]
				: [
					'value' => (string) $key,
					'label' => (string) $option,
				];
		}

		return $options;
	}

	/**
	 * Options whose value or label contains the search, or whose value was
	 * asked for; the first twenty with neither.
	 *
	 * @param array<int, array{value: string, label: string}> $options The options.
	 * @param string                                           $search  What to look for.
	 * @param array<int, string>|null                          $wanted Values to look up instead.
	 *
	 * @return array<int, array{value: string, label: string}>
	 * @since 1.0.0
	 */
	private static function matching( array $options, string $search, ?array $wanted ): array {
		$search = trim( $search );

		if ( '' !== $search ) {
			$options = array_filter(
				$options,
				static fn( array $option ): bool => false !== stripos( $option['label'], $search ) || false !== stripos( $option['value'], $search )
			);
		} elseif ( null !== $wanted ) {
			$options = array_filter( $options, static fn( array $option ): bool => in_array( $option['value'], $wanted, true ) );
		} else {
			$options = array_slice( $options, 0, 20 );
		}

		return array_values( $options );
	}

	/**
	 * A list given as is, or by a callable.
	 *
	 * @param mixed $items The list, or what returns it.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	private static function resolve( mixed $items ): array {
		if ( is_callable( $items ) ) {
			$items = call_user_func( $items );
		}

		return is_array( $items ) ? $items : [];
	}
}
