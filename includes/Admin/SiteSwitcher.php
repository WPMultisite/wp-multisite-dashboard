<?php
/**
 * Topbar searchable multi-network/site switcher and WP 7.0 Command Palette bridge.
 *
 * Strictly registers AT MOST ONE top-level Admin Bar node (S6 compliant) and cooperates
 * with SuiteIntegration Takeover & Yield over `wpmultisite-core`.
 *
 * @package WPMU_Dashboard\Admin
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Admin;

use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Ecosystem\AccountGate;
use WPMU_Dashboard\Ecosystem\BrandTerminology;
use WPMU_Dashboard\Ecosystem\EcosystemServices;
use WPMU_Dashboard\Icons\GutenbergIcons;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Renders the single Admin Bar site switcher trigger and searchable popover dialog.
 */
final class SiteSwitcher {

	private AccountGate $account_gate;

	/**
	 * Constructor.
	 *
	 * @param AccountGate $account_gate Brand identity resolver.
	 */
	public function __construct( AccountGate $account_gate ) {
		$this->account_gate = $account_gate;
	}

	/**
	 * Registers Admin Bar, footer dialog, and asset enqueue hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		if ( ! (bool) Options::get( 'switcher_enabled', true ) ) {
			return;
		}
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}
		add_action( 'admin_bar_menu', array( $this, 'register_admin_bar_node' ), 100 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_switcher_assets' ), 25 );
		add_action( 'admin_footer', array( $this, 'render_popover_shell' ) );
	}

	/**
	 * Registers the single top-level Admin Bar node (`wpmud-site-switcher`).
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar Admin bar instance.
	 * @return void
	 */
	public function register_admin_bar_node( $wp_admin_bar ): void {
		if ( ! is_object( $wp_admin_bar ) || ! method_exists( $wp_admin_bar, 'add_node' ) ) {
			return;
		}
		if ( function_exists( 'is_admin' ) && ! is_admin() ) {
			return;
		}
		if ( function_exists( 'is_user_logged_in' ) && ! is_user_logged_in() ) {
			return;
		}

		$brand = $this->account_gate->get_brand_identity();
		$is_wl = ! empty( $brand['whitelabel_active'] ) || ! empty( $brand['hide_vendor_links'] );
		$label = __( '切换站点', 'wp-multisite-dashboard' );
		$icon  = $is_wl ? GutenbergIcons::svg( 'globe', 16, 'wpmud-bar-icon' ) : GutenbergIcons::brand_mark_svg( 16, 'wpmud-bar-icon' );
		$title = '<span class="wpmud-bar-trigger">' . $icon . '<span class="wpmud-bar-label">' . esc_html( $label ) . '</span></span>';

		$wp_admin_bar->add_node(
			array(
				'id'    => 'wpmud-site-switcher',
				'title' => $title,
				'href'  => '#wpmud-switcher',
				'meta'  => array(
					'class' => 'wpmud-bar-node',
					'title' => __( '搜索并切换多站点 (Ctrl/Cmd + K)', 'wp-multisite-dashboard' ),
				),
			)
		);
	}

