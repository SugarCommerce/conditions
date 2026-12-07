<?php
/**
 * Match Result
 *
 * Represents the result of a condition evaluation.
 *
 * @package     SugarCommerce\Conditions
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Conditions\Models;

use WP_Post;

/**
 * Contains the result of matching conditions.
 *
 * @since 1.0.0
 */
final readonly class MatchResult {

	/**
	 * A result: the shape only, read through the methods below.
	 *
	 * @param bool         $matched Whether a match was found.
	 * @param WP_Post|null $rule    The matched rule post.
	 * @param array|null   $group   The matched condition group.
	 *
	 * @since 1.0.0
	 */
	public function __construct(
		private bool $matched,
		private ?WP_Post $rule = null,
		private ?array $group = null
	) {
	}

	/**
	 * Check if conditions matched.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function matched(): bool {
		return $this->matched;
	}

	/**
	 * Get the matched rule post.
	 *
	 * @return WP_Post|null
	 * @since 1.0.0
	 */
	public function get_rule(): ?WP_Post {
		return $this->rule;
	}

	/**
	 * Get the matched rule ID.
	 *
	 * @return int|null
	 * @since 1.0.0
	 */
	public function get_rule_id(): ?int {
		return $this->rule?->ID;
	}

	/**
	 * Get the matched rule title.
	 *
	 * @return string|null
	 * @since 1.0.0
	 */
	public function get_rule_title(): ?string {
		return $this->rule?->post_title;
	}

	/**
	 * Get the matched condition group.
	 *
	 * @return array|null
	 * @since 1.0.0
	 */
	public function get_matched_group(): ?array {
		return $this->group;
	}

	/**
	 * Get post meta from the matched rule.
	 *
	 * @param string $key    Meta key.
	 * @param bool   $single Whether to return a single value.
	 *
	 * @return mixed
	 * @since 1.0.0
	 */
	public function get_rule_meta( string $key, bool $single = true ): mixed {
		if ( ! $this->rule ) {
			return null;
		}

		return get_post_meta( $this->rule->ID, $key, $single );
	}
}
