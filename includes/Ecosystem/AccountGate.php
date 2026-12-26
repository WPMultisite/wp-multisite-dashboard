<?php
/**
 * Weixiaoduo account gate (Connect-Latch PKCE v3) and unified white-label identity resolver.
 *
 * Default installation is pure open-source 文派多站点 (`standard` / `ops` presets).
 * Commercial 薇晓朵站群 presets (`enterprise` / `commerce` / `multicity`) unlock ONLY when
 * connected via verified Connect-Latch PKCE v3 against `account.weixiaoduo.com`, or inherited
 * from an existing Weixiaoduo connection in WPBridge, WPCY, or `wei-alipay` / `wei-wechat`.
 *
 * @package WPMU_Dashboard\Ecosystem
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Ecosystem;

use WPMU_Dashboard\Core\Options;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Evaluates commercial preset unlock state, edition recommendations, and white-label identity.
 */
final class AccountGate {

	public const COMMERCIAL_PRESETS = array( 'enterprise', 'commerce', 'multicity' );
	public const ACCOUNT_URL        = 'https://account.weixiaoduo.com/';
	public const WORKSPACE_URL      = 'https://account.weixiaoduo.com/sites';

	private SuiteIntegration $suite;

	public function __construct( SuiteIntegration $suite ) {
		$this->suite = $suite;
	}

