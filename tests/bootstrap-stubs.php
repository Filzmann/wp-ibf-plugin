<?php

define( 'FLZIBF_TESTS', true );
/**
 * Minimale WordPress-Stub-Schicht für die plain-PHP-Smoke-Tests.
 *
 * Simuliert In-Memory: Posts/Post-Meta, Optionen, Hooks, Mails, Nonces,
 * Capabilities/Rollen, Transients und einen WP_Query-Mini-Engine für genau
 * die Abfrageformen, die Flzibf_Store verwendet.
 *
 * @package flz_ibf_anmeldung
 */

error_reporting( E_ALL );

// mbstring-Polyfills, falls die CLI-PHP ohne mbstring läuft.
if ( ! function_exists( 'mb_strpos' ) ) {
	function mb_strpos( $haystack, $needle, $offset = 0 ) { return strpos( (string) $haystack, (string) $needle, $offset ); }
}
if ( ! function_exists( 'mb_strtolower' ) ) {
	function mb_strtolower( $s, $encoding = 'UTF-8' ) { return strtolower( (string) $s ); }
}
if ( ! function_exists( 'mb_strlen' ) ) {
	function mb_strlen( $s, $encoding = 'UTF-8' ) { return strlen( (string) $s ); }
}
if ( ! function_exists( 'mb_substr' ) ) {
	function mb_substr( $s, $start, $length = null, $encoding = 'UTF-8' ) { return null === $length ? substr( (string) $s, $start ) : substr( (string) $s, $start, $length ); }
}
if ( ! function_exists( 'mb_stripos' ) ) {
	function mb_stripos( $haystack, $needle, $offset = 0 ) { return stripos( (string) $haystack, (string) $needle, $offset ); }
}

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/wp-stub/' );
}
if ( ! defined( 'WP_CONTENT_DIR' ) ) {
	define( 'WP_CONTENT_DIR', ABSPATH . 'wp-content' );
}
if ( ! defined( 'FLZIBF_ANMELDUNG_DIR' ) ) {
	define( 'FLZIBF_ANMELDUNG_DIR', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'FLZIBF_ANMELDUNG_FILE' ) ) {
	define( 'FLZIBF_ANMELDUNG_FILE', dirname( __DIR__ ) . '/flz_ibf_anmeldung.php' );
}
if ( ! defined( 'FLZIBF_ANMELDUNG_VERSION' ) ) {
	define( 'FLZIBF_ANMELDUNG_VERSION', '0.1.0' );
}

$GLOBALS['twp'] = array(
	'posts'         => array(),
	'next_post_id'  => 1,
	'options'       => array(),
	'hooks'         => array(),
	'mails'         => array(),
	'nonces'        => array(),
	'caps'          => array( 'administrator' => array( 'flzibf_verwaltung' => true ) ),
	'current_user'  => 'administrator',
	'roles'         => array( 'administrator' => array( 'capabilities' => array( 'flzibf_verwaltung' => true ) ) ),
	'transients'    => array(),
	'redirects'     => array(),
	'block_types'   => array(),
	'shortcodes'    => array(),
	'post_types'    => array(),
	'enqueued'      => array(),
	'today'         => '2026-12-10',
	'is_admin'      => false,
	'wp_die'        => null,
	'settings'      => array(),
	'cron'          => array(),
);

function twp_reset(): void {
	$GLOBALS['twp'] = array(
		'posts' => array(), 'next_post_id' => 1, 'options' => array(), 'hooks' => array(),
		'mails' => array(), 'nonces' => array(),
		'caps' => array( 'administrator' => array( 'flzibf_verwaltung' => true ) ),
		'current_user' => 'administrator',
		'roles' => array( 'administrator' => array( 'capabilities' => array( 'flzibf_verwaltung' => true ) ) ),
		'transients' => array(), 'redirects' => array(), 'block_types' => array(),
		'shortcodes' => array(), 'post_types' => array(), 'enqueued' => array(),
		'today' => '2026-12-10', 'is_admin' => false, 'wp_die' => null, 'settings' => array(),
		'singular' => null, 'queried' => 0, 'cron' => array(),
	);
}

function twp_post( int $id ): ?array {
	return $GLOBALS['twp']['posts'][ $id ] ?? null;
}

function twp_meta( int $id, string $key ) {
	return $GLOBALS['twp']['posts'][ $id ]['meta'][ $key ] ?? null;
}

