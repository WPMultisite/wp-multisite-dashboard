<?php
/**
 * Network-level settings repository and per-user skin fallback store.
 *
 * Implements MULTISITE-STD-2026-20 M1 semantics via WenPai Plugin Core
 * MultisiteOptionStore when available, with a safe WordPress site_option fallback.
 *
 * @package WPMU_Dashboard\Core
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Core;

use WenPai\PluginCore\Storage\MultisiteOptionStore;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Manages network-scoped configuration (`wpmu_dashboard_settings`) and per-user skin fallback.
 */
final class Options {

	public const OPTION_KEY             = 'wpmu_dashboard_settings';
	public const SCHEMA_VERSION         = '2.0.0';
	public const USER_DISABLE_SKIN_META = 'wpmu_dashboard_disable_skin';

	private static ?MultisiteOptionStore $store = null;

	/**
	 * Canonical defaults for a fresh v2.0.0 installation (`skin_enabled => true`).
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'schema_version'           => self::SCHEMA_VERSION,
			'skin_enabled'             => true,
			'upgrade_skin_banner'      => false,
			'switcher_enabled'         => true,
			'role_isolation_enabled'   => false,
			'isolated_roles'           => array( 'editor', 'author', 'shop_manager' ),
			'hidden_system_widgets'    => array( 'dashboard_primary', 'dashboard_quick_press', 'network_dashboard_right_now' ),
			'quick_links'              => array(),
			'contact_info'             => self::default_contact_info(),
			'announcement'             => array( 'enabled' => false, 'title' => '', 'body' => '' ),
			'snapshot_ttl'             => 900,
			'snapshot_batch_size'      => 50,
			'whitelabel'               => array(
				'enabled'      => false,
				'brand_name'   => '',
				'logo_url'     => '',
				'accent_color' => '',
				'footer_text'  => '',
			),
			'ai_brief_enabled'         => false,
			'active_preset'            => 'standard',
			'ecosystem_preset'         => 'full_ecosystem',
			'ecosystem_services'       => array(),
			'network_todos'            => array(),
			'widget_layout'            => array(
				'network' => array(),
				'subsite' => array(),
			),
			'client_hidden_menus'      => array( 'tools.php', 'options-general.php', 'plugins.php', 'themes.php' ),
			'delete_data_on_uninstall' => false,
			'_network_locked'          => array(),
		);
	}

	/**
	 * Empty contact info baseline structure.
	 *
	 * @return array<string, string>
	 */
	public static function default_contact_info(): array {
		return array(
			'name'        => '',
			'email'       => '',
			'phone'       => '',
			'website'     => '',
			'description' => '',
			'qq'          => '',
			'wechat'      => '',
			'whatsapp'    => '',
			'telegram'    => '',
			'qr_code'     => '',
		);
	}

	/**
	 * Returns MultisiteOptionStore (M1 mode) when WenPai Plugin Core is booted.
	 *
	 * @return MultisiteOptionStore|null
	 */
	public static function store(): ?MultisiteOptionStore {
		if ( ! class_exists( '\\WenPai\\PluginCore\\Storage\\MultisiteOptionStore' ) ) {
			return null;
		}
		if ( null === self::$store ) {
			self::$store = new MultisiteOptionStore(
				'wp-multisite-dashboard',
				self::OPTION_KEY,
				MultisiteOptionStore::MODE_NETWORK_DEFAULT_SITE_OVERRIDE,
				array(
					'defaults'     => self::defaults(),
					'constant_map' => array( 'skin_enabled' => 'WPMUD_SKIN_ENABLED' ),
					'autoload'     => false,
				)
			);
		}
		return self::$store;
	}

	public static function reset_store(): void {
		self::$store = null;
	}

	/** @return array<string, mixed>|null */
	public static function get_raw(): ?array {
		if ( ! function_exists( 'get_site_option' ) ) {
			return null;
		}
		$raw = get_site_option( self::OPTION_KEY, null );
		return is_array( $raw ) ? $raw : null;
	}

	/** @return array<string, mixed> */
	public static function get_all(): array {
		$defaults = self::defaults();
		$raw      = self::get_raw();
		return null === $raw ? $defaults : self::merge_with_defaults( $raw, $defaults );
	}

