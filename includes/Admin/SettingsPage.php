<?php
/**
 * Network Settings Console rendered inside `.wenpai-app` (`Wenpai_Admin_Shell`).
 *
 * Loads full wenpai-admin-ui kit assets ONLY on its own settings screen (`settings_page_wpmud-settings`).
 * Includes 5 tabs (`appearance`, `widgets`, `workspace`, `ecosystem`, `tools`) plus D-54 Help sub-page.
 *
 * @package WPMU_Dashboard\Admin
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Admin;

use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Data\DataProviderInterface;
use WPMU_Dashboard\Data\SnapshotRunner;
use WPMU_Dashboard\Ecosystem\AccountGate;
use WPMU_Dashboard\Ecosystem\SuiteIntegration;
use WPMU_Dashboard\Security\SettingsExportImport;
use WPMU_Dashboard\Skin\BypassGuard;
use WPMU_Dashboard\Widgets\WidgetRegistry;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Coordinates the `.wenpai-app` network settings page, POST handlers, and help sub-page.
 */
final class SettingsPage {

	public const PAGE_SLUG    = 'wpmud-settings';
	public const NONCE_ACTION = 'wpmud_save_settings';

	private SuiteIntegration $suite;
	private AccountGate $account_gate;
	private WidgetRegistry $registry;
	private DataProviderInterface $provider;
	private SnapshotRunner $runner;
	private BypassGuard $bypass_guard;
	private SettingsExportImport $export_import;
	private SettingsTabs $tabs;

	private string $hook_suffix = '';

	/**
	 * Constructor.
	 *
	 * @param SuiteIntegration      $suite         Ecosystem coordinator.
	 * @param AccountGate           $account_gate  Account gate & brand resolver.
	 * @param WidgetRegistry        $registry      Widget registry.
	 * @param DataProviderInterface $provider      Active data provider.
	 * @param SnapshotRunner        $runner        Async snapshot runner.
	 * @param BypassGuard           $bypass_guard  Skin bypass guard.
	 * @param SettingsExportImport  $export_import Export/import controller.
	 */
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

