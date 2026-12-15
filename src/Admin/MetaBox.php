<?php
/**
 * Meta Box Registration
 *
 * Handles meta box registration for condition sets.
 *
 * @package     SugarCommerce\Conditions\Admin
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL-2.0-or-later
 * @since       1.0.0
 * @author      David Sherlock
 */

declare( strict_types=1 );

namespace SugarCommerce\Conditions\Admin;

use SugarCommerce\Conditions\Registry;
use WP_Error;
use WP_Post;

/**
 * Manages meta box registration for condition sets.
 *
 * @since 1.0.0
 */
final class MetaBox {

	/**
	 * The condition set ID.
	 *
	 * @var string
	 */
	private string $set_id;

	/**
	 * The condition set configuration.
	 *
	 * @var array
	 */
	private array $config;

	/**
	 * Make the rules meta box for one condition set.
	 *
	 * @param string $set_id The condition set ID.
	 * @param array  $config The condition set configuration.
	 *
	 * @since 1.0.0
	 */
	public function __construct( string $set_id, array $config ) {
		$this->set_id = $set_id;
		$this->config = $config;
	}

	/**
	 * Register the meta box.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'add_meta_boxes', [ $this, 'add_meta_box' ] );
		add_action( 'save_post', [ $this, 'save_meta' ], 10, 2 );
		add_action( 'admin_notices', [ $this, 'refusal_notice' ] );

		// Register the post meta
		$this->register_meta();
	}

	/**
	 * Add the meta box.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function add_meta_box(): void {
		$title = $this->config['metabox_title'] ?? __( 'Conditions', 'sugarcommerce' );

		/**
		 * Filter the meta box title.
		 *
		 * @param string $title  The meta box title.
		 * @param string $set_id The condition set ID.
		 * @param array  $config The condition set configuration.
		 */
		$title = apply_filters( "{$this->set_id}_metabox_title", $title, $this->set_id, $this->config );

		add_meta_box(
			$this->set_id . '_conditions',
			$title,
			[ Editor::class, 'render' ],
			$this->set_id,
			'normal',
			'high',
			[ 'set_id' => $this->set_id ]
		);
	}

	/**
	 * Register post meta for conditions.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private function register_meta(): void {
		register_post_meta( $this->set_id, Registry::META_KEY, [
			'type'          => 'array',
			'single'        => true,
			'show_in_rest'  => false,
			'auth_callback' => function ( $allowed, $meta_key, $post_id ) {
				$capability = $this->config['capability'] ?? 'manage_options';

				return current_user_can( $capability, $post_id );
			},
		] );
	}

	/**
	 * Save conditions meta from form submission.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function save_meta( int $post_id, WP_Post $post ): void {
		// Check if this is our CPT
		if ( $post->post_type !== $this->set_id ) {
			return;
		}

		// Don't save on autosave
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// The set's nonce and capability, the form unslashed and sanitized.
		$conditions = Editor::posted( $this->set_id, $post_id );

		if ( null === $conditions ) {
			return;
		}

		// A condition that cannot be saved as built: keep what was stored and
		// say why on the screen WordPress sends the owner back to. Saving the
		// rest would quietly leave the rule wider than the owner built it.
		if ( $conditions instanceof WP_Error ) {
			set_transient( $this->notice_key(), $conditions->get_error_message(), MINUTE_IN_SECONDS * 5 );

			return;
		}

		/**
		 * Filter the conditions before saving.
		 *
		 * @param array   $conditions The sanitized conditions.
		 * @param int     $post_id    The post ID.
		 * @param WP_Post $post       The post object.
		 * @param string  $set_id     The condition set ID.
		 */
		$conditions = apply_filters( "{$this->set_id}_save_conditions", $conditions, $post_id, $post, $this->set_id );

		// Save
		// Slashed again for update_post_meta(), which unslashes what it is
		// given: without this the backslashes in a regex rule were stripped a
		// second time on the way into the database.
		update_post_meta( $post_id, Registry::META_KEY, wp_slash( $conditions ) );

		/**
		 * Action fired after conditions are saved.
		 *
		 * @param int     $post_id    The post ID.
		 * @param array   $conditions The saved conditions.
		 * @param WP_Post $post       The post object.
		 * @param string  $set_id     The condition set ID.
		 */
		do_action( "{$this->set_id}_conditions_saved", $post_id, $conditions, $post, $this->set_id );
	}

	/**
	 * Tell the owner a save was refused, once, on the screen after it.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function refusal_notice(): void {
		$message = get_transient( $this->notice_key() );

		if ( ! is_string( $message ) || '' === $message ) {
			return;
		}

		delete_transient( $this->notice_key() );
		wp_admin_notice( esc_html( $message ), [ 'type' => 'error' ] );
	}

	/**
	 * Where a refusal waits for the next screen: per set and per user.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function notice_key(): string {
		return 'conditions_refused_' . md5( $this->set_id . '|' . get_current_user_id() );
	}
}
