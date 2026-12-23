<?php
/**
 * Renders the Ecosystem and Tools tabs plus POST field extraction for SettingsPage.
 *
 * Extracted from SettingsTabs to keep every PHP file comfortably under 400 lines.
 *
 * @package WPMU_Dashboard\Admin
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Admin;

use WPMU_Dashboard\Data\DataProviderInterface;
use WPMU_Dashboard\Ecosystem\AccountGate;
use WPMU_Dashboard\Ecosystem\SuiteIntegration;
use WPMU_Dashboard\Security\SettingsExportImport;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Renders Ecosystem & Tools tabs and extracts sanitized tab patches from POST payloads.
 */
final class SettingsToolsTabs {

	/**
	 * Extracts sanitized patch fields for a submitted settings tab.
	 *
	 * @param string               $tab  Submitted tab ID.
	 * @param array<string, mixed> $post Raw POST array.
	 * @return array<string, mixed>
	 */
	public static function extract_tab_patch( string $tab, array $post ): array {
		if ( 'appearance' === $tab ) {
			$wl_raw = isset( $post['whitelabel'] ) && is_array( $post['whitelabel'] ) ? $post['whitelabel'] : array();
			return array(
				'skin_enabled'     => ! empty( $post['skin_enabled'] ),
				'switcher_enabled' => ! empty( $post['switcher_enabled'] ),
				'whitelabel'       => array(
					'enabled'      => ! empty( $wl_raw['enabled'] ),
					'brand_name'   => isset( $wl_raw['brand_name'] ) ? (string) wp_unslash( $wl_raw['brand_name'] ) : '',
					'logo_url'     => isset( $wl_raw['logo_url'] ) ? (string) wp_unslash( $wl_raw['logo_url'] ) : '',
					'accent_color' => isset( $wl_raw['accent_color'] ) ? (string) wp_unslash( $wl_raw['accent_color'] ) : '',
					'footer_text'  => isset( $wl_raw['footer_text'] ) ? (string) wp_unslash( $wl_raw['footer_text'] ) : '',
				),
			);
		}
		if ( 'widgets' === $tab ) {
			$net_ids = isset( $post['network_widgets'] ) && is_array( $post['network_widgets'] ) ? array_map( 'strval', wp_unslash( $post['network_widgets'] ) ) : array();
			$sub_ids = isset( $post['subsite_widgets'] ) && is_array( $post['subsite_widgets'] ) ? array_map( 'strval', wp_unslash( $post['subsite_widgets'] ) ) : array();
			$patch   = array(
				'widget_layout' => array(
					'network' => $net_ids,
					'subsite' => $sub_ids,
				),
			);
			if ( isset( $post['active_preset'] ) && is_string( $post['active_preset'] ) ) {
				$patch['active_preset'] = (string) wp_unslash( $post['active_preset'] );
			}
			return $patch;
		}
		if ( 'workspace' === $tab ) {
			$roles   = isset( $post['isolated_roles'] ) && is_array( $post['isolated_roles'] ) ? array_map( 'strval', wp_unslash( $post['isolated_roles'] ) ) : array();
			$hidden  = isset( $post['hidden_system_widgets'] ) && is_array( $post['hidden_system_widgets'] ) ? array_map( 'strval', wp_unslash( $post['hidden_system_widgets'] ) ) : array();
			$menus   = isset( $post['client_hidden_menus'] ) && is_array( $post['client_hidden_menus'] ) ? array_map( 'strval', wp_unslash( $post['client_hidden_menus'] ) ) : array();
			$ann     = isset( $post['announcement'] ) && is_array( $post['announcement'] ) ? $post['announcement'] : array();
			$contact = isset( $post['contact_info'] ) && is_array( $post['contact_info'] ) ? $post['contact_info'] : array();
			return array(
				'role_isolation_enabled' => ! empty( $post['role_isolation_enabled'] ),
				'isolated_roles'         => $roles,
				'hidden_system_widgets'  => $hidden,
				'client_hidden_menus'    => $menus,
				'announcement'           => array(
					'enabled' => ! empty( $ann['enabled'] ),
					'title'   => isset( $ann['title'] ) ? (string) wp_unslash( $ann['title'] ) : '',
					'body'    => isset( $ann['body'] ) ? (string) wp_unslash( $ann['body'] ) : '',
				),
				'contact_info'           => array_map(
					static function ( $v ): string {
						return is_scalar( $v ) ? (string) wp_unslash( (string) $v ) : '';
					},
					$contact
				),
			);
		}
		if ( 'ecosystem' === $tab ) {
			return array( 'ai_brief_enabled' => ! empty( $post['ai_brief_enabled'] ) );
		}
		if ( 'tools' === $tab ) {
			return array(
				'snapshot_ttl'             => isset( $post['snapshot_ttl'] ) ? (int) $post['snapshot_ttl'] : 900,
				'delete_data_on_uninstall' => ! empty( $post['delete_data_on_uninstall'] ),
			);
		}
		return array();
	}

