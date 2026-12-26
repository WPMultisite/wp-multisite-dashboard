<?php
/**
 * Product-scoped WenPai Ecosystem Services governance & WPMultisite suite/ecosystem plugin registry.
 *
 * Strictly follows ARCH-STD-2026-12 v1.2 (#19181 / #19344):
 * - Declares ONLY the 5 external services genuinely related to `wp-multisite-dashboard`,
 *   with zero 3-tier preset buttons and real 4-state WordPress carrier-plugin checks.
 * - Separates the 5 official WPMultisite suite plugins from the 5 genuinely linked
 *   WenPai/partner companion plugins (wp-china-yes, wpmind, wpbee, wpcaptcha, feimail-smtp).
 *
 * @package WPMU_Dashboard\Ecosystem
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Ecosystem;

use WenPai\PluginCore\Ecosystem\EcoServiceGuard;
use WPMU_Dashboard\Core\Options;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Product-accurate service governance bridge and WPMultisite/WenPai companion registry.
 */
final class EcosystemServices {

	public const PRESET_OFFLINE    = 'offline';
	public const PRESET_OPENSOURCE = 'opensource_default';
	public const PRESET_FULL       = 'full_ecosystem';

	/**
	 * Strictly scoped canonical service IDs genuinely related to wp-multisite-dashboard.
	 *
	 * @var string[]
	 */
	public const DECLARED_SERVICES = array(
		'wpbridge_updates',
		'wenpai_license',
		'wpmind_ai_gateway',
		'feimail_transactional',
		'wpcaptcha_protection',
	);

	private static ?EcoServiceGuard $guard_instance = null;

	public static function guard(): ?EcoServiceGuard {
		if ( ! class_exists( '\\WenPai\\PluginCore\\Ecosystem\\EcoServiceGuard' ) ) {
			return null;
		}
		if ( null === self::$guard_instance ) {
			self::$guard_instance = new EcoServiceGuard(
				'wp-multisite-dashboard',
				self::DECLARED_SERVICES,
				array( 'option_key' => 'wpmud_eco_services', 'env_prefix' => 'WPMUD' )
			);
		}
		return self::$guard_instance;
	}

