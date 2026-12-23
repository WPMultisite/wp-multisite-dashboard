<?php
/**
 * Renders the 5 settings tabs inside `.wenpai-app` (`appearance`, `widgets`, `workspace`, `ecosystem`, `tools`).
 *
 * Strictly uses semantic classes and zero internal codes or backend jargon in user-facing copy.
 *
 * @package WPMU_Dashboard\Admin
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Admin;

use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Data\DataProviderInterface;
use WPMU_Dashboard\Ecosystem\AccountGate;
use WPMU_Dashboard\Ecosystem\SuiteIntegration;
use WPMU_Dashboard\Security\SettingsExportImport;
use WPMU_Dashboard\Skin\BypassGuard;
use WPMU_Dashboard\Widgets\WidgetRegistry;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Tab content renderers for the network settings console.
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

	/**
	 * Dispatches rendering for a given tab ID.
	 *
	 * @param string $tab      Active tab slug.
	 * @param string $base_url Base settings page URL.
	 * @return void
	 */
	public function render_tab( string $tab, string $base_url ): void {
		$opts = Options::get_all();
		if ( 'appearance' === $tab ) {
			$this->render_appearance_tab( $opts );
		} elseif ( 'widgets' === $tab ) {
			$this->render_widgets_tab( $opts );
		} elseif ( 'workspace' === $tab ) {
			$this->render_workspace_tab( $opts );
		} elseif ( 'ecosystem' === $tab ) {
			SettingsToolsTabs::render_ecosystem_tab( $this->suite, $this->account_gate, $opts );
		} else {
			SettingsToolsTabs::render_tools_tab( $this->provider, $opts );
		}
	}

	private function open_form( string $tab ): void {
		$action = function_exists( 'admin_url' ) ? (string) admin_url( 'admin-post.php' ) : '';
		echo '<form method="post" action="' . esc_url( $action ) . '" class="wpmud-set-form">';
		echo '<input type="hidden" name="action" value="wpmud_save_settings" />';
		echo '<input type="hidden" name="wpmud_tab" value="' . esc_attr( $tab ) . '" />';
		if ( function_exists( 'wp_nonce_field' ) ) {
			wp_nonce_field( SettingsPage::NONCE_ACTION );
		}
	}

	private function close_form(): void {
		echo '<div class="wpmud-set-actions"><button type="submit" class="wpmud-set-btn is-primary">' . esc_html__( '保存设置', 'wp-multisite-dashboard' ) . '</button></div></form>';
	}

	/**
	 * Tab 1: Appearance, Live Mini-Admin Previewer, BypassGuard status, and WPCY white-label.
	 *
	 * @param array<string, mixed> $opts Current network options.
	 * @return void
	 */
	private function render_appearance_tab( array $opts ): void {
		$wl_gate = $this->suite->get_whitelabel_gate();
		$wl      = is_array( $opts['whitelabel'] ?? null ) ? $opts['whitelabel'] : array();
		$brand   = $this->account_gate->get_brand_identity();

		$this->open_form( 'appearance' );
		?>
		<section class="wpmud-set-card">
			<div class="wpmud-set-card-head">
				<div>
					<h2 class="wpmud-set-title"><?php esc_html_e( '现代后台外观与实时预览', 'wp-multisite-dashboard' ); ?></h2>
					<p class="wpmud-set-desc"><?php esc_html_e( '继承 WordPress 与 WooCommerce 原生样式体系，仅以轻量变量微调层次感，确保跨版本高兼容。', 'wp-multisite-dashboard' ); ?></p>
				</div>
			</div>
			<div class="wpmud-preview-layout">
				<div class="wpmud-preview-controls">
					<label class="wpmud-toggle-row">
						<input type="checkbox" name="skin_enabled" value="1" <?php checked( ! empty( $opts['skin_enabled'] ) ); ?> data-wpmud-preview="skin" />
						<span>
							<span class="wpmud-field-label"><?php esc_html_e( '启用现代多站点后台外观', 'wp-multisite-dashboard' ); ?></span>
							<span class="wpmud-field-help"><?php esc_html_e( '开启后为后台提供干净克制的现代视觉层次；任一用户可在个人资料中单独退回原生外观。', 'wp-multisite-dashboard' ); ?></span>
						</span>
					</label>
					<label class="wpmud-toggle-row">
						<input type="checkbox" name="switcher_enabled" value="1" <?php checked( ! empty( $opts['switcher_enabled'] ) ); ?> />
						<span>
							<span class="wpmud-field-label"><?php esc_html_e( '启用顶栏搜索式站点切换器', 'wp-multisite-dashboard' ); ?></span>
							<span class="wpmud-field-help"><?php esc_html_e( '支持 Ctrl/Cmd + K 快速检索、星标收藏与最近访问，并与多站点核心插件自动避让。', 'wp-multisite-dashboard' ); ?></span>
						</span>
					</label>
					<div class="wpmud-bypass-note">
						<span class="wpmud-field-label"><?php esc_html_e( '第三方页面自动旁路保护', 'wp-multisite-dashboard' ); ?></span>
						<span class="wpmud-field-help"><?php esc_html_e( '在 WooCommerce、Elementor、区块编辑器、定制器及独立设置页自动停用外层外观覆盖，避免样式冲突。', 'wp-multisite-dashboard' ); ?></span>
					</div>
				</div>
				<div class="wpmud-mini-admin" data-wpmud-mini-admin="1" data-skin="<?php echo ! empty( $opts['skin_enabled'] ) ? 'on' : 'off'; ?>">
					<div class="wpmud-mini-bar">
						<span class="wpmud-mini-brand" data-wpmud-preview-brand="1"><?php echo esc_html( $brand['brand_name'] ); ?></span>
						<span class="wpmud-mini-kbd">⌘K</span>
					</div>
					<div class="wpmud-mini-body">
						<div class="wpmud-mini-nav">
							<span class="is-active"></span><span></span><span></span><span></span>
						</div>
						<div class="wpmud-mini-canvas">
							<div class="wpmud-mini-kpis"><span></span><span></span><span></span></div>
							<div class="wpmud-mini-cards"><span class="is-wide"></span><span></span></div>
						</div>
					</div>
				</div>
			</div>
		</section>

		<section class="wpmud-set-card">
			<div class="wpmud-set-card-head">
				<div>
					<h2 class="wpmud-set-title"><?php esc_html_e( '品牌白标定制', 'wp-multisite-dashboard' ); ?></h2>
					<p class="wpmud-set-desc"><?php esc_html_e( '启用后全面替换为您的企业品牌名称、主色与页脚文字，不露出任何插件厂商标识。', 'wp-multisite-dashboard' ); ?></p>
				</div>
				<span class="wpmud-set-pill <?php echo ! empty( $wl_gate['unlocked'] ) ? 'is-ok' : 'is-mute'; ?>">
					<?php echo esc_html( ! empty( $wl_gate['unlocked'] ) ? __( '已由文派叶子解锁', 'wp-multisite-dashboard' ) : __( '需安装文派叶子解锁', 'wp-multisite-dashboard' ) ); ?>
				</span>
			</div>
			<?php if ( empty( $wl_gate['unlocked'] ) ) : ?>
				<p class="wpmud-set-notice"><?php esc_html_e( '当前未检测到文派叶子（WP-China-Yes）。安装并启用文派叶子后，白标名称、自定义主色与页脚替换将自动生效。', 'wp-multisite-dashboard' ); ?></p>
			<?php endif; ?>
			<div class="wpmud-field-grid">
				<label class="wpmud-toggle-row wpmud-col-full">
					<input type="checkbox" name="whitelabel[enabled]" value="1" <?php checked( ! empty( $wl['enabled'] ) ); ?> <?php disabled( empty( $wl_gate['unlocked'] ) ); ?> />
					<span class="wpmud-field-label"><?php esc_html_e( '开启网络白标模式', 'wp-multisite-dashboard' ); ?></span>
				</label>
				<label class="wpmud-field">
					<span class="wpmud-field-label"><?php esc_html_e( '自定义品牌名称', 'wp-multisite-dashboard' ); ?></span>
					<input type="text" name="whitelabel[brand_name]" value="<?php echo esc_attr( (string) ( $wl['brand_name'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( '例如：星云站群管理平台', 'wp-multisite-dashboard' ); ?>" data-wpmud-preview="brand" />
				</label>
				<label class="wpmud-field">
					<span class="wpmud-field-label"><?php esc_html_e( '自定义品牌主色（Hex）', 'wp-multisite-dashboard' ); ?></span>
					<input type="text" name="whitelabel[accent_color]" value="<?php echo esc_attr( (string) ( $wl['accent_color'] ?? '' ) ); ?>" placeholder="#3858e9" data-wpmud-preview="accent" />
				</label>
				<label class="wpmud-field">
					<span class="wpmud-field-label"><?php esc_html_e( '品牌标志图片 URL', 'wp-multisite-dashboard' ); ?></span>
					<input type="url" name="whitelabel[logo_url]" value="<?php echo esc_attr( (string) ( $wl['logo_url'] ?? '' ) ); ?>" placeholder="https://example.com/logo.png" />
				</label>
				<label class="wpmud-field">
					<span class="wpmud-field-label"><?php esc_html_e( '后台页脚品牌文字', 'wp-multisite-dashboard' ); ?></span>
					<input type="text" name="whitelabel[footer_text]" value="<?php echo esc_attr( (string) ( $wl['footer_text'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( '由企业数字化中心维护', 'wp-multisite-dashboard' ); ?>" />
				</label>
			</div>
		</section>
		<?php
		$this->close_form();
	}

	/**
	 * Tab 2: Composable Widgets & Edition Presets (Scheme 1 Weixiaoduo account gate).
	 *
	 * @param array<string, mixed> $opts Current options.
	 * @return void
	 */
	private function render_widgets_tab( array $opts ): void {
		$presets      = $this->registry->get_presets();
		$active_id    = $this->registry->get_active_preset_id();
		$account      = $this->account_gate->get_wxd_account_status();
		$recommended  = $this->account_gate->recommend_preset();
		$net_all      = $this->registry->get_widgets( 'network' );
		$sub_all      = $this->registry->get_widgets( 'subsite' );
		$net_enabled  = array_column( $this->registry->get_active_widgets( 'network' ), 'id' );
		$sub_enabled  = array_column( $this->registry->get_active_widgets( 'subsite' ), 'id' );
		$recipe_json  = wp_json_encode(
			array(
				'preset'  => $active_id,
				'network' => $net_enabled,
				'subsite' => $sub_enabled,
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
		);

		$this->open_form( 'widgets' );
		?>
		<input type="hidden" name="active_preset" id="wpmud-active-preset-input" value="<?php echo esc_attr( $active_id ); ?>" />

		<section class="wpmud-set-card">
			<div class="wpmud-set-card-head">
				<div>
					<h2 class="wpmud-set-title"><?php esc_html_e( '文派多站点预设（开源默认可用）', 'wp-multisite-dashboard' ); ?></h2>
					<p class="wpmud-set-desc"><?php echo esc_html( $recommended['reason'] ); ?></p>
				</div>
			</div>
			<div class="wpmud-preset-grid">
				<?php foreach ( $presets as $preset ) : ?>
					<?php if ( 'wenpai' !== (string) $preset['tier'] ) { continue; } ?>
					<?php $is_cur = ( $preset['id'] === $active_id ); ?>
					<button type="button" class="wpmud-preset-card <?php echo $is_cur ? 'is-selected' : ''; ?>" data-wpmud-preset="<?php echo esc_attr( (string) $preset['id'] ); ?>" data-unlocked="1">
						<span class="wpmud-preset-top">
							<span class="wpmud-preset-name"><?php echo esc_html( (string) $preset['name'] ); ?></span>
							<?php if ( ! empty( $preset['recommended'] ) ) : ?>
								<span class="wpmud-set-pill is-accent"><?php esc_html_e( '推荐', 'wp-multisite-dashboard' ); ?></span>
							<?php elseif ( $is_cur ) : ?>
								<span class="wpmud-set-pill is-ok"><?php esc_html_e( '当前方案', 'wp-multisite-dashboard' ); ?></span>
							<?php endif; ?>
						</span>
						<span class="wpmud-preset-desc"><?php echo esc_html( (string) $preset['description'] ); ?></span>
					</button>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="wpmud-set-card">
			<div class="wpmud-set-card-head">
				<div>
					<h2 class="wpmud-set-title"><?php esc_html_e( '薇晓朵站群版本预设', 'wp-multisite-dashboard' ); ?></h2>
					<p class="wpmud-set-desc"><?php esc_html_e( '面向商业站群交付场景的预置挂件组合，仅在连接 weixiaoduo.com 账号后可选。', 'wp-multisite-dashboard' ); ?></p>
				</div>
				<?php if ( $account['connected'] ) : ?>
					<span class="wpmud-set-pill is-ok"><?php echo esc_html( sprintf( __( '已连接：%s', 'wp-multisite-dashboard' ), $account['account_label'] ) ); ?></span>
				<?php else : ?>
					<a class="wpmud-set-btn is-ghost" href="<?php echo esc_url( $account['connect_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( '连接 weixiaoduo.com 账号', 'wp-multisite-dashboard' ); ?></a>
				<?php endif; ?>
			</div>
			<div class="wpmud-preset-grid">
				<?php foreach ( $presets as $preset ) : ?>
					<?php if ( 'weixiaoduo' !== (string) $preset['tier'] ) { continue; } ?>
					<?php $is_cur = ( $preset['id'] === $active_id ); ?>
					<?php $unlocked = ! empty( $preset['unlocked'] ); ?>
					<button type="button" class="wpmud-preset-card <?php echo $is_cur ? 'is-selected' : ''; ?> <?php echo $unlocked ? '' : 'is-locked'; ?>" data-wpmud-preset="<?php echo esc_attr( (string) $preset['id'] ); ?>" data-unlocked="<?php echo $unlocked ? '1' : '0'; ?>" <?php disabled( ! $unlocked ); ?>>
						<span class="wpmud-preset-top">
							<span class="wpmud-preset-name"><?php echo esc_html( (string) $preset['name'] ); ?></span>
							<?php if ( ! $unlocked ) : ?>
								<span class="wpmud-set-pill is-mute"><?php echo esc_html( (string) $preset['lock_reason'] ); ?></span>
							<?php elseif ( ! empty( $preset['recommended'] ) ) : ?>
								<span class="wpmud-set-pill is-accent"><?php esc_html_e( '推荐', 'wp-multisite-dashboard' ); ?></span>
							<?php elseif ( $is_cur ) : ?>
								<span class="wpmud-set-pill is-ok"><?php esc_html_e( '当前方案', 'wp-multisite-dashboard' ); ?></span>
							<?php endif; ?>
						</span>
						<span class="wpmud-preset-desc"><?php echo esc_html( (string) $preset['description'] ); ?></span>
					</button>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="wpmud-set-card">
			<div class="wpmud-set-card-head">
				<div>
					<h2 class="wpmud-set-title"><?php esc_html_e( '自由拼装与排序', 'wp-multisite-dashboard' ); ?></h2>
					<p class="wpmud-set-desc"><?php esc_html_e( '勾选启用需要的挂件并调整展示顺序；关闭的挂件不会执行任何数据库查询。', 'wp-multisite-dashboard' ); ?></p>
				</div>
				<button type="button" class="wpmud-set-btn is-ghost" data-wpmud-copy-recipe="1"><?php esc_html_e( '复制组合 JSON', 'wp-multisite-dashboard' ); ?></button>
			</div>
			<div class="wpmud-composer-cols">
				<div>
					<h3 class="wpmud-sub-heading"><?php esc_html_e( '网络仪表盘挂件', 'wp-multisite-dashboard' ); ?></h3>
					<ul class="wpmud-widget-list" data-wpmud-sortable="network">
						<?php $this->render_widget_checklist( $net_all, $net_enabled, 'network_widgets[]' ); ?>
					</ul>
				</div>
				<div>
					<h3 class="wpmud-sub-heading"><?php esc_html_e( '子站工作台挂件', 'wp-multisite-dashboard' ); ?></h3>
					<ul class="wpmud-widget-list" data-wpmud-sortable="subsite">
						<?php $this->render_widget_checklist( $sub_all, $sub_enabled, 'subsite_widgets[]' ); ?>
					</ul>
				</div>
			</div>
			<pre class="wpmud-recipe-pre" id="wpmud-recipe-json"><?php echo esc_html( (string) $recipe_json ); ?></pre>
		</section>
		<?php
		$this->close_form();
	}

	private function render_widget_checklist( array $all, array $enabled, string $input_name ): void {
		$ordered = array();
		foreach ( $enabled as $eid ) {
			if ( isset( $all[ $eid ] ) ) {
				$ordered[ $eid ] = $all[ $eid ];
			}
		}
		foreach ( $all as $id => $w ) {
			if ( ! isset( $ordered[ $id ] ) ) {
				$ordered[ $id ] = $w;
			}
		}
		foreach ( $ordered as $id => $w ) {
			$checked = in_array( $id, $enabled, true );
			?>
			<li class="wpmud-widget-item" data-widget-id="<?php echo esc_attr( (string) $id ); ?>">
				<label class="wpmud-widget-check">
					<input type="checkbox" name="<?php echo esc_attr( $input_name ); ?>" value="<?php echo esc_attr( (string) $id ); ?>" <?php checked( $checked ); ?> />
					<span>
						<span class="wpmud-field-label"><?php echo esc_html( (string) $w['title'] ); ?></span>
						<span class="wpmud-field-help"><?php echo esc_html( (string) $w['description'] ); ?></span>
					</span>
				</label>
				<span class="wpmud-order-btns">
					<button type="button" class="wpmud-ord-btn" data-wpmud-move="up" aria-label="<?php esc_attr_e( '上移', 'wp-multisite-dashboard' ); ?>">↑</button>
					<button type="button" class="wpmud-ord-btn" data-wpmud-move="down" aria-label="<?php esc_attr_e( '下移', 'wp-multisite-dashboard' ); ?>">↓</button>
				</span>
			</li>
			<?php
		}
	}

	private function render_workspace_tab( array $opts ): void {
		$ann     = is_array( $opts['announcement'] ?? null ) ? $opts['announcement'] : array();
		$contact = is_array( $opts['contact_info'] ?? null ) ? $opts['contact_info'] : array();
		$roles   = is_array( $opts['isolated_roles'] ?? null ) ? $opts['isolated_roles'] : array();
		$hidden  = is_array( $opts['hidden_system_widgets'] ?? null ) ? $opts['hidden_system_widgets'] : array();

		$this->open_form( 'workspace' );
		?>
		<section class="wpmud-set-card">
			<h2 class="wpmud-set-title"><?php esc_html_e( '客户角色隔离与精简', 'wp-multisite-dashboard' ); ?></h2>
			<p class="wpmud-set-desc"><?php esc_html_e( '为子站运营或店铺管理员隐藏复杂技术菜单，超级管理员始终不受影响。', 'wp-multisite-dashboard' ); ?></p>
			<label class="wpmud-toggle-row">
				<input type="checkbox" name="role_isolation_enabled" value="1" <?php checked( ! empty( $opts['role_isolation_enabled'] ) ); ?> />
				<span class="wpmud-field-label"><?php esc_html_e( '启用客户角色菜单隔离', 'wp-multisite-dashboard' ); ?></span>
			</label>
			<div class="wpmud-check-group">
				<?php foreach ( array( 'editor' => __( '编辑', 'wp-multisite-dashboard' ), 'author' => __( '作者', 'wp-multisite-dashboard' ), 'shop_manager' => __( '店铺经理', 'wp-multisite-dashboard' ) ) as $rk => $rl ) : ?>
					<label class="wpmud-inline-check"><input type="checkbox" name="isolated_roles[]" value="<?php echo esc_attr( $rk ); ?>" <?php checked( in_array( $rk, $roles, true ) ); ?> /> <?php echo esc_html( $rl ); ?></label>
				<?php endforeach; ?>
			</div>
			<div class="wpmud-check-group">
				<?php foreach ( array( 'dashboard_primary' => __( '隐藏 WordPress 活动与新闻', 'wp-multisite-dashboard' ), 'dashboard_quick_press' => __( '隐藏快速草稿', 'wp-multisite-dashboard' ), 'dashboard_site_health' => __( '隐藏站点健康卡片', 'wp-multisite-dashboard' ) ) as $wk => $wl ) : ?>
					<label class="wpmud-inline-check"><input type="checkbox" name="hidden_system_widgets[]" value="<?php echo esc_attr( $wk ); ?>" <?php checked( in_array( $wk, $hidden, true ) ); ?> /> <?php echo esc_html( $wl ); ?></label>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="wpmud-set-card">
			<h2 class="wpmud-set-title"><?php esc_html_e( '总部公告与专属支持', 'wp-multisite-dashboard' ); ?></h2>
			<div class="wpmud-field-grid">
				<label class="wpmud-toggle-row wpmud-col-full">
					<input type="checkbox" name="announcement[enabled]" value="1" <?php checked( ! empty( $ann['enabled'] ) ); ?> />
					<span class="wpmud-field-label"><?php esc_html_e( '在全部子站仪表盘显示总部公告', 'wp-multisite-dashboard' ); ?></span>
				</label>
				<label class="wpmud-field wpmud-col-full">
					<span class="wpmud-field-label"><?php esc_html_e( '公告标题', 'wp-multisite-dashboard' ); ?></span>
					<input type="text" name="announcement[title]" value="<?php echo esc_attr( (string) ( $ann['title'] ?? '' ) ); ?>" />
				</label>
				<label class="wpmud-field wpmud-col-full">
					<span class="wpmud-field-label"><?php esc_html_e( '公告正文', 'wp-multisite-dashboard' ); ?></span>
					<textarea name="announcement[body]" rows="3"><?php echo esc_textarea( (string) ( $ann['body'] ?? '' ) ); ?></textarea>
				</label>
				<label class="wpmud-field">
					<span class="wpmud-field-label"><?php esc_html_e( '顾问 / 服务团队名称', 'wp-multisite-dashboard' ); ?></span>
					<input type="text" name="contact_info[name]" value="<?php echo esc_attr( (string) ( $contact['name'] ?? '' ) ); ?>" />
				</label>
				<label class="wpmud-field">
					<span class="wpmud-field-label"><?php esc_html_e( '支持邮箱', 'wp-multisite-dashboard' ); ?></span>
					<input type="email" name="contact_info[email]" value="<?php echo esc_attr( (string) ( $contact['email'] ?? '' ) ); ?>" />
				</label>
				<label class="wpmud-field">
					<span class="wpmud-field-label"><?php esc_html_e( '联系电话', 'wp-multisite-dashboard' ); ?></span>
					<input type="text" name="contact_info[phone]" value="<?php echo esc_attr( (string) ( $contact['phone'] ?? '' ) ); ?>" />
				</label>
				<label class="wpmud-field">
					<span class="wpmud-field-label"><?php esc_html_e( '微信联系', 'wp-multisite-dashboard' ); ?></span>
					<input type="text" name="contact_info[wechat]" value="<?php echo esc_attr( (string) ( $contact['wechat'] ?? '' ) ); ?>" />
				</label>
			</div>
		</section>
		<?php
		$this->close_form();
	}
}
