<?php
/**
 * Weixiaoduo Connect-Latch PKCE S256 client for `account.weixiaoduo.com`.
 *
 * Implements the same PKCE S256 site-link protocol as `wei-alipay` and `wei-wechat`
 * (`/connect/wp-multisite-dashboard` + `/wp-json/wei-account/v1/site-links/{exchange,disconnect}`),
 * storing encrypted network-level bearer tokens in `weixiaoduo_account_binding`.
 *
 * @package WPMU_Dashboard\Ecosystem
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Ecosystem;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Handles Connect-Latch PKCE S256 redirect, token exchange, encryption, and disconnect.
 */
final class WeixiaoduoConnectClient {

	public const PRODUCT_SLUG = 'wp-multisite-dashboard';
	public const ACCOUNT_URL  = 'https://account.weixiaoduo.com';
	public const OPTION_KEY   = 'weixiaoduo_account_binding';
	public const PKCE_PREFIX  = 'wpmud_wxd_pkce_';

	/**
	 * Builds the PKCE S256 authorization URL and stores single-use verifier/state in site transient.
	 */
	public static function build_authorize_url(): string {
		if ( ! function_exists( 'add_query_arg' ) || ! function_exists( 'admin_url' ) ) {
			return '';
		}
		try {
			$verifier = rtrim( strtr( base64_encode( random_bytes( 48 ) ), '+/', '-_' ), '=' );
			$state    = bin2hex( random_bytes( 16 ) );
		} catch ( \Exception $e ) {
			$verifier = function_exists( 'wp_generate_password' ) ? wp_generate_password( 64, false, false ) : hash( 'sha256', uniqid( '', true ) );
			$state    = md5( $verifier . microtime( true ) );
		}

		$installation_id = self::installation_id();
		if ( function_exists( 'set_site_transient' ) ) {
			set_site_transient(
				self::PKCE_PREFIX . $state,
				array(
					'verifier'        => $verifier,
					'user_id'         => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
					'installation_id' => $installation_id,
				),
				600
			);
		}

		$site_name = function_exists( 'get_network' ) && is_object( get_network() ) && ! empty( get_network()->site_name )
			? (string) get_network()->site_name
			: ( function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'WordPress Multisite' );

		return (string) add_query_arg(
			array(
				'site_origin'           => self::site_origin(),
				'site_name'             => function_exists( 'wp_specialchars_decode' ) ? wp_specialchars_decode( $site_name, ENT_QUOTES ) : $site_name,
				'installation_id'       => $installation_id,
				'redirect_uri'          => function_exists( 'network_admin_url' )
					? network_admin_url( 'admin-post.php?action=wpmud_connect_wxd_callback' )
					: admin_url( 'admin-post.php?action=wpmud_connect_wxd_callback' ),
				'code_challenge'        => self::pkce_challenge( $verifier ),
				'code_challenge_method' => 'S256',
				'state'                 => $state,
			),
			self::account_base_url() . '/connect/' . rawurlencode( self::PRODUCT_SLUG )
		);
	}