	/**
	 * Resolves weixiaoduo.com account connection status without blocking HTTP calls.
	 *
	 * @return array{connected: bool, account_label: string, source: string, source_label: string, can_disconnect: bool, connect_url: string, workspace_url: string}
	 */
	public function get_wxd_account_status(): array {
		$connected     = false;
		$account_label = '';
		$source        = 'none';
		$source_label  = __( '未连接', 'wp-multisite-dashboard' );

		if ( defined( 'WXD_ACCOUNT_CONNECTED' ) && constant( 'WXD_ACCOUNT_CONNECTED' ) ) {
			$connected     = true;
			$source        = 'constant';
			$source_label  = __( '已连接', 'wp-multisite-dashboard' );
			$account_label = defined( 'WXD_ACCOUNT_EMAIL' ) ? (string) constant( 'WXD_ACCOUNT_EMAIL' ) : 'Weixiaoduo.com';
		}

		if ( ! $connected && function_exists( 'get_site_option' ) ) {
			$binding = get_site_option( WeixiaoduoConnectClient::OPTION_KEY, array() );
			if ( is_array( $binding ) && ! empty( $binding['connected'] ) ) {
				$connected     = true;
				$source        = 'weixiaoduo_binding';
				$source_label  = __( '已连接', 'wp-multisite-dashboard' );
				$account_label = self::extract_label( $binding );
			}
		}

		if ( ! $connected ) {
			foreach ( array( 'wei_alipay_account_link' => 'wei_alipay', 'wei_wechat_account_link' => 'wei_wechat' ) as $opt_key => $src_id ) {
				$link = self::read_network_or_site_option( $opt_key );
				if ( is_array( $link ) && ( ! empty( $link['connected'] ) || ! empty( $link['token'] ) || ! empty( $link['token_enc'] ) ) ) {
					$connected     = true;
					$source        = $src_id;
					$source_label  = __( '已由薇晓朵套件继承', 'wp-multisite-dashboard' );
					$account_label = self::extract_label( $link );
					break;
				}
			}
		}

		if ( ! $connected ) {
			$bridge = self::read_network_or_site_option( 'wpbridge_settings' );
			$vcfg   = is_array( $bridge ) && isset( $bridge['vendors']['weixiaoduo-mall'] ) && is_array( $bridge['vendors']['weixiaoduo-mall'] ) ? $bridge['vendors']['weixiaoduo-mall'] : null;
			if ( null !== $vcfg && ! empty( $vcfg['enabled'] ) ) {
				$connected     = true;
				$source        = 'wpbridge';
				$source_label  = __( '已由云桥继承', 'wp-multisite-dashboard' );
				$account_label = self::extract_label( $vcfg );
			}
		}

		if ( ! $connected ) {
			$provs = self::read_network_or_site_option( 'wpcy_providers' );
			$pcfg  = is_array( $provs ) && isset( $provs['weixiaoduo-mall'] ) && is_array( $provs['weixiaoduo-mall'] ) ? $provs['weixiaoduo-mall'] : null;
			if ( null !== $pcfg && ( ! empty( $pcfg['connected'] ) || ! empty( $pcfg['enabled'] ) ) ) {
				$connected     = true;
				$source        = 'wpcy';
				$source_label  = __( '已由叶子继承', 'wp-multisite-dashboard' );
				$account_label = self::extract_label( $pcfg );
			}
		}

		if ( ! $connected && function_exists( 'apply_filters' ) ) {
			$passport = apply_filters( 'wenpai_site_binding', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite-wide site binding contract.
			if ( is_array( $passport ) && ! empty( $passport['weixiaoduo_connected'] ) ) {
				$connected     = true;
				$source        = 'wenpai_passport';
				$source_label  = __( '已由通行证继承', 'wp-multisite-dashboard' );
				$account_label = self::extract_label( $passport );
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = (bool) apply_filters( 'wpmu_dashboard_is_wxd_connected', $connected );
			if ( $filtered !== $connected ) {
				$connected = $filtered;
				if ( $connected && 'none' === $source ) {
					$source        = 'filter';
					$source_label  = __( '已连接', 'wp-multisite-dashboard' );
					$account_label = 'Weixiaoduo.com';
				}
			}
		}

		return array(
			'connected'      => $connected,
			'account_label'  => $connected ? ( '' !== $account_label ? $account_label : 'Weixiaoduo.com' ) : '',
			'source'         => $source,
			'source_label'   => $connected ? $source_label : __( '未连接', 'wp-multisite-dashboard' ),
			'can_disconnect' => $connected && 'weixiaoduo_binding' === $source,
			'connect_url'    => self::ACCOUNT_URL,
			'workspace_url'  => self::get_workspace_url(),
		);
	}

	public static function build_connect_authorize_url(): string {
		return WeixiaoduoConnectClient::build_authorize_url();
	}

	/**
	 * @param array<string, mixed> $query Callback $_GET parameters.
	 * @return array{ok: bool, code: string}
	 */
	public static function complete_connect_callback( array $query ): array {
		return WeixiaoduoConnectClient::complete_callback( $query );
	}

	public static function disconnect_binding(): bool {
		return WeixiaoduoConnectClient::disconnect();
	}

	public static function get_workspace_url(): string {
		$args = array( 'source' => 'wpmud' );
		if ( function_exists( 'home_url' ) ) {
			$site_url = trim( (string) home_url( '/' ) );
			if ( '' !== $site_url && ( 0 === stripos( $site_url, 'https://' ) || 0 === stripos( $site_url, 'http://' ) ) ) {
				$args['site_url'] = rtrim( $site_url, '/' );
			}
		}
		$url = self::WORKSPACE_URL . '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
		if ( function_exists( 'apply_filters' ) ) {
			$url = (string) apply_filters( 'wpmu_dashboard_workspace_url', $url );
		}
		return $url;
	}

	/**
	 * @return array{matched_edition: string, matched_label: string, suite_active: array<int, string>}
	 */
	public function detect_suite_edition(): array {
		$eco    = $this->suite->detect_ecosystem();
		$active = array();
		foreach ( array( 'wpmultisite-core', 'wp-domain-mapping', 'wpmultisite-provision', 'wpmultisite-sync', 'wpmultisite-commerce', 'wpmultisite-directory' ) as $slug ) {
			if ( ! empty( $eco[ $slug ] ) ) {
				$active[] = $slug;
			}
		}
		if ( ! empty( $eco['wpmultisite-commerce'] ) ) {
			return array( 'matched_edition' => 'commerce', 'matched_label' => __( '电商与零售版', 'wp-multisite-dashboard' ), 'suite_active' => $active );
		}
		if ( ! empty( $eco['wpmultisite-provision'] ) && ( ! empty( $eco['wpmultisite-sync'] ) || ! empty( $eco['wp-domain-mapping'] ) || ! empty( $eco['wpmultisite-directory'] ) ) ) {
			return array( 'matched_edition' => 'multicity', 'matched_label' => __( '多城市分站版', 'wp-multisite-dashboard' ), 'suite_active' => $active );
		}
		if ( ! empty( $eco['wpmultisite-core'] ) && ( ! empty( $eco['wpmultisite-sync'] ) || ! empty( $eco['wp-domain-mapping'] ) ) ) {
			return array( 'matched_edition' => 'enterprise', 'matched_label' => __( '企业站群版', 'wp-multisite-dashboard' ), 'suite_active' => $active ); // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
		}
		return array( 'matched_edition' => '', 'matched_label' => '', 'suite_active' => $active );
	}

	/**
	 * @return array<int, string>
	 */
	public function get_allowed_commercial_editions(): array {
		$status = $this->get_wxd_account_status();
		if ( ! $status['connected'] ) {
			return array();
		}
		$allowed = self::COMMERCIAL_PRESETS;
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpmu_dashboard_allowed_editions', $allowed, $status );
			if ( is_array( $filtered ) ) {
				$allowed = array();
				foreach ( $filtered as $item ) {
					$slug = strtolower( trim( (string) $item ) );
					if ( in_array( $slug, self::COMMERCIAL_PRESETS, true ) && ! in_array( $slug, $allowed, true ) ) {
						$allowed[] = $slug;
					}
				}
			}
		}
		return $allowed;
	}

	/**
	 * @return array{preset_id: string, reason: string, tier: string}
	 */
	public function recommend_preset(): array {
		$eco        = $this->suite->detect_ecosystem();
		$allowed    = $this->get_allowed_commercial_editions();
		$has_woo    = class_exists( 'WooCommerce', false ) || defined( 'WC_VERSION' ) || ! empty( $eco['wpmultisite-commerce'] );
		$has_ops    = ! empty( $eco['wpmultisite-core'] ) || ! empty( $eco['wpmultisite-sync'] ) || ! empty( $eco['wpmultisite-provision'] ) || ! empty( $eco['wpmultisite-directory'] );
		$site_count = function_exists( 'get_sites' ) ? (int) get_sites( array( 'count' => true ) ) : 0;

		if ( array() !== $allowed ) {
			if ( $has_woo && in_array( 'commerce', $allowed, true ) ) {
				return array( 'preset_id' => 'commerce', 'reason' => __( '检测到电商或 WooCommerce 组件，推荐使用电商与零售版挂件组合。', 'wp-multisite-dashboard' ), 'tier' => 'weixiaoduo' );
			}
			if ( $site_count >= 12 && in_array( 'multicity', $allowed, true ) ) {
				return array( 'preset_id' => 'multicity', 'reason' => __( '当前网络站点规模较大，推荐使用多城市与区域分站版布局。', 'wp-multisite-dashboard' ), 'tier' => 'weixiaoduo' );
			}
			if ( in_array( 'enterprise', $allowed, true ) ) {
				return array( 'preset_id' => 'enterprise', 'reason' => __( '已连接薇晓朵账号，推荐使用企业站群版工作台组合。', 'wp-multisite-dashboard' ), 'tier' => 'weixiaoduo' ); // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
			}
		}
		if ( $has_ops ) {
			return array( 'preset_id' => 'ops', 'reason' => __( '检测到文派多站点套件组件，推荐使用运维增强版视图。', 'wp-multisite-dashboard' ), 'tier' => 'wenpai' );
		}
		return array( 'preset_id' => 'standard', 'reason' => __( '默认轻量组合，兼顾全网概览与极简管理体验。', 'wp-multisite-dashboard' ), 'tier' => 'wenpai' );
	}

	/**
	 * Resolves effective brand identity, respecting WPCY `wenpai_plugin_display` as primary SSOT.
	 *
	 * @return array{whitelabel_active: bool, brand_name: string, logo_url: string, accent_color: string, footer_text: string, hide_vendor_links: bool}
	 */
	public function get_brand_identity(): array {
		$gate      = $this->suite->get_whitelabel_gate();
		$wpcy_open = ! empty( $gate['unlocked'] );
		$display   = array(
			'brand'      => __( '文派多站点', 'wp-multisite-dashboard' ),
			'whitelabel' => false,
			'hide_links' => false,
			'logo_url'   => '',
		);
		if ( $wpcy_open && function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wenpai_plugin_display', $display, SuiteIntegration::SLUG ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite white-label contract.
			if ( is_array( $filtered ) ) {
				$display = array_merge( $display, $filtered );
			}
		}

		$wl     = Options::get( 'whitelabel', array() );
		$wl     = is_array( $wl ) ? $wl : array();
		$active = ! empty( $gate['effective_enabled'] ) || ( $wpcy_open && ( ! empty( $display['whitelabel'] ) || ! empty( $display['hide_links'] ) ) );

		if ( $active ) {
			$custom_name = isset( $wl['brand_name'] ) && is_string( $wl['brand_name'] ) ? trim( $wl['brand_name'] ) : '';
			$disp_brand  = isset( $display['brand'] ) && is_string( $display['brand'] ) ? trim( $display['brand'] ) : '';
			$site_name   = function_exists( 'get_network' ) && is_object( get_network() ) && ! empty( get_network()->site_name )
				? (string) get_network()->site_name
				: __( '多站点管理中心', 'wp-multisite-dashboard' );
			$brand_name  = '' !== $custom_name ? $custom_name : ( '' !== $disp_brand && '文派多站点' !== $disp_brand ? $disp_brand : $site_name );

			return array(
				'whitelabel_active' => true,
				'brand_name'        => $brand_name,
				'logo_url'          => ! empty( $wl['logo_url'] ) ? (string) $wl['logo_url'] : (string) ( $display['logo_url'] ?? '' ),
				'accent_color'      => isset( $wl['accent_color'] ) && is_string( $wl['accent_color'] ) ? $wl['accent_color'] : '',
				'footer_text'       => isset( $wl['footer_text'] ) && is_string( $wl['footer_text'] ) ? $wl['footer_text'] : '',
				'hide_vendor_links' => true,
			);
		}

		$terminology = new BrandTerminology( $this );
		$ctx         = $terminology->get_context();

		return array(
			'whitelabel_active' => false,
			'edition'           => (string) ( $ctx['edition'] ?? 'open_source' ),
			'commercial'        => ! empty( $ctx['commercial'] ),
			'brand_name'        => (string) ( $ctx['brand_name'] ?? __( '文派多站点', 'wp-multisite-dashboard' ) ),
			'suite_term'        => (string) ( $ctx['suite_term'] ?? __( '多站点', 'wp-multisite-dashboard' ) ),
			'commerce_term'     => (string) ( $ctx['commerce_term'] ?? __( '多店铺', 'wp-multisite-dashboard' ) ),
			'logo_url'          => '',
			'accent_color'      => '',
			'footer_text'       => '',
			'hide_vendor_links' => false,
		);
	}

	/**
	 * @return mixed
	 */
	private static function read_network_or_site_option( string $key ) {
		if ( function_exists( 'get_site_option' ) ) {
			$net = get_site_option( $key, null );
			if ( null !== $net && false !== $net && array() !== $net ) {
				return $net;
			}
		}
		return function_exists( 'get_option' ) ? get_option( $key, array() ) : array();
	}

	private static function extract_label( array $data ): string {
		foreach ( array( 'email', 'account_email', 'display_name' ) as $k ) {
			if ( ! empty( $data[ $k ] ) && is_string( $data[ $k ] ) ) {
				return trim( $data[ $k ] );
			}
		}
		return 'Weixiaoduo.com';
	}
}