/* ----- Hooks ----- */
function add_action( $hook, $cb, $prio = 10, $args = 1 ) { $GLOBALS['twp']['hooks'][ $hook ][] = $cb; return true; }
function add_filter( $hook, $cb, $prio = 10, $args = 1 ) { $GLOBALS['twp']['hooks'][ $hook ][] = $cb; return true; }
function do_action( $hook, ...$args ) {
	foreach ( $GLOBALS['twp']['hooks'][ $hook ] ?? array() as $cb ) { call_user_func_array( $cb, $args ); }
}
function apply_filters( $hook, $value, ...$args ) {
	foreach ( $GLOBALS['twp']['hooks'][ $hook ] ?? array() as $cb ) { $value = call_user_func_array( $cb, array_merge( array( $value ), $args ) ); }
	return $value;
}
function register_activation_hook( $file, $cb ) { $GLOBALS['twp']['activation'] = $cb; }
function register_deactivation_hook( $file, $cb ) { $GLOBALS['twp']['deactivation'] = $cb; }

/* ----- Cron ----- */
function wp_schedule_event( $ts, $recurrence, $hook, $args = array() ) { $GLOBALS['twp']['cron'][ $hook ] = array( 'ts' => $ts, 'recurrence' => $recurrence ); return true; }
function wp_next_scheduled( $hook, $args = array() ) { return $GLOBALS['twp']['cron'][ $hook ]['ts'] ?? false; }
function wp_clear_scheduled_hook( $hook, $args = array() ) { $n = isset( $GLOBALS['twp']['cron'][ $hook ] ) ? 1 : 0; unset( $GLOBALS['twp']['cron'][ $hook ] ); return $n; }

/* ----- i18n / Escaping ----- */
function __( $text, $domain = 'default' ) { return $text; }
function _e( $text, $domain = 'default' ) { echo $text; }
function esc_html__( $text, $domain = 'default' ) { return $text; }
function esc_attr__( $text, $domain = 'default' ) { return $text; }
function esc_html_e( $text, $domain = 'default' ) { echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function wp_specialchars_decode( $s, $quotes = ENT_QUOTES ) { return htmlspecialchars_decode( (string) $s, $quotes ); }
function get_bloginfo( $show = 'name' ) { return 'Testblog'; }
function has_shortcode( $content, $tag ) { return false !== strpos( (string) $content, '[' . $tag ); }
function has_block( $block_name, $content = null ) { return false !== strpos( (string) $content, '<!-- wp:' . $block_name ); }
function is_singular( $post_type = '' ) {
	return isset( $GLOBALS['twp']['singular'] ) && ( '' === $post_type || $GLOBALS['twp']['singular'] === $post_type );
}
function wp_is_post_revision( $id ) { return false; }
if ( ! function_exists( 'wp_kses_post' ) ) {
	/**
	 * Test-Stub mit minimaler Realwirkung: script/style inkl. Inhalt entfernen,
	 * on*-Attribute und javascript:-URLs filtern (genug für Smoke-Assertions).
	 */
	function wp_kses_post( $value ) {
		$value = (string) preg_replace( '/<\s*(script|style)\b[^>]*>[\s\S]*?<\s*\/\s*\1\s*>/i', '', (string) $value );
		$value = (string) preg_replace( '/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $value );
		$value = (string) preg_replace( '/javascript\s*:/i', '', $value );
		return $value;
	}
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $value ) { return strip_tags( (string) $value ); }
}

function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $u ) { return $u; }
function esc_url_raw( $u ) { return $u; }
function esc_js( $t ) { return addslashes( (string) $t ); }
function esc_attr_e( $text, $domain = 'default' ) { echo htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_textarea( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function sanitize_text_field( $t ) { return trim( strip_tags( (string) $t ) ); }
function sanitize_textarea_field( $t ) { return trim( strip_tags( (string) $t ) ); }
function sanitize_email( $e ) { return trim( (string) $e ); }
function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ) ); }
function remove_accents( $s ) { return $s; }
function absint( $v ) { return abs( (int) $v ); }
function wp_unslash( $v ) { return $v; }
function checked( $a, $b = true, $echo = true ) { $r = $a == $b ? ' checked="checked"' : ''; if ( $echo ) { echo $r; } return $r; }
function selected( $a, $b = true, $echo = true ) { $r = $a == $b ? ' selected="selected"' : ''; if ( $echo ) { echo $r; } return $r; }

