<?php
/**
 * Deterministic WordPress Multisite stubs for offline unit testing.
 *
 * @package WPMU_Dashboard\Tests
 */

if ( ! defined( 'WPMUD_UNIT_TEST' ) ) {
	define( 'WPMUD_UNIT_TEST', true );
}
if ( ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	define( 'WENPAI_CORE_UNIT_TEST', true );
}
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		/** @var string */
		private string $code;
		/** @var string */
		private string $message;
		/** @var mixed */
		private $data;

		public function __construct( string $code = '', string $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}
		public function get_error_code(): string {
			return $this->code;
		}
		public function get_error_message(): string {
			return $this->message;
		}
		public function get_error_data() {
			return $this->data;
		}
	}
}

final class WPMUD_Test_State {
	/** @var array<string, mixed> */
	public static array $site_options = array();
	/** @var array<string, mixed> */
	public static array $options = array();
	/** @var array<string, mixed> */
	public static array $site_transients = array();
	/** @var array<int, array<string, mixed>> */
	public static array $user_meta = array();
	/** @var array<string, array<int, array<int, callable>>> */
	public static array $hooks = array();
	/** @var array<string, int> */
	public static array $scheduled_crons = array();
	/** @var array<int, object> */
	public static array $sites = array();
	/** @var array<int, array<int, object>> */
	public static array $user_blogs = array();
	/** @var array<string, array<string, mixed>> */
	public static array $abilities = array();
	/** @var array<string, array<string, mixed>> */
	public static array $ability_categories = array();
	public static bool $is_multisite      = true;
	public static bool $logged_in         = true;
	public static bool $super_admin       = true;
	public static int $current_user_id    = 1;
	public static int $current_blog_id    = 1;
	/** @var array<string, bool> */
	public static array $caps             = array( 'manage_network' => true, 'manage_network_options' => true, 'read' => true );
	/** @var array<string, string> */
	public static array $valid_nonces     = array();
	public static bool $enable_wp7_api    = false;
	public static int $user_count         = 42;
	/** @var array<int, array<string, mixed>> */
	public static array $wpdb_deletes     = array();

	public static function reset(): void {
		self::$site_options       = array();
		self::$options            = array();
		self::$site_transients    = array();
		self::$user_meta          = array();
		self::$hooks              = array();
		self::$scheduled_crons    = array();
		self::$sites              = array();
		self::$user_blogs         = array();
		self::$abilities          = array();
		self::$ability_categories = array();
		self::$is_multisite       = true;
		self::$logged_in          = true;
		self::$super_admin        = true;
		self::$current_user_id    = 1;
		self::$current_blog_id    = 1;
		self::$caps               = array( 'manage_network' => true, 'manage_network_options' => true, 'read' => true );
		self::$valid_nonces       = array();
		self::$enable_wp7_api     = false;
		self::$user_count         = 42;
		self::$wpdb_deletes       = array();
		$_GET                     = array();
		$_POST                    = array();
		$_REQUEST                 = array();
		\WPMU_Dashboard\Core\Options::reset_store();
	}
}

$GLOBALS['wpdb'] = new class() {
	public string $usermeta = 'wp_usermeta';
	public function delete( string $table, array $where, $format = null ): int {
		WPMUD_Test_State::$wpdb_deletes[] = array( 'table' => $table, 'where' => $where );
		return 1;
	}
	public function db_server_info(): string {
		return 'SQLite 3.45.0';
	}
};

