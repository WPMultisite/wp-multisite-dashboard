<?php
/**
 * Network Settings Console rendered inside `.wenpai-app` (`Wenpai_Admin_Shell`).
 *
 * Uses authentic Wenpai_Admin_UI v0.18.0 components across 6 focused tabs:
 * `overview`, `widgets`, `workspace`, `services`, `plugins`, `tools`, plus `help`.
 * Includes in-place companion plugin activation, EcoServiceGuard AJAX handlers,
 * and confirmed settings reset.
 *
 * @package WPMU_Dashboard\Admin
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Admin;

use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Data\DataProviderInterface;
use WPMU_Dashboard\Data\SnapshotRunner;
use WPMU_Dashboard\Ecosystem\AccountGate;
use WPMU_Dashboard\Ecosystem\EcosystemServices;
use WPMU_Dashboard\Ecosystem\SuiteIntegration;
use WPMU_Dashboard\Security\SettingsExportImport;
use WPMU_Dashboard\Skin\BypassGuard;
use WPMU_Dashboard\Widgets\WidgetRegistry;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Coordinates the `.wenpai-app` network settings page, POST/AJAX handlers, and help page.
 */
final class SettingsPage {

	public const PAGE_SLUG          = 'wpmud-settings';
	public const NONCE_ACTION       = 'wpmud_save_settings';
	public const ACTIVATE_NONCE     = 'wpmud_activate_companion';
	public const INSTALL_NONCE      = 'wpmud_install_companion';
	public const RESET_NONCE        = 'wpmud_reset_settings';
	public const ECOSVC_NONCE       = 'wpmud_ecosvc';
	public const RELEVANT_PLUGINS   = array( 'wp-china-yes', 'wpmind', 'wpbee', 'wpcaptcha', 'feimail-smtp' );

	private SuiteIntegration $suite;
	private AccountGate $account_gate;
	private WidgetRegistry $registry;
	private DataProviderInterface $provider;
	private SnapshotRunner $runner;
	private BypassGuard $bypass_guard;
	private SettingsExportImport $export_import;
	private SettingsTabs $tabs;
	private string $hook_suffix = '';

	public function __construct(
		SuiteIntegration $suite,
		AccountGate $account_gate,
		WidgetRegistry $registry,
		DataProviderInterface $provider,
		SnapshotRunner $runner,
		BypassGuard $bypass_guard,
		SettingsExportImport $export_import
	) {
		$this->suite         = $suite;
		$this->account_gate  = $account_gate;
		$this->registry      = $registry;
		$this->provider      = $provider;
		$this->runner        = $runner;
		$this->bypass_guard  = $bypass_guard;
		$this->export_import = $export_import;
		$this->tabs          = new SettingsTabs( $suite, $account_gate, $registry, $provider, $bypass_guard, $export_import );
	}