/* ----- Paths / URLs ----- */
function plugin_dir_path( $f ) { return dirname( $f ) . '/'; }
function plugin_basename( $f ) { return basename( dirname( $f ) ) . '/' . basename( $f ); }
function plugins_url( $p = '', $f = '' ) { return 'https://example.test/wp-content/plugins/flz_ibf_anmeldung' . $p; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function add_query_arg( $k, $v = null, $url = null ) {
	if ( is_array( $k ) ) { $args = $k; } else { $args = array( $k => $v ); }
	$url  = $url ?? 'https://example.test/';
	$sep  = false === strpos( $url, '?' ) ? '?' : '&';
	return $url . $sep . http_build_query( $args );
}
function wp_safe_redirect( $url, $status = 302 ) { $GLOBALS['twp']['redirects'][] = $url; return true; }
function wp_redirect( $url, $status = 302 ) { $GLOBALS['twp']['redirects'][] = $url; return true; }

/* ----- Zeit ----- */
function current_time( $type = 'mysql' ) {
	$ts = strtotime( $GLOBALS['twp']['today'] . ' 12:00:00' );
	if ( 'timestamp' === $type ) { return $ts; }
	if ( 'Y-m-d' === $type ) { return gmdate( 'Y-m-d', $ts ); }
	return gmdate( 'Y-m-d H:i:s', $ts );
}
function wp_date( $format, $ts = null ) { return gmdate( $format, $ts ?? time() ); }

/* ----- Posts / Meta ----- */
function wp_insert_post( $args, $wp_error = false ) {
	$id = $GLOBALS['twp']['next_post_id']++;
	$GLOBALS['twp']['posts'][ $id ] = array_merge(
		array(
			'ID'          => $id,
			'post_type'   => 'post',
			'post_status' => 'publish',
			'post_title'  => '',
			'post_content' => '',
			'post_date'   => current_time( 'mysql' ),
			'meta'        => array(),
		),
		$args,
		array( 'ID' => $id, 'meta' => array() )
	);
	return $id;
}
function wp_update_post( $args ) {
	$id = (int) $args['ID'];
	if ( isset( $GLOBALS['twp']['posts'][ $id ] ) ) {
		foreach ( $args as $k => $v ) {
			if ( 'ID' !== $k && 'meta' !== $k ) { $GLOBALS['twp']['posts'][ $id ][ $k ] = $v; }
		}
	}
	return $id;
}
class WP_Error {
	public $errors = array();
	public function __construct( $code = '', $message = '' ) { if ( $code ) { $this->errors[ $code ] = $message; } }
	public function get_error_message() { return implode( ' ', $this->errors ); }
}
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function wp_delete_post( $id, $force = false ) {
	if ( ! empty( $GLOBALS['twp']['fail_delete_ids'] ) && in_array( (int) $id, $GLOBALS['twp']['fail_delete_ids'], true ) ) { return false; }
	unset( $GLOBALS['twp']['posts'][ (int) $id ] );
	return true;
}
function get_post( $id ) { $p = twp_post( (int) $id ); return $p ? (object) $p : null; }
function get_post_type( $id ) { $p = twp_post( (int) $id ); return $p ? $p['post_type'] : false; }
function get_post_meta( $id, $key = '', $single = false ) {
	$p = twp_post( (int) $id );
	if ( ! $p ) { return $single ? '' : array(); }
	if ( '' === $key ) { return $p['meta']; }
	if ( $single ) { return $p['meta'][ $key ] ?? ''; }
	return isset( $p['meta'][ $key ] ) ? array( $p['meta'][ $key ] ) : array();
}
function update_post_meta( $id, $key, $value ) {
	$GLOBALS['twp']['posts'][ (int) $id ]['meta'][ $key ] = $value;
	return true;
}
function delete_post_meta( $id, $key ) { unset( $GLOBALS['twp']['posts'][ (int) $id ]['meta'][ $key ] ); return true; }
function get_permalink( $id ) { return home_url( '/?p=' . (int) $id ); }
function register_post_type( $pt, $args ) { $GLOBALS['twp']['post_types'][ $pt ] = $args; return (object) $args; }
function register_post_meta( $pt, $key, $args ) { return true; }

/* ----- WP_Query Mini-Engine ----- */
class WP_Query {
	public $posts = array();
	public $found_posts = 0;
	public $max_num_pages = 0;
	public $query_vars = array();

	public function __construct( $args = array() ) {
		$this->query_vars = $args;
		$posts = array_values( $GLOBALS['twp']['posts'] );
		$type  = $args['post_type'] ?? 'post';
		$posts = array_values( array_filter( $posts, static function ( $p ) use ( $type ) {
			return is_array( $type ) ? in_array( $p['post_type'], $type, true ) : $p['post_type'] === $type;
		} ) );
		if ( isset( $args['post_status'] ) && 'any' !== $args['post_status'] ) {
			$st = (array) $args['post_status'];
			$posts = array_values( array_filter( $posts, static function ( $p ) use ( $st ) { return in_array( $p['post_status'], $st, true ); } ) );
		}
		if ( isset( $args['post__in'] ) ) {
			$posts = array_values( array_filter( $posts, static function ( $p ) use ( $args ) { return in_array( $p['ID'], $args['post__in'], true ); } ) );
		}
		if ( ! empty( $args['meta_query'] ) ) {
			$posts = array_values( array_filter( $posts, function ( $p ) use ( $args ) {
				return self::match_meta_query( $p, $args['meta_query'] );
			} ) );
		}
		if ( ! empty( $args['s'] ) ) {
			$s = mb_strtolower( (string) $args['s'] );
			$posts = array_values( array_filter( $posts, static function ( $p ) use ( $s ) {
				return false !== mb_strpos( mb_strtolower( $p['post_title'] ), $s );
			} ) );
		}
		// Sortierung
		$orderby = $args['orderby'] ?? 'date';
		$order   = strtoupper( $args['order'] ?? 'DESC' );
		$clauses = $args['meta_query'] ?? array();
		usort( $posts, function ( $a, $b ) use ( $orderby, $order, $clauses ) {
			$pairs = is_array( $orderby ) ? $orderby : array( $orderby => $order );
			foreach ( $pairs as $field => $dir ) {
				$dir = strtoupper( (string) $dir );
				if ( 'date' === $field ) { $va = $a['post_date']; $vb = $b['post_date']; }
				elseif ( 'title' === $field ) { $va = $a['post_title']; $vb = $b['post_title']; }
				elseif ( 'meta_value' === $field || 'meta_value_num' === $field ) {
					$key = $args['meta_key'] ?? '';
					$va  = $a['meta'][ $key ] ?? '';
					$vb  = $b['meta'][ $key ] ?? '';
					if ( 'meta_value_num' === $field ) { $va = (float) $va; $vb = (float) $vb; }
				} elseif ( is_string( $field ) && isset( $clauses[ $field ] ) && is_array( $clauses[ $field ] ) && isset( $clauses[ $field ]['key'] ) ) {
					$key = $clauses[ $field ]['key'];
					$va  = $a['meta'][ $key ] ?? '';
					$vb  = $b['meta'][ $key ] ?? '';
				} else {
					continue;
				}
				$cmp = is_numeric( $va ) && is_numeric( $vb ) ? $va <=> $vb : strcmp( (string) $va, (string) $vb );
				if ( 0 !== $cmp ) { return 'ASC' === $dir ? $cmp : -$cmp; }
			}
			return 0;
		} );
		$this->found_posts = count( $posts );
		$per = $args['posts_per_page'] ?? 10;
		if ( $per > 0 ) {
			$this->max_num_pages = max( 1, (int) ceil( $this->found_posts / $per ) );
			$page = max( 1, (int) ( $args['paged'] ?? 1 ) );
			$posts = array_slice( $posts, ( $page - 1 ) * $per, $per );
		} else {
			$this->max_num_pages = 1;
		}
		if ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) {
			$this->posts = array_map( static function ( $p ) { return $p['ID']; }, $posts );
		} else {
			$this->posts = array_map( static function ( $p ) { return (object) $p; }, $posts );
		}
	}

	public static function match_meta_query( array $p, array $mq ): bool {
		$relation = strtoupper( $mq['relation'] ?? 'AND' );
		$results  = array();
		foreach ( $mq as $k => $clause ) {
			if ( 'relation' === $k || ! is_array( $clause ) || ! isset( $clause['key'] ) ) { continue; }
			$key     = $clause['key'];
			$compare = strtoupper( $clause['compare'] ?? '=' );
			$value   = $clause['value'] ?? null;
			$exists  = array_key_exists( $key, $p['meta'] );
			$actual  = $exists ? $p['meta'][ $key ] : null;
			switch ( $compare ) {
				case 'EXISTS': $r = $exists; break;
				case 'NOT EXISTS': $r = ! $exists; break;
				case 'IN': $r = $exists && in_array( $actual, (array) $value, true ); break;
				case 'NOT IN': $r = ! $exists || ! in_array( $actual, (array) $value, true ); break;
				case 'LIKE': $r = $exists && false !== mb_stripos( (string) $actual, (string) $value ); break;
				case 'NOT LIKE': $r = ! $exists || false === mb_stripos( (string) $actual, (string) $value ); break;
				case '!=': $r = $actual != $value; break;
				case '>=': $r = $exists && $actual >= $value; break;
				case '<=': $r = $exists && $actual <= $value; break;
				default: $r = $exists && $actual == $value;
			}
			$results[] = $r;
		}
		if ( array() === $results ) { return true; }
		return 'OR' === $relation ? in_array( true, $results, true ) : ! in_array( false, $results, true );
	}
}

