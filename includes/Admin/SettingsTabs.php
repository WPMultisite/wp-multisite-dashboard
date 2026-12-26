<?php
/**
 * Renders Overview, Widgets, and Workspace tabs strictly following Wenpai_Admin_UI v0.18.0 standards.
 *
 * Enforces standards.md:
 * - `.wenpai-stack` wrapper, `stat_hub()` card, one primary button per form via `card_foot()`.
 * - Official `.field` 2-column row layout (280px label + 36px control) and progressive disclosure
 *   (hidden conditional fields when parent toggle is off; zero disabled fake inputs under unlock_gate).
 *
 * @package WPMU_Dashboard\Admin
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Admin;

use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Data\DataProviderInterface;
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
 * Tab renderers for Overview, Composable Widgets, and Client Workspace.
 */
final class SettingsTabs {

	private SuiteIntegration $suite;
	private AccountGate $account_gate;
	private WidgetRegistry $registry;
	private DataProviderInterface $provider;
	private BypassGuard $bypass_guard;
	private SettingsExportImport $export_import;

	public function __construct(
		SuiteIntegration $suite,
		AccountGate $account_gate,
		WidgetRegistry $registry,
		DataProviderInterface $provider,
		BypassGuard $bypass_guard,
		SettingsExportImport $export_import
	) {
		$this->suite         = $suite;
		$this->account_gate  = $account_gate;
		$this->registry      = $registry;
		$this->provider      = $provider;
		$this->bypass_guard  = $bypass_guard;
		$this->export_import = $export_import;
	}

	public function render_tab( string $tab, string $base_url ): void {
		$opts = Options::get_all();
		if ( 'overview' === $tab ) {
			$this->render_overview_tab( $opts );
		} elseif ( 'widgets' === $tab ) {
			$this->render_widgets_tab();
		} elseif ( 'workspace' === $tab ) {
			$this->render_workspace_tab( $opts );
		} elseif ( 'services' === $tab ) {
			$brand = $this->account_gate->get_brand_identity();
			SettingsToolsTabs::render_services_tab( $this->suite, $opts, ! empty( $brand['hide_vendor_links'] ) );
		} elseif ( 'plugins' === $tab ) {
			SettingsToolsTabs::render_plugins_tab( $this->suite, $this->account_gate, $opts );
		} else {
			SettingsToolsTabs::render_tools_tab( $this->provider, $opts );
		}
	}

	/**
	 * Renders a native kit capsule switch (`Wenpai_Admin_Settings::switch_html`) with clean fallback.
	 */
	public static function switch_control( string $id, string $name, bool $checked, bool $disabled = false, array $attrs = array() ): string {
		if ( class_exists( '\\Wenpai_Admin_Settings', false ) && method_exists( '\\Wenpai_Admin_Settings', 'switch_html' ) ) {
			$html = (string) \Wenpai_Admin_Settings::switch_html(
				array(
					'id'        => $id,
					'name'      => $name,
					'checked'   => $checked,
					'disabled'  => $disabled,
					'value'     => '1',
					'off_value' => '0',
				)
			);
			if ( array() !== $attrs ) {
				$extra = '';
				foreach ( $attrs as $k => $v ) {
					$extra .= ' ' . esc_attr( (string) $k ) . '="' . esc_attr( (string) $v ) . '"';
				}
				$html = (string) preg_replace( '/<input([^>]*type="checkbox"[^>]*)>/', '<input$1' . $extra . '>', $html, 1 );
			}
			return $html;
		}
		return '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( $checked, true, false ) . disabled( $disabled, true, false ) . ' />';
	}

	public static function pill_badge( string $text, string $state = 'mute' ): string {
		if ( class_exists( '\\Wenpai_Admin_UI', false ) && method_exists( '\\Wenpai_Admin_UI', 'pill_html' ) ) {
			return (string) \Wenpai_Admin_UI::pill_html( array( 'text' => $text, 'state' => $state ) );
		}
		return '<span>' . esc_html( $text ) . '</span>';
	}

	public static function primary_save_foot( string $label = '' ): void {
		$text = '' !== $label ? $label : __( '保存设置', 'wp-multisite-dashboard' );
		if ( class_exists( '\\Wenpai_Admin_UI', false ) && method_exists( '\\Wenpai_Admin_UI', 'card_foot' ) ) {
			\Wenpai_Admin_UI::card_foot(
				array(
					'actions' => array(
						array( 'label' => $text, 'type' => 'submit', 'variant' => 'primary' ),
					),
				)
			);
			return;
		}
		echo '<div class="wpmud-foot-fallback"><button type="submit" class="btn btn-primary">' . esc_html( $text ) . '</button></div>';
	}

