<?php
/**
 * Weixiaoduo account gate (Scheme 1) and white-label brand identity resolver.
 *
 * Default installation is pure open-source 文派多站点 (`standard` / `ops` presets).
 * Commercial 薇晓朵站群 presets (`enterprise` / `commerce` / `multicity`) unlock
 * ONLY when connected to a weixiaoduo.com account. Once connected, users may select
 * any commercial preset with automatic recommendations based on active plugins, and
 * `wpmu_dashboard_allowed_editions` filter is reserved for future strict edition gating.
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
 * Evaluates commercial preset unlock state, auto-recommendations, and white-label identity.
 */
final class AccountGate {

	public const COMMERCIAL_PRESETS = array( 'enterprise', 'commerce', 'multicity' );
	public const ACCOUNT_URL        = 'https://www.weixiaoduo.com/account';

	private SuiteIntegration $suite;

	/**
	 * Constructor.
	 *
	 * @param SuiteIntegration $suite Ecosystem coordinator.
	 */
	public function __construct( SuiteIntegration $suite ) {
		$this->suite = $suite;
	}

	/**
	 * Resolves weixiaoduo.com account connection status without blocking HTTP calls.
	 *
	 * @return array{connected: bool, account_label: string, source: string, connect_url: string}
	 */
	public function get_wxd_account_status(): array {
		$connected     = false;
		$account_label = '';
		$source        = 'none';

		if ( defined( 'WXD_ACCOUNT_CONNECTED' ) && constant( 'WXD_ACCOUNT_CONNECTED' ) ) {
			$connected     = true;
			$source        = 'constant';
			$account_label = defined( 'WXD_ACCOUNT_EMAIL' ) ? (string) constant( 'WXD_ACCOUNT_EMAIL' ) : 'weixiaoduo.com';
		}

		if ( ! $connected && function_exists( 'get_site_option' ) ) {
			$binding = get_site_option( 'weixiaoduo_account_binding', array() );
			if ( is_array( $binding ) && ! empty( $binding['connected'] ) ) {
				$connected     = true;
				$source        = 'weixiaoduo_binding';
				$account_label = isset( $binding['email'] ) && is_string( $binding['email'] ) ? trim( $binding['email'] ) : 'weixiaoduo.com';
			}
		}

		if ( ! $connected && function_exists( 'apply_filters' ) ) {
			$passport = apply_filters( 'wenpai_site_binding', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite-wide site binding contract.
			if ( is_array( $passport ) && ! empty( $passport['weixiaoduo_connected'] ) ) {
				$connected     = true;
				$source        = 'wenpai_passport';
				$account_label = isset( $passport['email'] ) && is_string( $passport['email'] ) ? trim( $passport['email'] ) : 'weixiaoduo.com';
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = (bool) apply_filters( 'wpmu_dashboard_is_wxd_connected', $connected );
			if ( $filtered !== $connected ) {
				$connected = $filtered;
				if ( $connected && 'none' === $source ) {
					$source        = 'filter';
					$account_label = 'weixiaoduo.com';
				}
			}
		}

		return array(
			'connected'     => $connected,
			'account_label' => $connected ? ( '' !== $account_label ? $account_label : 'weixiaoduo.com' ) : '',
			'source'        => $source,
			'connect_url'   => self::ACCOUNT_URL,
		);
	}

	/**
	 * Returns commercial preset slugs allowed for the current network (Scheme 1).
	 *
	 * Disconnected networks always receive an empty list. Connected networks receive all
	 * commercial presets by default, filterable via `wpmu_dashboard_allowed_editions`.
	 *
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
	 * Suggests the best-fitting preset based on active plugins and account status.
	 *
	 * @return array{preset_id: string, reason: string, tier: string}
	 */
	public function recommend_preset(): array {
		$eco        = $this->suite->detect_ecosystem();
		$allowed    = $this->get_allowed_commercial_editions();
		$has_woo    = class_exists( 'WooCommerce', false ) || defined( 'WC_VERSION' ) || ! empty( $eco['wpmultisite-commerce'] );
		$has_ops    = ! empty( $eco['wpmultisite-core'] ) || ! empty( $eco['wpmultisite-sync'] ) || ! empty( $eco['wpmultisite-provision'] );
		$site_count = function_exists( 'get_sites' ) ? (int) get_sites( array( 'count' => true ) ) : 0;

		if ( array() !== $allowed ) {
			if ( $has_woo && in_array( 'commerce', $allowed, true ) ) {
				return array(
					'preset_id' => 'commerce',
					'reason'    => __( '检测到电商或 WooCommerce 组件，推荐使用电商与零售版挂件组合。', 'wp-multisite-dashboard' ),
					'tier'      => 'weixiaoduo',
				);
			}
			if ( $site_count >= 12 && in_array( 'multicity', $allowed, true ) ) {
				return array(
					'preset_id' => 'multicity',
					'reason'    => __( '当前网络站点规模较大，推荐使用多城市与区域分站版布局。', 'wp-multisite-dashboard' ),
					'tier'      => 'weixiaoduo',
				);
			}
			if ( in_array( 'enterprise', $allowed, true ) ) {
				return array(
					'preset_id' => 'enterprise',
					'reason'    => __( '已连接 weixiaoduo.com 账号，推荐使用企业站群版工作台组合。', 'wp-multisite-dashboard' ),
					'tier'      => 'weixiaoduo',
				);
			}
		}

		if ( $has_ops ) {
			return array(
				'preset_id' => 'ops',
				'reason'    => __( '检测到文派多站点套件组件，推荐使用运维增强版视图。', 'wp-multisite-dashboard' ),
				'tier'      => 'wenpai',
			);
		}

		return array(
			'preset_id' => 'standard',
			'reason'    => __( '默认轻量组合，兼顾全网概览与极简管理体验。', 'wp-multisite-dashboard' ),
			'tier'      => 'wenpai',
		);
	}

	/**
	 * Resolves effective brand identity with strict white-label zero-leak guarantee.
	 *
	 * @return array{
	 *     whitelabel_active: bool,
	 *     brand_name: string,
	 *     logo_url: string,
	 *     accent_color: string,
	 *     footer_text: string,
	 *     hide_vendor_links: bool
	 * }
	 */
	public function get_brand_identity(): array {
		$gate   = $this->suite->get_whitelabel_gate();
		$active = ! empty( $gate['effective_enabled'] );
		$wl     = Options::get( 'whitelabel', array() );
		$wl     = is_array( $wl ) ? $wl : array();

		if ( $active ) {
			$custom_name = isset( $wl['brand_name'] ) && is_string( $wl['brand_name'] ) ? trim( $wl['brand_name'] ) : '';
			$site_name   = function_exists( 'get_network' ) && is_object( get_network() ) && ! empty( get_network()->site_name )
				? (string) get_network()->site_name
				: __( '多站点管理中心', 'wp-multisite-dashboard' );

			return array(
				'whitelabel_active' => true,
				'brand_name'        => '' !== $custom_name ? $custom_name : $site_name,
				'logo_url'          => isset( $wl['logo_url'] ) && is_string( $wl['logo_url'] ) ? $wl['logo_url'] : '',
				'accent_color'      => isset( $wl['accent_color'] ) && is_string( $wl['accent_color'] ) ? $wl['accent_color'] : '',
				'footer_text'       => isset( $wl['footer_text'] ) && is_string( $wl['footer_text'] ) ? $wl['footer_text'] : '',
				'hide_vendor_links' => true,
			);
		}

		return array(
			'whitelabel_active' => false,
			'brand_name'        => __( '文派多站点', 'wp-multisite-dashboard' ),
			'logo_url'          => '',
			'accent_color'      => '',
			'footer_text'       => '',
			'hide_vendor_links' => false,
		);
	}
}