/* ----- Optionen / Settings ----- */
function get_option( $k, $default = false ) { return $GLOBALS['twp']['options'][ $k ] ?? $default; }
function update_option( $k, $v ) { $GLOBALS['twp']['options'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['twp']['options'][ $k ] ); return true; }
function register_setting( $g, $k, $args = array() ) { $GLOBALS['twp']['settings'][ $k ] = $args; return true; }
function add_settings_section( ...$a ) { return true; }
function add_settings_field( ...$a ) { return true; }
function settings_fields( $g ) { echo ''; }
function do_settings_sections( $p ) { return true; }
function submit_button( $t = '' ) { echo ''; }

/* ----- Nonces ----- */
function wp_create_nonce( $action = -1 ) { $n = 'nonce_' . md5( $action . '|' . ( $GLOBALS['twp']['current_user'] ?? '' ) ); $GLOBALS['twp']['nonces'][ $n ] = $action; return $n; }
function wp_verify_nonce( $nonce, $action = -1 ) { return isset( $GLOBALS['twp']['nonces'][ $nonce ] ) && $GLOBALS['twp']['nonces'][ $nonce ] === $action ? 1 : false; }
function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $echo = true ) { $n = wp_create_nonce( $action ); $html = '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $n ) . '">'; if ( $echo ) { echo $html; return $n; } return $html; }
function wp_nonce_url( $url, $action = -1 ) { return add_query_arg( '_wpnonce', wp_create_nonce( $action ), $url ); }
function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) { $n = $_REQUEST[ $query_arg ] ?? ''; if ( ! wp_verify_nonce( $n, $action ) ) { twp_wp_die( 'nonce' ); } return true; }