	private function open_form( string $tab ): void {
		$action = function_exists( 'admin_url' ) ? (string) admin_url( 'admin-post.php' ) : '';
		echo '<form method="post" action="' . esc_url( $action ) . '" class="wenpai-stack wenpai-measure-wide">';
		echo '<input type="hidden" name="action" value="wpmud_save_settings" />';
		echo '<input type="hidden" name="wpmud_tab" value="' . esc_attr( $tab ) . '" />';
		if ( function_exists( 'wp_nonce_field' ) ) {
			wp_nonce_field( SettingsPage::NONCE_ACTION );
		}
	}

	/**
	 * Tab 1: Overview (stat_hub card + global chrome + WPCY white-label with zero disabled fake inputs).
	 */
	private function render_overview_tab( array $opts ): void {
		$summary    = $this->provider->get_network_summary();
		$kpi        = is_array( $summary['kpi'] ?? null ) ? $summary['kpi'] : array();
		$wl_gate    = $this->suite->get_whitelabel_gate();
		$wl         = is_array( $opts['whitelabel'] ?? null ) ? $opts['whitelabel'] : array();
		$net_cnt    = count( $this->registry->get_active_widgets( 'network' ) );
		$sub_cnt    = count( $this->registry->get_active_widgets( 'subsite' ) );
		$wl_ready   = ! empty( $wl_gate['unlocked'] );
		$wl_on      = $wl_ready && ! empty( $wl['enabled'] );
		$companions = EcosystemServices::companion_plugins();
		$wpcy_inst  = isset( $companions['wp-china-yes'] ) && 'installed' === $companions['wp-china-yes']['status'];

		echo '<div class="wenpai-stack wenpai-measure-wide">';
		if ( class_exists( '\\Wenpai_Admin_UI', false ) && method_exists( '\\Wenpai_Admin_UI', 'stat_hub' ) ) {
			\Wenpai_Admin_UI::stat_hub( array( 'stats' => array(
				array( 'label' => __( '全网站点', 'wp-multisite-dashboard' ), 'value' => (string) (int) ( $kpi['total_sites'] ?? 0 ) ),
				array( 'label' => __( '网络挂件', 'wp-multisite-dashboard' ), 'value' => (string) $net_cnt ),
				array( 'label' => __( '子站挂件', 'wp-multisite-dashboard' ), 'value' => (string) $sub_cnt ),
				array( 'label' => __( '网络启用插件', 'wp-multisite-dashboard' ), 'value' => (string) (int) ( $kpi['network_active_plugins'] ?? 0 ) ),
			) ) );
		}

		$this->open_form( 'overview' );
		if ( class_exists( '\\Wenpai_Admin_UI', false ) ) {
			\Wenpai_Admin_UI::card_open( array( 'title' => __( '后台外观', 'wp-multisite-dashboard' ), 'tile' => false ) );
			\Wenpai_Admin_UI::row( array(
				'icon'         => 'layout',
				'title'        => __( '现代顶栏与侧栏外观', 'wp-multisite-dashboard' ),
				'tip'          => __( '在全部后台页面应用统一顶栏与侧栏行距，第三方插件内容区自动旁路保持原样；任一用户可在个人资料单独退回原生外观。', 'wp-multisite-dashboard' ),
				'control_html' => self::switch_control( 'wpmud-skin-enabled', 'skin_enabled', ! empty( $opts['skin_enabled'] ) ),
			) );
			\Wenpai_Admin_UI::row( array(
				'icon'         => 'search',
				'title'        => __( '顶栏搜索式站点切换器', 'wp-multisite-dashboard' ),
				'tip'          => __( '支持快捷键快速检索、星标收藏与最近访问，并与核心治理插件自动协同。', 'wp-multisite-dashboard' ),
				'control_html' => self::switch_control( 'wpmud-switcher-enabled', 'switcher_enabled', ! empty( $opts['switcher_enabled'] ) ),
			) );
			if ( ! $wl_ready ) { self::primary_save_foot(); }
			\Wenpai_Admin_UI::card_close();
		}

		if ( $wl_ready && class_exists( '\\Wenpai_Admin_UI', false ) ) {
			\Wenpai_Admin_UI::card_open( array(
				'title'             => __( '品牌白标定制', 'wp-multisite-dashboard' ),
				'sub'               => __( '将后台品牌名称、主色与页脚文字替换为企业自有标识，隐藏插件厂商信息。', 'wp-multisite-dashboard' ),
				'tile'              => false,
				'head_actions_html' => self::pill_badge( __( '已由文派叶子解锁', 'wp-multisite-dashboard' ), 'ok' ),
			) );
			\Wenpai_Admin_UI::row( array(
				'icon'         => 'shield-check',
				'title'        => __( '网络白标模式', 'wp-multisite-dashboard' ),
				'control_html' => self::switch_control( 'wpmud-wl-enabled', 'whitelabel[enabled]', $wl_on, false, array( 'data-wpmud-toggle-target' => 'wpmud-wl-fields' ) ),
			) );
			?>
			<div id="wpmud-wl-fields" data-wenpai-when="#wpmud-wl-enabled"<?php echo $wl_on ? '' : ' hidden'; ?>>
				<div class="field wenpai-field--center"><label class="field-label" for="wpmud-wl-brand"><?php esc_html_e( '自定义品牌名称', 'wp-multisite-dashboard' ); ?></label><div class="field-ctl"><input id="wpmud-wl-brand" type="text" name="whitelabel[brand_name]" value="<?php echo esc_attr( (string) ( $wl['brand_name'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( '例如：星云多站点平台', 'wp-multisite-dashboard' ); ?>" /></div></div>
				<div class="field wenpai-field--center"><label class="field-label" for="wpmud-wl-accent"><?php esc_html_e( '自定义品牌主色', 'wp-multisite-dashboard' ); ?></label><div class="field-ctl"><input id="wpmud-wl-accent" type="text" name="whitelabel[accent_color]" value="<?php echo esc_attr( (string) ( $wl['accent_color'] ?? '' ) ); ?>" placeholder="#3858e9" /></div></div>
				<div class="field wenpai-field--center"><label class="field-label" for="wpmud-wl-logo"><?php esc_html_e( '品牌标志图片地址', 'wp-multisite-dashboard' ); ?></label><div class="field-ctl"><input id="wpmud-wl-logo" type="url" name="whitelabel[logo_url]" value="<?php echo esc_attr( (string) ( $wl['logo_url'] ?? '' ) ); ?>" placeholder="https://wpmultisite.com/logo.png" /></div></div>
				<div class="field wenpai-field--center"><label class="field-label" for="wpmud-wl-footer"><?php esc_html_e( '后台页脚品牌文字', 'wp-multisite-dashboard' ); ?></label><div class="field-ctl"><input id="wpmud-wl-footer" type="text" name="whitelabel[footer_text]" value="<?php echo esc_attr( (string) ( $wl['footer_text'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( '由企业数字化中心维护', 'wp-multisite-dashboard' ); ?>" /></div></div>
			</div>
			<?php
			self::primary_save_foot();
			\Wenpai_Admin_UI::card_close();
		}
		echo '</form>';

		if ( ! $wl_ready && class_exists( '\\Wenpai_Admin_UI', false ) ) {
			\Wenpai_Admin_UI::card_open( array(
				'title' => __( '品牌白标定制', 'wp-multisite-dashboard' ),
				'tile'  => false,
			) );
			if ( $wpcy_inst ) {
				\Wenpai_Admin_UI::row( array(
					'icon'         => 'wpcy',
					'title'        => __( '文派叶子', 'wp-multisite-dashboard' ),
					'desc'         => __( '启用后可自定义后台品牌名、主色、标志与页脚文字。', 'wp-multisite-dashboard' ),
					'pill'         => array( 'text' => __( '已安装', 'wp-multisite-dashboard' ), 'state' => 'warn' ),
					'control_html' => SettingsToolsTabs::activate_companion_form_html( 'wp-china-yes', 'overview', __( '启用插件', 'wp-multisite-dashboard' ), 'wpmud_activate_companion', SettingsPage::ACTIVATE_NONCE, 'ghost' ),
				) );
			} elseif ( method_exists( '\\Wenpai_Admin_UI', 'unlock_gate' ) ) {
				\Wenpai_Admin_UI::unlock_gate( array(
					'requires_plugin' => 'wp-china-yes',
					'feature_title'   => __( '启用文派叶子后解锁全网白标定制', 'wp-multisite-dashboard' ),
					'feature_desc'    => __( '支持自定义品牌名称、主色、标志图片与页脚文字。', 'wp-multisite-dashboard' ),
					'cta_label'       => __( '查看详情', 'wp-multisite-dashboard' ),
					'manage_label'    => __( '打开设置', 'wp-multisite-dashboard' ),
				) );
			}
			\Wenpai_Admin_UI::card_close();
		}
		echo '</div>';
	}