	/**
	 * Enqueues zero-jQuery switcher script and lightweight embed stylesheet across wp-admin.
	 *
	 * @return void
	 */
	public function enqueue_switcher_assets(): void {
		if ( ! defined( 'WP_MSD_PLUGIN_URL' ) || ! defined( 'WP_MSD_VERSION' ) ) {
			return;
		}
		if ( ! wp_style_is( 'wpmud-switcher', 'enqueued' ) ) {
			if ( class_exists( '\\Wenpai_Admin_Loader', false ) ) {
				\Wenpai_Admin_Loader::enqueue( array( 'full' => false ) );
			}
			wp_enqueue_style(
				'wpmud-switcher',
				WP_MSD_PLUGIN_URL . 'assets/css/switcher.css',
				array(),
				WP_MSD_VERSION
			);
		}
		wp_enqueue_script(
			'wpmud-switcher',
			WP_MSD_PLUGIN_URL . 'assets/js/switcher.js',
			array(),
			WP_MSD_VERSION,
			true
		);
		wp_localize_script(
			'wpmud-switcher',
			'wpmudSwitcherConfig',
			array(
				'restUrl'         => function_exists( 'rest_url' ) ? esc_url_raw( rest_url( 'wpmud/v1' ) ) : '',
				'nonce'           => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '',
				'isSuperAdmin'    => function_exists( 'is_super_admin' ) && is_super_admin(),
				'networkAdminUrl' => function_exists( 'network_admin_url' ) ? esc_url_raw( network_admin_url() ) : '',
				'sitesUrl'        => function_exists( 'network_admin_url' ) ? esc_url_raw( network_admin_url( 'sites.php' ) ) : '',
				'settingsUrl'     => esc_url_raw( SettingsPage::network_url() ),
				'commands'        => $this->get_available_commands(),
				'i18n'            => array(
					'placeholder' => __( '输入站点名称、域名，或输入 > 执行快捷命令...', 'wp-multisite-dashboard' ),
					'empty'       => __( '未找到匹配的站点或命令', 'wp-multisite-dashboard' ),
					'emptyCmd'    => __( '未找到匹配的快捷命令', 'wp-multisite-dashboard' ),
					'loading'     => __( '正在检索站点...', 'wp-multisite-dashboard' ),
					'enterAdmin'  => __( '后台', 'wp-multisite-dashboard' ),
					'visitFront'  => __( '前台', 'wp-multisite-dashboard' ),
					'runCmd'      => __( '打开', 'wp-multisite-dashboard' ),
					'groupCmds'   => __( '快捷命令', 'wp-multisite-dashboard' ),
					'groupSites'  => __( '站点列表', 'wp-multisite-dashboard' ),
					'cmdSwitch'   => __( '切换多站点', 'wp-multisite-dashboard' ),
					'cmdNetwork'  => __( '打开网络仪表盘', 'wp-multisite-dashboard' ),
					'newTab'      => __( '（在新标签页打开）', 'wp-multisite-dashboard' ),
				),
			)
		);
	}

