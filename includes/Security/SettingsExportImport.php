<?php
/**
 * CSRF-hardened settings export/import handler with strict schema & anti-SSRF checks.
 *
 * Replaces v1.5.0 unauthenticated/nonce-less export CSRF vulnerability and unvalidated
 * JSON import with fail-closed capability checks (`manage_network_options` + super admin),
 * mandatory nonce verification, strict JSON schema whitelist, and SSRF URL rejection.
 *
 * @package WPMU_Dashboard\Security
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Security;

use WenPai\PluginCore\Http\UrlValidator;
use WPMU_Dashboard\Core\Options;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Manages authenticated, CSRF-protected JSON settings export and import.
 */
final class SettingsExportImport {

	/** Nonce action for exporting network settings. */
	public const EXPORT_NONCE_ACTION = 'wpmud_export_settings';

	/** Nonce action for importing network settings. */
	public const IMPORT_NONCE_ACTION = 'wpmud_import_settings';

	/** Canonical export schema identifier. */
	public const SCHEMA_ID = 'wpmu-dashboard-settings/v2';

	/** Maximum accepted JSON import byte size (256 KB). */
	public const MAX_IMPORT_BYTES = 262144;

	/** Whitelisted setting keys permitted in imported JSON payloads. */
	private const ALLOWED_SETTING_KEYS = array(
		'skin_enabled',
		'switcher_enabled',
		'role_isolation_enabled',
		'isolated_roles',
		'hidden_system_widgets',
		'quick_links',
		'contact_info',
		'announcement',
		'snapshot_ttl',
		'snapshot_batch_size',
		'whitelabel',
		'ai_brief_enabled',
		'delete_data_on_uninstall',
		'active_preset',
		'widget_layout',
		'ecosystem_preset',
		'ecosystem_services',
		'client_hidden_menus',
		'network_todos',
		'_network_locked',
	);

	/** Blocked private/internal host suffixes for fallback SSRF guard. */
	private const BLOCKED_SUFFIXES = array( '.localhost', '.local', '.internal', '.arpa', '.home.arpa' );

	/**
	 * Registers network admin_post handlers for export/import.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}
		add_action( 'admin_post_wpmud_export_settings', array( $this, 'handle_export_request' ) );
		add_action( 'admin_post_wpmud_import_settings', array( $this, 'handle_import_request' ) );
	}

	/**
	 * Verifies capability, super-admin status, and nonce for an export request.
	 *
	 * @param array<string, mixed> $request Request parameters containing `_wpnonce`.
	 * @return true|\WP_Error
	 */
	public function verify_export_request( array $request ) {
		return $this->verify_privileged_request( $request, self::EXPORT_NONCE_ACTION );
	}

	/**
	 * Verifies capability, super-admin status, and nonce for an import request.
	 *
	 * @param array<string, mixed> $request Request parameters containing `_wpnonce`.
	 * @return true|\WP_Error
	 */
	public function verify_import_request( array $request ) {
		return $this->verify_privileged_request( $request, self::IMPORT_NONCE_ACTION );
	}

	/**
	 * Builds a sanitized, secret-free JSON export payload.
	 *
	 * @return array<string, mixed>
	 */
	public function build_export_payload(): array {
		$all      = Options::get_all();
		$filtered = array();
		foreach ( self::ALLOWED_SETTING_KEYS as $key ) {
			if ( array_key_exists( $key, $all ) ) {
				$filtered[ $key ] = $all[ $key ];
			}
		}

		return array(
			'schema'      => self::SCHEMA_ID,
			'version'     => defined( 'WP_MSD_VERSION' ) ? (string) WP_MSD_VERSION : '2.0.0-alpha.1',
			'exported_at' => gmdate( 'c' ),
			'settings'    => $filtered,
		);
	}