	/**
	 * Registers network admin menu, screen-scoped assets, and POST save handler.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}
		add_action( 'network_admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_wpmud_save_settings', array( $this, 'handle_form_save' ) );
		add_action( 'admin_post_wpmud_refresh_snapshot', array( $this, 'handle_manual_refresh' ) );
	}

	/**
	 * Registers the Network Admin Settings submenu item.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		if ( ! function_exists( 'add_submenu_page' ) ) {
			return;
		}
		$brand = $this->account_gate->get_brand_identity();
		$label = ! empty( $brand['whitelabel_active'] )
			? sprintf( __( '%s 仪表盘', 'wp-multisite-dashboard' ), $brand['brand_name'] )
			: __( '多站点仪表盘', 'wp-multisite-dashboard' );

		$this->hook_suffix = (string) add_submenu_page(
			'settings.php',
			$label,
			$label,
			'manage_network_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueues full `.wenpai-app` kit assets strictly on our own settings screen.
	 *
	 * @param string $hook Current wp-admin screen hook.
	 * @return void
	 */
	public function enqueue_assets( string $hook ): void {
		$is_own = ( '' !== $this->hook_suffix && $hook === $this->hook_suffix )
			|| ( isset( $_GET['page'] ) && self::PAGE_SLUG === sanitize_key( (string) wp_unslash( $_GET['page'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Screen routing check.

		if ( ! $is_own || ! defined( 'WP_MSD_PLUGIN_URL' ) || ! defined( 'WP_MSD_VERSION' ) ) {
			return;
		}

		if ( class_exists( '\\Wenpai_Admin_Loader', false ) ) {
			\Wenpai_Admin_Loader::enqueue(
				array(
					'body' => 'wpmud-admin',
					'full' => true,
				)
			);
		}
		wp_enqueue_style(
			'wpmud-settings-page',
			WP_MSD_PLUGIN_URL . 'assets/css/settings-page.css',
			array(),
			WP_MSD_VERSION
		);
		wp_enqueue_script(
			'wpmud-settings',
			WP_MSD_PLUGIN_URL . 'assets/js/settings.js',
			array(),
			WP_MSD_VERSION,
			true
		);
		wp_localize_script(
			'wpmud-settings',
			'wpmudSettingsConfig',
			array(
				'restUrl'       => function_exists( 'rest_url' ) ? esc_url_raw( rest_url( 'wpmud/v1' ) ) : '',
				'nonce'         => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '',
				'activePreset'  => $this->registry->get_active_preset_id(),
				'presets'       => $this->registry->get_presets(),
				'accountStatus' => $this->account_gate->get_wxd_account_status(),
				'i18n'          => array(
					'applied'     => __( '预设已应用并保存。', 'wp-multisite-dashboard' ),
					'lockedAlert' => __( '薇晓朵站群商业预设需先连接 weixiaoduo.com 账号后才可启用。', 'wp-multisite-dashboard' ),
					'copied'      => __( '已复制挂件组合配置 JSON。', 'wp-multisite-dashboard' ),
					'saved'       => __( '挂件顺序已保存。', 'wp-multisite-dashboard' ),
				),
			)
		);
	}

	/**
	 * Handles authenticated POST submission from any settings tab.
	 *
	 * @return void
	 */
	public function handle_form_save(): void {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_network_options' ) || ( function_exists( 'is_super_admin' ) && ! is_super_admin() ) ) {
			if ( function_exists( 'wp_die' ) ) {
				wp_die( esc_html__( '无权修改网络仪表盘设置。', 'wp-multisite-dashboard' ), '', array( 'response' => 403 ) );
			}
			return;
		}
		if ( function_exists( 'check_admin_referer' ) ) {
			check_admin_referer( self::NONCE_ACTION );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified via check_admin_referer above.
		$tab   = isset( $_POST['wpmud_tab'] ) ? sanitize_key( (string) wp_unslash( $_POST['wpmud_tab'] ) ) : 'appearance';
		$patch = SettingsToolsTabs::extract_tab_patch( $tab, $_POST );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( isset( $patch['active_preset'] ) ) {
			$check = $this->registry->can_select_preset( (string) $patch['active_preset'] );
			if ( ! $check['allowed'] ) {
				unset( $patch['active_preset'] );
			}
		}

		Options::update( $patch, true );

		$redirect = function_exists( 'network_admin_url' )
			? add_query_arg(
				array(
					'page'    => self::PAGE_SLUG,
					'tab'     => $tab,
					'updated' => '1',
				),
				network_admin_url( 'settings.php' )
			)
			: '';
		if ( '' !== $redirect && function_exists( 'wp_safe_redirect' ) ) {
			wp_safe_redirect( $redirect );
			exit;
		}
	}

	/**
	 * Handles manual snapshot refresh POST action from the Tools tab.
	 *
	 * @return void
	 */
	public function handle_manual_refresh(): void {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_network' ) || ( function_exists( 'is_super_admin' ) && ! is_super_admin() ) ) {
			if ( function_exists( 'wp_die' ) ) {
				wp_die( esc_html__( '无权执行快照刷新。', 'wp-multisite-dashboard' ), '', array( 'response' => 403 ) );
			}
			return;
		}
		if ( function_exists( 'check_admin_referer' ) ) {
			check_admin_referer( 'wpmud_refresh_snapshot' );
		}
		$this->runner->schedule_refresh( true );
		$this->runner->run_batch();

		if ( function_exists( 'network_admin_url' ) && function_exists( 'wp_safe_redirect' ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'      => self::PAGE_SLUG,
						'tab'       => 'tools',
						'refreshed' => '1',
					),
					network_admin_url( 'settings.php' )
				)
			);
			exit;
		}
	}

	/**
	 * Proxy helper for offline tests.
	 *
	 * @param string               $tab  Submitted tab ID.
	 * @param array<string, mixed> $post Raw POST array.
	 * @return array<string, mixed>
	 */
	public function extract_tab_patch( string $tab, array $post ): array {
		return SettingsToolsTabs::extract_tab_patch( $tab, $post );
	}

	/**
	 * Renders the full `.wenpai-app` network settings screen.
	 *
	 * @return void
	 */
	public function render_page(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only tab routing & flash state.
		$tab       = isset( $_GET['tab'] ) ? sanitize_key( (string) wp_unslash( $_GET['tab'] ) ) : 'appearance';
		$updated   = ! empty( $_GET['updated'] );
		$refreshed = ! empty( $_GET['refreshed'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$valid_tabs = array( 'appearance', 'widgets', 'workspace', 'ecosystem', 'tools', 'help' );
		if ( ! in_array( $tab, $valid_tabs, true ) ) {
			$tab = 'appearance';
		}

		$brand    = $this->account_gate->get_brand_identity();
		$base_url = function_exists( 'network_admin_url' ) ? (string) network_admin_url( 'settings.php?page=' . self::PAGE_SLUG ) : '?page=' . self::PAGE_SLUG;
		$hide_wl  = ! empty( $brand['hide_vendor_links'] );

		$shell_tabs = array(
			array( 'id' => 'appearance', 'label' => __( '外观与白标', 'wp-multisite-dashboard' ), 'url' => $base_url . '&tab=appearance' ),
			array( 'id' => 'widgets', 'label' => __( '挂件拼装', 'wp-multisite-dashboard' ), 'url' => $base_url . '&tab=widgets' ),
			array( 'id' => 'workspace', 'label' => __( '客户工作台', 'wp-multisite-dashboard' ), 'url' => $base_url . '&tab=workspace' ),
			array( 'id' => 'ecosystem', 'label' => __( '生态联动', 'wp-multisite-dashboard' ), 'url' => $base_url . '&tab=ecosystem' ),
			array( 'id' => 'tools', 'label' => __( '工具', 'wp-multisite-dashboard' ), 'url' => $base_url . '&tab=tools' ),
		);

		$mark_svg   = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>';
		$shell_args = array(
			'slug'           => SuiteIntegration::SLUG,
			'name'           => $brand['brand_name'],
			'mark_html'      => $mark_svg,
			'current'        => 'help' === $tab ? '' : $tab,
			'tabs'           => $shell_tabs,
			'help_url'       => $base_url . '&tab=help',
			'help_label'     => __( '帮助', 'wp-multisite-dashboard' ),
			'whitelabel'     => $hide_wl,
			'version'        => defined( 'WP_MSD_VERSION' ) ? (string) WP_MSD_VERSION : '2.0.0',
			'row_icon_style' => 'bare',
		);
		if ( ! $hide_wl ) {
			$shell_args['doc_url']   = 'https://wpcy.com/docs/wp-multisite-dashboard';
			$shell_args['doc_label'] = __( '使用文档', 'wp-multisite-dashboard' );
		}

		if ( class_exists( '\\Wenpai_Admin_Shell', false ) ) {
			\Wenpai_Admin_Shell::open( $shell_args );
		} else {
			echo '<div class="wenpai-app"><main class="wenpai-main wenpai-wrap">';
		}

		if ( $updated ) {
			echo '<div class="wpmud-flash is-ok">' . esc_html__( '设置已保存。', 'wp-multisite-dashboard' ) . '</div>';
		} elseif ( $refreshed ) {
			echo '<div class="wpmud-flash is-ok">' . esc_html__( '已执行新一轮多站点快照刷新。', 'wp-multisite-dashboard' ) . '</div>';
		}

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

	/**
	 * Renders the D-54 Help sub-page including standardized `affiliated_plugins()`.
	 *
	 * @param array<string, mixed> $brand Brand identity.
	 * @return void
	 */
	private function render_help_tab( array $brand ): void {
		$hide_wl = ! empty( $brand['hide_vendor_links'] );
		if ( class_exists( '\\Wenpai_Admin_UI', false ) && method_exists( '\\Wenpai_Admin_UI', 'help_page' ) ) {
			\Wenpai_Admin_UI::help_page(
				array(
					'whitelabel'  => $hide_wl,
					'quick_links' => array(
						array(
							'title'    => __( '多站点快速入门', 'wp-multisite-dashboard' ),
							'desc'     => __( '了解外观继承、挂件拼装与角色隔离配置', 'wp-multisite-dashboard' ),
							'href'     => 'https://wpcy.com/docs/wp-multisite-dashboard',
							'official' => true,
						),
						array(
							'title'    => __( '社区与工单支持', 'wp-multisite-dashboard' ),
							'desc'     => __( '遇到多站点兼容问题时获取协助', 'wp-multisite-dashboard' ),
							'href'     => 'https://wpcy.com/support',
							'official' => true,
						),
					),
					'groups'      => array(
						array(
							'title' => __( '常见问题', 'wp-multisite-dashboard' ),
							'items' => array(
								array(
									'title' => __( '如何临时退回原生 WordPress 后台外观？', 'wp-multisite-dashboard' ),
									'body'  => __( '任一用户均可在个人资料页勾选停用现代外观，或在地址栏追加 ?wpmud_skin=off 立即预览原生样式。', 'wp-multisite-dashboard' ),
								),
								array(
									'title' => __( 'WooCommerce、Elementor 或区块编辑器会被覆盖吗？', 'wp-multisite-dashboard' ),
									'body'  => __( '不会。内置页面保护机制会在第三方重型页面与编辑器中自动旁路，零侵入运行。', 'wp-multisite-dashboard' ),
								),
								array(
									'title' => __( '为何薇晓朵站群预设显示未解锁？', 'wp-multisite-dashboard' ),
									'body'  => __( '默认提供文派多站点开源预设与全部挂件自由拼装；连接 weixiaoduo.com 账号后可解锁薇晓朵站群商业预设。', 'wp-multisite-dashboard' ),
								),
							),
						),
					),
				)
			);
			\Wenpai_Admin_UI::affiliated_plugins(
				array(
					'exclude'    => array( 'wp-multisite-dashboard' ),
					'whitelabel' => $hide_wl,
				)
			);
			return;
		}
		echo '<section class="wpmud-set-card"><h2 class="wpmud-set-title">' . esc_html__( '帮助与支持', 'wp-multisite-dashboard' ) . '</h2></section>';
	}
}