	/**
	 * Tab 2: Composable Widgets & Presets (WPCY `.choice-cards` + WPBridge-style Weixiaoduo auth row).
	 */
	private function render_widgets_tab(): void {
		$presets     = $this->registry->get_presets();
		$active_id   = $this->registry->get_active_preset_id();
		$account     = $this->account_gate->get_wxd_account_status();
		$brand       = $this->account_gate->get_brand_identity();
		$hide_wl     = ! empty( $brand['hide_vendor_links'] );
		$suite_match = $this->account_gate->detect_suite_edition();
		$net_all     = $this->registry->get_widgets( 'network' );
		$sub_all     = $this->registry->get_widgets( 'subsite' );
		$net_enabled = array_column( $this->registry->get_active_widgets( 'network' ), 'id' );
		$sub_enabled = array_column( $this->registry->get_active_widgets( 'subsite' ), 'id' );

		$this->open_form( 'widgets' );
		echo '<input type="hidden" name="active_preset" id="wpmud-active-preset-input" value="' . esc_attr( $active_id ) . '" />';

		if ( class_exists( '\\Wenpai_Admin_UI', false ) ) {
			\Wenpai_Admin_UI::card_open( array(
				'title' => __( '仪表盘预设', 'wp-multisite-dashboard' ),
				'sub'   => __( '选择一套基础组合后，仍可在下方按需增删与排序。', 'wp-multisite-dashboard' ),
				'tile'  => false,
			) );
		}
		echo '<div class="wpmud-choice-wrap"><div class="choice-cards wpmud-choice-two">';
		foreach ( $presets as $preset ) {
			if ( 'wenpai' === (string) $preset['tier'] ) {
				WeixiaoduoAuthSection::render_choice_card( $preset, $preset['id'] === $active_id );
			}
		}
		echo '</div></div>';
		WeixiaoduoAuthSection::render_row_and_cards( $presets, $active_id, $account, $suite_match, $hide_wl );
		if ( class_exists( '\\Wenpai_Admin_UI', false ) ) { \Wenpai_Admin_UI::card_close(); }

		if ( class_exists( '\\Wenpai_Admin_UI', false ) ) {
			$scope_seg = '<div class="wpmud-scope-tabs" role="tablist">'
				. '<button type="button" role="tab" aria-selected="true" class="wpmud-scope-tab on" data-wpmud-scope-tab="network">' . esc_html__( '网络仪表盘', 'wp-multisite-dashboard' ) . '</button>'
				. '<button type="button" role="tab" aria-selected="false" class="wpmud-scope-tab" data-wpmud-scope-tab="subsite">' . esc_html__( '子站工作台', 'wp-multisite-dashboard' ) . '</button>'
				. '</div>';
			\Wenpai_Admin_UI::card_open( array(
				'title'             => __( '挂件显示与排序', 'wp-multisite-dashboard' ),
				'sub'               => __( '关闭的挂件不执行任何查询；在仪表盘页内同样支持直接拖拽排版。', 'wp-multisite-dashboard' ),
				'tile'              => false,
				'head_control_html' => $scope_seg,
			) );
		}
		echo '<div data-wpmud-scope-panel="network"><ul class="wpmud-kit-list" data-wpmud-sortable="network">';
		$this->render_widget_rows( $net_all, $net_enabled, 'network_widgets[]' );
		echo '</ul></div><div data-wpmud-scope-panel="subsite" hidden><ul class="wpmud-kit-list" data-wpmud-sortable="subsite">';
		$this->render_widget_rows( $sub_all, $sub_enabled, 'subsite_widgets[]' );
		echo '</ul></div>';
		self::primary_save_foot();
		if ( class_exists( '\\Wenpai_Admin_UI', false ) ) { \Wenpai_Admin_UI::card_close(); }
		echo '</form>';
		if ( ! $hide_wl ) { WeixiaoduoAuthSection::render_hidden_forms(); }
	}

