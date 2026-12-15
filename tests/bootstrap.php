<?php
/**
 * PHPUnit bootstrap.
 *
 * The comparison layer and the matcher's group logic decide whether a rule
 * fires, and neither needs WordPress to do it. The WordPress functions the
 * library touches are stubbed so the logic can be tested for what it is.
 * Hooks are real enough to add a filter and have it run; what WordPress was
 * asked to register is recorded for the tests that read it back.
 *
 * @package SugarCommerce\Conditions
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

// The library's own folder stands in for wp-content, so assets/ has a URL.
if ( ! defined( 'WP_CONTENT_DIR' ) ) {
	define( 'WP_CONTENT_DIR', dirname( __DIR__, 2 ) );
}

foreach ( [
	'MINUTE_IN_SECONDS' => 60,
	'HOUR_IN_SECONDS'   => 3600,
	'DAY_IN_SECONDS'    => 86400,
	'WEEK_IN_SECONDS'   => 604800,
	'MONTH_IN_SECONDS'  => 2592000,
	'YEAR_IN_SECONDS'   => 31536000,
] as $wpc_constant => $wpc_value ) {
	if ( ! defined( $wpc_constant ) ) {
		define( $wpc_constant, $wpc_value );
	}
}

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

/**
 * Forget every hook, recorded call and staged answer.
 *
 * @return void
 */
function wpc_reset(): void {
	$GLOBALS['wpc_filters']    = [];
	$GLOBALS['wpc_calls']      = [];
	$GLOBALS['wpc_posts']      = [];
	$GLOBALS['wpc_post_meta']  = [];
	$GLOBALS['wpc_caps']       = [];
	$GLOBALS['wpc_last_query'] = null;
	$GLOBALS['wpc_options']    = [ 'siteurl' => 'https://shop.example' ];
	$GLOBALS['wpc_users']      = [];
	$GLOBALS['wpc_post_by_id'] = [];
	$GLOBALS['wpc_timezone']   = 'UTC';
	$GLOBALS['wpc_scripts']    = [];
	$GLOBALS['wpc_terms']      = [];
	$GLOBALS['wpc_term_rows']  = [];
	$GLOBALS['wpc_user_rows']  = [];
	$GLOBALS['wpc_transients'] = [];
}

wpc_reset();

/**
 * Note a call WordPress was asked to make.
 *
 * @param string $name The function.
 * @param array  $args Its arguments.
 *
 * @return void
 */
function wpc_record( string $name, array $args ): void {
	$GLOBALS['wpc_calls'][ $name ][] = $args;
}

function add_filter( $hook, $callback, $priority = 10, $accepted = 1 ) {
	$GLOBALS['wpc_filters'][ $hook ][] = $callback;

	return true;
}

function add_action( $hook, $callback, $priority = 10, $accepted = 1 ) {
	return add_filter( $hook, $callback, $priority, $accepted );
}

function apply_filters( $hook, $value, ...$args ) {
	foreach ( $GLOBALS['wpc_filters'][ $hook ] ?? [] as $callback ) {
		$value = $callback( $value, ...$args );
	}

	return $value;
}

function do_action( $hook, ...$args ) {
	wpc_record( 'do_action', [ $hook, ...$args ] );

	foreach ( $GLOBALS['wpc_filters'][ $hook ] ?? [] as $callback ) {
		$callback( ...$args );
	}
}

function __( $text, $domain = null ) {
	return $text;
}

function esc_html__( $text, $domain = null ) {
	return $text;
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}

function _n( $single, $plural, $number, $domain = null ) {
	return 1 === $number ? $single : $plural;
}

function wp_parse_args( $args, $defaults = [] ) {
	return array_merge( $defaults, (array) $args );
}

function current_time( $type = 'mysql', $gmt = 0 ) {
	return 'mysql' === $type ? gmdate( 'Y-m-d H:i:s' ) : gmdate( $type );
}

function wp_date( $format, $timestamp = null ) {
	return gmdate( $format, $timestamp ?? time() );
}

function absint( $value ) {
	return abs( (int) $value );
}