	/**
	 * Builds dynamic global command palette actions based on user permissions and active suite plugins.
	 *
	 * @return array<int, array{id: string, label: string, group: string, url: string, keywords: array<int, string>}>
	 */
	public function get_available_commands(): array {
		$is_super = function_exists( 'is_super_admin' ) && is_super_admin();
		if ( ! $is_super ) {
			return array();
		}
		$brand      = $this->account_gate->get_brand_identity();
		$commercial = empty( $brand['hide_vendor_links'] ) && ! empty( $brand['commercial'] );
		$adapt      = static fn( string $txt ): string => BrandTerminology::adapt_copy( $txt, $commercial );
		$net        = static fn( string $path ): string => function_exists( 'network_admin_url' ) ? (string) network_admin_url( $path ) : '';

		$commands = array(
			array( 'id' => 'new-site', 'label' => __( '新建站点', 'wp-multisite-dashboard' ), 'group' => __( '站点管理', 'wp-multisite-dashboard' ), 'url' => $net( 'site-new.php' ), 'keywords' => array( '新建站点', '创建站点', '添加站点', 'new site', 'add site', 'site-new' ) ),
			array( 'id' => 'sites-list', 'label' => __( '站点列表', 'wp-multisite-dashboard' ), 'group' => __( '站点管理', 'wp-multisite-dashboard' ), 'url' => $net( 'sites.php' ), 'keywords' => array( '站点列表', '全部站点', '管理站点', 'sites', 'all sites' ) ),
			array( 'id' => 'network-dashboard', 'label' => __( '网络仪表盘', 'wp-multisite-dashboard' ), 'group' => __( '站点管理', 'wp-multisite-dashboard' ), 'url' => $net( 'index.php' ), 'keywords' => array( '网络仪表盘', '仪表盘', '主控台', 'network dashboard', 'dashboard' ) ),
			array( 'id' => 'dashboard-settings', 'label' => __( '仪表盘设置', 'wp-multisite-dashboard' ), 'group' => __( '网络配置', 'wp-multisite-dashboard' ), 'url' => SettingsPage::network_url(), 'keywords' => array( '仪表盘设置', '主控设置', '设置', 'dashboard settings', 'settings' ) ),
			array( 'id' => 'network-plugins', 'label' => __( '网络插件', 'wp-multisite-dashboard' ), 'group' => __( '网络配置', 'wp-multisite-dashboard' ), 'url' => $net( 'plugins.php' ), 'keywords' => array( '网络插件', '插件列表', 'plugins', 'network plugins' ) ),
			array( 'id' => 'network-settings', 'label' => __( '网络设置', 'wp-multisite-dashboard' ), 'group' => __( '网络配置', 'wp-multisite-dashboard' ), 'url' => $net( 'settings.php' ), 'keywords' => array( '网络设置', '多站点设置', 'network settings' ) ),
		);

		$suite = EcosystemServices::multisite_suite_plugins();
		$map   = array(
			'wpmultisite-provision' => array( 'id' => 'blueprint-provision', 'label' => __( '蓝图开站', 'wp-multisite-dashboard' ), 'page' => 'wpmultisite-provision', 'keywords' => array( '蓝图开站', '蓝图', '批量开站', 'provision', 'blueprint' ) ),
			'wpmultisite-sync'      => array( 'id' => 'cross-site-sync', 'label' => __( '跨站同步', 'wp-multisite-dashboard' ), 'page' => 'wpmultisite-sync', 'keywords' => array( '跨站同步', '同步', '母版同步', 'sync' ) ),
			'wp-domain-mapping'     => array( 'id' => 'domain-mapping', 'label' => __( '域名管理', 'wp-multisite-dashboard' ), 'page' => 'domain-mapping', 'keywords' => array( '域名管理', '域名绑定', '独立域名', 'domain', 'domains', 'ssl' ) ),
			'wpmultisite-core'      => array( 'id' => 'multisite-core', 'label' => $adapt( __( '多站点核心', 'wp-multisite-dashboard' ) ), 'page' => 'wpmultisite-core', 'keywords' => array( '多站点核心', '核心治理', 'core', 'governance' ) ),
			'wpmultisite-commerce'  => array( 'id' => 'multisite-commerce', 'label' => $adapt( __( '多站点电商', 'wp-multisite-dashboard' ) ), 'page' => 'wpmultisite-commerce', 'keywords' => array( '多站点电商', '店群', '电商', 'commerce', 'orders' ) ),
			'wpmultisite-directory' => array( 'id' => 'multisite-directory', 'label' => __( '站点目录', 'wp-multisite-dashboard' ), 'page' => 'wpmultisite-directory', 'keywords' => array( '站点目录', '目录', 'directory' ) ),
		);
		foreach ( $map as $slug => $cfg ) {
			if ( isset( $suite[ $slug ]['status'] ) && 'active' === $suite[ $slug ]['status'] ) {
				$commands[] = array(
					'id'       => $cfg['id'],
					'label'    => $cfg['label'],
					'group'    => __( '套件模块', 'wp-multisite-dashboard' ),
					'url'      => SuiteMenuCollector::network_page_url( $cfg['page'] ),
					'keywords' => $cfg['keywords'],
				);
			}
		}

		return array_values( array_filter( $commands, static fn( array $c ): bool => '' !== (string) $c['url'] ) );
	}

	/**
	 * Renders the accessible command/switcher dialog markup in wp-admin footer.
	 *
	 * @return void
	 */
	public function render_popover_shell(): void {
		echo $this->render_popover_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- All output escaped inside builder.
	}

