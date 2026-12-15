<?php
/**
 * Editor
 *
 * The rule builder inside a set's meta box: groups of conditions, each a
 * condition, an operator and a value.
 *
 * @package     SugarCommerce\Conditions\Admin
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Conditions\Admin;

use SugarCommerce\Conditions\Conditions;
use SugarCommerce\Conditions\Registry;
use WP_Error;
use WP_Post;

/**
 * Renders the markup and the templates the builder script copies.
 *
 * @since 1.0.0
 */
final class Editor {

	/**
	 * The nonce action for saving a set's rules.
	 *
	 * @param string $set_id The set.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function nonce_action( string $set_id ): string {
		return 'save_conditions_' . $set_id;
	}

	/**
	 * The groups the builder posted for a set, sanitized -- or why not.
	 *
	 * Null unless the form carries the set's nonce and the user holds the
	 * set's capability -- so a form for one set cannot write another's. A
	 * WP_Error when a condition cannot be saved as posted (see
	 * Sanitizer::sanitize_conditions()): keep what was stored, and tell the
	 * owner why.
	 *
	 * Unslashed, then sanitized per condition. Not slashed again: a caller
	 * writing through update_post_meta() or another meta function that
	 * unslashes what it is given passes wp_slash( $groups ), or a regex rule
	 * loses its backslashes on the way in.
	 *
	 * @param string $set_id    The set.
	 * @param int    $object_id The object being saved, for the capability check.
	 *
	 * @return array|WP_Error|null
	 * @since 1.0.0
	 */
	public static function posted( string $set_id, int $object_id = 0 ): array|WP_Error|null {
		$raw = self::submitted( $set_id, $object_id );

		return null === $raw ? null : Sanitizer::sanitize_conditions( $raw, Registry::get_conditions_raw( $set_id ) );
	}

	/**
	 * The groups the builder posted for a set, unslashed and not yet sanitized.
	 *
	 * For a caller that sanitizes them itself, on its own save path, and
	 * draws them again as typed when that save is refused. Null unless the
	 * form carries the set's nonce and the user holds the set's capability.
	 *
	 * @param string $set_id    The set.
	 * @param int    $object_id The object being saved, for the capability check.
	 *
	 * @return array|null
	 * @since 1.0.0
	 */
	public static function submitted( string $set_id, int $object_id = 0 ): ?array {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a nonce is compared, not stored.
		$nonce = isset( $_POST['conditions_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['conditions_nonce'] ) ) : '';

		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::nonce_action( $set_id ) ) ) {
			return null;
		}

		$config     = Registry::get_set( $set_id ) ?? [];
		$capability = (string) ( $config['capability'] ?? 'manage_options' );

		if ( ! ( $object_id > 0 ? current_user_can( $capability, $object_id ) : current_user_can( $capability ) ) ) {
			return null;
		}

		// Unslash before sanitizing, not after. WordPress slashes every value in
		// $_POST, and these are rule values an admin typed: a regex condition
		// like /^buyer\@example\.com$/ comes back with its backslashes doubled
		// and gains another pair on every re-save, until the pattern no longer
		// matches anything. Values with an apostrophe have the same problem.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the caller sanitizes: Sanitizer::sanitize_conditions(), per condition.
		$raw = isset( $_POST['_conditions'] ) ? wp_unslash( $_POST['_conditions'] ) : [];

		return is_array( $raw ) ? $raw : [];
	}

	/**
	 * The titles of the posts, terms and users the groups hold, as the
	 * builder reads them: id => title by kind, each an object in JSON.
	 *
	 * @param array                $saved      The groups.
	 * @param array<string, array> $conditions The set's conditions.
	 *
	 * @return array<string, object>
	 * @since 1.0.0
	 */
	private static function labels( array $saved, array $conditions ): array {
		return array_map( static fn( array $labels ): object => (object) $labels, Labels::for_groups( $saved, $conditions ) );
	}