function get_option( $option, $default = false ) {
	return $GLOBALS['wpc_options'][ $option ] ?? $default;
}

function get_locale() {
	return 'en_US';
}

function get_user_locale( $user = 0 ) {
	return 'en_US';
}

function set_transient( $name, $value, $expiration = 0 ) {
	$GLOBALS['wpc_transients'][ $name ] = $value;

	return true;
}

function get_transient( $name ) {
	return $GLOBALS['wpc_transients'][ $name ] ?? false;
}

function delete_transient( $name ) {
	unset( $GLOBALS['wpc_transients'][ $name ] );

	return true;
}

function get_current_user_id() {
	return 0;
}

function get_userdata( $user_id ) {
	return $GLOBALS['wpc_users'][ $user_id ] ?? false;
}

/**
 * Core's answer for a primitive capability: the user's own, then whatever
 * the user_has_cap filter makes of them.
 */
function user_can( $user, $capability, ...$args ) {
	$user = is_object( $user ) ? $user : get_userdata( $user );

	if ( ! $user ) {
		return false;
	}

	$caps = apply_filters( 'user_has_cap', $user->allcaps, [ $capability ], array_merge( [ $capability, $user->ID ], $args ), $user );

	return ! empty( $caps[ $capability ] );
}

function get_post( $post = null ) {
	return $GLOBALS['wpc_post_by_id'][ is_object( $post ) ? $post->ID : $post ] ?? null;
}

/**
 * The terms staged for a post, as the object term cache would answer.
 *
 * @param int    $post_id  The post.
 * @param string $taxonomy The taxonomy.
 *
 * @return array|false
 */
function get_the_terms( $post_id, $taxonomy ) {
	wpc_record( 'get_the_terms', [ $post_id, $taxonomy ] );

	return $GLOBALS['wpc_terms'][ $post_id ][ $taxonomy ] ?? false;
}

function get_the_ID() {
	return false;
}

function wp_timezone() {
	return new DateTimeZone( $GLOBALS['wpc_timezone'] );
}

function is_super_admin( $user_id = false ) {
	return false;
}

function current_user_can( $capability, ...$args ) {
	return in_array( $capability, $GLOBALS['wpc_caps'], true );
}

function is_ssl() {
	return true;
}

function is_email( $email ) {
	return false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
}

function get_posts( $args = [] ) {
	$GLOBALS['wpc_last_query'] = $args;
	wpc_record( 'get_posts', [ $args ] );

	return $GLOBALS['wpc_posts'];
}

function get_post_meta( $post_id, $key = '', $single = false ) {
	return $GLOBALS['wpc_post_meta'][ $post_id ][ $key ] ?? ( $single ? '' : [] );
}

function get_post_stati( $args = [], $output = 'names', $operator = 'and' ) {
	return [];
}

function wp_roles() {
	return new class() {
		/**
		 * The role names.
		 *
		 * @return array<string, string>
		 */
		public function get_names(): array {
			return [
				'administrator' => 'Administrator',
				'customer'      => 'Customer',
			];
		}
	};
}

