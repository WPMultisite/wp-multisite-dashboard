<?php
/**
 * Lightweight WordPress 7.x + WooCommerce native-inherited admin skin & asset loader.
 *
 * Strictly governed by BypassGuard: never loads on independent console pages, WooCommerce, Elementor,
 * Bisheng editor, Gutenberg block editor, Customizer, or users who opted out.
 * Out-of-shell surfaces load ONLY `wenpai-embed.css` (`full => false`) + scoped `.wpmud-*` CSS.
 *
 * @package WPMU_Dashboard\Admin
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Admin;

use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Core\UserPreferences;
use WPMU_Dashboard\Ecosystem\AccountGate;
use WPMU_Dashboard\Skin\BypassGuard;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Coordinates scoped admin skin styles, dashboard scripts, per-user opt-out, and white-label tokens.
 */
final class AdminSkin {

	private BypassGuard $bypass_guard;
	private AccountGate $account_gate;

	/**
	 * Constructor.
	 *
	 * @param BypassGuard $bypass_guard Deterministic page bypass guard.
	 * @param AccountGate $account_gate Brand identity resolver.
	 */
	public function __construct( BypassGuard $bypass_guard, AccountGate $account_gate ) {
		$this->bypass_guard = $bypass_guard;
		$this->account_gate = $account_gate;
	}

	/**
	 * Registers admin skin, per-user profile opt-out, and footer white-label hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ), 20 );
		add_action( 'show_user_profile', array( $this, 'render_profile_toggle' ) );
		add_action( 'edit_user_profile', array( $this, 'render_profile_toggle' ) );
		add_action( 'personal_options_update', array( $this, 'save_profile_toggle' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save_profile_toggle' ) );
		add_action( 'network_admin_notices', array( $this, 'render_upgrade_notice' ) );
		add_action( 'admin_init', array( $this, 'track_recent_site' ) );

		if ( function_exists( 'add_filter' ) ) {
			add_filter( 'admin_footer_text', array( $this, 'filter_admin_footer_text' ), 99 );
			add_filter( 'admin_body_class', array( $this, 'filter_chrome_body_class' ), 20 );
		}
	}

	/**
	 * Applies global topbar/sidebar chrome class across all wp-admin screens when skin is enabled.
	 *
	 * @param string $classes Existing body class string.
	 * @return string
	 */
	public function filter_chrome_body_class( string $classes ): string {
		if ( ! $this->is_chrome_active() ) {
			return $classes;
		}
		return trim( $classes . ' wenpai-native wpmud-chrome-active' );
	}

