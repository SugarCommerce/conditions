<?php
/**
 * Match Result Collection
 *
 * Collection of match results from checking all rules.
 *
 * @package     SugarCommerce\Conditions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Conditions\Models;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use Traversable;

/**
 * Collection of MatchResult objects.
 *
 * @since 1.0.0
 */
final readonly class MatchResults implements Countable, IteratorAggregate {

	/**
	 * Array of match results.
	 *
	 * @var MatchResult[]
	 */
	private array $results;

	/**
	 * Hold the matches, as a list whatever keys they came with.
	 *
	 * @param MatchResult[] $results Array of match results.
	 *
	 * @since 1.0.0
	 */
	public function __construct( array $results = [] ) {
		// A list, whatever it was given. filter() hands back array_filter()'s
		// result, which keeps the original keys, and get_first() reads [0] --
		// so a filtered collection with one match said it had one and then
		// answered null.
		$this->results = array_values( $results );
	}

	/**
	 * Check if any matches were found.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function has_matches(): bool {
		return ! empty( $this->results );
	}

	/**
	 * Get the count of matches.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	#[\Override]
	public function count(): int {
		return count( $this->results );
	}

	/**
	 * Get all match results.
	 *
	 * @return MatchResult[]
	 * @since 1.0.0
	 */
	public function get_all(): array {
		return $this->results;
	}

	/**
	 * Get the first match result.
	 *
	 * @return MatchResult|null
	 * @since 1.0.0
	 */
	public function get_first(): ?MatchResult {
		return $this->results[0] ?? null;
	}

	/**
	 * Get the last match result.
	 *
	 * @return MatchResult|null
	 * @since 1.0.0
	 */
	public function get_last(): ?MatchResult {
		if ( empty( $this->results ) ) {
			return null;
		}

		return $this->results[ count( $this->results ) - 1 ];
	}

	/**
	 * Get all matched rule IDs.
	 *
	 * @return int[]
	 * @since 1.0.0
	 */
	public function get_rule_ids(): array {
		return array_filter(
			array_map(
				fn( MatchResult $result ) => $result->get_rule_id(),
				$this->results
			)
		);
	}

	/**
	 * Get all matched rule titles.
	 *
	 * @return string[]
	 * @since 1.0.0
	 */
	public function get_rule_titles(): array {
		return array_filter(
			array_map(
				fn( MatchResult $result ) => $result->get_rule_title(),
				$this->results
			)
		);
	}

	/**
	 * Get all matched rule posts.
	 *
	 * @return \WP_Post[]
	 * @since 1.0.0
	 */
	public function get_rules(): array {
		return array_filter(
			array_map(
				fn( MatchResult $result ) => $result->get_rule(),
				$this->results
			)
		);
	}

	/**
	 * Get iterator for foreach.
	 *
	 * @return Traversable
	 * @since 1.0.0
	 */
	#[\Override]
	public function getIterator(): Traversable {
		return new ArrayIterator( $this->results );
	}

	/**
	 * Check if collection is empty.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function is_empty(): bool {
		return empty( $this->results );
	}

	/**
	 * Filter results by a callback.
	 *
	 * @param callable $callback Filter callback.
	 *
	 * @return self
	 * @since 1.0.0
	 */
	public function filter( callable $callback ): self {
		return new self( array_filter( $this->results, $callback ) );
	}

	/**
	 * Map results through a callback.
	 *
	 * @param callable $callback Map callback.
	 *
	 * @return array
	 * @since 1.0.0
	 */
	public function map( callable $callback ): array {
		return array_map( $callback, $this->results );
	}
}