function wp_parse_url( $url, $component = -1 ) {
	return parse_url( (string) $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
}

function esc_url_raw( $url ) {
	$url = trim( (string) $url );

	return preg_match( '#^https?://#i', $url ) ? $url : '';
}

function rest_url( $path = '' ) {
	return 'https://shop.example/wp-json/' . ltrim( (string) $path, '/' );
}

function wp_create_nonce( $action = -1 ) {
	return 'nonce:' . $action;
}

function wp_verify_nonce( $nonce, $action = -1 ) {
	return 'nonce:' . $action === $nonce ? 1 : false;
}

function wp_slash( $value ) {
	return is_array( $value ) ? array_map( 'wp_slash', $value ) : ( is_string( $value ) ? addslashes( $value ) : $value );
}

// Like core: what it is given is unslashed before it is stored.
function update_post_meta( $post_id, $key, $value ) {
	$GLOBALS['wpc_post_meta'][ $post_id ][ $key ] = wp_unslash( $value );

	return true;
}

function content_url( $path = '' ) {
	return 'https://shop.example/wp-content' . ( '' === $path ? '' : '/' . ltrim( (string) $path, '/' ) );
}

function site_url( $path = '' ) {
	return 'https://shop.example' . $path;
}

function wp_json_encode( $data, $options = 0, $depth = 512 ) {
	return json_encode( $data, $options, $depth ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
}

function post_type_exists( $post_type ) {
	return false;
}

/*
 * The sanitizers are close to core's -- close enough that a regex run
 * through sanitize_text_field() comes out mangled the way it really does.
 */
function sanitize_text_field( $str ) {
	if ( is_object( $str ) || is_array( $str ) ) {
		return '';
	}

	$str = (string) $str;

	if ( str_contains( $str, '<' ) ) {
		$str = strip_tags( $str ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
		$str = str_replace( '<', '&lt;', $str );
	}

	$str = (string) preg_replace( '/[\r\n\t ]+/', ' ', $str );
	$str = (string) preg_replace( '/%[a-f0-9]{2}/i', '', $str );

	return trim( $str );
}

function sanitize_key( $key ) {
	return is_scalar( $key ) ? strtolower( (string) preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $key ) ) : '';
}

// Deep, like core's.
function wp_unslash( $value ) {
	return is_array( $value ) ? array_map( 'wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value );
}

function wp_check_invalid_utf8( $text ) {
	return (string) $text;
}

// What a set asks WordPress to register, recorded rather than done.
function register_post_type( ...$args ) {
	wpc_record( __FUNCTION__, $args );
}

function register_post_meta( ...$args ) {
	wpc_record( __FUNCTION__, $args );
}

function add_meta_box( ...$args ) {
	wpc_record( __FUNCTION__, $args );
}

function register_rest_route( ...$args ) {
	wpc_record( __FUNCTION__, $args );
}

function wp_enqueue_style( ...$args ) {
	wpc_record( __FUNCTION__, $args );
}

function wp_enqueue_script( ...$args ) {
	wpc_record( __FUNCTION__, $args );
}

function wp_add_inline_script( ...$args ) {
	wpc_record( __FUNCTION__, $args );
}

/**
 * Registered as core keeps them, `src` and all, so a test can read back
 * where a script will be served from.
 */
function wp_register_script( $handle, $src, $deps = [], $ver = false, $args = [] ) {
	wpc_record( __FUNCTION__, func_get_args() );

	$GLOBALS['wpc_scripts'][ $handle ] = (object) [
		'handle' => $handle,
		'src'    => $src,
		'deps'   => $deps,
		'ver'    => $ver,
		'args'   => $args,
	];

	return true;
}

function wp_scripts() {
	return (object) [ 'registered' => $GLOBALS['wpc_scripts'] ];
}

function wp_set_script_translations( ...$args ) {
	wpc_record( __FUNCTION__, $args );

	return true;
}

function esc_attr_e( $text, $domain = null ) {
	echo htmlspecialchars( (string) $text, ENT_QUOTES );
}

function esc_html_e( $text, $domain = null ) {
	echo htmlspecialchars( (string) $text, ENT_QUOTES );
}

function wp_nonce_field( $action = -1, $name = '_wpnonce' ) {
	echo '<input type="hidden" name="' . htmlspecialchars( (string) $name, ENT_QUOTES ) . '" value="nonce">';
}

/*
 * Core functions the library calls, as core has them.
 */
if ( ! function_exists( 'wp_normalize_path' ) ) {
	function wp_normalize_path( $path ) {
		$path = str_replace( '\\', '/', (string) $path );

		return (string) preg_replace( '|(?<=.)/+|', '/', $path );
	}
}

// As WordPress 7.2 has it, a whole number included.
if ( ! function_exists( 'wp_parse_list' ) ) {
	function wp_parse_list( $input_list ) {
		if ( is_int( $input_list ) ) {
			$input_list = array( (string) $input_list );
		} elseif ( ! is_array( $input_list ) ) {
			$parsed_list = preg_split( '/[\s,]+/', $input_list, -1, PREG_SPLIT_NO_EMPTY );
			return is_array( $parsed_list ) ? $parsed_list : array();
		}

		// Validate all entries of the list are scalar.
		$input_list = array_filter( $input_list, 'is_scalar' );

		return $input_list;
	}
}

if ( ! function_exists( 'wp_is_serving_rest_request' ) ) {
	function wp_is_serving_rest_request() {
		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) {
		return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'wp_kses_post' ) ) {
	function wp_kses_post( $html ) {
		return (string) preg_replace( '#<script\b[^>]*>.*?</script>#is', '', (string) $html );
	}
}

if ( ! function_exists( '_doing_it_wrong' ) ) {
	function _doing_it_wrong( $function_name, $message, $version ) {
		wpc_record( '_doing_it_wrong', [ $function_name ] );
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '' ) {
		return 'https://shop.example/wp-admin/' . ltrim( (string) $path, '/' );
	}
}

if ( ! function_exists( 'wp_nonce_url' ) ) {
	function wp_nonce_url( $url, $action = -1 ) {
		return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . '_wpnonce=nonce';
	}
}

/*
 * Core's admin notice functions, verbatim from WordPress 7.1 (wp-includes/functions.php),
 * so a notice is tested against the markup core really prints.
 */
if ( ! function_exists( 'wp_get_admin_notice' ) ) {
function wp_get_admin_notice( $message, $args = array() ) {
	$defaults = array(
		'type'               => '',
		'dismissible'        => false,
		'id'                 => '',
		'additional_classes' => array(),
		'attributes'         => array(),
		'paragraph_wrap'     => true,
	);

	$args = wp_parse_args( $args, $defaults );

	/**
	 * Filters the arguments for an admin notice.
	 *
	 * @since 6.4.0
	 *
	 * @param array  $args    The arguments for the admin notice.
	 * @param string $message The message for the admin notice.
	 */
	$args       = apply_filters( 'wp_admin_notice_args', $args, $message );
	$id         = '';
	$classes    = 'notice';
	$attributes = '';

	if ( is_string( $args['id'] ) ) {
		$trimmed_id = trim( $args['id'] );

		if ( '' !== $trimmed_id ) {
			$id = 'id="' . $trimmed_id . '" ';
		}
	}

	if ( is_string( $args['type'] ) ) {
		$type = trim( $args['type'] );

		if ( str_contains( $type, ' ' ) ) {
			_doing_it_wrong(
				__FUNCTION__,
				sprintf(
					/* translators: %s: The "type" key. */
					__( 'The %s key must be a string without spaces.' ),
					'<code>type</code>'
				),
				'6.4.0'
			);
		}

		if ( '' !== $type ) {
			$classes .= ' notice-' . $type;
		}
	}

	if ( true === $args['dismissible'] ) {
		$classes .= ' is-dismissible';
	}

	if ( is_array( $args['additional_classes'] ) && ! empty( $args['additional_classes'] ) ) {
		$classes .= ' ' . implode( ' ', $args['additional_classes'] );
	}

	if ( is_array( $args['attributes'] ) && ! empty( $args['attributes'] ) ) {
		$attributes = '';
		foreach ( $args['attributes'] as $attr => $val ) {
			if ( is_bool( $val ) ) {
				$attributes .= $val ? ' ' . $attr : '';
			} elseif ( is_int( $attr ) ) {
				$attributes .= ' ' . esc_attr( trim( $val ) );
			} elseif ( $val ) {
				$attributes .= ' ' . $attr . '="' . esc_attr( trim( $val ) ) . '"';
			}
		}
	}

	if ( false !== $args['paragraph_wrap'] ) {
		$message = "<p>$message</p>";
	}

	$markup = sprintf( '<div %1$sclass="%2$s"%3$s>%4$s</div>', $id, $classes, $attributes, $message );

	/**
	 * Filters the markup for an admin notice.
	 *
	 * @since 6.4.0
	 *
	 * @param string $markup  The HTML markup for the admin notice.
	 * @param string $message The message for the admin notice.
	 * @param array  $args    The arguments for the admin notice.
	 */
	return apply_filters( 'wp_admin_notice_markup', $markup, $message, $args );
}

function wp_admin_notice( $message, $args = array() ) {
	/**
	 * Fires before an admin notice is output.
	 *
	 * @since 6.4.0
	 *
	 * @param string $message The message for the admin notice.
	 * @param array  $args    The arguments for the admin notice.
	 */
	do_action( 'wp_admin_notice', $message, $args );

	echo wp_kses_post( wp_get_admin_notice( $message, $args ) );
}
}

/**
 * A REST request with parameters.
 */
class WP_REST_Request {

	/**
	 * The parameters.
	 *
	 * @param array $params The parameters.
	 */
	public function __construct( private array $params = [] ) {
	}

	/**
	 * One parameter.
	 *
	 * @param string $key The name.
	 *
	 * @return mixed
	 */
	public function get_param( $key ) {
		return $this->params[ $key ] ?? null;
	}
}

/**
 * A rule post: only what the matcher reads.
 */
class WP_Post {

	/**
	 * The post's fields.
	 *
	 * @param int    $ID         The id.
	 * @param string $post_title The title.
	 * @param string $post_type  The post type.
	 */
	public function __construct( public int $ID = 0, public string $post_title = '', public string $post_type = 'post' ) {
	}

	public string $post_status = 'publish';

	public string $post_date = '0000-00-00 00:00:00';

	public string $post_date_gmt = '0000-00-00 00:00:00';

	public string $post_modified = '0000-00-00 00:00:00';

	public string $post_modified_gmt = '0000-00-00 00:00:00';
}

/**
 * A user: the id and what their roles grant.
 */
class WP_User {

	/**
	 * @param int                 $ID      The id.
	 * @param array<string, bool> $allcaps What the user's roles grant.
	 */
	public function __construct( public int $ID = 0, public array $allcaps = [] ) {
	}
}

if ( ! function_exists( 'get_users' ) ) {
	/**
	 * Users for a query: none, with the query kept for a test to read.
	 *
	 * @param array $args The query.
	 *
	 * @return array
	 */
	function get_users( $args = [] ) {
		$GLOBALS['wpc_user_query'] = $args;
		wpc_record( 'get_users', [ $args ] );

		return $GLOBALS['wpc_user_rows'] ?? [];
	}
}

if ( ! function_exists( 'get_terms' ) ) {
	/**
	 * Terms for a query: $GLOBALS['wpc_term_rows'], with the query recorded.
	 *
	 * @param array $args The query.
	 *
	 * @return array
	 */
	function get_terms( $args = [] ) {
		wpc_record( 'get_terms', [ $args ] );

		return $GLOBALS['wpc_term_rows'] ?? [];
	}
}

if ( ! function_exists( 'wp_parse_id_list' ) ) {
	// As core's: keys kept, so array_unique() can leave gaps.
	function wp_parse_id_list( $input_list ) {
		return array_unique( array_map( 'absint', wp_parse_list( $input_list ) ) );
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Core's error: a code, a message and data.
	 */
	class WP_Error {

		/**
		 * An error.
		 *
		 * @param string $code    The code.
		 * @param string $message The message.
		 * @param mixed  $data    The data.
		 */
		public function __construct( public string $code = '', public string $message = '', public mixed $data = null ) {
		}

		/**
		 * The data.
		 *
		 * @return mixed
		 */
		public function get_error_data() {
			return $this->data;
		}

		/**
		 * The code.
		 *
		 * @return string
		 */
		public function get_error_code() {
			return $this->code;
		}

		/**
		 * The message.
		 *
		 * @return string
		 */
		public function get_error_message() {
			return $this->message;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	/**
	 * Core's response: data and a status.
	 */
	class WP_REST_Response {

		/**
		 * A response.
		 *
		 * @param mixed $data   The data.
		 * @param int   $status The status.
		 */
		public function __construct( public mixed $data = null, public int $status = 200 ) {
		}

		/**
		 * The data.
		 *
		 * @return mixed
		 */
		public function get_data() {
			return $this->data;
		}
	}
}