	/**
	 * Product-accurate manifest for the 4 services genuinely scoped to wp-multisite-dashboard.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function manifest(): array {
		return array(
			'wpbridge_updates'      => array(
				'id'             => 'wpbridge_updates',
				'label'          => __( '文派云桥安全更新', 'wp-multisite-dashboard' ), // wenpai-lint-disable-line copy-hard-bans -- Official WPBridge product name
				'icon'           => 'refresh',
				'tier'           => 0,
				'mode'           => 'required',
				'domains'        => array( 'updates.wenpai.net' ),
				'data_boundary'  => __( '仅发送插件标识与已安装版本号，用于校验安全更新包签名。', 'wp-multisite-dashboard' ),
				'disable_impact' => __( '安全更新通道不可停用，保障多站点仪表盘补丁及时获取。', 'wp-multisite-dashboard' ),
				'default_on'     => true,
			),
			'wenpai_license'        => array(
				'id'             => 'wenpai_license',
				'label'          => __( '文派商业授权检测', 'wp-multisite-dashboard' ),
				'icon'           => 'check',
				'tier'           => 0,
				'mode'           => 'required',
				'domains'        => array( 'license.wenpai.net' ),
				'data_boundary'  => __( '仅在连接薇晓朵账号后校验商业授权状态，默认开源态零付费外呼。', 'wp-multisite-dashboard' ),
				'disable_impact' => __( '商业授权基线不可绕过，断网期间自动享有 7 天本地宽限。', 'wp-multisite-dashboard' ),
				'default_on'     => true,
			),
			'wpmind_ai_gateway'     => array(
				'id'             => 'wpmind_ai_gateway',
				'label'          => __( '文派心思 AI 每日简报', 'wp-multisite-dashboard' ),
				'icon'           => 'wpmind',
				'tier'           => 2,
				'mode'           => 'cloud_byo',
				'domains'        => array( 'mind-api.wenpai.net' ),
				'data_boundary'  => __( '仅在配置模型网关并开启简报后，发送不含敏感信息的统计摘要生成巡检建议。', 'wp-multisite-dashboard' ),
				'disable_impact' => __( '停用后暂停生成每日巡检简报，保留历史摘要与模型配置。', 'wp-multisite-dashboard' ),
				'default_on'     => true,
			),
			'feimail_transactional' => array(
				'id'             => 'feimail_transactional',
				'label'          => __( '菲邮事务告警发信', 'wp-multisite-dashboard' ),
				'icon'           => 'inbox',
				'tier'           => 2,
				'mode'           => 'cloud_byo',
				'carrier'        => 'feimail-smtp',
				'domains'        => array( 'api.feimail.com' ),
				'data_boundary'  => __( '经菲邮 SMTP 插件发送多站点异常告警与新站开通通知邮件（使用自配 SMTP 时按所填主机通信）。', 'wp-multisite-dashboard' ),
				'disable_impact' => __( '停用后告警与通知自动回退 WordPress 原生邮件发送。', 'wp-multisite-dashboard' ),
				'default_on'     => true,
			),
			'wpcaptcha_protection'  => array(
				'id'             => 'wpcaptcha_protection',
				'label'          => __( '文派验证人机防护', 'wp-multisite-dashboard' ),
				'icon'           => 'shield-check',
				'tier'           => 2,
				'mode'           => 'cloud_byo',
				'carrier'        => 'wpcaptcha',
				'domains'        => array( 'captcha.wenpai.net', 'captcha.wuyan.org' ),
				'data_boundary'  => __( '经文派验证插件为多站点登录、新站注册与后台关键表单提供人机校验。', 'wp-multisite-dashboard' ),
				'disable_impact' => __( '停用后暂停多站点统一验证码校验，保留既有验证引擎与密钥配置。', 'wp-multisite-dashboard' ),
				'default_on'     => true,
			),
		);
	}

	public static function is_feimail_configured(): bool {
		$ok = false;
		if ( class_exists( '\\FeiMailSmtp\\NetworkConfig', false ) && method_exists( '\\FeiMailSmtp\\NetworkConfig', 'get_constant_overrides' ) ) {
			$c  = \FeiMailSmtp\NetworkConfig::get_constant_overrides();
			$ok = is_array( $c ) && ( ! empty( $c['host'] ) || ! empty( $c['api_key'] ) );
		}
		foreach ( array( 'get_site_option' => 'feimail_smtp_network_options', 'get_option' => 'feimail_smtp_options' ) as $fn => $key ) {
			if ( ! $ok && function_exists( $fn ) ) {
				$raw = $fn( $key, array() );
				$ok  = is_array( $raw ) && ( ! empty( $raw['host'] ) || ! empty( $raw['api_key'] ) );
			}
		}
		return function_exists( 'apply_filters' ) ? (bool) apply_filters( 'wpmud_is_feimail_configured', $ok ) : $ok;
	}

	public static function is_wpcaptcha_configured(): bool {
		$raw = function_exists( 'get_option' ) ? get_option( 'wpcaptcha_settings', array() ) : array();
		$raw = is_array( $raw ) ? $raw : array();
		if ( class_exists( 'WPCaptcha_Multisite_Store', false ) && method_exists( 'WPCaptcha_Multisite_Store', 'resolve_effective_settings' ) ) {
			$res = \WPCaptcha_Multisite_Store::resolve_effective_settings( $raw );
			$raw = is_array( $res ) ? $res : $raw;
		}
		$ok = false;
		foreach ( array( 'wordyeah_site_key', 'turnstile_site_key', 'recaptcha_site_key' ) as $k ) {
			if ( isset( $raw[ $k ] ) && is_string( $raw[ $k ] ) && '' !== trim( $raw[ $k ] ) ) { $ok = true; break; }
		}
		return function_exists( 'apply_filters' ) ? (bool) apply_filters( 'wpmud_is_wpcaptcha_configured', $ok ) : $ok;
	}

	/**
	 * Builds normalized service rows with real 4-state carrier-plugin readiness (core / missing / installed / unconfigured / ready).
	 *
	 * @param SuiteIntegration|null $suite Optional suite detector.
	 * @return array<int, array<string, mixed>>
	 */
	public static function build_panel_services( ?SuiteIntegration $suite = null ): array {
		$suite      = $suite ?: new SuiteIntegration();
		$ai_gate    = $suite->get_ai_brief_gate();
		$eco_plugs  = self::ecosystem_plugins();
		$resolved   = self::resolve_all();
		$forced     = self::is_offline_mode_forced();
		$net_url    = static function ( string $slug ): string {
			return function_exists( 'network_admin_url' ) ? (string) network_admin_url( 'settings.php?page=' . $slug ) : '';
		};
		$carriers   = array(
			'wpmind_ai_gateway'     => array( 'slug' => 'wpmind', 'ready' => ! empty( $ai_gate['gateway_configured'] ), 'settings' => $net_url( 'wpmind-network' ), 'cfg_msg' => __( '需先在文派心思中配置模型网关，或在 WordPress 中配置 AI 连接器后才可开启。', 'wp-multisite-dashboard' ) ),
			'feimail_transactional' => array( 'slug' => 'feimail-smtp', 'ready' => self::is_feimail_configured(), 'settings' => $net_url( 'feimail-smtp-network' ), 'cfg_msg' => __( '需先在菲邮 SMTP 中配置发信通道后才可开启。', 'wp-multisite-dashboard' ) ),
			'wpcaptcha_protection'  => array( 'slug' => 'wpcaptcha', 'ready' => self::is_wpcaptcha_configured(), 'settings' => $net_url( 'wpcaptcha-network' ), 'cfg_msg' => __( '需先在文派验证中配置验证引擎密钥后才可开启。', 'wp-multisite-dashboard' ) ),
		);
		$rows       = array();

		foreach ( self::manifest() as $sid => $def ) {
			$tier          = (int) $def['tier'];
			$enabled       = ! empty( $resolved[ $sid ]['enabled'] );
			$locked        = 0 === $tier || $forced;
			$lock_reason   = 0 === $tier ? __( '核心安全更新与授权底线不可禁用。', 'wp-multisite-dashboard' ) : '';
			$carrier_state = 'core';
			$carrier_slug  = '';
			$carrier_url   = '';
			$settings_url  = '';

			if ( isset( $carriers[ $sid ] ) ) {
				$c            = $carriers[ $sid ];
				$carrier_slug = $c['slug'];
				$plug         = $eco_plugs[ $carrier_slug ] ?? array( 'status' => 'missing', 'url' => '' );
				$carrier_url  = (string) ( $plug['url'] ?? '' );
				$settings_url = $c['settings'];
				if ( $c['ready'] ) {
					$carrier_state = 'ready';
				} elseif ( 'active' === (string) $plug['status'] ) {
					$carrier_state = 'unconfigured';
					$enabled       = false;
					$locked        = true;
					$lock_reason   = $c['cfg_msg'];
				} elseif ( 'installed' === (string) $plug['status'] ) {
					$carrier_state = 'installed';
					$enabled       = false;
					$locked        = true;
					$lock_reason   = sprintf( __( '需先启用「%s」插件并完成配置后才可开启。', 'wp-multisite-dashboard' ), (string) ( $plug['name'] ?? $carrier_slug ) );
				} else {
					$carrier_state = 'missing';
					$enabled       = false;
					$locked        = true;
					$lock_reason   = sprintf( __( '需先安装并启用「%s」插件后才可开启。', 'wp-multisite-dashboard' ), (string) ( $plug['name'] ?? $carrier_slug ) );
				}
			}
			if ( $forced && $tier > 0 ) {
				$enabled     = false;
				$locked      = true;
				$lock_reason = __( '已由站点全局离线配置锁定，当前不发起外部请求。', 'wp-multisite-dashboard' );
			}

			$rows[] = array(
				'id'                  => $sid,
				'label'               => $def['label'],
				'icon'                => (string) ( $def['icon'] ?? 'plug' ),
				'tier'                => $tier,
				'mode'                => $def['mode'],
				'domains'             => $def['domains'],
				'data_boundary'       => $def['data_boundary'],
				'disable_impact'      => $def['disable_impact'],
				'enabled'             => $enabled,
				'locked'              => $locked,
				'lock_reason'         => $lock_reason,
				'carrier_slug'        => $carrier_slug,
				'carrier_state'       => $carrier_state,
				'carrier_url'         => $carrier_url,
				'settings_url'        => $settings_url,
				'can_custom_endpoint' => false,
			);
		}
		return $rows;
	}