	/**
	 * Validates JSON syntax, schema structure, allowed keys, and anti-SSRF URL rules.
	 *
	 * @param string $json Raw JSON string.
	 * @return array<string, mixed>|\WP_Error Sanitized settings array or WP_Error.
	 */
	public function validate_and_sanitize_payload( string $json ) {
		if ( strlen( $json ) > self::MAX_IMPORT_BYTES ) {
			return $this->error( 'wpmud_payload_too_large', 'Import payload exceeds the 256 KB limit.', 413 );
		}

		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) || JSON_ERROR_NONE !== json_last_error() ) {
			return $this->error( 'wpmud_invalid_json', 'Import file is not valid JSON.', 400 );
		}

		if ( empty( $decoded['schema'] ) || self::SCHEMA_ID !== $decoded['schema'] ) {
			return $this->error( 'wpmud_invalid_schema', 'Unsupported settings schema identifier.', 400 );
		}
		if ( ! isset( $decoded['settings'] ) || ! is_array( $decoded['settings'] ) ) {
			return $this->error( 'wpmud_invalid_schema', 'Missing or invalid settings object.', 400 );
		}

		$unknown = array_diff( array_keys( $decoded['settings'] ), self::ALLOWED_SETTING_KEYS );
		if ( ! empty( $unknown ) ) {
			return $this->error( 'wpmud_invalid_schema', 'Settings payload contains unrecognized keys: ' . implode( ', ', $unknown ), 400 );
		}

		$ssrf_error = $this->validate_all_urls_safe( $decoded['settings'] );
		if ( null !== $ssrf_error ) {
			return $ssrf_error;
		}

		return Options::sanitize( $decoded['settings'], Options::get_all() );
	}

	/**
	 * Verifies privileges + nonce, validates JSON payload, and applies settings atomically.
	 *
	 * @param string               $json    Raw JSON content.
	 * @param array<string, mixed> $request Request parameters containing `_wpnonce`.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function apply_import( string $json, array $request ) {
		$auth = $this->verify_import_request( $request );
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$validated = $this->validate_and_sanitize_payload( $json );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}

		return Options::update( $validated, false );
	}

	/**
	 * Validates a single URL against SSRF, private IPs, credentials, and unsafe schemes.
	 *
	 * @param string $url                   Candidate URL.
	 * @param bool   $allow_wp_admin_path   Whether internal `/wp-admin/...` paths are permitted.
	 * @return true|\WP_Error
	 */
	public function validate_safe_url( string $url, bool $allow_wp_admin_path = false ) {
		$trimmed = trim( $url );
		if ( '' === $trimmed ) {
			return true;
		}

		if (
			$allow_wp_admin_path
			&& 0 === strpos( $trimmed, '/wp-admin/' )
			&& 0 !== strpos( $trimmed, '//' )
			&& false === strpos( $trimmed, '..' )
			&& 1 !== preg_match( '/[\x00-\x20\x7F]/', $trimmed )
		) {
			return true;
		}

		if ( class_exists( '\\WenPai\\PluginCore\\Http\\UrlValidator' ) ) {
			$res = UrlValidator::validate_url_syntax( $trimmed, true );
			if ( is_wp_error( $res ) ) {
				return $this->error( 'wpmud_ssrf_blocked', __( '不允许使用不安全或内网地址。', 'wp-multisite-dashboard' ), 400 );
			}
			return true;
		}

		return $this->fallback_validate_url( $trimmed );
	}

	/**
	 * Runtime handler for `admin_post_wpmud_export_settings`.
	 *
	 * @return void
	 */
	public function handle_export_request(): void {
		if ( function_exists( 'check_admin_referer' ) ) {
			check_admin_referer( self::EXPORT_NONCE_ACTION, '_wpnonce' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified directly above and inside verify_export_request.
		$auth = $this->verify_export_request( $_REQUEST );
		if ( is_wp_error( $auth ) ) {
			if ( function_exists( 'wp_die' ) ) {
				wp_die( esc_html__( '权限校验未通过，无法导出网络配置。', 'wp-multisite-dashboard' ), '', array( 'response' => 403 ) );
			}
			return;
		}

		$payload  = $this->build_export_payload();
		$filename = 'wpmu-dashboard-settings-' . gmdate( 'Y-m-d-His' ) . '.json';
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo function_exists( 'wp_json_encode' ) ? (string) wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) : (string) json_encode( $payload );
		exit;
	}

	/**
	 * Runtime handler for `admin_post_wpmud_import_settings`.
	 *
	 * @return void
	 */
	public function handle_import_request(): void {
		if ( function_exists( 'check_admin_referer' ) ) {
			check_admin_referer( self::IMPORT_NONCE_ACTION, '_wpnonce' );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified via check_admin_referer above.
		if ( empty( $_POST['wenpai_confirm'] ) ) {
			if ( function_exists( 'wp_die' ) ) {
				wp_die( esc_html__( '请先勾选确认覆写当前配置后再导入。', 'wp-multisite-dashboard' ), '', array( 'response' => 400 ) );
			}
			return;
		}
		$json = isset( $_POST['wpmud_import_json'] ) && is_string( $_POST['wpmud_import_json'] ) ? wp_unslash( $_POST['wpmud_import_json'] ) : '';
		if ( '' === trim( $json ) && isset( $_FILES['wenpai_settings_file']['tmp_name'] ) && is_string( $_FILES['wenpai_settings_file']['tmp_name'] ) ) {
			$up_err = isset( $_FILES['wenpai_settings_file']['error'] ) ? (int) $_FILES['wenpai_settings_file']['error'] : UPLOAD_ERR_OK;
			$tmp    = $_FILES['wenpai_settings_file']['tmp_name'];
			$size   = isset( $_FILES['wenpai_settings_file']['size'] ) ? (int) $_FILES['wenpai_settings_file']['size'] : 0;
			if ( UPLOAD_ERR_OK === $up_err && '' !== $tmp && is_uploaded_file( $tmp ) && $size > 0 && $size <= self::MAX_IMPORT_BYTES ) {
				$raw = file_get_contents( $tmp );
				if ( is_string( $raw ) ) {
					$json = $raw;
				}
			}
		}
		$result = $this->apply_import( $json, $_POST );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( is_wp_error( $result ) && function_exists( 'wp_die' ) ) {
			wp_die( esc_html__( '配置导入未通过校验，请检查备份文件格式后重试。', 'wp-multisite-dashboard' ), '', array( 'response' => 400 ) );
		}
		if ( function_exists( 'network_admin_url' ) && function_exists( 'wp_safe_redirect' ) ) {
			wp_safe_redirect( \WPMU_Dashboard\Admin\SettingsPage::network_url( array( 'tab' => 'tools', 'imported' => '1' ) ) );
			exit;
		}
	}

	/**
	 * Common fail-closed authorization + nonce check.
	 *
	 * @param array<string, mixed> $request      Request data.
	 * @param string               $nonce_action Expected nonce action.
	 * @return true|\WP_Error
	 */
	private function verify_privileged_request( array $request, string $nonce_action ) {
		if ( function_exists( 'is_multisite' ) && ! is_multisite() ) {
			return $this->error( 'wpmud_forbidden', 'Multisite mode is required.', 403 );
		}
		if ( function_exists( 'is_user_logged_in' ) && ! is_user_logged_in() ) {
			return $this->error( 'wpmud_forbidden', 'Authentication is required.', 403 );
		}
		if ( ! function_exists( 'current_user_can' ) || true !== current_user_can( 'manage_network_options' ) ) {
			return $this->error( 'wpmud_forbidden', 'Network administrator privileges are required.', 403 );
		}
		if ( function_exists( 'is_super_admin' ) && true !== is_super_admin() ) {
			return $this->error( 'wpmud_forbidden', 'Super administrator privileges are required.', 403 );
		}

		$nonce = isset( $request['_wpnonce'] ) && is_string( $request['_wpnonce'] ) ? trim( $request['_wpnonce'] ) : '';
		if ( '' === $nonce || ! function_exists( 'wp_verify_nonce' ) || ! wp_verify_nonce( $nonce, $nonce_action ) ) {
			return $this->error( 'wpmud_csrf_failed', 'Security nonce verification failed.', 403 );
		}

		return true;
	}

	/**
	 * Scans every URL field inside an import payload for SSRF or unsafe schemes.
	 *
	 * @param array<string, mixed> $settings Decoded settings array.
	 * @return \WP_Error|null
	 */
	private function validate_all_urls_safe( array $settings ) {
		if ( isset( $settings['quick_links'] ) && is_array( $settings['quick_links'] ) ) {
			foreach ( $settings['quick_links'] as $link ) {
				if ( is_array( $link ) && isset( $link['url'] ) && is_string( $link['url'] ) ) {
					$check = $this->validate_safe_url( $link['url'], true );
					if ( is_wp_error( $check ) ) {
						return $check;
					}
				}
			}
		}
		if ( isset( $settings['contact_info'] ) && is_array( $settings['contact_info'] ) ) {
			foreach ( array( 'website', 'qr_code' ) as $field ) {
				if ( isset( $settings['contact_info'][ $field ] ) && is_string( $settings['contact_info'][ $field ] ) ) {
					$check = $this->validate_safe_url( $settings['contact_info'][ $field ], false );
					if ( is_wp_error( $check ) ) {
						return $check;
					}
				}
			}
		}
		if ( isset( $settings['whitelabel']['logo_url'] ) && is_string( $settings['whitelabel']['logo_url'] ) ) {
			$check = $this->validate_safe_url( $settings['whitelabel']['logo_url'], false );
			if ( is_wp_error( $check ) ) {
				return $check;
			}
		}
		return null;
	}

	/**
	 * Fallback SSRF URL validator when UrlValidator class is not yet loaded.
	 *
	 * @param string $url Trimmed URL string.
	 * @return true|\WP_Error
	 */
	private function fallback_validate_url( string $url ) {
		$parts = parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return $this->error( 'wpmud_ssrf_blocked', 'Invalid URL syntax.', 400 );
		}
		$scheme = strtolower( (string) $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return $this->error( 'wpmud_ssrf_blocked', 'Unsafe URL scheme or embedded credentials.', 400 );
		}
		$host = trim( strtolower( rtrim( (string) $parts['host'], '.' ) ), '[]' );
		if ( '' === $host || 'localhost' === $host ) {
			return $this->error( 'wpmud_ssrf_blocked', 'Loopback host is blocked.', 400 );
		}
		foreach ( self::BLOCKED_SUFFIXES as $suffix ) {
			$len = strlen( $suffix );
			if ( strlen( $host ) > $len && substr( $host, -$len ) === $suffix ) {
				return $this->error( 'wpmud_ssrf_blocked', 'Internal domain suffix is blocked.', 400 );
			}
		}
		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			if ( false === filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return $this->error( 'wpmud_ssrf_blocked', 'Private or reserved IP address is blocked.', 400 );
			}
		}
		return true;
	}

	private function error( string $code, string $message, int $status ): \WP_Error {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