	/**
	 * Completes the PKCE S256 callback by exchanging the single-use code with account.weixiaoduo.com.
	 *
	 * @param array<string, mixed> $query Callback $_GET parameters.
	 * @return array{ok: bool, code: string}
	 */
	public static function complete_callback( array $query ): array {
		$error = isset( $query['error'] ) ? sanitize_key( (string) wp_unslash( (string) $query['error'] ) ) : '';
		$state = isset( $query['state'] ) ? (string) preg_replace( '/[^a-f0-9]/', '', strtolower( sanitize_text_field( (string) wp_unslash( (string) $query['state'] ) ) ) ) : '';
		$code  = isset( $query['code'] ) ? trim( sanitize_text_field( (string) wp_unslash( (string) $query['code'] ) ) ) : '';

		if ( '' === $state || ! function_exists( 'get_site_transient' ) ) {
			return array( 'ok' => false, 'code' => 'invalid_state' );
		}
		$pkce_key = self::PKCE_PREFIX . $state;
		$pending  = get_site_transient( $pkce_key );
		if ( function_exists( 'delete_site_transient' ) ) {
			delete_site_transient( $pkce_key );
		}

		$cur_uid = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		if ( ! is_array( $pending ) || (int) ( $pending['user_id'] ?? 0 ) !== $cur_uid ) {
			return array( 'ok' => false, 'code' => 'invalid_state' );
		}
		if ( '' !== $error ) {
			return array( 'ok' => false, 'code' => 'access_denied' === $error ? 'cancelled' : 'failed' );
		}
		if ( '' === $code || empty( $pending['verifier'] ) || empty( $pending['installation_id'] ) || ! function_exists( 'wp_remote_post' ) ) {
			return array( 'ok' => false, 'code' => 'failed' );
		}

		$resp = wp_remote_post(
			self::account_base_url() . '/wp-json/wei-account/v1/site-links/exchange',
			array(
				'timeout' => 15,
				'headers' => array(
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'code'            => $code,
						'code_verifier'   => (string) $pending['verifier'],
						'installation_id' => (string) $pending['installation_id'],
						'product'         => self::PRODUCT_SLUG,
					)
				),
			)
		);
		if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
			return array( 'ok' => false, 'code' => 'exchange_failed' );
		}

		$decoded = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		$data    = is_array( $decoded ) && isset( $decoded['data'] ) && is_array( $decoded['data'] ) ? $decoded['data'] : $decoded;
		if ( ! is_array( $data ) || empty( $data['token'] ) || ! is_string( $data['token'] ) ) {
			return array( 'ok' => false, 'code' => 'exchange_failed' );
		}

		$payload = array(
			'connected'       => true,
			'method'          => 'connect_latch_pkce_v3',
			'installation_id' => (string) $pending['installation_id'],
			'email'           => isset( $data['account_email'] ) ? sanitize_email( (string) $data['account_email'] ) : ( isset( $data['email'] ) ? sanitize_email( (string) $data['email'] ) : '' ),
			'display_name'    => isset( $data['display_name'] ) ? sanitize_text_field( (string) $data['display_name'] ) : '',
			'token_enc'       => self::encrypt_token( $data['token'] ),
			'updated_at'      => gmdate( 'c' ),
		);
		if ( function_exists( 'update_site_option' ) ) {
			update_site_option( self::OPTION_KEY, $payload );
		}
		return array( 'ok' => true, 'code' => 'connected' );
	}

	/**
	 * Revokes the remote Connect-Latch token (best-effort) and clears local network binding.
	 */
	public static function disconnect(): bool {
		$binding = function_exists( 'get_site_option' ) ? get_site_option( self::OPTION_KEY, array() ) : array();
		if ( is_array( $binding ) && ! empty( $binding['token_enc'] ) && function_exists( 'wp_remote_post' ) ) {
			$token = self::decrypt_token( (string) $binding['token_enc'] );
			if ( '' !== $token ) {
				wp_remote_post(
					self::account_base_url() . '/wp-json/wei-account/v1/site-links/disconnect',
					array(
						'timeout' => 10,
						'headers' => array(
							'Accept'        => 'application/json',
							'Authorization' => 'Bearer ' . $token,
						),
					)
				);
			}
		}
		return function_exists( 'delete_site_option' ) ? (bool) delete_site_option( self::OPTION_KEY ) : true;
	}

	/**
	 * Computes PKCE S256 code challenge from a verifier string.
	 */
	public static function pkce_challenge( string $verifier ): string {
		return rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
	}

	private static function account_base_url(): string {
		$url = function_exists( 'apply_filters' ) ? (string) apply_filters( 'wpmu_dashboard_wxd_account_base_url', self::ACCOUNT_URL ) : self::ACCOUNT_URL;
		$url = rtrim( trim( $url ), '/' );
		return '' !== $url ? $url : self::ACCOUNT_URL;
	}

	private static function installation_id(): string {
		$id = function_exists( 'get_site_option' ) ? (string) get_site_option( 'wpmud_wxd_installation_id', '' ) : '';
		if ( '' !== $id ) {
			return $id;
		}
		try {
			$id = bin2hex( random_bytes( 16 ) );
		} catch ( \Exception $e ) {
			$id = md5( self::site_origin() . '|' . microtime( true ) );
		}
		if ( function_exists( 'update_site_option' ) ) {
			update_site_option( 'wpmud_wxd_installation_id', $id );
		}
		return $id;
	}

	private static function site_origin(): string {
		$raw   = function_exists( 'network_home_url' ) ? network_home_url( '/' ) : ( function_exists( 'home_url' ) ? home_url( '/' ) : 'https://localhost' );
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $raw ) : parse_url( $raw ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Offline fallback.
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return rtrim( (string) $raw, '/' );
		}
		$origin = strtolower( (string) $parts['scheme'] ) . '://' . strtolower( (string) $parts['host'] );
		if ( ! empty( $parts['port'] ) ) {
			$origin .= ':' . (int) $parts['port'];
		}
		return $origin;
	}

	private static function encrypt_token( string $plain ): string {
		if ( class_exists( '\\WenPai\\PluginCore\\Security\\SecretBox' ) ) {
			$box    = new \WenPai\PluginCore\Security\SecretBox( 'weixiaoduo_site_link' );
			$sealed = $box->seal( $plain );
			if ( is_string( $sealed ) && '' !== $sealed ) {
				return $sealed;
			}
		}
		return '';
	}

	private static function decrypt_token( string $cipher ): string {
		if ( '' === $cipher || 0 === strpos( $cipher, 'hash:' ) ) {
			return '';
		}
		if ( class_exists( '\\WenPai\\PluginCore\\Security\\SecretBox' ) ) {
			$box    = new \WenPai\PluginCore\Security\SecretBox( 'weixiaoduo_site_link' );
			$opened = $box->open( $cipher );
			return is_string( $opened ) ? $opened : '';
		}
		return '';
	}
}