	/**
	 * Render the meta box.
	 *
	 * @param WP_Post $post    The post object.
	 * @param array   $metabox Metabox arguments.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function render( WP_Post $post, array $metabox ): void {
		$saved = get_post_meta( $post->ID, Registry::META_KEY, true );

		self::output( (string) ( $metabox['args']['set_id'] ?? '' ), is_array( $saved ) ? $saved : [] );
	}

	/**
	 * Draw the builder for a set, holding these groups.
	 *
	 * Anywhere a form is submitted: the meta box above, or the edit screen of
	 * whatever object a caller keeps its rules on. The rows post as
	 * `_conditions`, with the set's nonce as `conditions_nonce`.
	 *
	 * @param string $set_id The set.
	 * @param array  $saved  The groups to show, as the editor saves them.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function output( string $set_id, array $saved ): void {
		$conditions  = Registry::get_conditions( $set_id );
		$config      = Registry::get_set( $set_id );
		$description = $config['description'] ?? '';

		// Nonce for security
		wp_nonce_field( self::nonce_action( $set_id ), 'conditions_nonce' );

		// data-build names this copy of the library by its script's handle:
		// another plugin's copy, loaded on the same page, leaves the builder
		// alone. Its templates are inside it, so a builder copies its own
		// set's rows and never another's.
		?>
		<div class="conditions-builder" data-set-id="<?php echo esc_attr( $set_id ); ?>" data-build="<?php echo esc_attr( Conditions::handle( 'admin' ) ); ?>">
			<?php if ( ! empty( $description ) ) : ?>
				<p class="description">
					<?php echo esc_html( $description ); ?>
				</p>
			<?php endif; ?>

			<div class="condition-groups" data-conditions='<?php echo esc_attr( wp_json_encode( $saved ) ); ?>' data-labels='<?php echo esc_attr( wp_json_encode( self::labels( $saved, $conditions ) ) ); ?>'>
				<!-- Groups will be rendered by JavaScript -->
			</div>

			<button type="button" class="button add-group">
				<?php esc_html_e( '+ Add "OR" Group', 'sugarcommerce' ); ?>
			</button>

			<?php self::render_templates( $conditions ); ?>
		</div>
		<?php
	}

	/**
	 * Render the templates the builder copies a group, a row and an OR from.
	 *
	 * Plain HTML in `<template>` elements: the script puts in the ids and
	 * field names, and picks the group's label from the two given here.
	 *
	 * @param array $conditions The conditions array.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private static function render_templates( array $conditions ): void {
		?>
		<template data-template="condition-group"
				data-first-label="<?php esc_attr_e( 'Match all of the following rules', 'sugarcommerce' ); ?>"
				data-other-label="<?php esc_attr_e( 'Or match all of the following rules', 'sugarcommerce' ); ?>">
			<div class="condition-group" data-group-id="">
				<div class="condition-group-header">
					<span class="group-label"></span>
					<div class="group-actions">
						<a href="#" class="duplicate-group"><?php esc_html_e( 'Duplicate', 'sugarcommerce' ); ?></a>
						<a href="#" class="delete-group"><?php esc_html_e( 'Delete', 'sugarcommerce' ); ?></a>
					</div>
				</div>

				<div class="conditions-list">
					<!-- Conditions will be rendered here -->
				</div>

				<div class="conditions-list-footer">
					<button type="button" class="button add-condition">
						<?php esc_html_e( '+ Add Condition', 'sugarcommerce' ); ?>
					</button>
				</div>
			</div>
		</template>

		<template data-template="condition-row">
			<div class="condition-row" data-condition-id="">
				<div class="condition-fields">
					<select class="condition-select conditions-condition-select">
						<option value=""><?php esc_html_e( 'Select condition...', 'sugarcommerce' ); ?></option>
						<?php
						// Markup, not text: render_condition_options() escapes
						// every attribute and label it emits, and escaping the
						// assembled string here would print the tags instead.
						echo self::render_condition_options( $conditions ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						?>
					</select>

					<select class="operator-select" disabled>
						<option value=""><?php esc_html_e( 'Select...', 'sugarcommerce' ); ?></option>
					</select>

					<div class="value-field-wrapper">
						<input type="text" class="value-input" disabled
								placeholder="<?php esc_attr_e( 'Select a condition first', 'sugarcommerce' ); ?>">
					</div>

					<span class="condition-tooltip" data-tip="<?php esc_attr_e( 'Select a condition to see what it matches.', 'sugarcommerce' ); ?>">
						<span class="dashicons dashicons-info-outline"></span>
					</span>
				</div>

				<div class="condition-row-actions">
					<button type="button" class="button-link remove-condition"
							title="<?php esc_attr_e( 'Remove', 'sugarcommerce' ); ?>">
						<span class="dashicons dashicons-no-alt"></span>
					</button>
				</div>
			</div>
		</template>

		<template data-template="group-connector">
			<div class="group-connector"><?php esc_html_e( 'OR', 'sugarcommerce' ); ?></div>
		</template>
		<?php
	}

	/**
	 * Render condition options grouped by category.
	 *
	 * @param array $conditions The conditions to render.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function render_condition_options( array $conditions ): string {
		// Group conditions by their group property
		$grouped = [];
		foreach ( $conditions as $id => $condition ) {
			$group               = $condition['group'] ?? 'General';
			$grouped[ $group ][] = [
				'id'    => $id,
				'label' => $condition['label'] ?? $id,
			];
		}

		// Sort groups alphabetically.
		ksort( $grouped );

		// Sort items within each group alphabetically by label so long
		// groups (a shop's order conditions, say) aren't a wall of randomly
		// ordered options. strnatcasecmp keeps numeric labels in numeric
		// order — "Top 10" sorts before "Top 100".
		foreach ( $grouped as &$items ) {
			usort( $items, static fn( $a, $b ) => strnatcasecmp( $a['label'], $b['label'] ) );
		}
		unset( $items );

		$html = '';
		foreach ( $grouped as $group => $items ) {
			$html .= '<optgroup label="' . esc_attr( $group ) . '">';
			foreach ( $items as $item ) {
				$html .= '<option value="' . esc_attr( $item['id'] ) . '">' . esc_html( $item['label'] ) . '</option>';
			}
			$html .= '</optgroup>';
		}

		return $html;
	}
}