	/**
	 * Checks whether global topbar/sidebar sizing should apply on the current screen.
	 *
	 * @return bool
	 */
	private function is_chrome_active(): bool {
		if ( ! Options::is_skin_effective() ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preview fallback flag.
		if ( isset( $_GET['wpmud_skin'] ) && 'off' === sanitize_key( (string) wp_unslash( $_GET['wpmud_skin'] ) ) ) {
			return false;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( is_object( $screen ) && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
			return false;
		}
		return true;
	}

	/**
	 * Records current blog visit into per-user recent sites list.
	 *
	 * @return void
	 */
	public function track_recent_site(): void {
		if ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) ) {
			return;
		}
		if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
			return;
		}
		if ( function_exists( 'get_current_blog_id' ) ) {
			$bid = (int) get_current_blog_id();
			if ( $bid > 0 ) {
				UserPreferences::record_recent_site( $bid );
			}
		}
	}

	/**
	 * Enqueues strictly scoped CSS/JS assets per screen and BypassGuard decision.
	 *
	 * @param string $hook_suffix Current wp-admin page hook suffix.
	 * @return void
	 */
	public function enqueue_admin_assets( string $hook_suffix ): void {
		if ( ! defined( 'WP_MSD_PLUGIN_URL' ) || ! defined( 'WP_MSD_VERSION' ) ) {
			return;
		}

		// 1. Always enqueue admin-skin.css when global chrome is active; canvas rules self-scope via :not(.wpmud-skin-bypass).
		if ( $this->is_chrome_active() || ! $this->bypass_guard->should_bypass() ) {
			$skin_deps = array();
			if ( class_exists( '\\Wenpai_Admin_Loader', false ) ) {
				\Wenpai_Admin_Loader::enqueue( array( 'full' => false ) );
			}
			$tok_handle = $this->enqueue_kit_tokens();
			if ( '' !== $tok_handle ) {
				$skin_deps[] = $tok_handle;
			}
			wp_enqueue_style(
				'wpmud-admin-skin',
				WP_MSD_PLUGIN_URL . 'assets/css/admin-skin.css',
				$skin_deps,
				WP_MSD_VERSION
			);
			$brand = $this->account_gate->get_brand_identity();
			if ( ! empty( $brand['whitelabel_active'] ) && '' !== $brand['accent_color'] ) {
				$hex = $brand['accent_color'];
				if ( 1 === preg_match( '/^#[0-9a-fA-F]{6}$/', $hex ) ) {
					$css = 'body.wpmud-chrome-active, body.wpmud-skin-active:not(.wpmud-skin-bypass), .wpmud-scope { --wp-admin-theme-color: ' . $hex . '; --wpmud-accent: ' . $hex . '; }';
					wp_add_inline_style( 'wpmud-admin-skin', $css );
				}
			}
		}

		// 2. Scoped dashboard widgets & sites.php enhancement assets ONLY on index.php / sites.php.
		if ( in_array( $hook_suffix, array( 'index.php', 'sites.php' ), true ) ) {
			$emb_deps = array();
			if ( class_exists( '\\Wenpai_Admin_Loader', false ) ) {
				\Wenpai_Admin_Loader::enqueue( array( 'full' => false ) );
			}
			$emb_tok = $this->enqueue_kit_tokens();
			if ( '' !== $emb_tok ) {
				$emb_deps[] = $emb_tok;
			}
			wp_enqueue_style(
				'wpmud-dashboard-embed',
				WP_MSD_PLUGIN_URL . 'assets/css/dashboard-embed.css',
				$emb_deps,
				WP_MSD_VERSION
			);
			wp_enqueue_script(
				'wpmud-dashboard',
				WP_MSD_PLUGIN_URL . 'assets/js/dashboard.js',
				array(),
				WP_MSD_VERSION,
				true
			);
			wp_localize_script(
				'wpmud-dashboard',
				'wpmudDashboardConfig',
				array(
					'restUrl' => function_exists( 'rest_url' ) ? esc_url_raw( rest_url( 'wpmud/v1' ) ) : '',
					'nonce'   => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '',
					'i18n'    => array(
						'loading'          => __( '正在加载站点信息...', 'wp-multisite-dashboard' ),
						'error'            => __( '加载失败，请稍后重试。', 'wp-multisite-dashboard' ),
						'refreshing'       => __( '正在刷新快照...', 'wp-multisite-dashboard' ),
						'refreshed'        => __( '快照已更新', 'wp-multisite-dashboard' ),
						'refreshFailed'    => __( '快照刷新失败，请稍后重试。', 'wp-multisite-dashboard' ),
						'todoError'        => __( '待办操作失败，请稍后重试。', 'wp-multisite-dashboard' ),
						'todoEmpty'        => __( '还没有运维待办，可随时记录版本升级、证书续期或子站核查事项。', 'wp-multisite-dashboard' ),
						'todoDelete'       => __( '删除', 'wp-multisite-dashboard' ),
						'starError'        => __( '星标状态更新失败，请稍后重试。', 'wp-multisite-dashboard' ),
						'enterAdmin'       => __( '进入后台', 'wp-multisite-dashboard' ),
						'visitFront'       => __( '访问前台', 'wp-multisite-dashboard' ),
						'editSiteInfo'     => __( '站点设置', 'wp-multisite-dashboard' ),
						'usersManage'      => __( '用户管理', 'wp-multisite-dashboard' ),
						'newTab'           => __( '（在新标签页打开）', 'wp-multisite-dashboard' ),
						'siteInfo'         => __( '本地资产画像', 'wp-multisite-dashboard' ),
						'statusNormal'     => __( '正常运行', 'wp-multisite-dashboard' ),
						'blogId'           => __( '站点编号', 'wp-multisite-dashboard' ),
						'primaryDomain'    => __( '主访问域名', 'wp-multisite-dashboard' ),
						'sslStatus'        => __( 'HTTPS 状态', 'wp-multisite-dashboard' ),
						'sslEnabled'       => __( 'HTTPS 已启用', 'wp-multisite-dashboard' ),
						'sslDisabled'      => __( 'HTTP 访问', 'wp-multisite-dashboard' ),
						'currentTheme'     => __( '当前主题', 'wp-multisite-dashboard' ),
						'syncManaged'      => __( '托管与同步', 'wp-multisite-dashboard' ),
						'syncStandalone'   => __( '独立维护', 'wp-multisite-dashboard' ),
						'contentCount'     => __( '内容数量', 'wp-multisite-dashboard' ),
						'usersCount'       => __( '站点用户', 'wp-multisite-dashboard' ),
						'usersUnit'        => __( '人', 'wp-multisite-dashboard' ),
						'postsUnit'        => __( '篇文章', 'wp-multisite-dashboard' ),
						'pagesUnit'        => __( '个页面', 'wp-multisite-dashboard' ),
						'activePlugins'    => __( '启用插件', 'wp-multisite-dashboard' ),
						'pluginsUnit'      => __( '款', 'wp-multisite-dashboard' ),
						'searchIndex'      => __( '搜索引擎收录', 'wp-multisite-dashboard' ),
						'indexOn'          => __( '允许收录', 'wp-multisite-dashboard' ),
						'indexOff'         => __( '禁止收录', 'wp-multisite-dashboard' ),
						'siteLocale'       => __( '站点语言', 'wp-multisite-dashboard' ),
						'registered'       => __( '创建时间', 'wp-multisite-dashboard' ),
						'lastUpdated'      => __( '最近更新', 'wp-multisite-dashboard' ),
						'externalInsights' => __( '站外巡检与 SEO / GEO', 'wp-multisite-dashboard' ),
						'wxdWorkspace'     => __( '薇晓朵工作空间', 'wp-multisite-dashboard' ),
						'connected'        => __( '已连接', 'wp-multisite-dashboard' ),
						'metricUptime'     => __( '运行监测', 'wp-multisite-dashboard' ),
						'metricUptimeOn'   => __( '24 小时可用率', 'wp-multisite-dashboard' ),
						'metricSeo'        => __( 'SEO 收录', 'wp-multisite-dashboard' ),
						'metricSeoOn'      => __( '搜索引擎收录状态', 'wp-multisite-dashboard' ),
						'metricGeo'        => __( 'GEO 引用', 'wp-multisite-dashboard' ),
						'metricGeoOn'      => __( 'AI 搜索引用表现', 'wp-multisite-dashboard' ),
						'metricPatrol'     => __( '巡检记录', 'wp-multisite-dashboard' ),
						'metricPatrolOn'   => __( '最近一次巡检快照', 'wp-multisite-dashboard' ),
						'fullReport'       => __( '查看完整报告', 'wp-multisite-dashboard' ),
						'cloudHint'        => __( '可选：连接工作空间以启用云端实景截图与 7×24 巡检。', 'wp-multisite-dashboard' ),
						'cloudHintAction'  => __( '连接配置', 'wp-multisite-dashboard' ),
						'viewSwitchError'  => __( '切换视图失败，请稍后重试。', 'wp-multisite-dashboard' ),
						'freeLayout'       => __( '自由排版', 'wp-multisite-dashboard' ),
					),
				)
			);
		}
	}

	/**
	 * Renders per-user opt-out checkbox on WordPress Profile screen.
	 *
	 * @param \WP_User $user Target user object.
	 * @return void
	 */
	public function render_profile_toggle( $user ): void {
		if ( ! is_object( $user ) || empty( $user->ID ) ) {
			return;
		}
		$disabled = Options::is_skin_disabled_for_user( (int) $user->ID );
		$brand    = $this->account_gate->get_brand_identity();
		?>
		<h2><?php echo esc_html( $brand['brand_name'] ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( '现代后台外观', 'wp-multisite-dashboard' ); ?></th>
				<td>
					<label for="wpmud_disable_skin">
						<input name="wpmud_disable_skin" type="checkbox" id="wpmud_disable_skin" value="1" <?php checked( $disabled ); ?> />
						<?php esc_html_e( '仅为我的账号停用现代外观，恢复默认 WordPress 后台界面', 'wp-multisite-dashboard' ); ?>
					</label>
					<?php wp_nonce_field( 'wpmud_profile_skin_toggle', '_wpmud_profile_nonce' ); ?>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Saves per-user skin opt-out preference safely.
	 *
	 * @param int $user_id Updated user ID.
	 * @return void
	 */
	public function save_profile_toggle( int $user_id ): void {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified via wp_verify_nonce immediately below.
		$nonce = isset( $_POST['_wpmud_profile_nonce'] ) && is_string( $_POST['_wpmud_profile_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpmud_profile_nonce'] ) ) : '';
		if ( '' === $nonce || ! function_exists( 'wp_verify_nonce' ) || ! wp_verify_nonce( $nonce, 'wpmud_profile_skin_toggle' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		$disabled = ! empty( $_POST['wpmud_disable_skin'] );
		Options::set_skin_disabled_for_user( $user_id, $disabled );
	}

	/**
	 * Renders a single dismissible banner for v1->v2 upgraders with skin_enabled=false.
	 *
	 * @return void
	 */
	public function render_upgrade_notice(): void {
		if ( ! Options::get( 'upgrade_skin_banner', false ) || Options::get( 'skin_enabled', true ) ) {
			return;
		}
		if ( UserPreferences::is_upgrade_banner_dismissed() ) {
			return;
		}
		$url = SettingsPage::network_url();
		echo '<div class="notice notice-info is-dismissible wpmud-upgrade-banner" data-wpmud-upgrade-banner="1"><p>';
		echo esc_html__( '多站点仪表盘已升级至 2.0 现代工作台，原生外观当前保持关闭以兼容旧版习惯。', 'wp-multisite-dashboard' ) . ' ';
		echo '<a href="' . esc_url( $url ) . '">' . esc_html__( '打开外观设置', 'wp-multisite-dashboard' ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * Applies custom white-label footer text ONLY when WPCY S2 white-label is active.
	 *
	 * @param string $text Existing WordPress admin footer text.
	 * @return string
	 */
	public function filter_admin_footer_text( string $text ): string {
		$brand = $this->account_gate->get_brand_identity();
		if ( ! empty( $brand['whitelabel_active'] ) && '' !== $brand['footer_text'] ) {
			return esc_html( $brand['footer_text'] );
		}
		return $text;
	}

	/**
	 * Enqueues wenpai-tokens.css (tokens only, no full shell CSS) on out-of-shell host chrome screens.
	 *
	 * @return string Registered style handle, or empty string if unavailable.
	 */
	private function enqueue_kit_tokens(): string {
		$handle = class_exists( '\\Wenpai_Admin_Loader', false ) ? \Wenpai_Admin_Loader::TOKENS_HANDLE : 'wenpai-admin-ui-tokens';
		$dir    = function_exists( 'wenpai_admin_ui_winner_dir' ) ? (string) wenpai_admin_ui_winner_dir() : '';
		if ( '' === $dir && defined( 'WP_MSD_PLUGIN_DIR' ) ) {
			$dir = rtrim( WP_MSD_PLUGIN_DIR, '/' ) . '/lib/wenpai-admin-ui';
		}
		if ( '' === $dir || ! is_readable( $dir . '/css/wenpai-tokens.css' ) ) {
			return '';
		}
		if ( function_exists( 'wp_register_style' ) && function_exists( 'plugins_url' ) && ( ! function_exists( 'wp_style_is' ) || ! wp_style_is( $handle, 'registered' ) ) ) {
			$ver = isset( $GLOBALS['wenpai_admin_ui_winner']['version'] ) ? (string) $GLOBALS['wenpai_admin_ui_winner']['version'] : WP_MSD_VERSION;
			wp_register_style( $handle, plugins_url( 'css/wenpai-tokens.css', $dir . '/VERSION' ), array(), $ver );
		}
		if ( function_exists( 'wp_enqueue_style' ) ) {
			wp_enqueue_style( $handle );
		}
		return $handle;
	}
}