	/**
	 * Renders Tab 4: Ecosystem integration & affiliated plugins.
	 *
	 * @param SuiteIntegration     $suite        Ecosystem coordinator.
	 * @param AccountGate          $account_gate Brand resolver.
	 * @param array<string, mixed> $opts         Current options.
	 * @return void
	 */
	public static function render_ecosystem_tab( SuiteIntegration $suite, AccountGate $account_gate, array $opts ): void {
		$eco     = $suite->detect_ecosystem();
		$ai_gate = $suite->get_ai_brief_gate();
		$brand   = $account_gate->get_brand_identity();
		$action  = function_exists( 'admin_url' ) ? (string) admin_url( 'admin-post.php' ) : '';

		echo '<form method="post" action="' . esc_url( $action ) . '" class="wpmud-set-form">';
		echo '<input type="hidden" name="action" value="wpmud_save_settings" /><input type="hidden" name="wpmud_tab" value="ecosystem" />';
		if ( function_exists( 'wp_nonce_field' ) ) {
			wp_nonce_field( SettingsPage::NONCE_ACTION );
		}
		?>
		<section class="wpmud-set-card">
			<h2 class="wpmud-set-title"><?php esc_html_e( '组件联动与每日智能简报', 'wp-multisite-dashboard' ); ?></h2>
			<p class="wpmud-set-desc"><?php esc_html_e( '自动检测同生态组件并无感升级能力，未安装任何附加插件时独立核心仍完整可用。', 'wp-multisite-dashboard' ); ?></p>
			<div class="wpmud-eco-list">
				<div class="wpmud-eco-row"><span><?php esc_html_e( '文派多站点核心（数据源桥接与顶栏避让）', 'wp-multisite-dashboard' ); ?></span><span class="wpmud-set-pill <?php echo ! empty( $eco['wpmultisite-core'] ) ? 'is-ok' : 'is-mute'; ?>"><?php echo esc_html( ! empty( $eco['wpmultisite-core'] ) ? __( '已连接', 'wp-multisite-dashboard' ) : __( '独立模式', 'wp-multisite-dashboard' ) ); ?></span></div>
				<div class="wpmud-eco-row"><span><?php esc_html_e( '文派叶子（白标品牌能力）', 'wp-multisite-dashboard' ); ?></span><span class="wpmud-set-pill <?php echo ! empty( $eco['wp-china-yes'] ) ? 'is-ok' : 'is-mute'; ?>"><?php echo esc_html( ! empty( $eco['wp-china-yes'] ) ? __( '已解锁', 'wp-multisite-dashboard' ) : __( '未安装', 'wp-multisite-dashboard' ) ); ?></span></div>
				<div class="wpmud-eco-row"><span><?php esc_html_e( '文派心思 / WordPress AI Client（每日巡检简报）', 'wp-multisite-dashboard' ); ?></span><span class="wpmud-set-pill <?php echo ! empty( $ai_gate['unlocked'] ) ? 'is-ok' : 'is-mute'; ?>"><?php echo esc_html( ! empty( $ai_gate['unlocked'] ) ? (string) $ai_gate['provider_name'] : __( '未解锁', 'wp-multisite-dashboard' ) ); ?></span></div>
			</div>
			<label class="wpmud-toggle-row">
				<input type="checkbox" name="ai_brief_enabled" value="1" <?php checked( ! empty( $opts['ai_brief_enabled'] ) ); ?> <?php disabled( empty( $ai_gate['unlocked'] ) ); ?> />
				<span class="wpmud-field-label"><?php esc_html_e( '在网络仪表盘启用每日巡检智能简报', 'wp-multisite-dashboard' ); ?></span>
			</label>
		</section>
		<div class="wpmud-set-actions"><button type="submit" class="wpmud-set-btn is-primary"><?php esc_html_e( '保存设置', 'wp-multisite-dashboard' ); ?></button></div>
		</form>
		<?php
		if ( class_exists( '\\Wenpai_Admin_UI', false ) && method_exists( '\\Wenpai_Admin_UI', 'affiliated_plugins' ) ) {
			\Wenpai_Admin_UI::affiliated_plugins(
				array(
					'exclude'    => array( 'wp-multisite-dashboard' ),
					'whitelabel' => ! empty( $brand['hide_vendor_links'] ),
				)
			);
		}
	}