	/** @return array<string, array<string, mixed>> */
	public static function resolve_all(): array {
		$guard  = self::guard();
		$saved  = Options::get( 'ecosystem_services', array() );
		$saved  = is_array( $saved ) ? $saved : array();
		$forced = self::is_offline_mode_forced();
		$out    = array();
		foreach ( self::manifest() as $sid => $def ) {
			$tier        = (int) $def['tier'];
			$enabled     = null !== $guard ? $guard->is_service_enabled( $sid ) : ( 0 === $tier ? true : ( $forced ? false : ( array_key_exists( $sid, $saved ) ? (bool) $saved[ $sid ] : (bool) $def['default_on'] ) ) );
			$out[ $sid ] = array_merge( $def, array( 'name' => $def['label'], 'host' => (string) ( $def['domains'][0] ?? '' ), 'data_scope' => $def['data_boundary'], 'disable_note' => $def['disable_impact'], 'enabled' => $enabled, 'locked' => 0 === $tier || $forced ) );
		}
		return $out;
	}

	public static function is_enabled( string $service_id ): bool { $all = self::resolve_all(); return ! empty( $all[ $service_id ]['enabled'] ); }

	public static function is_offline_mode_forced(): bool {
		if ( class_exists( '\\WenPai\\PluginCore\\Ecosystem\\EcoServiceGuard' ) ) { return EcoServiceGuard::is_offline_mode( 'WPMUD' ); }
		if ( defined( 'WENPAI_OFFLINE_MODE' ) && constant( 'WENPAI_OFFLINE_MODE' ) ) { return true; }
		$env = getenv( 'WENPAI_OFFLINE_MODE' );
		return is_string( $env ) && in_array( strtolower( trim( $env ) ), array( '1', 'true', 'yes', 'on' ), true );
	}