function is_wp_error( $thing ): bool { return $thing instanceof WP_Error; }
function is_multisite(): bool { return WPMUD_Test_State::$is_multisite; }
function is_subdomain_install(): bool { return false; }
function is_ssl(): bool { return true; }
function is_user_logged_in(): bool { return WPMUD_Test_State::$logged_in; }
function is_super_admin( int $user_id = 0 ): bool { return WPMUD_Test_State::$super_admin; }
function get_current_user_id(): int { return WPMUD_Test_State::$current_user_id; }
function get_current_blog_id(): int { return WPMUD_Test_State::$current_blog_id; }
function get_main_site_id(): int { return 1; }
function get_user_count(): int { return WPMUD_Test_State::$user_count; }
function wp_using_ext_object_cache(): bool { return false; }
function current_user_can( string $cap ): bool { return ! empty( WPMUD_Test_State::$caps[ $cap ] ); }
function get_blogs_of_user( int $user_id ): array { return WPMUD_Test_State::$user_blogs[ $user_id ] ?? array(); }
function is_user_member_of_blog( int $user_id, int $blog_id ): bool { return isset( WPMUD_Test_State::$user_blogs[ $user_id ][ $blog_id ] ); }
function get_site_option( string $key, $default = false ) { return array_key_exists( $key, WPMUD_Test_State::$site_options ) ? WPMUD_Test_State::$site_options[ $key ] : $default; }
function add_site_option( string $key, $value ): bool {
	if ( array_key_exists( $key, WPMUD_Test_State::$site_options ) ) { return false; }
	WPMUD_Test_State::$site_options[ $key ] = $value;
	return true;
}
function update_site_option( string $key, $value ): bool { WPMUD_Test_State::$site_options[ $key ] = $value; return true; }
function delete_site_option( string $key ): bool {
	if ( ! array_key_exists( $key, WPMUD_Test_State::$site_options ) ) { return false; }
	unset( WPMUD_Test_State::$site_options[ $key ] );
	return true;
}
function get_option( string $key, $default = false ) { return array_key_exists( $key, WPMUD_Test_State::$options ) ? WPMUD_Test_State::$options[ $key ] : $default; }
function add_option( string $key, $value, string $dep = '', $autoload = 'yes' ): bool {
	if ( array_key_exists( $key, WPMUD_Test_State::$options ) ) { return false; }
	WPMUD_Test_State::$options[ $key ] = $value;
	return true;
}
function update_option( string $key, $value, $autoload = null ): bool { WPMUD_Test_State::$options[ $key ] = $value; return true; }
function delete_option( string $key ): bool { unset( WPMUD_Test_State::$options[ $key ] ); return true; }
function get_site_transient( string $key ) { return array_key_exists( $key, WPMUD_Test_State::$site_transients ) ? WPMUD_Test_State::$site_transients[ $key ] : false; }
function set_site_transient( string $key, $val, int $exp = 0 ): bool { WPMUD_Test_State::$site_transients[ $key ] = $val; return true; }
function delete_site_transient( string $key ): bool {
	if ( ! array_key_exists( $key, WPMUD_Test_State::$site_transients ) ) { return false; }
	unset( WPMUD_Test_State::$site_transients[ $key ] );
	return true;
}
function get_user_meta( int $uid, string $key, bool $single = false ) { return WPMUD_Test_State::$user_meta[ $uid ][ $key ] ?? ''; }
function update_user_meta( int $uid, string $key, $val ) { WPMUD_Test_State::$user_meta[ $uid ][ $key ] = $val; return true; }
function delete_user_meta( int $uid, string $key ): bool { unset( WPMUD_Test_State::$user_meta[ $uid ][ $key ] ); return true; }
function wp_next_scheduled( string $hook ) { return WPMUD_Test_State::$scheduled_crons[ $hook ] ?? false; }
function wp_schedule_single_event( int $ts, string $hook ): bool { WPMUD_Test_State::$scheduled_crons[ $hook ] = $ts; return true; }
function wp_clear_scheduled_hook( string $hook ): int {
	if ( isset( WPMUD_Test_State::$scheduled_crons[ $hook ] ) ) { unset( WPMUD_Test_State::$scheduled_crons[ $hook ] ); return 1; }
	return 0;
}
function add_filter( string $tag, $cb, int $prio = 10, int $args = 1 ): bool { WPMUD_Test_State::$hooks[ $tag ][ $prio ][] = $cb; return true; }
function add_action( string $tag, $cb, int $prio = 10, int $args = 1 ): bool { return add_filter( $tag, $cb, $prio, $args ); }
function remove_action( string $tag, $cb, int $prio = 10 ): bool {
	if ( empty( WPMUD_Test_State::$hooks[ $tag ][ $prio ] ) ) { return false; }
	foreach ( WPMUD_Test_State::$hooks[ $tag ][ $prio ] as $idx => $registered ) {
		if ( $registered === $cb ) {
			unset( WPMUD_Test_State::$hooks[ $tag ][ $prio ][ $idx ] );
			return true;
		}
	}
	return false;
}
function apply_filters( string $tag, $value, ...$extra ) {
	if ( empty( WPMUD_Test_State::$hooks[ $tag ] ) ) { return $value; }
	ksort( WPMUD_Test_State::$hooks[ $tag ] );
	foreach ( WPMUD_Test_State::$hooks[ $tag ] as $cbs ) {
		foreach ( $cbs as $cb ) {
			$value = call_user_func_array( $cb, array_merge( array( $value ), $extra ) );
		}
	}
	return $value;
}
function do_action( string $tag, ...$args ): void {
	if ( empty( WPMUD_Test_State::$hooks[ $tag ] ) ) { return; }
	ksort( WPMUD_Test_State::$hooks[ $tag ] );
	foreach ( WPMUD_Test_State::$hooks[ $tag ] as $cbs ) {
		foreach ( $cbs as $cb ) { call_user_func_array( $cb, $args ); }
	}
}
function __return_true(): bool { return true; }
function wp_verify_nonce( string $nonce, string $action = '-1' ) { return ( isset( WPMUD_Test_State::$valid_nonces[ $action ] ) && WPMUD_Test_State::$valid_nonces[ $action ] === $nonce ) ? 1 : false; }
function sanitize_text_field( string $str ): string { return trim( strip_tags( $str ) ); }
function sanitize_textarea_field( string $str ): string { return trim( strip_tags( $str ) ); }
function sanitize_email( string $email ): string { return filter_var( trim( $email ), FILTER_VALIDATE_EMAIL ) ? trim( $email ) : ''; }
function esc_url_raw( string $url, array $protocols = array( 'http', 'https' ) ): string {
	$scheme = strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) );
	return in_array( $scheme, $protocols, true ) ? trim( $url ) : '';
}
function get_admin_url( int $blog_id = 0, string $path = '' ): string { return 'https://site' . $blog_id . '.example.com/wp-admin/' . ltrim( $path, '/' ); }
function get_site( int $blog_id ) {
	foreach ( WPMUD_Test_State::$sites as $s ) {
		if ( (int) ( $s->blog_id ?? 0 ) === $blog_id ) { return $s; }
	}
	return null;
}
function get_sites( array $args = array() ) {
	$list = WPMUD_Test_State::$sites;
	if ( ! empty( $args['site__in'] ) && is_array( $args['site__in'] ) ) {
		$allowed = array_map( 'intval', $args['site__in'] );
		$list    = array_values( array_filter( $list, static function ( object $s ) use ( $allowed ): bool {
			return in_array( (int) ( $s->blog_id ?? $s->id ?? 0 ), $allowed, true );
		} ) );
	}
	if ( ! empty( $args['search'] ) ) {
		$q    = strtolower( (string) $args['search'] );
		$list = array_values( array_filter( $list, static function ( object $s ) use ( $q ): bool {
			return false !== strpos( strtolower( ( $s->blogname ?? '' ) . ' ' . ( $s->domain ?? '' ) . ' ' . ( $s->path ?? '' ) ), $q );
		} ) );
	}
	foreach ( array( 'archived', 'spam', 'deleted' ) as $flag ) {
		if ( isset( $args[ $flag ] ) ) {
			$want = (int) $args[ $flag ];
			$list = array_values( array_filter( $list, static function ( object $s ) use ( $flag, $want ): bool {
				return (int) ( $s->$flag ?? 0 ) === $want;
			} ) );
		}
	}
	if ( ! empty( $args['count'] ) ) { return count( $list ); }
	$offset = isset( $args['offset'] ) ? (int) $args['offset'] : 0;
	$number = isset( $args['number'] ) ? (int) $args['number'] : 100;
	return $number > 0 ? array_slice( $list, $offset, $number ) : array_slice( $list, $offset );
}
function get_plugins(): array { return array( 'wp-multisite-dashboard/wp-multisite-dashboard.php' => array() ); }
function wp_json_encode( $data, int $flags = 0 ): string { return (string) json_encode( $data, $flags ); }
function __( string $text, string $domain = 'default' ): string { return $text; }
function esc_html( string $text ): string { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( string $text ): string { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_textarea( string $text ): string { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( string $url ): string { return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( string $text, string $domain = 'default' ): string { return esc_html( $text ); }
function esc_attr__( string $text, string $domain = 'default' ): string { return esc_attr( $text ); }
function esc_html_e( string $text, string $domain = 'default' ): void { echo esc_html( $text ); }
function esc_attr_e( string $text, string $domain = 'default' ): void { echo esc_attr( $text ); }
function sanitize_key( string $key ): string { return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ); }
function wp_unslash( $value ) { return $value; }
function network_admin_url( string $path = '' ): string { return 'https://main.example.com/wp-admin/network/' . ltrim( $path, '/' ); }
function admin_url( string $path = '' ): string { return 'https://main.example.com/wp-admin/' . ltrim( $path, '/' ); }
function home_url( string $path = '' ): string { return 'https://main.example.com/' . ltrim( $path, '/' ); }
function get_bloginfo( string $show = '' ): string { return 'name' === $show ? 'Test Site' : ''; }
function is_network_admin(): bool { return false; }
function checked( $checked, $current = true, bool $display = true ): string {
	$res = ( (string) $checked === (string) $current ) ? ' checked="checked"' : '';
	if ( $display ) { echo $res; }
	return $res;
}
function disabled( $disabled, $current = true, bool $display = true ): string {
	$res = ( (string) $disabled === (string) $current ) ? ' disabled="disabled"' : '';
	if ( $display ) { echo $res; }
	return $res;
}
