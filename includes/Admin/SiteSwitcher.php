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
		if ( function_exists( 'is_user_logged_in' ) && ! is_user_logged_in() ) {
			return;
		}

		$is_net = function_exists( 'is_network_admin' ) && is_network_admin();
		$brand  = $this->account_gate->get_brand_identity();
		$label  = $is_net
			? $brand['brand_name']
			: ( function_exists( 'get_bloginfo' ) && '' !== (string) get_bloginfo( 'name' ) ? (string) get_bloginfo( 'name' ) : __( '切换站点', 'wp-multisite-dashboard' ) );

		$title = '<span class="wpmud-bar-trigger"><span class="wpmud-bar-label">' . esc_html( $label ) . '</span><kbd class="wpmud-bar-kbd">⌘K</kbd></span>';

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
		if ( ! wp_style_is( 'wpmud-dashboard-embed', 'enqueued' ) ) {
			wp_enqueue_style(
				'wpmud-dashboard-embed',
				WP_MSD_PLUGIN_URL . 'assets/css/dashboard-embed.css',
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
				'settingsUrl'     => function_exists( 'network_admin_url' ) ? esc_url_raw( network_admin_url( 'settings.php?page=wpmud-settings' ) ) : '',
				'i18n'            => array(
					'placeholder' => __( '输入站点名称、域名或路径快速跳转...', 'wp-multisite-dashboard' ),
					'empty'       => __( '未找到匹配的站点', 'wp-multisite-dashboard' ),
					'loading'     => __( '正在检索站点...', 'wp-multisite-dashboard' ),
					'enterAdmin'  => __( '后台', 'wp-multisite-dashboard' ),
					'visitFront'  => __( '前台', 'wp-multisite-dashboard' ),
					'cmdSwitch'   => __( '切换多站点', 'wp-multisite-dashboard' ),
					'cmdNetwork'  => __( '打开网络仪表盘', 'wp-multisite-dashboard' ),
				),
			)
		);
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
		$settings_url = function_exists( 'network_admin_url' ) ? (string) network_admin_url( 'settings.php?page=wpmud-settings' ) : '#';

		$html  = '<div class="wpmud-switcher-backdrop" data-wpmud-switcher-backdrop="1" hidden></div>';
		$html .= '<div class="wpmud-switcher-panel wenpai-native" id="wpmud-switcher-panel" role="dialog" aria-modal="true" aria-label="' . esc_attr__( '快速切换站点', 'wp-multisite-dashboard' ) . '" hidden>';
		$html .= '<div class="wpmud-switcher-head">';
		$html .= '<input type="search" class="wpmud-switcher-input" id="wpmud-switcher-input" autocomplete="off" placeholder="' . esc_attr__( '输入站点名称、域名或路径快速跳转...', 'wp-multisite-dashboard' ) . '" />';
		$html .= '<button type="button" class="wpmud-drawer-close" data-wpmud-switcher-close="1" aria-label="' . esc_attr__( '关闭', 'wp-multisite-dashboard' ) . '">×</button>';
		$html .= '</div>';
		$html .= '<div class="wpmud-switcher-tabs" role="tablist">';
		$html .= '<button type="button" class="wpmud-sw-tab is-active" data-wpmud-sw-tab="all" role="tab" aria-selected="true">' . esc_html__( '全部站点', 'wp-multisite-dashboard' ) . '</button>';
		$html .= '<button type="button" class="wpmud-sw-tab" data-wpmud-sw-tab="starred" role="tab" aria-selected="false">' . esc_html__( '星标收藏', 'wp-multisite-dashboard' ) . '</button>';
		$html .= '<button type="button" class="wpmud-sw-tab" data-wpmud-sw-tab="recent" role="tab" aria-selected="false">' . esc_html__( '最近访问', 'wp-multisite-dashboard' ) . '</button>';
		$html .= '</div>';
		$html .= '<div class="wpmud-switcher-list" data-wpmud-switcher-list="1" role="listbox"></div>';
		if ( $is_super ) {
			$html .= '<div class="wpmud-switcher-foot">';
			$html .= '<a href="' . esc_url( $net_url ) . '">' . esc_html__( '网络仪表盘', 'wp-multisite-dashboard' ) . '</a>';
			$html .= '<a href="' . esc_url( $sites_url ) . '">' . esc_html__( '全部站点', 'wp-multisite-dashboard' ) . '</a>';
			$html .= '<a href="' . esc_url( $new_url ) . '">' . esc_html__( '新建站点', 'wp-multisite-dashboard' ) . '</a>';
			$html .= '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( '仪表盘设置', 'wp-multisite-dashboard' ) . '</a>';
			$html .= '</div>';
		}
		$html .= '</div>';
		return $html;
	}
}