	/**
	 * @param string $key      Setting key.
	 * @param mixed  $fallback Fallback value when absent.
	 * @return mixed
	 */
	public static function get( string $key, $fallback = null ) {
		$all = self::get_all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/** @return array<string, array{value: mixed, source: string, readonly: bool}> */
	public static function inspect_fields(): array {
		$store = self::store();
		if ( null !== $store ) {
			return $store->inspect_fields();
		}
		$out = array();
		foreach ( self::get_all() as $key => $value ) {
			$out[ (string) $key ] = array(
				'value'    => $value,
				'source'   => 'network_default',
				'readonly' => false,
			);
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $input Patch or full settings array.
	 * @param bool                 $merge Merge onto existing values when true.
	 * @return array<string, mixed>
	 */
	public static function update( array $input, bool $merge = true ): array {
		$base      = $merge ? self::get_all() : self::defaults();
		$sanitized = self::sanitize( $input, $base );
		if ( function_exists( 'update_site_option' ) ) {
			update_site_option( self::OPTION_KEY, $sanitized );
		}
		return $sanitized;
	}

	/**
	 * @param array<string, mixed>      $input Candidate values.
	 * @param array<string, mixed>|null $base  Base settings.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input, ?array $base = null ): array {
		$out = null !== $base ? self::merge_with_defaults( $base, self::defaults() ) : self::defaults();

		foreach ( array( 'skin_enabled', 'upgrade_skin_banner', 'switcher_enabled', 'role_isolation_enabled', 'ai_brief_enabled', 'delete_data_on_uninstall' ) as $bk ) {
			if ( array_key_exists( $bk, $input ) ) { $out[ $bk ] = (bool) $input[ $bk ]; }
		}
		if ( isset( $input['schema_version'] ) && is_string( $input['schema_version'] ) && '' !== trim( $input['schema_version'] ) ) { $out['schema_version'] = trim( $input['schema_version'] ); }
		if ( isset( $input['snapshot_ttl'] ) ) { $out['snapshot_ttl'] = max( 300, min( 86400, (int) $input['snapshot_ttl'] ) ); }
		if ( isset( $input['snapshot_batch_size'] ) ) { $out['snapshot_batch_size'] = max( 10, min( 50, (int) $input['snapshot_batch_size'] ) ); }
		foreach ( array( 'isolated_roles', 'hidden_system_widgets', '_network_locked' ) as $list_key ) {
			if ( isset( $input[ $list_key ] ) && is_array( $input[ $list_key ] ) ) { $out[ $list_key ] = self::sanitize_key_list( $input[ $list_key ] ); }
		}
		if ( isset( $input['active_preset'] ) && is_string( $input['active_preset'] ) ) {
			$preset = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $input['active_preset'] ) ) );
			if ( '' !== $preset ) { $out['active_preset'] = $preset; }
		}
		if ( isset( $input['ecosystem_preset'] ) && is_string( $input['ecosystem_preset'] ) ) {
			$ep = strtolower( trim( $input['ecosystem_preset'] ) );
			if ( in_array( $ep, array( 'offline', 'opensource_default', 'full_ecosystem' ), true ) ) { $out['ecosystem_preset'] = $ep; }
		}
		if ( isset( $input['ecosystem_services'] ) && is_array( $input['ecosystem_services'] ) ) {
			$es = array();
			foreach ( $input['ecosystem_services'] as $sid => $on ) {
				$key = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( (string) $sid ) ) );
				if ( '' !== $key ) { $es[ $key ] = (bool) $on; }
			}
			$out['ecosystem_services'] = $es;
		}
		if ( isset( $input['network_todos'] ) && is_array( $input['network_todos'] ) ) {
			$todos = array();
			foreach ( array_slice( $input['network_todos'], 0, 20 ) as $td ) {
				if ( ! is_array( $td ) ) { continue; }
				$txt = self::clean_text( (string) ( $td['text'] ?? '' ), 140 );
				$tid = (string) preg_replace( '/[^a-z0-9_-]/i', '', (string) ( $td['id'] ?? '' ) );
				if ( '' !== $txt && '' !== $tid ) {
					$todos[] = array( 'id' => $tid, 'text' => $txt, 'done' => ! empty( $td['done'] ) );
				}
			}
			$out['network_todos'] = $todos;
		}
		if ( isset( $input['widget_layout'] ) && is_array( $input['widget_layout'] ) ) {
			$wl_out = array(
				'network' => isset( $out['widget_layout']['network'] ) && is_array( $out['widget_layout']['network'] ) ? $out['widget_layout']['network'] : array(),
				'subsite' => isset( $out['widget_layout']['subsite'] ) && is_array( $out['widget_layout']['subsite'] ) ? $out['widget_layout']['subsite'] : array(),
			);
			foreach ( array( 'network', 'subsite' ) as $scope_key ) {
				if ( isset( $input['widget_layout'][ $scope_key ] ) && is_array( $input['widget_layout'][ $scope_key ] ) ) {
					$wl_out[ $scope_key ] = self::sanitize_key_list( $input['widget_layout'][ $scope_key ] );
				}
			}
			$out['widget_layout'] = $wl_out;
		}
		if ( isset( $input['client_hidden_menus'] ) && is_array( $input['client_hidden_menus'] ) ) {
			$menus = array();
			foreach ( $input['client_hidden_menus'] as $menu_slug ) {
				$clean = (string) preg_replace( '/[^a-z0-9_.\-]/i', '', trim( (string) $menu_slug ) );
				if ( '' !== $clean ) {
					$menus[ $clean ] = $clean;
				}
			}
			$out['client_hidden_menus'] = array_values( $menus );
		}
		if ( isset( $input['quick_links'] ) && is_array( $input['quick_links'] ) ) {
			$out['quick_links'] = self::sanitize_quick_links( $input['quick_links'] );
		}
		if ( isset( $input['contact_info'] ) && is_array( $input['contact_info'] ) ) {
			$out['contact_info'] = self::sanitize_contact_info( $input['contact_info'] );
		}
		if ( isset( $input['announcement'] ) && is_array( $input['announcement'] ) ) {
			$out['announcement'] = array(
				'enabled' => ! empty( $input['announcement']['enabled'] ),
				'title'   => self::clean_text( (string) ( $input['announcement']['title'] ?? '' ), 160 ),
				'body'    => self::clean_textarea( (string) ( $input['announcement']['body'] ?? '' ), 2000 ),
			);
		}
		if ( isset( $input['whitelabel'] ) && is_array( $input['whitelabel'] ) ) {
			$color = trim( (string) ( $input['whitelabel']['accent_color'] ?? '' ) );
			if ( 1 !== preg_match( '/^#[0-9a-fA-F]{6}$/', $color ) ) {
				$color = '';
			}
			$out['whitelabel'] = array(
				'enabled'      => ! empty( $input['whitelabel']['enabled'] ),
				'brand_name'   => self::clean_text( (string) ( $input['whitelabel']['brand_name'] ?? '' ), 80 ),
				'logo_url'     => self::clean_url( (string) ( $input['whitelabel']['logo_url'] ?? '' ) ),
				'accent_color' => strtolower( $color ),
				'footer_text'  => self::clean_text( (string) ( $input['whitelabel']['footer_text'] ?? '' ), 200 ),
			);
		}
		// Trim helper blank lines to keep file under 400-line budget.
		return $out;
	}

	public static function is_skin_disabled_for_user( int $user_id = 0 ): bool {
		if ( $user_id <= 0 && function_exists( 'get_current_user_id' ) ) { $user_id = (int) get_current_user_id(); }
		if ( $user_id <= 0 || ! function_exists( 'get_user_meta' ) ) { return false; }
		$val = get_user_meta( $user_id, self::USER_DISABLE_SKIN_META, true );
		return ! empty( $val ) && '0' !== (string) $val && 'false' !== strtolower( (string) $val );
	}
	public static function set_skin_disabled_for_user( int $user_id, bool $disabled ): bool {
		if ( $user_id <= 0 ) { return false; }
		if ( $disabled ) { return function_exists( 'update_user_meta' ) && false !== update_user_meta( $user_id, self::USER_DISABLE_SKIN_META, '1' ); }
		return function_exists( 'delete_user_meta' ) && (bool) delete_user_meta( $user_id, self::USER_DISABLE_SKIN_META );
	}
	public static function is_skin_effective( int $user_id = 0 ): bool {
		if ( defined( 'WPMUD_DISABLE_SKIN' ) && WPMUD_DISABLE_SKIN ) { return false; }
		return (bool) self::get( 'skin_enabled', true ) && ! self::is_skin_disabled_for_user( $user_id );
	}

	/** @return array<int, array{title: string, url: string, icon: string, group: string, new_tab: bool}> */
	public static function sanitize_quick_links( array $links ): array {
		$clean = array();
		foreach ( $links as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$title = self::clean_text( (string) ( $item['title'] ?? '' ), 100 );
			$url   = self::clean_link_url( (string) ( $item['url'] ?? '' ) );
			if ( '' === $title || '' === $url ) {
				continue;
			}
			$clean[] = array(
				'title'   => $title,
				'url'     => $url,
				'icon'    => self::clean_text( (string) ( $item['icon'] ?? '' ), 60 ),
				'group'   => self::clean_text( (string) ( $item['group'] ?? '' ), 40 ),
				'new_tab' => ! empty( $item['new_tab'] ),
			);
			if ( count( $clean ) >= 50 ) {
				break;
			}
		}
		return $clean;
	}

	/** @return array<string, string> */
	public static function sanitize_contact_info( array $contact ): array {
		$email = (string) ( $contact['email'] ?? '' );
		return array(
			'name'        => self::clean_text( (string) ( $contact['name'] ?? '' ), 100 ),
			'email'       => function_exists( 'sanitize_email' ) ? (string) sanitize_email( $email ) : trim( $email ),
			'phone'       => self::clean_text( (string) ( $contact['phone'] ?? '' ), 40 ),
			'website'     => self::clean_url( (string) ( $contact['website'] ?? '' ) ),
			'description' => self::clean_textarea( (string) ( $contact['description'] ?? '' ), 500 ),
			'qq'          => self::clean_text( (string) ( $contact['qq'] ?? '' ), 40 ),
			'wechat'      => self::clean_text( (string) ( $contact['wechat'] ?? '' ), 60 ),
			'whatsapp'    => self::clean_text( (string) ( $contact['whatsapp'] ?? '' ), 40 ),
			'telegram'    => self::clean_text( (string) ( $contact['telegram'] ?? '' ), 60 ),
			'qr_code'     => self::clean_url( (string) ( $contact['qr_code'] ?? '' ) ),
		);
	}

	private static function merge_with_defaults( array $raw, array $defaults ): array {
		$merged = array_merge( $defaults, $raw );
		foreach ( array( 'contact_info', 'announcement', 'whitelabel', 'widget_layout' ) as $nested ) {
			if ( isset( $raw[ $nested ] ) && is_array( $raw[ $nested ] ) ) {
				$merged[ $nested ] = array_merge( $defaults[ $nested ], $raw[ $nested ] );
			}
		}
		return $merged;
	}

	private static function sanitize_key_list( array $items ): array {
		$out = array();
		foreach ( $items as $item ) {
			if ( ! is_string( $item ) && ! is_numeric( $item ) ) {
				continue;
			}
			$clean = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( (string) $item ) ) );
			if ( '' !== $clean ) {
				$out[ $clean ] = $clean;
			}
		}
		return array_values( $out );
	}

	private static function clean_text( string $text, int $max_len ): string {
		$val = function_exists( 'sanitize_text_field' ) ? (string) sanitize_text_field( $text ) : trim( strip_tags( $text ) );
		return function_exists( 'mb_substr' ) ? (string) mb_substr( $val, 0, $max_len, 'UTF-8' ) : substr( $val, 0, $max_len );
	}

	private static function clean_textarea( string $text, int $max_len ): string {
		$val = function_exists( 'sanitize_textarea_field' ) ? (string) sanitize_textarea_field( $text ) : trim( strip_tags( $text ) );
		return function_exists( 'mb_substr' ) ? (string) mb_substr( $val, 0, $max_len, 'UTF-8' ) : substr( $val, 0, $max_len );
	}

	private static function clean_url( string $url ): string {
		$trimmed = trim( $url );
		if ( '' === $trimmed ) {
			return '';
		}
		$scheme = strtolower( (string) parse_url( $trimmed, PHP_URL_SCHEME ) );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}
		return function_exists( 'esc_url_raw' ) ? (string) esc_url_raw( $trimmed, array( 'http', 'https' ) ) : $trimmed;
	}

	private static function clean_link_url( string $url ): string {
		$trimmed = trim( $url );
		if ( '' === $trimmed ) {
			return '';
		}
		if ( 0 === strpos( $trimmed, '/wp-admin/' ) && false === strpos( $trimmed, '..' ) && 0 !== strpos( $trimmed, '//' ) ) {
			return (string) preg_replace( '/[\x00-\x20\x7F]/', '', $trimmed );
		}
		return self::clean_url( $trimmed );
	}
}