/* ----- Rechte ----- */
function current_user_can( $cap ) { return ! empty( $GLOBALS['twp']['caps'][ $GLOBALS['twp']['current_user'] ][ $cap ] ); }

class Twp_Role {
	public $name;
	public $capabilities = array();
	public function __construct( $name, $caps = array() ) { $this->name = $name; $this->capabilities = $caps; }
	public function add_cap( $cap ) { $this->capabilities[ $cap ] = true; $GLOBALS['twp']['roles'][ $this->name ]['capabilities'][ $cap ] = true; }
	public function remove_cap( $cap ) { unset( $this->capabilities[ $cap ] ); unset( $GLOBALS['twp']['roles'][ $this->name ]['capabilities'][ $cap ] ); }
}

function get_role( $r ) { return isset( $GLOBALS['twp']['roles'][ $r ] ) ? new Twp_Role( $r, $GLOBALS['twp']['roles'][ $r ]['capabilities'] ) : null; }
function add_role( $r, $label, $caps = array() ) { $GLOBALS['twp']['roles'][ $r ] = array( 'capabilities' => is_array( $caps ) ? $caps : array() ); return get_role( $r ); }
function remove_role( $r ) { unset( $GLOBALS['twp']['roles'][ $r ] ); return true; }

/* ----- Mail ----- */
function wp_mail( $to, $subject, $message, $headers = array(), $attachments = array() ) {
	$GLOBALS['twp']['mails'][] = array( 'to' => $to, 'subject' => $subject, 'message' => $message, 'headers' => $headers );
	return true;
}

/* ----- Diverses ----- */
function wp_generate_password( $length = 12, $special = true, $extra = false ) { return substr( md5( uniqid( (string) mt_rand(), true ) ), 0, $length ); }
function wp_rand( $min = 0, $max = 0 ) { return mt_rand( $min, $max ); }
function get_transient( $k ) { return $GLOBALS['twp']['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $exp = 0 ) { $GLOBALS['twp']['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['twp']['transients'][ $k ] ); return true; }
function is_admin() { return $GLOBALS['twp']['is_admin']; }
function add_shortcode( $tag, $cb ) { $GLOBALS['twp']['shortcodes'][ $tag ] = $cb; }
function shortcode_atts( $pairs, $atts, $shortcode = '' ) { $atts = (array) $atts; $out = array(); foreach ( $pairs as $k => $d ) { $out[ $k ] = $atts[ $k ] ?? $d; } return $out; }
function register_block_type( $name, $args = array() ) { $GLOBALS['twp']['block_types'][ $name ] = $args; return (object) $args; }
function wp_register_script( ...$a ) { $GLOBALS['twp']['enqueued'][] = $a[0]; return true; }
function wp_register_style( ...$a ) { $GLOBALS['twp']['enqueued'][] = $a[0]; return true; }
function wp_enqueue_script( ...$a ) { $GLOBALS['twp']['enqueued'][] = $a[0]; return true; }
function wp_enqueue_style( ...$a ) { $GLOBALS['twp']['enqueued'][] = $a[0]; return true; }
function wp_script_is( ...$a ) { return false; }
function load_plugin_textdomain( ...$a ) { return true; }
function add_meta_box( ...$a ) { $GLOBALS['twp']['meta_boxes'][] = $a; return true; }
function add_menu_page( ...$a ) { $GLOBALS['twp']['menus'][] = $a; return 'menu'; }
function add_submenu_page( ...$a ) { $GLOBALS['twp']['menus'][] = $a; return 'submenu'; }
function add_options_page( ...$a ) { $GLOBALS['twp']['menus'][] = $a; return 'options'; }
function wp_list_pluck( $list, $field ) { return array_map( static function ( $i ) use ( $field ) { return is_object( $i ) ? $i->$field : $i[ $field ]; }, $list ); }
function get_queried_object_id() { return $GLOBALS['twp']['queried'] ?? 0; }