	public function register_hooks(): void {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}
		add_action( 'network_admin_menu', array( $this, 'register_menu' ), 9 );
		SuiteMenuCollector::register_hooks();
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_wpmud_save_settings', array( $this, 'handle_form_save' ) );
		add_action( 'admin_post_wpmud_refresh_snapshot', array( $this, 'handle_manual_refresh' ) );
		add_action( 'admin_post_wpmud_activate_companion', array( $this, 'handle_activate_companion' ) );
		add_action( 'admin_post_wpmud_install_companion', array( '\\WPMU_Dashboard\\Ecosystem\\WenPaiInstallTab', 'handle_post_install' ) );
		add_action( 'admin_post_wpmud_reset_settings', array( $this, 'handle_reset_settings' ) );
		add_action( 'admin_post_wpmud_connect_wxd', array( $this, 'handle_connect_wxd' ) );
		add_action( 'admin_post_wpmud_connect_wxd_callback', array( $this, 'handle_connect_wxd_callback' ) );
		add_action( 'admin_post_wpmud_disconnect_wxd', array( $this, 'handle_disconnect_wxd' ) );
		add_action( 'wp_ajax_wpmud_ecosvc_toggle', array( $this, 'handle_ajax_ecosvc_toggle' ) );
		$this->register_plugin_links();
	}

	public static function network_url( array $args = array() ): string {
		return SuiteMenuCollector::network_page_url( self::PAGE_SLUG, $args );
	}

	public function register_menu(): void {
		$this->hook_suffix = SuiteMenuCollector::register_hub_menu( $this->account_gate->get_brand_identity(), array( $this, 'render_page' ) );
	}

	public function enqueue_assets( string $hook ): void {
		$is_own = ( '' !== $this->hook_suffix && $hook === $this->hook_suffix )
			|| ( isset( $_GET['page'] ) && self::PAGE_SLUG === sanitize_key( (string) wp_unslash( $_GET['page'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Screen routing check.

		if ( ! $is_own || ! defined( 'WP_MSD_PLUGIN_URL' ) || ! defined( 'WP_MSD_VERSION' ) ) { return; }
		$deps = array();
		if ( class_exists( '\\Wenpai_Admin_Loader', false ) ) {
			\Wenpai_Admin_Loader::enqueue( array( 'body' => 'wpmud-admin', 'full' => true ) );
			$deps[] = \Wenpai_Admin_Loader::STYLE_HANDLE;
		}
		wp_enqueue_style( 'wpmud-settings-page', WP_MSD_PLUGIN_URL . 'assets/css/settings-page.css', $deps, WP_MSD_VERSION );
		wp_enqueue_script( 'wpmud-settings', WP_MSD_PLUGIN_URL . 'assets/js/settings.js', array(), WP_MSD_VERSION, true );
		wp_localize_script( 'wpmud-settings', 'wpmudSettingsConfig', array(
			'restUrl'       => function_exists( 'rest_url' ) ? esc_url_raw( rest_url( 'wpmud/v1' ) ) : '',
			'nonce'         => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '',
			'activePreset'  => $this->registry->get_active_preset_id(),
			'presets'       => $this->registry->get_presets(),
			'accountStatus' => $this->account_gate->get_wxd_account_status(),
			'i18n'          => array( 'lockedAlert' => __( '薇晓朵站群预设需先连接薇晓朵账号后才可启用。', 'wp-multisite-dashboard' ) ),
		) );
	}

	public function handle_form_save(): void {
		$this->assert_super_admin_or_die( 'manage_network_options' );
		if ( function_exists( 'check_admin_referer' ) ) { check_admin_referer( self::NONCE_ACTION ); }
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified above.
		$tab   = isset( $_POST['wpmud_tab'] ) ? sanitize_key( (string) wp_unslash( $_POST['wpmud_tab'] ) ) : 'overview';
		$patch = SettingsToolsTabs::extract_tab_patch( $tab, $_POST );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( isset( $patch['active_preset'] ) ) {
			$check = $this->registry->can_select_preset( (string) $patch['active_preset'] );
			if ( ! $check['allowed'] ) { unset( $patch['active_preset'] ); }
		}
		Options::update( $patch, true );
		$this->redirect_tab( $tab, array( 'updated' => '1' ) );
	}

	public function handle_manual_refresh(): void {
		$this->assert_super_admin_or_die( 'manage_network' );
		if ( function_exists( 'check_admin_referer' ) ) { check_admin_referer( 'wpmud_refresh_snapshot' ); }
		\WPMU_Dashboard\Data\CoreBridgeProvider::flush_cache();
		$this->runner->schedule_refresh();
		$this->runner->run_batch();
		$this->redirect_tab( 'tools', array( 'refreshed' => '1' ) );
	}

	/**
	 * Direct 1-click network activation of an already-installed synergistic companion plugin.
	 */
	public function handle_activate_companion(): void {
		$this->assert_super_admin_or_die( 'manage_network_plugins' );
		if ( function_exists( 'check_admin_referer' ) ) {
			check_admin_referer( self::ACTIVATE_NONCE );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified above.
		$slug   = isset( $_POST['companion_slug'] ) ? sanitize_key( (string) wp_unslash( $_POST['companion_slug'] ) ) : '';
		$ret    = isset( $_POST['return_tab'] ) ? sanitize_key( (string) wp_unslash( $_POST['return_tab'] ) ) : 'plugins';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$ret    = in_array( $ret, array( 'dashboard', 'overview', 'services', 'plugins' ), true ) ? $ret : 'plugins';
		$list   = EcosystemServices::companion_plugins();
		$target = $list[ $slug ] ?? null;

		$err = false;
		if ( null === $target || 'installed' !== $target['status'] ) {
			$err = true;
		} else {
			if ( ! function_exists( 'activate_plugin' ) && defined( 'ABSPATH' ) ) { require_once ABSPATH . 'wp-admin/includes/plugin.php'; }
			if ( function_exists( 'activate_plugin' ) && is_wp_error( activate_plugin( (string) $target['file'], '', true ) ) ) {
				$err = true;
			}
		}
		if ( 'dashboard' === $ret && function_exists( 'wp_safe_redirect' ) && function_exists( 'network_admin_url' ) ) {
			$q = $err ? array( 'wpmud_activate_err' => '1' ) : array( 'wpmud_activated' => $slug );
			wp_safe_redirect( add_query_arg( $q, network_admin_url( 'index.php' ) ) );
			exit;
		}
		$this->redirect_tab( $ret, $err ? array( 'activate_err' => '1' ) : array( 'activated' => $slug ) );
	}

	public function handle_reset_settings(): void {
		$this->assert_super_admin_or_die( 'manage_network_options' );
		if ( function_exists( 'check_admin_referer' ) ) { check_admin_referer( self::RESET_NONCE ); }
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
		if ( empty( $_POST['wenpai_confirm'] ) ) { $this->redirect_tab( 'tools', array( 'reset_err' => '1' ) ); }
		Options::update( Options::defaults(), false );
		$this->redirect_tab( 'tools', array( 'reset' => '1' ) );
	}

	public function handle_connect_wxd(): void {
		$this->assert_super_admin_or_die( 'manage_network_options' );
		if ( function_exists( 'check_admin_referer' ) ) { check_admin_referer( WeixiaoduoAuthSection::NONCE_ACTION ); }
		$authorize_url = AccountGate::build_connect_authorize_url();
		if ( '' === $authorize_url ) {
			$this->redirect_tab( 'widgets', array( 'wxd_err' => '1' ) );
		}
		if ( function_exists( 'wp_redirect' ) ) {
			wp_redirect( esc_url_raw( $authorize_url ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Intentional PKCE S256 redirect to account.weixiaoduo.com.
			exit;
		}
	}

	public function handle_connect_wxd_callback(): void {
		$this->assert_super_admin_or_die( 'manage_network_options' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- OAuth/PKCE callback verified via single-use state transient in AccountGate.
		$res = AccountGate::complete_connect_callback( $_GET );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$flag = ! empty( $res['ok'] ) ? array( 'wxd_connected' => '1' ) : array( 'wxd_err' => (string) ( $res['code'] ?? '1' ) );
		$this->redirect_tab( 'widgets', $flag );
	}

	public function handle_disconnect_wxd(): void {
		$this->assert_super_admin_or_die( 'manage_network_options' );
		if ( function_exists( 'check_admin_referer' ) ) { check_admin_referer( WeixiaoduoAuthSection::NONCE_ACTION ); }
		AccountGate::disconnect_binding();
		$this->redirect_tab( 'widgets', array( 'wxd_disconnected' => '1' ) );
	}

	public function handle_ajax_ecosvc_toggle(): void {
		if ( ! $this->can_manage_ajax() || ! check_ajax_referer( self::ECOSVC_NONCE, '_wpnonce', false ) ) {
			wp_send_json_error( array( 'message' => __( '权限校验未通过。', 'wp-multisite-dashboard' ) ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified via check_ajax_referer above.
		$sid     = isset( $_POST['service_id'] ) ? sanitize_key( (string) wp_unslash( $_POST['service_id'] ) ) : '';
		$enabled = ! empty( $_POST['enabled'] ) && '0' !== (string) $_POST['enabled'];
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$res = EcosystemServices::set_service_enabled( $sid, $enabled );
		if ( is_wp_error( $res ) ) { wp_send_json_error( array( 'message' => $res->get_error_message() ), 400 ); }
		wp_send_json_success( array(
			'service_id' => $sid, 'enabled' => ! empty( $res['enabled'] ),
			'cascaded_disabled' => is_array( $res['cascaded_disabled'] ?? null ) ? $res['cascaded_disabled'] : array(),
			'message' => __( '服务状态已更新。', 'wp-multisite-dashboard' ),
		) );
	}

	public function extract_tab_patch( string $tab, array $post ): array {
		return SettingsToolsTabs::extract_tab_patch( $tab, $post );
	}

	public function render_page(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only routing & flash flags.
		$raw_tab   = isset( $_GET['tab'] ) ? sanitize_key( (string) wp_unslash( $_GET['tab'] ) ) : 'overview';
		$activated = isset( $_GET['activated'] ) ? sanitize_key( (string) wp_unslash( $_GET['activated'] ) ) : '';
		$installed = isset( $_GET['installed'] ) ? sanitize_key( (string) wp_unslash( $_GET['installed'] ) ) : '';
		$flags     = array(
			'updated'          => ! empty( $_GET['updated'] ),
			'refreshed'        => ! empty( $_GET['refreshed'] ),
			'imported'         => ! empty( $_GET['imported'] ),
			'reset'            => ! empty( $_GET['reset'] ),
			'activate_err'     => ! empty( $_GET['activate_err'] ),
			'install_err'      => ! empty( $_GET['install_err'] ),
			'installed_slug'   => $installed,
			'wxd_connected'    => ! empty( $_GET['wxd_connected'] ),
			'wxd_disconnected' => ! empty( $_GET['wxd_disconnected'] ),
			'wxd_err'          => ! empty( $_GET['wxd_err'] ),
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$aliases = array( 'appearance' => 'overview', 'ecosystem' => 'services' );
		$tab     = $aliases[ $raw_tab ] ?? $raw_tab;
		if ( ! in_array( $tab, array( 'overview', 'widgets', 'workspace', 'services', 'plugins', 'tools', 'help' ), true ) ) {
			$tab = 'overview';
		}

		$brand    = $this->account_gate->get_brand_identity();
		$base_url = self::network_url();
		$hide_wl  = ! empty( $brand['hide_vendor_links'] );

		$kit_ico    = static fn( string $name ): string => class_exists( '\\Wenpai_Admin_Icons', false ) ? (string) \Wenpai_Admin_Icons::svg( $name ) : '';
		$shell_tabs = array(
			array( 'id' => 'overview', 'label' => __( '概览', 'wp-multisite-dashboard' ), 'url' => $base_url . '&tab=overview', 'icon_html' => $kit_ico( 'overview' ) ),
			array( 'id' => 'widgets', 'label' => __( '挂件拼装', 'wp-multisite-dashboard' ), 'url' => $base_url . '&tab=widgets', 'icon_html' => $kit_ico( 'layout' ) ),
			array( 'id' => 'workspace', 'label' => __( '客户工作台', 'wp-multisite-dashboard' ), 'url' => $base_url . '&tab=workspace', 'icon_html' => $kit_ico( 'user' ) ),
			array( 'id' => 'services', 'label' => __( '生态服务', 'wp-multisite-dashboard' ), 'url' => $base_url . '&tab=services', 'icon_html' => $kit_ico( 'cloud' ) ),
			array( 'id' => 'plugins', 'label' => __( '扩展插件', 'wp-multisite-dashboard' ), 'url' => $base_url . '&tab=plugins', 'icon_html' => $kit_ico( 'plug' ) ),
			array( 'id' => 'tools', 'label' => __( '工具', 'wp-multisite-dashboard' ), 'url' => $base_url . '&tab=tools', 'icon_html' => $kit_ico( 'tools' ) ),
		);

		$ver        = defined( 'WP_MSD_VERSION' ) ? (string) WP_MSD_VERSION : '2.0.0';
		$mark_svg   = \WPMU_Dashboard\Icons\GutenbergIcons::brand_mark_svg( 18 );
		$shell_args = array(
			'slug'           => SuiteIntegration::SLUG,
			'name'           => $brand['brand_name'],
			'mark_html'      => $mark_svg,
			'current'        => 'help' === $tab ? '' : $tab,
			'tabs'           => $shell_tabs,
			'help_url'       => $base_url . '&tab=help',
			'help_label'     => __( '帮助', 'wp-multisite-dashboard' ),
			'help_icon_html' => $kit_ico( 'help' ),
			'whitelabel'     => $hide_wl,
			'version'        => $hide_wl ? $ver : 'WP Multisite Dashboard ' . $ver,
			'row_icon_style' => 'bare',
		);
		if ( ! $hide_wl ) {
			$shell_args['doc_url']   = 'https://wpcy.com/document';
			$shell_args['doc_label'] = __( '使用文档', 'wp-multisite-dashboard' );
		}

		if ( class_exists( '\\Wenpai_Admin_Shell', false ) ) {
			\Wenpai_Admin_Shell::open( $shell_args );
		} else {
			echo '<div class="wenpai-app"><main class="wenpai-main wenpai-wrap">';
		}

		$this->render_flash_notices( $flags, $activated );

		if ( 'help' === $tab ) {
			$this->render_help_tab( $brand );
		} else {
			$this->tabs->render_tab( $tab, $base_url );
		}

		if ( class_exists( '\\Wenpai_Admin_Shell', false ) ) {
			\Wenpai_Admin_Shell::close( $shell_args );
		} else {
			echo '</main></div>';
		}
	}

	private function render_flash_notices( array $flags, string $activated ): void {
		if ( ! class_exists( '\\Wenpai_Admin_UI', false ) ) { return; }
		$map = array(
			'updated'          => array( 'ok', true, __( '设置已保存。', 'wp-multisite-dashboard' ) ),
			'refreshed'        => array( 'ok', true, __( '已完成新一轮多站点快照刷新。', 'wp-multisite-dashboard' ) ),
			'imported'         => array( 'ok', true, __( '备份配置已校验并导入生效。', 'wp-multisite-dashboard' ) ),
			'reset'            => array( 'ok', true, __( '已恢复默认设置。', 'wp-multisite-dashboard' ) ),
			'install_err'      => array( 'bad', false, __( '插件安装未成功，可在「插件 → 安装插件 → 文派」查看或重试。', 'wp-multisite-dashboard' ) ),
			'activate_err'     => array( 'bad', false, __( '插件启用未成功，请检查插件文件权限或依赖状态。', 'wp-multisite-dashboard' ) ),
			'wxd_connected'    => array( 'ok', true, __( '已通过薇晓朵账户中心完成授权连接，薇晓朵站群预设已解锁。', 'wp-multisite-dashboard' ) ),
			'wxd_disconnected' => array( 'ok', true, __( '已断开薇晓朵授权连接。', 'wp-multisite-dashboard' ) ),
			'wxd_err'          => array( 'bad', false, __( '薇晓朵授权连接未完成，请重试或检查站点与 account.weixiaoduo.com 的连通状态。', 'wp-multisite-dashboard' ) ),
		);
		foreach ( $map as $k => $cfg ) {
			if ( ! empty( $flags[ $k ] ) ) { \Wenpai_Admin_UI::notice( array( 'level' => $cfg[0], 'fade' => $cfg[1], 'text' => $cfg[2] ) ); return; }
		}
		$slug = '' !== $activated ? $activated : (string) ( $flags['installed_slug'] ?? '' );
		if ( '' !== $slug ) {
			$name = ( EcosystemServices::companion_plugins()[ $slug ]['name'] ?? $slug );
			$tpl  = '' !== $activated ? __( '已在全网启用「%s」。', 'wp-multisite-dashboard' ) : __( '已安装「%s」，点击启用即可生效。', 'wp-multisite-dashboard' );
			\Wenpai_Admin_UI::notice( array( 'level' => 'ok', 'fade' => true, 'text' => sprintf( $tpl, $name ) ) );
		}
	}

	private function render_help_tab( array $brand ): void {
		$hide_wl = ! empty( $brand['hide_vendor_links'] );
		if ( class_exists( '\\Wenpai_Admin_UI', false ) && method_exists( '\\Wenpai_Admin_UI', 'help_page' ) ) {
			$faq = array(
				array( 'title' => __( '如何临时退回原生 WordPress 后台外观？', 'wp-multisite-dashboard' ), 'body' => __( '任一用户均可在个人资料页勾选停用现代外观，或在地址栏追加 ?wpmud_skin=off 预览原生样式。', 'wp-multisite-dashboard' ) ),
				array( 'title' => __( '仪表盘卡片可以自由拖拽排布吗？', 'wp-multisite-dashboard' ), 'body' => __( '可以。所有挂件均以原生 WordPress 仪表盘元框挂载，支持拖拽换列、折叠收起，并可在右上角「显示选项」中随时开关。', 'wp-multisite-dashboard' ) ),
			);
			if ( ! $hide_wl ) {
				$faq[] = array( 'title' => __( '为何薇晓朵站群预设显示未解锁？', 'wp-multisite-dashboard' ), 'body' => __( '默认提供文派多站点开源预设与全部挂件自由拼装；连接薇晓朵账号后可解锁薇晓朵站群预设。', 'wp-multisite-dashboard' ) );
			}
			echo '<div class="wenpai-stack wenpai-measure-wide">';
			\Wenpai_Admin_UI::help_page( array(
				'whitelabel'  => $hide_wl,
				'quick_links' => array(
					array( 'title' => __( '多站点快速入门', 'wp-multisite-dashboard' ), 'desc' => __( '了解外观统一、挂件拼装与角色隔离配置', 'wp-multisite-dashboard' ), 'href' => 'https://wpcy.com/document', 'official' => true ),
					array( 'title' => __( '社区与工单支持', 'wp-multisite-dashboard' ), 'desc' => __( '遇到多站点兼容问题时获取协助', 'wp-multisite-dashboard' ), 'href' => 'https://meta.cyberforums.com/c/wenpai-org/2', 'official' => true ),
				),
				'groups'      => array( array( 'title' => __( '常见问题', 'wp-multisite-dashboard' ), 'items' => $faq ) ),
			) );
			if ( method_exists( '\\Wenpai_Admin_UI', 'affiliated_plugins' ) ) {
				\Wenpai_Admin_UI::affiliated_plugins( array( 'title' => __( '核心联动推荐', 'wp-multisite-dashboard' ), 'only' => array( 'wp-china-yes', 'wpmind' ), 'whitelabel' => $hide_wl, 'synergies' => array( 'wp-china-yes' => __( '启用后解锁全网白标品牌定制与统一站点通行证。', 'wp-multisite-dashboard' ), 'wpmind' => __( '启用后解锁网络仪表盘每日巡检智能简报。', 'wp-multisite-dashboard' ) ) ) );
			}
			echo '</div>';
			return;
		}
		echo '<section class="card"><h2 class="card-title">' . esc_html__( '帮助与支持', 'wp-multisite-dashboard' ) . '</h2></section>';
	}

	private function register_plugin_links(): void {
		if ( ! defined( 'WP_MSD_PLUGIN_FILE' ) || ! function_exists( 'plugin_basename' ) ) { return; }
		$settings_url = self::network_url();
		if ( class_exists( '\\Wenpai_Admin_Shell', false ) && method_exists( '\\Wenpai_Admin_Shell', 'register_plugin_links' ) ) {
			\Wenpai_Admin_Shell::register_plugin_links( WP_MSD_PLUGIN_FILE, array( 'slug' => SuiteIntegration::SLUG, 'settings_url' => $settings_url, 'capability' => 'manage_network_options', 'homepage_url' => 'https://wpmultisite.com/plugins/wp-multisite-dashboard', 'docs_url' => 'https://wpcy.com/document' ) );
		}
		if ( function_exists( 'add_filter' ) ) {
			add_filter( 'network_admin_plugin_action_links_' . plugin_basename( WP_MSD_PLUGIN_FILE ), static function ( $links ) use ( $settings_url ) {
				$links = is_array( $links ) ? $links : array();
				if ( function_exists( 'current_user_can' ) && ! current_user_can( 'manage_network_options' ) ) { return $links; }
				array_unshift( $links, '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( '设置', 'wp-multisite-dashboard' ) . '</a>' );
				return $links;
			} );
		}
	}

	private function assert_super_admin_or_die( string $cap ): void {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( $cap ) || ( function_exists( 'is_super_admin' ) && ! is_super_admin() ) ) {
			if ( function_exists( 'wp_die' ) ) { wp_die( esc_html__( '无权执行此网络管理操作。', 'wp-multisite-dashboard' ), '', array( 'response' => 403 ) ); }
		}
	}

	private function can_manage_ajax(): bool {
		return function_exists( 'current_user_can' ) && current_user_can( 'manage_network_options' ) && ( ! function_exists( 'is_super_admin' ) || is_super_admin() );
	}

	private function redirect_tab( string $tab, array $args ): void {
		if ( function_exists( 'wp_safe_redirect' ) ) { wp_safe_redirect( self::network_url( array_merge( array( 'tab' => $tab ), $args ) ) ); exit; }
	}
}