	/** @return array<string, mixed>|\WP_Error */
	public static function set_service_enabled( string $service_id, bool $enabled ) {
		$manifest = self::manifest();
		if ( ! isset( $manifest[ $service_id ] ) ) { return new \WP_Error( 'wpmud_unknown_service', __( '未找到指定的生态服务。', 'wp-multisite-dashboard' ), array( 'status' => 400 ) ); }
		$guard = self::guard();
		if ( null !== $guard ) { return $guard->set_service_enabled( $service_id, $enabled ); }
		$tier = (int) ( $manifest[ $service_id ]['tier'] ?? 2 );
		if ( 0 === $tier && ! $enabled ) { return new \WP_Error( 'wpmud_service_locked', __( '核心安全更新与授权底线不可禁用。', 'wp-multisite-dashboard' ), array( 'status' => 403 ) ); }
		if ( $tier > 0 && self::is_offline_mode_forced() && $enabled ) { return new \WP_Error( 'wpmud_offline_locked', __( '当前已开启离线锁定，无法启用外部服务。', 'wp-multisite-dashboard' ), array( 'status' => 403 ) ); }
		$map                = Options::get( 'ecosystem_services', array() );
		$map                = is_array( $map ) ? $map : array();
		$map[ $service_id ] = $enabled;
		Options::update( array( 'ecosystem_services' => $map ) );
		return array( 'service_id' => $service_id, 'enabled' => $enabled, 'cascaded_disabled' => array() );
	}

	/** @return array<string, mixed>|\WP_Error */
	public static function apply_preset( string $preset ) {
		$guard = self::guard();
		if ( null !== $guard ) {
			$res = $guard->apply_preset( $preset );
			if ( ! is_wp_error( $res ) ) { Options::update( array( 'ecosystem_preset' => $preset ) ); }
			return $res;
		}
		$map = self::preset_map( $preset );
		Options::update( array( 'ecosystem_preset' => $preset, 'ecosystem_services' => $map ) );
		return array( 'preset' => $preset, 'states' => $map, 'skipped_locked' => array() );
	}

	/** @return array<string, bool> */
	public static function preset_map( string $preset ): array {
		$map = array();
		foreach ( self::manifest() as $sid => $def ) {
			$map[ $sid ] = 0 === (int) $def['tier'] ? true : ( in_array( $preset, array( self::PRESET_OFFLINE, self::PRESET_OPENSOURCE ), true ) ? false : ! empty( $def['default_on'] ) );
		}
		return $map;
	}

