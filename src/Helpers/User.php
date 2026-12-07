<?php
/**
 * User Helper
 *
 * Provides utilities for retrieving user data from condition arguments.
 *
 * @package     SugarCommerce\Conditions\Helpers\Data
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Conditions\Helpers;

use WP_User;

/**
 * Utilities for retrieving user data in conditions.
 *
 * @since 1.0.0
 */
final class User {

	/**
	 * Get user object from args or current user.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return WP_User|null
	 * @since 1.0.0
	 */
	public static function get( array $args ): ?WP_User {
		$user_id = $args['user_id'] ?? get_current_user_id();

		if ( ! $user_id ) {
			return null;
		}

		$user = get_userdata( $user_id );

		return $user ?: null;
	}

	/**
	 * Get the user ID.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return int The user ID, or 0 if not found.
	 * @since 1.0.0
	 */
	public static function get_id( array $args ): int {
		$user = self::get( $args );

		return $user?->ID ?? 0;
	}

	/**
	 * Get the user's roles.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return array<string> Array of role slugs.
	 * @since 1.0.0
	 */
	public static function get_roles( array $args ): array {
		$user = self::get( $args );

		return $user?->roles ?? [];
	}

	/**
	 * Get the user's email address.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string The user's email, or empty string if not found.
	 * @since 1.0.0
	 */
	public static function get_email( array $args ): string {
		$user = self::get( $args );

		return $user?->user_email ?? '';
	}

	/**
	 * Get the user's username (login).
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string The username, or empty string if not found.
	 * @since 1.0.0
	 */
	public static function get_username( array $args ): string {
		$user = self::get( $args );

		return $user?->user_login ?? '';
	}

	/**
	 * Get user account age in the specified unit.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return int The age in the specified unit, or 0 if user not found.
	 * @since 1.0.0
	 */
	public static function get_age( array $args ): int {
		$user = self::get( $args );

		if ( ! $user ) {
			return 0;
		}

		$parsed = Parse::number_unit( $args );

		return DateTime::get_age( $user->user_registered . ' UTC', $parsed['unit'] );
	}

	/**
	 * Get all capabilities the user has.
	 *
	 * The capabilities a rule asks about are answered by `user_can()`, not
	 * read from `allcaps`: that is only what the user's roles grant, so it
	 * missed a capability given through the `user_has_cap` filter (a
	 * membership plugin) or `map_meta_cap`, a super admin on a multisite,
	 * and kept one a filter had taken away.
	 *
	 * @param array $args  The condition arguments.
	 * @param mixed $asked The capabilities the rule asks about, if any.
	 *
	 * @return array<string> Array of capability names.
	 * @since 1.0.0
	 */
	public static function get_capabilities( array $args, mixed $asked = null ): array {
		$user = self::get( $args );

		if ( ! $user ) {
			return [];
		}

		$asked = array_values( array_filter( array_map( 'strval', (array) $asked ), static fn( string $cap ): bool => '' !== $cap ) );
		$held  = array_diff( array_map( 'strval', array_keys( array_filter( (array) $user->allcaps ) ) ), $asked );

		foreach ( $asked as $capability ) {
			if ( user_can( $user, $capability ) ) {
				$held[] = $capability;
			}
		}

		return array_values( array_unique( $held ) );
	}

	/**
	 * Get the user's locale/language.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string The user's locale, or site locale if not set.
	 * @since 1.0.0
	 */
	public static function get_locale( array $args ): string {
		$user = self::get( $args );

		if ( ! $user ) {
			return '';
		}

		$locale = get_user_locale( $user->ID );

		return $locale ?: get_locale();
	}

	/**
	 * Get the number of posts authored by the user.
	 *
	 * @param array  $args      The condition arguments.
	 * @param string $post_type The post type to count.
	 *
	 * @return int The post count.
	 * @since 1.0.0
	 */
	public static function get_post_count( array $args, string $post_type = 'post' ): int {
		$user = self::get( $args );

		if ( ! $user ) {
			return 0;
		}

		return (int) count_user_posts( $user->ID, $post_type, true );
	}

	/**
	 * Get the number of approved comments by the user.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return int The comment count.
	 * @since 1.0.0
	 */
	public static function get_comment_count( array $args ): int {
		$user = self::get( $args );

		if ( ! $user ) {
			return 0;
		}

		return (int) get_comments( [
			'user_id' => $user->ID,
			'status'  => 'approve',
			'count'   => true,
		] );
	}

	/**
	 * Get user meta value as text.
	 *
	 * @param array       $args       The condition arguments.
	 * @param string|null $user_value The user value in format "meta_key:value".
	 *
	 * @return string The meta value or empty string if not found.
	 * @since 1.0.0
	 */
	public static function get_meta_text( array $args, ?string $user_value ): string {
		$user = self::get( $args );

		if ( ! $user ) {
			return '';
		}

		$parsed = Parse::meta( $user_value ?? '' );

		return (string) get_user_meta( $user->ID, $parsed['key'], true );
	}

	/**
	 * Get user meta value as number.
	 *
	 * @param array       $args       The condition arguments.
	 * @param string|null $user_value The user value in format "meta_key:value".
	 *
	 * @return float The meta value or 0 if not found.
	 * @since 1.0.0
	 */
	public static function get_meta_number( array $args, ?string $user_value ): float {
		$user = self::get( $args );

		if ( ! $user ) {
			return 0;
		}

		$parsed = Parse::meta_typed( $user_value ?? '', 'number' );

		return (float) get_user_meta( $user->ID, $parsed['key'], true );
	}

	/**
	 * Get user display name.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function get_display_name( array $args ): string {
		$user = self::get( $args );

		if ( ! $user ) {
			return '';
		}

		return $user->display_name;
	}

	/**
	 * Get the user's first name.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function get_first_name( array $args ): string {
		$user = self::get( $args );

		return $user ? (string) $user->first_name : '';
	}

	/**
	 * Get the user's last name.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function get_last_name( array $args ): string {
		$user = self::get( $args );

		return $user ? (string) $user->last_name : '';
	}

	/**
	 * Get the user's nicename -- the URL-safe slug, not the login.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function get_nicename( array $args ): string {
		$user = self::get( $args );

		return $user ? (string) $user->user_nicename : '';
	}

	/**
	 * Get the website on the user's profile.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function get_website( array $args ): string {
		$user = self::get( $args );

		return $user ? (string) $user->user_url : '';
	}

	/**
	 * Whether the user is a network super admin.
	 *
	 * Always false on a single site, where the role check is the right question
	 * instead.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is_super_admin( array $args ): bool {
		$id = self::get_id( $args );

		return 0 !== $id && is_super_admin( $id );
	}

	/**
	 * Get user registration date.
	 *
	 * @param array $args The condition arguments.
	 *
	 * @return string Date in Y-m-d format.
	 * @since 1.0.0
	 */
	public static function get_date_registered( array $args ): string {
		$user = self::get( $args );

		if ( ! $user ) {
			return '';
		}

		// user_registered is stored in UTC, so it is read back in UTC. date()
		// would reformat it through PHP's timezone, which any plugin can change
		// at runtime -- and a registration date that moves by a day changes
		// what an account-age rule matches.
		$registered = strtotime( $user->user_registered . ' UTC' );

		return false === $registered ? '' : gmdate( 'Y-m-d', $registered );
	}
}