class WpDieException extends Exception {}
function twp_wp_die( $msg = '' ) { $GLOBALS['twp']['wp_die'] = $msg; throw new WpDieException( (string) $msg ); }
function wp_die( $msg = '', $title = '', $args = array() ) { twp_wp_die( $msg ); }

class WP_List_Table {
	public $_args = array();
	public $items = array();
	public $_pagination_args = array();
	protected $_column_headers = array();
	public function __construct( $args = array() ) { $this->_args = $args; }
	public function get_columns() { return array(); }
	public function prepare_items() {}
	public function display() {
		echo '<table class="wp-list-table widefat fixed striped">';
		$this->print_column_headers();
		$this->display_rows_or_placeholder();
		echo '</table>';
	}
	public function print_column_headers() {
		list( $columns ) = $this->_column_headers ?: array( array(), array(), array(), '' );
		echo '<tr>';
		foreach ( $columns as $col => $label ) { echo '<th>' . $label . '</th>'; }
		echo '</tr>';
	}
	public function display_rows_or_placeholder() {
		list( $columns ) = $this->_column_headers ?: array( array(), array(), array(), '' );
		if ( empty( $this->items ) ) {
			echo '<tr><td colspan="' . max( 1, count( $columns ) ) . '">keine</td></tr>';
			return;
		}
		foreach ( $this->items as $item ) {
			echo '<tr>';
			foreach ( $columns as $col => $label ) {
				$method = 'column_' . $col;
				$cell   = method_exists( $this, $method ) ? $this->$method( $item ) : $this->column_default( $item, $col );
				echo '<td>' . $cell . '</td>';
			}
			echo '</tr>';
		}
	}
	public function column_default( $item, $column_name ) { return ''; }
	public function get_sortable_columns() { return array(); }
	public function views() {}
	public function bulk_actions() {}
	public function search_box( $t, $i ) {}
	public function pagination( $t ) {}
	public function get_pagenum() { return max( 1, (int) ( $_GET['paged'] ?? 1 ) ); }
	public function set_pagination_args( $args ) { $this->_pagination_args = $args; }
}

/* ----- Test-Helfer ----- */
function twp_assert( bool $cond, string $msg ): void {
	if ( ! $cond ) {
		fwrite( STDERR, "ASSERT FEHLGESCHLAGEN: $msg\n" );
		exit( 1 );
	}
}
function twp_assert_eq( $expected, $actual, string $msg ): void {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "ASSERT FEHLGESCHLAGEN: $msg\n  erwartet: " . var_export( $expected, true ) . "\n  Ist:      " . var_export( $actual, true ) . "\n" );
		exit( 1 );
	}
}
function twp_test( string $name, callable $fn ): void {
	$twp_before = $GLOBALS['twp']['posts'] ?? array();
	$fn();
	echo "ok - $name\n";
}