	/** @return array<int, array{service_id: string, host: string, port: int}> */
	public static function get_allowlist( ?SuiteIntegration $suite = null ): array {
		$list = array();
		$seen = array();
		foreach ( self::build_panel_services( $suite ) as $row ) {
			if ( empty( $row['enabled'] ) ) { continue; }
			foreach ( (array) ( $row['domains'] ?? array() ) as $host ) {
				$host = strtolower( trim( (string) $host ) );
				if ( '' === $host || isset( $seen[ $host ] ) ) { continue; }
				$seen[ $host ] = true;
				$list[]        = array( 'service_id' => (string) $row['id'], 'host' => $host, 'port' => 443 );
			}
		}
		return $list;
	}

	public static function format_allowlist_text( ?SuiteIntegration $suite = null ): string {
		$lines = array( '# WenPai Multisite Dashboard Outbound Allowlist' );
		foreach ( self::get_allowlist( $suite ) as $entry ) {
			$lines[] = $entry['host'] . ':' . $entry['port'] . '  # ' . $entry['service_id'];
		}
		return implode( "\n", $lines );
	}

	/**
	 * Official WPMultisite 5-plugin suite (also signals matched Weixiaoduo edition capabilities).
	 *
	 * @return array<string, array{slug: string, name: string, icon: string, file: string, tip: string, url: string, status: string}>
	 */
	public static function multisite_suite_plugins(): array {
		$defs = array(
			'wpmultisite-core'      => array( 'name' => __( '文派多站点核心', 'wp-multisite-dashboard' ), 'icon' => 'wpmultisite', 'file' => 'wpmultisite-core/wpmultisite-core.php', 'const' => 'WPMU_CORE_VERSION', 'tip' => __( '提供全网站点清单、健康巡检、插件权限治理与配置漂移审计。', 'wp-multisite-dashboard' ), 'url' => 'https://wpmultisite.com' ),
			'wp-domain-mapping'     => array( 'name' => __( '文派多站点域名绑定', 'wp-multisite-dashboard' ), 'icon' => 'wpmultisite', 'file' => 'wp-domain-mapping/wp-domain-mapping.php', 'const' => 'WP_DOMAIN_MAPPING_VERSION', 'tip' => __( '为多站点子站绑定独立域名、规范主域与管理双主机访问路由。', 'wp-multisite-dashboard' ), 'url' => 'https://wpmultisite.com/plugins/wp-domain-mapping/' ),
			'wpmultisite-provision' => array( 'name' => __( '文派多站点蓝图', 'wp-multisite-dashboard' ), 'icon' => 'wpmultisite', 'file' => 'wpmultisite-provision/wpmultisite-provision.php', 'const' => 'WPMU_PROVISION_VERSION', 'tip' => __( '支持站点蓝图模板、批量开站与分批站点克隆。', 'wp-multisite-dashboard' ), 'url' => 'https://wpmultisite.com' ),
			'wpmultisite-sync'      => array( 'name' => __( '文派多站点同步', 'wp-multisite-dashboard' ), 'icon' => 'wpmultisite', 'file' => 'wpmultisite-sync/wpmultisite-sync.php', 'const' => 'WPMU_SYNC_VERSION', 'tip' => __( '跨站队列同步设计资产、菜单页脚、配置与角色，支持 30 天快照回滚。', 'wp-multisite-dashboard' ), 'url' => 'https://wpmultisite.com' ),
			'wpmultisite-commerce'  => array( 'name' => __( '文派多站点电商', 'wp-multisite-dashboard' ), 'icon' => 'wpmultisite', 'file' => 'wpmultisite-commerce/wpmultisite-commerce.php', 'const' => 'WPMU_COMMERCE_VERSION', 'tip' => __( '提供 WooCommerce 多店铺订单总账、商品分发与风险巡检。', 'wp-multisite-dashboard' ), 'url' => 'https://wpmultisite.com' ),
			'wpmultisite-directory' => array( 'name' => __( '文派多站点目录', 'wp-multisite-dashboard' ), 'icon' => 'wpmultisite', 'file' => 'wpmultisite-directory/wpmultisite-directory.php', 'const' => 'WPMU_DIRECTORY_VERSION', 'version' => '1.0.0', 'tip' => __( '提供全网公开站点黄页、分站导航、分类筛选与 O(1) 缓存站点目录组件。', 'wp-multisite-dashboard' ), 'url' => 'https://wpmultisite.com/plugins/wpmultisite-directory' ),
		);
		return self::detect_plugin_states( $defs );
	}