	private function render_widget_rows( array $all, array $enabled, string $input_name ): void {
		$ordered = array();
		foreach ( $enabled as $eid ) { if ( isset( $all[ $eid ] ) ) { $ordered[ $eid ] = $all[ $eid ]; } }
		foreach ( $all as $id => $w ) { if ( ! isset( $ordered[ $id ] ) ) { $ordered[ $id ] = $w; } }
		foreach ( $ordered as $id => $w ) {
			$checked = in_array( $id, $enabled, true );
			$tip     = class_exists( '\\Wenpai_Admin_UI', false ) ? \Wenpai_Admin_UI::tip_html( (string) $w['description'] ) : '';
			$sw      = '<span class="wenpai-switch"><input type="checkbox" role="switch" class="wenpai-switch__input" name="' . esc_attr( $input_name ) . '" value="' . esc_attr( (string) $id ) . '" aria-label="' . esc_attr( (string) $w['title'] ) . '"' . checked( $checked, true, false ) . '><span class="wenpai-switch__track" aria-hidden="true"></span></span>';
			echo '<li class="wpmud-kit-list-item" data-widget-id="' . esc_attr( (string) $id ) . '">';
			echo '<div class="wpmud-kit-list-title"><span>' . esc_html( (string) $w['title'] ) . '</span>' . $tip . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<div class="wpmud-kit-list-ctrl"><span class="wpmud-order-btns"><button type="button" class="btn btn-ghost btn-sm" data-wpmud-move="up" aria-label="' . esc_attr__( '上移', 'wp-multisite-dashboard' ) . '">↑</button><button type="button" class="btn btn-ghost btn-sm" data-wpmud-move="down" aria-label="' . esc_attr__( '下移', 'wp-multisite-dashboard' ) . '">↓</button></span>' . $sw . '</div></li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Tab 3: Client Workspace (official kit `.field` rows, progressive disclosure, one primary save button).
	 */
	private function render_workspace_tab( array $opts ): void {
		$ann          = is_array( $opts['announcement'] ?? null ) ? $opts['announcement'] : array();
		$contact      = is_array( $opts['contact_info'] ?? null ) ? $opts['contact_info'] : array();
		$roles        = is_array( $opts['isolated_roles'] ?? null ) ? $opts['isolated_roles'] : array();
		$hidden       = is_array( $opts['hidden_system_widgets'] ?? null ) ? $opts['hidden_system_widgets'] : array();
		$hidden_menus = is_array( $opts['client_hidden_menus'] ?? null ) ? $opts['client_hidden_menus'] : array();
		$quick_links  = is_array( $opts['quick_links'] ?? null ) ? $opts['quick_links'] : array();
		$iso_on       = ! empty( $opts['role_isolation_enabled'] );
		$ann_on       = ! empty( $ann['enabled'] );

		$this->open_form( 'workspace' );
		if ( class_exists( '\\Wenpai_Admin_UI', false ) ) {
			\Wenpai_Admin_UI::card_open( array( 'title' => __( '角色隔离', 'wp-multisite-dashboard' ), 'tile' => false ) );
			\Wenpai_Admin_UI::row( array(
				'icon'         => 'shield-check',
				'title'        => __( '客户角色菜单隔离', 'wp-multisite-dashboard' ),
				'tip'          => __( '为子站长、店铺经理或内容运营隐藏复杂技术菜单，网络超级管理员始终不受任何影响。', 'wp-multisite-dashboard' ),
				'control_html' => self::switch_control( 'wpmud-role-iso', 'role_isolation_enabled', $iso_on, false, array( 'data-wpmud-toggle-target' => 'wpmud-iso-fields' ) ),
			) );
		}
		?>
		<div id="wpmud-iso-fields" data-wenpai-when="#wpmud-role-iso"<?php echo $iso_on ? '' : ' hidden'; ?>>
			<input type="hidden" name="wpmud_hidden_menus_present" value="1" />
			<div class="field"><span class="field-label"><?php esc_html_e( '适用子站角色', 'wp-multisite-dashboard' ); ?></span><div class="field-ctl wpmud-chk-group">
				<?php foreach ( RoleIsolation::selectable_roles() as $rk => $rl ) : ?>
					<label class="chk"><input type="checkbox" name="isolated_roles[]" value="<?php echo esc_attr( $rk ); ?>" <?php checked( in_array( $rk, $roles, true ) ); ?> /><span><?php echo esc_html( $rl ); ?></span></label>
				<?php endforeach; ?>
			</div></div>
			<div class="field"><span class="field-label"><?php esc_html_e( '对隔离角色隐藏菜单', 'wp-multisite-dashboard' ); ?></span><div class="field-ctl wpmud-chk-group">
				<?php foreach ( RoleIsolation::selectable_hidden_menus() as $mk => $ml ) : ?>
					<label class="chk"><input type="checkbox" name="client_hidden_menus[]" value="<?php echo esc_attr( $mk ); ?>" <?php checked( in_array( $mk, $hidden_menus, true ) ); ?> /><span><?php echo esc_html( $ml ); ?></span></label>
				<?php endforeach; ?>
			</div></div>
			<div class="field"><span class="field-label"><?php esc_html_e( '隐藏原生小工具', 'wp-multisite-dashboard' ); ?></span><div class="field-ctl wpmud-chk-group">
				<?php foreach ( array( 'dashboard_primary' => __( 'WordPress 活动与新闻', 'wp-multisite-dashboard' ), 'dashboard_quick_press' => __( '快速草稿', 'wp-multisite-dashboard' ), 'dashboard_site_health' => __( '站点健康状态', 'wp-multisite-dashboard' ), 'network_dashboard_right_now' => __( '网络「此刻」概览', 'wp-multisite-dashboard' ) ) as $wk => $wl ) : ?>
					<label class="chk"><input type="checkbox" name="hidden_system_widgets[]" value="<?php echo esc_attr( $wk ); ?>" <?php checked( in_array( $wk, $hidden, true ) ); ?> /><span><?php echo esc_html( $wl ); ?></span></label>
				<?php endforeach; ?>
			</div></div>
		</div>
		<?php
		if ( class_exists( '\\Wenpai_Admin_UI', false ) ) {
			\Wenpai_Admin_UI::card_close();
			\Wenpai_Admin_UI::card_open( array( 'title' => __( '总部公告与专属顾问', 'wp-multisite-dashboard' ), 'tile' => false ) );
			\Wenpai_Admin_UI::row( array(
				'icon'         => 'inbox',
				'title'        => __( '子站仪表盘总部公告', 'wp-multisite-dashboard' ),
				'tip'          => __( '开启后统一展示在子站工作台的「总部公告」卡片中。', 'wp-multisite-dashboard' ),
				'control_html' => self::switch_control( 'wpmud-ann-enabled', 'announcement[enabled]', $ann_on, false, array( 'data-wpmud-toggle-target' => 'wpmud-ann-fields' ) ),
			) );
		}
		?>
		<div id="wpmud-ann-fields" data-wenpai-when="#wpmud-ann-enabled"<?php echo $ann_on ? '' : ' hidden'; ?>>
			<div class="field wenpai-field--center"><label class="field-label" for="wpmud-ann-title"><?php esc_html_e( '公告标题', 'wp-multisite-dashboard' ); ?></label><div class="field-ctl"><input id="wpmud-ann-title" type="text" name="announcement[title]" value="<?php echo esc_attr( (string) ( $ann['title'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( '例如：本周五凌晨系统例行维护通知', 'wp-multisite-dashboard' ); ?>" /></div></div>
			<div class="field"><label class="field-label" for="wpmud-ann-body"><?php esc_html_e( '公告正文', 'wp-multisite-dashboard' ); ?></label><div class="field-ctl"><textarea id="wpmud-ann-body" name="announcement[body]" rows="3"><?php echo esc_textarea( (string) ( $ann['body'] ?? '' ) ); ?></textarea></div></div>
		</div>
		<?php
		foreach ( array(
			array( 'wpmud-ct-name', 'text', 'name', __( '专属顾问 / 服务团队', 'wp-multisite-dashboard' ) ),
			array( 'wpmud-ct-email', 'email', 'email', __( '支持邮箱', 'wp-multisite-dashboard' ) ),
			array( 'wpmud-ct-phone', 'text', 'phone', __( '联系电话', 'wp-multisite-dashboard' ) ),
			array( 'wpmud-ct-wechat', 'text', 'wechat', __( '微信联系', 'wp-multisite-dashboard' ) ),
		) as $cf ) {
			echo '<div class="field wenpai-field--center"><label class="field-label" for="' . esc_attr( $cf[0] ) . '">' . esc_html( $cf[3] ) . '</label><div class="field-ctl"><input id="' . esc_attr( $cf[0] ) . '" class="wpmud-row-input" type="' . esc_attr( $cf[1] ) . '" name="contact_info[' . esc_attr( $cf[2] ) . ']" value="' . esc_attr( (string) ( $contact[ $cf[2] ] ?? '' ) ) . '" /></div></div>';
		}
		if ( class_exists( '\\Wenpai_Admin_UI', false ) ) { \Wenpai_Admin_UI::card_close(); }
		WorkspaceQuickLinksSection::render_card( $quick_links );
		echo '</form>';
	}
}