/* ----- Stubs für die vendored Shared-UI (flzlib_ui_components) ----- */
if ( ! function_exists( 'wp_kses' ) ) {
	function wp_kses( $content, $allowed_html ) { return (string) $content; }
}
if ( ! function_exists( 'wp_kses_allowed_html' ) ) {
	function wp_kses_allowed_html( $context = 'post' ) { return array(); }
}
if ( ! function_exists( 'flzlib_ui_components_kses_allowed_html' ) ) {
	function flzlib_ui_components_kses_allowed_html(): array { return array(); }
}
if ( ! class_exists( 'Twp_Stub_Ui_Renderer' ) ) {
	/**
	 * Minimaler Stand-in für Flzlib_Ui_Components_Renderer: gleiche
	 * Signaturen, einfache aber aussagekräftige HTML-Markup-Struktur.
	 */
	class Twp_Stub_Ui_Renderer {
		public function form_start( array $args = array() ): string {
			$html = '<form method="' . esc_attr( (string) ( $args['method'] ?? 'post' ) ) . '" action="' . esc_attr( (string) ( $args['action'] ?? '' ) ) . '" class="flz-ui-form ' . esc_attr( (string) ( $args['class'] ?? '' ) ) . '">';
			if ( ! empty( $args['nonce'] ) ) {
				$html .= wp_nonce_field( (string) $args['nonce'], (string) ( $args['nonce_name'] ?? '_wpnonce' ), true, false );
			}
			foreach ( (array) ( $args['hidden'] ?? array() ) as $k => $v ) {
				$html .= '<input type="hidden" name="' . esc_attr( (string) $k ) . '" value="' . esc_attr( (string) $v ) . '" />';
			}
			return $html;
		}
		public function form_end(): string { return '</form>'; }
		public function input( string $type, array $args ): string { $args['type'] = $type; return $this->field( $args ); }
		public function field( array $args ): string {
			$name  = (string) ( $args['name'] ?? '' );
			$id    = (string) ( $args['id'] ?? ( 'flz-ui-' . $name ) );
			$type  = (string) ( $args['type'] ?? 'text' );
			$label = (string) ( $args['label'] ?? '' );
			$req   = ! empty( $args['required'] ) ? ' required' : '';
			$html  = '<p class="flz-ui-field flz-ui-field-' . esc_attr( $type ) . '">';
			if ( 'select' === $type ) {
				if ( '' !== $label ) { $html .= '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>'; }
				$html .= '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . $req . '>';
				if ( isset( $args['placeholder'] ) ) { $html .= '<option value="">' . esc_html( (string) $args['placeholder'] ) . '</option>'; }
				foreach ( (array) ( $args['options'] ?? array() ) as $val => $lbl ) {
					$html .= '<option value="' . esc_attr( (string) $val ) . '">' . esc_html( (string) $lbl ) . '</option>'; }
				$html .= '</select>';
			} elseif ( 'checkbox' === $type ) {
				$html .= '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . $req . ' />';
				$html .= '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
			} else {
				if ( '' !== $label ) { $html .= '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>'; }
				$html .= '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . $req . ' />';
			}
			$html .= '</p>';
			return $html;
		}
		public function button( array $args = array() ): string {
			return '<button type="' . esc_attr( (string) ( $args['type'] ?? 'button' ) ) . '" class="flz-ui-button ' . esc_attr( (string) ( $args['class'] ?? '' ) ) . '">' . esc_html( (string) ( $args['label'] ?? '' ) ) . '</button>';
		}
		public function card( array $args ): string {
			$html = '<article class="flz-ui-card ' . esc_attr( (string) ( $args['class'] ?? '' ) ) . '">';
			$html .= '<span class="flz-ui-card__title">' . esc_html( (string) ( $args['title'] ?? '' ) ) . '</span>';
			if ( ! empty( $args['meta'] ) && is_array( $args['meta'] ) ) {
				$html .= '<dl class="flz-ui-card__meta">';
				foreach ( $args['meta'] as $k => $v ) { $html .= '<dt>' . esc_html( (string) $k ) . '</dt><dd>' . esc_html( (string) $v ) . '</dd>'; }
				$html .= '</dl>';
			}
			if ( ! empty( $args['badge'] ) ) { $html .= '<span class="flz-ui-card__badge">' . esc_html( (string) $args['badge'] ) . '</span>'; }
			if ( ! empty( $args['actions'] ) && is_array( $args['actions'] ) ) {
				foreach ( $args['actions'] as $a ) {
					if ( is_array( $a ) ) { $html .= '<a href="' . esc_url( (string) ( $a['href'] ?? '' ) ) . '">' . esc_html( (string) ( $a['label'] ?? '' ) ) . '</a>'; }
				}
			}
			$html .= '</article>';
			return $html;
		}
		public function floating_action_panel( array $args ): string {
			return '<section class="flz-ui-floating-panel ' . esc_attr( (string) ( $args['class'] ?? '' ) ) . '" id="' . esc_attr( (string) ( $args['id'] ?? '' ) ) . '">'
				. '<button type="button">' . esc_html( (string) ( $args['button_label'] ?? '' ) ) . '</button>'
				. '<div class="flz-ui-floating-panel__content">' . (string) ( $args['content'] ?? '' ) . '</div></section>';
		}
		public function notice( string $message, string $type = 'info', array $args = array() ): string {
			return '<p class="flz-ui-notice flz-ui-notice--' . esc_attr( $type ) . '">' . esc_html( $message ) . '</p>';
		}
	}
}
if ( ! function_exists( 'flzlib_ui' ) ) {
	function flzlib_ui(): Twp_Stub_Ui_Renderer {
		static $renderer = null;
		if ( null === $renderer ) { $renderer = new Twp_Stub_Ui_Renderer(); }
		return $renderer;
	}
}