	/**
	 * Renders Tab 5: Tools, snapshot refresh, export/import, and diagnostics.
	 *
	 * @param DataProviderInterface $provider Active provider.
	 * @param array<string, mixed>  $opts     Current options.
	 * @return void
	 */
	public static function render_tools_tab( DataProviderInterface $provider, array $opts ): void {
		$summary    = $provider->get_network_summary();
		$env        = is_array( $summary['environment'] ?? null ) ? $summary['environment'] : array();
		$post_url   = function_exists( 'admin_url' ) ? (string) admin_url( 'admin-post.php' ) : '';
		$export_url = function_exists( 'wp_nonce_url' )
			? (string) wp_nonce_url( $post_url . '?action=wpmud_export_settings', SettingsExportImport::EXPORT_NONCE_ACTION )
			: '#';

		echo '<form method="post" action="' . esc_url( $post_url ) . '" class="wpmud-set-form">';
		echo '<input type="hidden" name="action" value="wpmud_save_settings" /><input type="hidden" name="wpmud_tab" value="tools" />';
		if ( function_exists( 'wp_nonce_field' ) ) {
			wp_nonce_field( SettingsPage::NONCE_ACTION );
		}
		?>
		<section class="wpmud-set-card">
			<h2 class="wpmud-set-title"><?php esc_html_e( '异步快照与卸载策略', 'wp-multisite-dashboard' ); ?></h2>
			<div class="wpmud-field-grid">
				<label class="wpmud-field">
					<span class="wpmud-field-label"><?php esc_html_e( '快照缓存周期（秒）', 'wp-multisite-dashboard' ); ?></span>
					<input type="number" name="snapshot_ttl" min="300" max="86400" value="<?php echo esc_attr( (string) ( $opts['snapshot_ttl'] ?? 900 ) ); ?>" />
				</label>
				<label class="wpmud-toggle-row wpmud-col-full">
					<input type="checkbox" name="delete_data_on_uninstall" value="1" <?php checked( ! empty( $opts['delete_data_on_uninstall'] ) ); ?> />
					<span class="wpmud-field-label"><?php esc_html_e( '卸载插件时清理所有配置与快照缓存', 'wp-multisite-dashboard' ); ?></span>
				</label>
			</div>
		</section>
		<div class="wpmud-set-actions"><button type="submit" class="wpmud-set-btn is-primary"><?php esc_html_e( '保存设置', 'wp-multisite-dashboard' ); ?></button></div>
		</form>

		<section class="wpmud-set-card">
			<h2 class="wpmud-set-title"><?php esc_html_e( '配置导入导出与手动刷新', 'wp-multisite-dashboard' ); ?></h2>
			<div class="wpmud-tool-row">
				<form method="post" action="<?php echo esc_url( $post_url ); ?>">
					<input type="hidden" name="action" value="wpmud_refresh_snapshot" />
					<?php if ( function_exists( 'wp_nonce_field' ) ) { wp_nonce_field( 'wpmud_refresh_snapshot' ); } ?>
					<button type="submit" class="wpmud-set-btn is-ghost"><?php esc_html_e( '立即刷新全网快照', 'wp-multisite-dashboard' ); ?></button>
				</form>
				<a class="wpmud-set-btn is-ghost" href="<?php echo esc_url( $export_url ); ?>"><?php esc_html_e( '导出 JSON 配置', 'wp-multisite-dashboard' ); ?></a>
			</div>
			<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="wpmud-import-form">
				<input type="hidden" name="action" value="wpmud_import_settings" />
				<?php if ( function_exists( 'wp_nonce_field' ) ) { wp_nonce_field( SettingsExportImport::IMPORT_NONCE_ACTION ); } ?>
				<label class="wpmud-field wpmud-col-full">
					<span class="wpmud-field-label"><?php esc_html_e( '粘贴配置 JSON 以导入', 'wp-multisite-dashboard' ); ?></span>
					<textarea name="wpmud_import_json" rows="4" placeholder='{"schema_version":"2.0.0","settings":{}}'></textarea>
				</label>
				<button type="submit" class="wpmud-set-btn is-ghost"><?php esc_html_e( '校验并导入配置', 'wp-multisite-dashboard' ); ?></button>
			</form>
			<div class="wpmud-env-strip">
				<span><?php echo esc_html( sprintf( __( '数据源：%s', 'wp-multisite-dashboard' ), $provider->get_source() ) ); ?></span>
				<span><?php echo esc_html( sprintf( __( 'PHP %s', 'wp-multisite-dashboard' ), (string) ( $env['php_version'] ?? PHP_VERSION ) ) ); ?></span>
				<span><?php echo esc_html( sprintf( __( '数据库：%s', 'wp-multisite-dashboard' ), (string) ( $env['db_engine'] ?? 'unknown' ) ) ); ?></span>
			</div>
		</section>
		<?php
	}
}