	/**
	 * Builds the escaped switcher popover HTML (testable offline).
	 *
	 * @return string
	 */
	public function render_popover_html(): string {
		$is_super    = function_exists( 'is_super_admin' ) && is_super_admin();
		$net_url     = function_exists( 'network_admin_url' ) ? (string) network_admin_url() : '#';
		$sites_url   = function_exists( 'network_admin_url' ) ? (string) network_admin_url( 'sites.php' ) : '#';
		$new_url     = function_exists( 'network_admin_url' ) ? (string) network_admin_url( 'site-new.php' ) : '#';
		$settings_url = SettingsPage::network_url();

		$html  = '<div class="wpmud-switcher-backdrop" data-wpmud-switcher-backdrop="1" hidden></div>';
		$html .= '<div class="wpmud-switcher-panel wenpai-native" id="wpmud-switcher-panel" role="dialog" aria-modal="true" aria-label="' . esc_attr__( '多站点命令与切换面板', 'wp-multisite-dashboard' ) . '" hidden>';
		$html .= '<div class="wpmud-switcher-head">';
		$html .= GutenbergIcons::svg( 'search', 20, 'wpmud-sw-search-ico' );
		$html .= '<input type="search" class="wpmud-switcher-input" id="wpmud-switcher-input" role="combobox" aria-expanded="true" aria-controls="wpmud-switcher-list" aria-autocomplete="list" autocomplete="off" placeholder="' . esc_attr__( '输入站点名称、域名，或输入 > 执行快捷命令...', 'wp-multisite-dashboard' ) . '" />';
		$html .= '<button type="button" class="wpmud-drawer-close" data-wpmud-switcher-close="1" aria-label="' . esc_attr__( '关闭', 'wp-multisite-dashboard' ) . '">' . GutenbergIcons::svg( 'close_small', 20 ) . '</button>';
		$html .= '</div>';
		$html .= '<div class="wpmud-switcher-tabs" role="tablist">';
		$html .= '<button type="button" class="wpmud-sw-tab is-active" data-wpmud-sw-tab="all" role="tab" aria-selected="true">' . esc_html__( '全部站点', 'wp-multisite-dashboard' ) . '</button>';
		$html .= '<button type="button" class="wpmud-sw-tab" data-wpmud-sw-tab="starred" role="tab" aria-selected="false">' . esc_html__( '星标收藏', 'wp-multisite-dashboard' ) . '</button>';
		$html .= '<button type="button" class="wpmud-sw-tab" data-wpmud-sw-tab="recent" role="tab" aria-selected="false">' . esc_html__( '最近访问', 'wp-multisite-dashboard' ) . '</button>';
		if ( $is_super ) {
			$html .= '<button type="button" class="wpmud-sw-tab" data-wpmud-sw-tab="commands" role="tab" aria-selected="false">' . esc_html__( '快捷命令', 'wp-multisite-dashboard' ) . '</button>';
		}
		$html .= '</div>';
		$html .= '<div class="wpmud-switcher-list" id="wpmud-switcher-list" data-wpmud-switcher-list="1" role="listbox"></div>';
		if ( $is_super ) {
			$html .= '<div class="wpmud-switcher-foot">';
			$html .= '<a href="' . esc_url( $net_url ) . '">' . esc_html__( '网络仪表盘', 'wp-multisite-dashboard' ) . '</a>';
			$html .= '<a href="' . esc_url( $sites_url ) . '">' . esc_html__( '全部站点', 'wp-multisite-dashboard' ) . '</a>';
			$html .= '<a href="' . esc_url( $new_url ) . '">' . esc_html__( '新建站点', 'wp-multisite-dashboard' ) . '</a>';
			$html .= '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( '仪表盘设置', 'wp-multisite-dashboard' ) . '</a>';
			$html .= '<span class="wpmud-sw-kbd-hint">' . esc_html__( '↑↓ 选择 · ↵ 打开 · > 命令', 'wp-multisite-dashboard' ) . '</span>';
			$html .= '</div>';
		}
		$html .= '</div>';
		return $html;
	}
}