/* ----- Dependency-Funktionen des Hauptfiles (in Tests nicht geladen) ----- */
if ( ! function_exists( 'flzibf_dependencies_available' ) ) {
	function flzibf_dependencies_available(): bool { return true; }
}
if ( ! function_exists( 'flzibf_dependency_notice' ) ) {
	function flzibf_dependency_notice(): void {}
}

/* ----- Guarded Stubs für den IBF-WP-Sync (ibf-wp-sync-v1) ----- */
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data, $options = 0, $depth = 512 ) { return json_encode( $data, $options, $depth ); }
}
if ( ! function_exists( 'wp_is_post_autosave' ) ) {
	function wp_is_post_autosave( $post ) { return false; }
}
if ( ! function_exists( 'wp_remote_post' ) ) {
	function wp_remote_post( $url, $args = array() ) {
		$GLOBALS['twp']['http_requests'][] = array( 'url' => $url, 'args' => $args );
		if ( ! empty( $GLOBALS['twp']['http_queue'] ) ) {
			return array_shift( $GLOBALS['twp']['http_queue'] );
		}
		return array( 'response' => array( 'code' => 200, 'message' => 'OK' ), 'body' => '{"ok":true}' );
	}
}
if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	function wp_remote_retrieve_response_code( $response ) { return is_array( $response ) ? (int) ( $response['response']['code'] ?? 0 ) : 0; }
}
if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	function wp_remote_retrieve_body( $response ) { return is_array( $response ) ? (string) ( $response['body'] ?? '' ) : ''; }
}
if ( ! function_exists( 'wp_remote_retrieve_response_message' ) ) {
	function wp_remote_retrieve_response_message( $response ) { return is_array( $response ) ? (string) ( $response['response']['message'] ?? '' ) : ''; }
}
if ( ! function_exists( 'register_rest_route' ) ) {
	function register_rest_route( $namespace, $route, $args = array() ) {
		$GLOBALS['twp']['rest_routes'][] = array( 'namespace' => $namespace, 'route' => $route, 'args' => $args );
		return true;
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) { return parse_url( (string) $url, $component ); }
}

if ( ! function_exists( 'flzlib_log_error' ) ) {
	function flzlib_log_error( Throwable $e, string $slug, string $ctx ): void {}
}
if ( ! function_exists( 'flzlib_operation_error' ) ) {
	function flzlib_operation_error( Throwable $e, string $op, string $slug ): Throwable { return $e; }
}
if ( ! function_exists( 'flzlib_dependencies_available' ) ) {
	function flzlib_dependencies_available( string $min_db, string $min_ui ): bool {
		return defined( 'FLZLIB_DB_OBJECTS_VERSION' )
			&& version_compare( FLZLIB_DB_OBJECTS_VERSION, $min_db, '>=' )
			&& class_exists( 'flzlib_db_objects\\FlzlibDbObject' )
			&& defined( 'FLZLIB_UI_COMPONENTS_VERSION' )
			&& version_compare( FLZLIB_UI_COMPONENTS_VERSION, $min_ui, '>=' )
			&& function_exists( 'flzlib_ui' );
	}
}
if ( ! function_exists( 'flzlib_clamp_int' ) ) {
	function flzlib_clamp_int( int $v, int $min, int $max ): int { return max( $min, min( $max, $v ) ); }
}
if ( ! function_exists( 'flzlib_clamped_int_option' ) ) {
	function flzlib_clamped_int_option( string $o, int $d, int $min, int $max ): int { return flzlib_clamp_int( absint( get_option( $o, $d ) ), $min, $max ); }
}
if ( ! function_exists( 'flzlib_ui_assert_admin_request' ) ) {
	function flzlib_ui_assert_admin_request( string $cap, string $td, string $nonce ): void {
		if ( ! current_user_can( $cap ) ) { wp_die( 'Keine Berechtigung.' ); }
		$m = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'post' === $m ) { check_admin_referer( $nonce ); }
	}
}
if ( ! function_exists( 'flzlib_ui_assert_csv_export_request' ) ) {
	function flzlib_ui_assert_csv_export_request( string $cap, string $td, string $nonce ): void {
		if ( ! current_user_can( $cap ) ) { wp_die( 'Keine Berechtigung.' ); }
		check_admin_referer( $nonce );
	}
}
if ( ! function_exists( 'flzlib_ui_render_admin_error' ) ) {
	function flzlib_ui_render_admin_error( Throwable $e, string $slug, string $ctx, string $td ): void {}
}