	/**
	 * Genuinely linked WenPai ecosystem & partner companion plugins (SSOT boundary: no passive/unrelated plugins).
	 *
	 * @return array<string, array{slug: string, name: string, icon: string, file: string, tip: string, url: string, status: string}>
	 */
	public static function ecosystem_plugins(): array {
		$defs = array(
			'wp-china-yes' => array( 'name' => __( '文派叶子', 'wp-multisite-dashboard' ), 'icon' => 'wpcy', 'file' => 'wp-china-yes/wp-china-yes.php', 'const' => 'CHINA_YES_VERSION', 'tip' => __( '解锁全网品牌白标定制、国内加速镜像与统一站点通行证。', 'wp-multisite-dashboard' ), 'url' => 'https://wpcy.com' ),
			'wpmind'       => array( 'name' => __( '文派心思', 'wp-multisite-dashboard' ), 'icon' => 'wpmind', 'file' => 'wpmind/wpmind.php', 'const' => 'WPMIND_VERSION', 'tip' => __( '配置多模型 AI 网关后，解锁网络仪表盘每日巡检简报。', 'wp-multisite-dashboard' ), 'url' => 'https://wpcy.com/mind' ),
			'wpbee'        => array( 'name' => __( '文派小蜜蜂', 'wp-multisite-dashboard' ), 'icon' => 'server', 'file' => 'wpbee/wpbee.php', 'const' => 'WPBEE_VERSION', 'tip' => __( '多站点集中托管、健康巡检与远程运维配对。', 'wp-multisite-dashboard' ), 'url' => 'https://wpbee.com' ),
			'wpcaptcha'    => array( 'name' => __( '文派验证', 'wp-multisite-dashboard' ), 'icon' => 'shield-check', 'file' => 'wpcaptcha/wpcaptcha.php', 'const' => 'WPCAPTCHA_VERSION', 'tip' => __( '为多站点登录、新站注册与表单提供人机校验防护。', 'wp-multisite-dashboard' ), 'url' => 'https://wpcy.com/captcha' ),
			'feimail-smtp' => array( 'name' => __( '菲邮 SMTP', 'wp-multisite-dashboard' ), 'icon' => 'inbox', 'file' => 'feimail-smtp/feimail-smtp.php', 'const' => 'FEIMAIL_SMTP_VERSION', 'tip' => __( '承接多站点新站开通、管理员通知与异常告警事务发信。', 'wp-multisite-dashboard' ), 'url' => 'https://feimail.com' ),
		);
		return self::detect_plugin_states( $defs );
	}

	/** @return array<string, array{slug: string, name: string, icon: string, file: string, tip: string, url: string, status: string}> */
	public static function companion_plugins(): array {
		return array_merge( self::multisite_suite_plugins(), self::ecosystem_plugins() );
	}

	/**
	 * @param array<string, array<string, string>> $defs Plugin definitions.
	 * @return array<string, array{slug: string, name: string, icon: string, file: string, tip: string, url: string, status: string}>
	 */
	private static function detect_plugin_states( array $defs ): array {
		$net_active  = function_exists( 'get_site_option' ) ? (array) get_site_option( 'active_sitewide_plugins', array() ) : array();
		$site_active = function_exists( 'get_option' ) ? (array) get_option( 'active_plugins', array() ) : array();
		$plugin_dir  = defined( 'WP_PLUGIN_DIR' ) ? rtrim( (string) WP_PLUGIN_DIR, '/\\' ) : '';
		$result      = array();

		foreach ( $defs as $slug => $d ) {
			$file   = $d['file'];
			$active = ( '' !== $d['const'] && defined( $d['const'] ) )
				|| isset( $net_active[ $file ] )
				|| in_array( $file, $site_active, true )
				|| ( function_exists( 'is_plugin_active' ) && is_plugin_active( $file ) )
				|| ( function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( $file ) );
			$status = $active ? 'active' : ( ( '' !== $plugin_dir && is_file( $plugin_dir . '/' . $file ) ) ? 'installed' : 'missing' );

			$result[ $slug ] = array(
				'slug'   => $slug,
				'name'   => $d['name'],
				'icon'   => $d['icon'],
				'file'   => $file,
				'tip'    => $d['tip'],
				'url'     => $d['url'],
				'version' => (string) ( $d['version'] ?? '' ),
				'status'  => $status,
			);
		}
		return $result;
	}
}
