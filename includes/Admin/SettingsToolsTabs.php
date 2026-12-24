<?php
/**
 * Renders Services (`ecosystem_services_panel`), Plugins (1-click in-place activate), and
 * Tools (official Wenpai_Admin_Tools export/import/reset + disclosure diagnostics) tabs.
 *
 * @package WPMU_Dashboard\Admin
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Admin;

use WPMU_Dashboard\Data\DataProviderInterface;
use WPMU_Dashboard\Ecosystem\AccountGate;
use WPMU_Dashboard\Ecosystem\EcosystemServices;
use WPMU_Dashboard\Ecosystem\SuiteIntegration;
use WPMU_Dashboard\Security\SettingsExportImport;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Tab renderers for Services, Companion Plugins, and Tools plus POST field extraction.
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
		if ( 'overview' === $tab || 'appearance' === $tab ) {
			$patch = array( 'skin_enabled' => ! empty( $post['skin_enabled'] ), 'switcher_enabled' => ! empty( $post['switcher_enabled'] ) );
			if ( isset( $post['whitelabel'] ) && is_array( $post['whitelabel'] ) ) {
				$wl = $post['whitelabel'];
				$patch['whitelabel'] = array(
					'enabled' => ! empty( $wl['enabled'] ), 'brand_name' => isset( $wl['brand_name'] ) ? (string) wp_unslash( $wl['brand_name'] ) : '',
					'logo_url' => isset( $wl['logo_url'] ) ? (string) wp_unslash( $wl['logo_url'] ) : '', 'accent_color' => isset( $wl['accent_color'] ) ? (string) wp_unslash( $wl['accent_color'] ) : '',
					'footer_text' => isset( $wl['footer_text'] ) ? (string) wp_unslash( $wl['footer_text'] ) : '',
				);
			}
			return $patch;
		}
		if ( 'widgets' === $tab ) {
			$net_ids = isset( $post['network_widgets'] ) && is_array( $post['network_widgets'] ) ? array_map( 'strval', wp_unslash( $post['network_widgets'] ) ) : array();
			$sub_ids = isset( $post['subsite_widgets'] ) && is_array( $post['subsite_widgets'] ) ? array_map( 'strval', wp_unslash( $post['subsite_widgets'] ) ) : array();
			$patch   = array( 'widget_layout' => array( 'network' => $net_ids, 'subsite' => $sub_ids ) );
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
		if ( 'plugins' === $tab ) {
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
	 * Generates an inline 1-click POST form to activate an already-installed companion plugin.
	 */
	public static function activate_companion_form_html( string $slug, string $return_tab = 'plugins', string $label = '', string $action = 'wpmud_activate_companion', string $nonce_act = SettingsPage::ACTIVATE_NONCE ): string {
		$post_url = function_exists( 'admin_url' ) ? (string) admin_url( 'admin-post.php' ) : '';
		$nonce    = function_exists( 'wp_create_nonce' ) ? (string) wp_create_nonce( $nonce_act ) : '';
		$btn_text = '' !== $label ? $label : __( '启用', 'wp-multisite-dashboard' );
		return '<form method="post" action="' . esc_url( $post_url ) . '" class="wpmud-inline-form">'
			. '<input type="hidden" name="action" value="' . esc_attr( $action ) . '" />'
			. '<input type="hidden" name="_wpnonce" value="' . esc_attr( $nonce ) . '" />'
			. '<input type="hidden" name="companion_slug" value="' . esc_attr( $slug ) . '" />'
			. '<input type="hidden" name="return_tab" value="' . esc_attr( $return_tab ) . '" />'
			. '<button type="submit" class="btn btn-secondary btn-sm">' . esc_html( $btn_text ) . '</button>'
			. '</form>';
	}

	/**
	 * Tab 4: ARCH-STD-2026-12 v1.2 per-service governance panel (zero 3-tier presets, 4-state WP carrier loop).
	 */
	public static function render_services_tab( SuiteIntegration $suite, array $opts, bool $hide_wl = false ): void {
		$items      = EcosystemServices::build_panel_services( $suite );
		$allow_txt  = EcosystemServices::format_allowlist_text( $suite );
		$offline    = EcosystemServices::is_offline_mode_forced();
		$ajax_url   = function_exists( 'admin_url' ) ? (string) admin_url( 'admin-ajax.php' ) : 'admin-ajax.php';
		$nonce      = function_exists( 'wp_create_nonce' ) ? (string) wp_create_nonce( SettingsPage::ECOSVC_NONCE ) : '';
		$chev_svg   = class_exists( '\\Wenpai_Admin_Icons', false ) ? \Wenpai_Admin_Icons::svg( 'chevron-right' ) : '';
		$lock_svg   = class_exists( '\\Wenpai_Admin_Icons', false ) ? \Wenpai_Admin_Icons::svg( 'shield-check' ) : '';
		$dl_svg     = class_exists( '\\Wenpai_Admin_Icons', false ) ? \Wenpai_Admin_Icons::svg( 'download' ) : '';
		$prefix     = 'wenpai-ecosvc-wpmud';
		$json_allow = wp_json_encode( array( 'filename' => 'wenpai-allowlist-wp-multisite-dashboard.txt', 'text' => $allow_txt ) );

		$dl_btn     = '<button type="button" class="btn btn-secondary btn-sm" data-wenpai-ecosvc-allowlist data-filename="wenpai-allowlist-wp-multisite-dashboard.txt">' . $dl_svg . esc_html__( '导出防火墙白名单', 'wp-multisite-dashboard' ) . '</button>';

		echo '<div class="wenpai-stack wenpai-measure-wide">';
		if ( class_exists( '\\Wenpai_Admin_UI', false ) ) {
			\Wenpai_Admin_UI::card_open( array(
				'title' => __( '生态服务', 'wp-multisite-dashboard' ), 'sub' => __( '按需逐项管理外部连接。插件承载的服务须先启用对应插件并完成配置后才可开启，停用时保留本地配置。', 'wp-multisite-dashboard' ),
				'tile' => false, 'class' => 'wenpai-ecosvc',
				'head_actions_html' => ( $offline ? SettingsTabs::pill_badge( __( '已启用全局离线锁定', 'wp-multisite-dashboard' ), 'mute' ) . ' ' : '' ) . $dl_btn,
				'attrs' => array( 'data-wenpai-ecosvc' => '1', 'data-ajax' => $ajax_url, 'data-nonce' => $nonce, 'data-toggle-action' => 'wpmud_ecosvc_toggle' ),
			) );
		}
		echo '<div class="wenpai-ecosvc-status" role="status" aria-live="polite" hidden></div>';
		echo '<div class="wenpai-table-wrap"><table class="tbl wenpai-ecosvc-tbl"><thead><tr>';
		echo '<th scope="col">' . esc_html__( '生态服务', 'wp-multisite-dashboard' ) . '</th><th scope="col">' . esc_html__( '服务类型', 'wp-multisite-dashboard' ) . '</th><th scope="col">' . esc_html__( '禁用影响', 'wp-multisite-dashboard' ) . '</th><th scope="col" class="num">' . esc_html__( '状态与操作', 'wp-multisite-dashboard' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $items as $it ) {
			$sid     = (string) $it['id'];
			$detail  = $prefix . '-detail-' . $sid;
			$state   = (string) ( $it['carrier_state'] ?? 'core' );
			$badge   = 0 === (int) $it['tier'] ? __( '核心必选', 'wp-multisite-dashboard' ) : __( '插件联动', 'wp-multisite-dashboard' );
			$ico_k   = (string) ( $it['icon'] ?? 'plug' );
			$ico_sv  = class_exists( '\\Wenpai_Admin_Icons', false ) && \Wenpai_Admin_Icons::has( $ico_k ) ? \Wenpai_Admin_Icons::svg( $ico_k ) : '';
			echo '<tr data-wenpai-ecosvc-id="' . esc_attr( $sid ) . '">';
			echo '<td><button type="button" class="wenpai-ecosvc-rowbtn" data-wenpai-ecosvc-toggle="' . esc_attr( $sid ) . '" aria-expanded="false" aria-controls="' . esc_attr( $detail ) . '"><span class="wpmud-svc-ico" aria-hidden="true">' . $ico_sv . '</span><span class="t">' . esc_html( (string) $it['label'] ) . '</span></button></td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<td>' . SettingsTabs::pill_badge( $badge, 'mute' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<td class="wenpai-ecosvc-impact">' . esc_html( (string) $it['disable_impact'] ) . '</td>';
			echo '<td class="num"><div class="wenpai-ecosvc-ctl">';
			if ( 'missing' === $state ) {
				echo SettingsTabs::pill_badge( __( '未安装', 'wp-multisite-dashboard' ), 'mute' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				if ( ! $hide_wl && '' !== (string) $it['carrier_url'] ) {
					echo WeixiaoduoAuthSection::external_link_html( (string) $it['carrier_url'], __( '安装', 'wp-multisite-dashboard' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
			} elseif ( 'installed' === $state ) {
				echo SettingsTabs::pill_badge( __( '待启用', 'wp-multisite-dashboard' ), 'mute' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo self::activate_companion_form_html( (string) $it['carrier_slug'], 'services', __( '启用', 'wp-multisite-dashboard' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} elseif ( 'unconfigured' === $state ) {
				echo SettingsTabs::pill_badge( __( '待配置', 'wp-multisite-dashboard' ), 'mute' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				if ( '' !== (string) $it['settings_url'] ) {
					echo '<a class="btn btn-secondary btn-sm" href="' . esc_url( (string) $it['settings_url'] ) . '">' . esc_html__( '打开设置', 'wp-multisite-dashboard' ) . '</a>';
				}
			} else {
				if ( ! empty( $it['locked'] ) && '' !== (string) $it['lock_reason'] ) {
					echo '<span class="wenpai-ecosvc-lock" aria-hidden="true">' . $lock_svg . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					if ( class_exists( '\\Wenpai_Admin_UI', false ) ) { echo \Wenpai_Admin_UI::tip_html( (string) $it['lock_reason'] ); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				echo '<span class="wenpai-switch"><input type="checkbox" role="switch" id="' . esc_attr( $prefix . '-sw-' . $sid ) . '" class="wenpai-switch__input" data-wenpai-ecosvc-switch="' . esc_attr( $sid ) . '" data-wenpai-human-write="1" aria-label="' . esc_attr( (string) $it['label'] ) . '"' . checked( ! empty( $it['enabled'] ), true, false ) . ( ! empty( $it['locked'] ) ? ' disabled="disabled" aria-disabled="true"' : '' ) . ' /><span class="wenpai-switch__track" aria-hidden="true"></span></span>';
			}
			echo '<button type="button" class="wenpai-ecosvc-chev" data-wenpai-ecosvc-toggle="' . esc_attr( $sid ) . '" aria-expanded="false" aria-controls="' . esc_attr( $detail ) . '" aria-label="' . esc_attr( sprintf( __( '展开「%s」详情', 'wp-multisite-dashboard' ), (string) $it['label'] ) ) . '">' . $chev_svg . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</div></td></tr>';
			echo '<tr class="wenpai-ecosvc-detail" id="' . esc_attr( $detail ) . '" data-wenpai-ecosvc-detail="' . esc_attr( $sid ) . '" hidden><td colspan="4"><div class="wenpai-ecosvc-detail__inner"><dl class="wenpai-ecosvc-meta">';
			$domain_html = '';
			foreach ( (array) ( $it['domains'] ?? array() ) as $host ) {
				$domain_html .= '<code class="wenpai-ecosvc-code">' . esc_html( (string) $host ) . '</code> ';
			}
			echo '<div class="wenpai-ecosvc-meta__row"><dt>' . esc_html__( '通信域名', 'wp-multisite-dashboard' ) . '</dt><dd>' . ( '' !== trim( $domain_html ) ? trim( $domain_html ) : '—' ) . '</dd></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<div class="wenpai-ecosvc-meta__row"><dt>' . esc_html__( '外发数据边界', 'wp-multisite-dashboard' ) . '</dt><dd>' . esc_html( (string) $it['data_boundary'] ) . '</dd></div>';
			if ( '' !== (string) $it['lock_reason'] ) {
				echo '<div class="wenpai-ecosvc-meta__row"><dt>' . esc_html__( '依赖与保护说明', 'wp-multisite-dashboard' ) . '</dt><dd>' . esc_html( (string) $it['lock_reason'] ) . '</dd></div>';
			}
			echo '</dl></div></td></tr>';
		}

		echo '</tbody></table></div>';
		if ( '' !== $allow_txt && class_exists( '\\Wenpai_Admin_UI', false ) ) {
			echo '<div class="wenpai-ecosvc-allowlist-bar"><span class="meta">' . esc_html__( '已启用服务的出站白名单可复制或导出给防火墙放行。', 'wp-multisite-dashboard' ) . '</span>';
			echo \Wenpai_Admin_UI::copy_button_html( array( 'text' => $allow_txt, 'label' => __( '复制白名单', 'wp-multisite-dashboard' ), 'variant' => 'ghost', 'class' => 'btn-sm' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( is_string( $json_allow ) ) {
			echo '<script type="application/json" data-wenpai-ecosvc-allowlist-json>' . str_replace( '</', '<\/', $json_allow ) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( class_exists( '\\Wenpai_Admin_UI', false ) ) { \Wenpai_Admin_UI::card_close(); }
		echo '</div>';
	}

	/**
	 * Tab 5: WPMultisite Suite + AI Daily Brief (requires configured gateway) + WenPai Ecosystem Plugins.
	 */
	public static function render_plugins_tab( SuiteIntegration $suite, AccountGate $account_gate, array $opts ): void {
		$ai_gate    = $suite->get_ai_brief_gate();
		$brand      = $account_gate->get_brand_identity();
		$hide_wl    = ! empty( $brand['hide_vendor_links'] );
		$suite_list = EcosystemServices::multisite_suite_plugins();
		$eco_list   = EcosystemServices::ecosystem_plugins();
		$post_url   = function_exists( 'admin_url' ) ? (string) admin_url( 'admin-post.php' ) : '';
		$ai_ready   = ! empty( $ai_gate['gateway_configured'] );

		echo '<div class="wenpai-stack wenpai-measure-wide">';
		if ( class_exists( '\\Wenpai_Admin_UI', false ) ) {
			$commercial  = ! $hide_wl && ! empty( $brand['commercial'] );
			$suite_title = $hide_wl ? __( '多站点套件', 'wp-multisite-dashboard' ) : ( $commercial ? __( '薇晓朵站群套件', 'wp-multisite-dashboard' ) : __( '文派多站点套件', 'wp-multisite-dashboard' ) );
			\Wenpai_Admin_UI::card_open( array( 'title' => $suite_title, 'sub' => __( '与多站点核心、域名绑定、蓝图、跨站同步及多站点电商模块自动协同。', 'wp-multisite-dashboard' ), 'tile' => false ) );
			self::render_plugin_group_rows( $suite_list, $hide_wl, $commercial );
			\Wenpai_Admin_UI::card_close();
			echo '<form method="post" action="' . esc_url( $post_url ) . '"><input type="hidden" name="action" value="wpmud_save_settings" /><input type="hidden" name="wpmud_tab" value="plugins" />';
			if ( function_exists( 'wp_nonce_field' ) ) { wp_nonce_field( SettingsPage::NONCE_ACTION ); }
			$ai_sub = $ai_ready ? sprintf( __( '已检测到可用 AI 网关（%s），开启后在网络仪表盘生成每日巡检摘要。', 'wp-multisite-dashboard' ), (string) $ai_gate['provider_name'] ) : ( $hide_wl ? __( '配置可用的 AI 模型网关后才可开启每日巡检简报。', 'wp-multisite-dashboard' ) : __( '需先启用文派心思并配置模型网关，或在 WordPress 中配置 AI 连接器后才可开启。', 'wp-multisite-dashboard' ) );
			\Wenpai_Admin_UI::card_open( array( 'title' => __( '智能巡检简报', 'wp-multisite-dashboard' ), 'sub' => $ai_sub, 'tile' => false ) );
			$ai_row = array( 'icon' => 'wpmind', 'title' => __( '网络仪表盘每日巡检简报', 'wp-multisite-dashboard' ) );
			if ( $ai_ready ) {
				$ai_row['control_html'] = SettingsTabs::switch_control( 'wpmud-ai-brief', 'ai_brief_enabled', ! empty( $opts['ai_brief_enabled'] ) );
			} else {
				$ai_row['pill'] = array( 'text' => __( '未配置', 'wp-multisite-dashboard' ), 'state' => 'mute' );
				if ( ! empty( $ai_gate['wpmind_active'] ) && function_exists( 'network_admin_url' ) ) { $ai_row['control_html'] = '<a class="btn btn-secondary btn-sm" href="' . esc_url( (string) network_admin_url( 'settings.php?page=wpmind-network' ) ) . '">' . esc_html__( '打开设置', 'wp-multisite-dashboard' ) . '</a>'; }
			}
			\Wenpai_Admin_UI::row( $ai_row );
			if ( $ai_ready ) { SettingsTabs::primary_save_foot(); }
			\Wenpai_Admin_UI::card_close();
			echo '</form>';
			if ( ! $hide_wl ) {
				$synergies = array( 'wp-china-yes' => __( '解锁全网品牌白标定制、国内加速镜像与统一站点通行证。', 'wp-multisite-dashboard' ), 'wpmind' => __( '配置多模型 AI 网关后，解锁网络仪表盘每日巡检简报。', 'wp-multisite-dashboard' ), 'wpbee' => __( '多站点集中托管、健康巡检与远程运维配对。', 'wp-multisite-dashboard' ), 'wpcaptcha' => __( '为多站点登录、新站注册与表单提供人机校验防护。', 'wp-multisite-dashboard' ) );
				if ( method_exists( '\\Wenpai_Admin_UI', 'affiliated_plugins' ) ) {
					\Wenpai_Admin_UI::affiliated_plugins( array( 'current_slug' => SuiteIntegration::SLUG, 'title' => __( '关联生态插件', 'wp-multisite-dashboard' ), 'only' => array_keys( $synergies ), 'whitelabel' => false, 'synergies' => $synergies ) );
				} else {
					\Wenpai_Admin_UI::card_open( array( 'title' => __( '关联生态插件', 'wp-multisite-dashboard' ), 'tile' => false ) );
					self::render_plugin_group_rows( $eco_list, false, false );
					\Wenpai_Admin_UI::card_close();
				}
				if ( method_exists( '\\Wenpai_Admin_UI', 'partner_plugins_html' ) ) {
					echo \Wenpai_Admin_UI::partner_plugins_html( array( 'current_slug' => SuiteIntegration::SLUG, 'title' => __( '配套运维通知服务', 'wp-multisite-dashboard' ), 'sub' => __( '按需接入事务邮件服务，保障全网告警与开站通知稳定送达。', 'wp-multisite-dashboard' ), 'only' => array( 'feimail-smtp' ), 'whitelabel' => false, 'synergies' => array( 'feimail-smtp' => __( '承接多站点新站开通、管理员通知与异常告警事务发信。', 'wp-multisite-dashboard' ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
			}
		}
		echo '</div>';
	}

	/**
	 * Renders aligned 1-line plugin rows with 3-state status pill and 1-click activation.
	 *
	 * @param array<string, array<string, string>> $items   Plugin list.
	 * @param bool                                 $hide_wl Whether white-label hides vendor links.
	 */
	private static function render_plugin_group_rows( array $items, bool $hide_wl, bool $commercial = false ): void {
		$suite_pages = array( 'wpmultisite-core' => 'wpmultisite-core', 'wp-domain-mapping' => 'domain-mapping', 'wpmultisite-provision' => 'wpmultisite-provision', 'wpmultisite-sync' => 'wpmultisite-sync', 'wpmultisite-commerce' => 'wpmultisite-commerce' );
		$eco_pages   = array( 'wp-china-yes' => 'wp-china-yes', 'wpmind' => 'wpmind-network', 'wpbee' => 'wpbee-network', 'wpcaptcha' => 'wpcaptcha-network', 'feimail-smtp' => 'feimail-smtp-network' );
		foreach ( $items as $slug => $item ) {
			if ( 'active' === $item['status'] ) {
				$pill = array( 'text' => __( '已启用', 'wp-multisite-dashboard' ), 'state' => 'ok' );
				$murl = isset( $suite_pages[ $slug ] ) ? SuiteMenuCollector::network_page_url( $suite_pages[ $slug ] ) : ( isset( $eco_pages[ $slug ] ) && function_exists( 'network_admin_url' ) ? (string) network_admin_url( 'settings.php?page=' . $eco_pages[ $slug ] ) : '' );
				$ctl  = '' !== $murl ? '<a class="btn btn-ghost btn-sm" href="' . esc_url( $murl ) . '">' . esc_html__( '打开设置', 'wp-multisite-dashboard' ) . '</a>' : '';
			} elseif ( 'installed' === $item['status'] ) {
				$pill = array( 'text' => __( '已安装', 'wp-multisite-dashboard' ), 'state' => 'mute' );
				$ctl  = self::activate_companion_form_html( $slug, 'plugins', __( '启用', 'wp-multisite-dashboard' ) );
			} else {
				$pill = array( 'text' => __( '未安装', 'wp-multisite-dashboard' ), 'state' => 'mute' );
				$ctl  = $hide_wl ? '' : self::activate_companion_form_html( $slug, 'plugins', __( '安装', 'wp-multisite-dashboard' ), 'wpmud_install_companion', SettingsPage::INSTALL_NONCE );
			}
			$title    = $hide_wl ? preg_replace( '/^文派/', '', (string) $item['name'] ) : \WPMU_Dashboard\Ecosystem\BrandTerminology::adapt_copy( (string) $item['name'], $commercial );
			$row_args = array( 'title' => (string) $title, 'tip' => $item['tip'], 'pill' => $pill, 'control_html' => $ctl );
			$row_args[ 'wpmultisite' === $item['icon'] ? 'icon_html' : 'icon' ] = 'wpmultisite' === $item['icon'] ? \WPMU_Dashboard\Icons\GutenbergIcons::brand_logo_svg( 18 ) : $item['icon'];
			\Wenpai_Admin_UI::row( $row_args );
		}
	}

	/**
	 * Tab 6: Official Wenpai_Admin_Tools pattern (snapshot policy, export/import/reset cards, diagnostics disclosure).
	 */
	public static function render_tools_tab( DataProviderInterface $provider, array $opts ): void {
		$summary  = $provider->get_network_summary();
		$env      = is_array( $summary['environment'] ?? null ) ? $summary['environment'] : array();
		$post_url = function_exists( 'admin_url' ) ? (string) admin_url( 'admin-post.php' ) : '';
		$exp_n    = function_exists( 'wp_create_nonce' ) ? (string) wp_create_nonce( SettingsExportImport::EXPORT_NONCE_ACTION ) : '';
		$imp_n    = function_exists( 'wp_create_nonce' ) ? (string) wp_create_nonce( SettingsExportImport::IMPORT_NONCE_ACTION ) : '';
		$rst_n    = function_exists( 'wp_create_nonce' ) ? (string) wp_create_nonce( SettingsPage::RESET_NONCE ) : '';
		$ref_n    = function_exists( 'wp_create_nonce' ) ? (string) wp_create_nonce( 'wpmud_refresh_snapshot' ) : '';

		echo '<div class="wenpai-stack wenpai-measure-wide">';
		if ( ! class_exists( '\\Wenpai_Admin_UI', false ) ) {
			echo '</div>';
			return;
		}

		// 1. Snapshot & Uninstall policy card.
		echo '<form method="post" action="' . esc_url( $post_url ) . '">';
		echo '<input type="hidden" name="action" value="wpmud_save_settings" /><input type="hidden" name="wpmud_tab" value="tools" />';
		if ( function_exists( 'wp_nonce_field' ) ) { wp_nonce_field( SettingsPage::NONCE_ACTION ); }
		\Wenpai_Admin_UI::card_open( array(
			'title' => __( '异步快照与数据策略', 'wp-multisite-dashboard' ),
			'sub'   => __( '控制全网统计快照缓存时长，并可按需触发一轮增量统计刷新。', 'wp-multisite-dashboard' ),
			'tile'  => false,
		) );
		\Wenpai_Admin_UI::row( array(
			'icon'         => 'cog',
			'title'        => __( '快照缓存周期（秒）', 'wp-multisite-dashboard' ),
			'tip'          => __( '建议保持在 900 秒以上，避免多站点后台高频扫库。', 'wp-multisite-dashboard' ),
			'control_html' => '<input id="wpmud-snapshot-ttl" type="number" class="wpmud-num-input" name="snapshot_ttl" min="300" max="86400" value="' . esc_attr( (string) ( $opts['snapshot_ttl'] ?? 900 ) ) . '" aria-label="' . esc_attr__( '快照缓存周期（秒）', 'wp-multisite-dashboard' ) . '" />',
		) );
		\Wenpai_Admin_UI::row( array(
			'icon'         => 'tools',
			'title'        => __( '卸载插件时清理所有配置与快照缓存', 'wp-multisite-dashboard' ),
			'control_html' => SettingsTabs::switch_control( 'wpmud-del-uninstall', 'delete_data_on_uninstall', ! empty( $opts['delete_data_on_uninstall'] ) ),
		) );
		\Wenpai_Admin_UI::card_foot( array(
			'start'   => true,
			'actions' => array(
				array( 'label' => __( '保存设置', 'wp-multisite-dashboard' ), 'type' => 'submit', 'variant' => 'primary' ),
			),
			'meta_html' => '<button type="submit" form="wpmud-refresh-form" class="btn btn-secondary">' . esc_html__( '刷新快照', 'wp-multisite-dashboard' ) . '</button>',
		) );
		\Wenpai_Admin_UI::card_close();
		echo '</form>';
		echo '<form id="wpmud-refresh-form" method="post" action="' . esc_url( $post_url ) . '" hidden><input type="hidden" name="action" value="wpmud_refresh_snapshot" /><input type="hidden" name="_wpnonce" value="' . esc_attr( $ref_n ) . '" /></form>';

		// 2. Official Wenpai_Admin_Tools Export Card.
		\Wenpai_Admin_UI::card_open( array(
			'title' => __( '导出设置', 'wp-multisite-dashboard' ),
			'sub'   => __( '下载当前网络设置的 JSON 备份文件，不包含密钥或凭证。', 'wp-multisite-dashboard' ),
			'icon'  => 'download',
			'class' => 'wenpai-tool-card wenpai-tool-card--export',
			'attrs' => array( 'id' => 'wenpai-tools-export' ),
		) );
		echo '<form method="post" action="' . esc_url( $post_url ) . '"><input type="hidden" name="action" value="wpmud_export_settings" /><input type="hidden" name="_wpnonce" value="' . esc_attr( $exp_n ) . '" />';
		\Wenpai_Admin_UI::card_foot( array( 'actions' => array( array( 'label' => __( '导出设置', 'wp-multisite-dashboard' ), 'type' => 'submit', 'variant' => 'secondary' ) ) ) );
		echo '</form>';
		\Wenpai_Admin_UI::card_close();

		// 3. Official Wenpai_Admin_Tools Import Card with file input + confirmation gate.
		\Wenpai_Admin_UI::card_open( array(
			'title' => __( '导入设置', 'wp-multisite-dashboard' ),
			'sub'   => __( '从先前导出的 JSON 备份文件恢复外观、挂件布局与客户工作台设置。', 'wp-multisite-dashboard' ),
			'icon'  => 'cloud',
			'class' => 'wenpai-tool-card wenpai-tool-card--import',
			'attrs' => array( 'id' => 'wenpai-tools-import' ),
		) );
		echo '<form method="post" action="' . esc_url( $post_url ) . '" enctype="multipart/form-data"><input type="hidden" name="action" value="wpmud_import_settings" /><input type="hidden" name="_wpnonce" value="' . esc_attr( $imp_n ) . '" />';
		\Wenpai_Admin_UI::row( array( 'class' => 'wpmud-tool-file-row', 'title' => __( '选择配置文件', 'wp-multisite-dashboard' ), 'control_html' => '<input id="wenpai-tools-import-file" class="wpmud-file-input" type="file" name="wenpai_settings_file" accept=".json,application/json" aria-label="' . esc_attr__( '选择配置文件', 'wp-multisite-dashboard' ) . '" />' ) );
		echo self::confirm_gate_switch_html( 'wenpai-tools-import-gate', __( '我已确认使用该备份文件覆盖当前网络设置', 'wp-multisite-dashboard' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		\Wenpai_Admin_UI::card_foot( array( 'actions' => array( array( 'label' => __( '导入设置', 'wp-multisite-dashboard' ), 'type' => 'submit', 'variant' => 'secondary', 'need_apply' => true, 'attrs' => array( 'aria-describedby' => 'wenpai-tools-import-gate' ) ) ) ) );
		echo '</form>';
		\Wenpai_Admin_UI::card_close();

		// 4. Official Wenpai_Admin_Tools Reset Card (danger confirmation gate).
		\Wenpai_Admin_UI::card_open( array(
			'title' => __( '恢复默认设置', 'wp-multisite-dashboard' ),
			'sub'   => __( '将外观、挂件布局、角色隔离与总部公告全部重置为初始状态，操作前建议先导出备份。', 'wp-multisite-dashboard' ),
			'icon'  => 'info',
			'state' => 'bad',
			'class' => 'wenpai-tool-card wenpai-tool-card--reset',
			'attrs' => array( 'id' => 'wenpai-tools-reset' ),
		) );
		echo '<form method="post" action="' . esc_url( $post_url ) . '"><input type="hidden" name="action" value="wpmud_reset_settings" /><input type="hidden" name="_wpnonce" value="' . esc_attr( $rst_n ) . '" />';
		echo self::confirm_gate_switch_html( 'wenpai-tools-reset-gate', __( '我已确认要把当前网络设置恢复为默认值', 'wp-multisite-dashboard' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		\Wenpai_Admin_UI::card_foot( array( 'actions' => array( array( 'label' => __( '恢复默认', 'wp-multisite-dashboard' ), 'type' => 'submit', 'variant' => 'danger', 'need_apply' => true, 'attrs' => array( 'aria-describedby' => 'wenpai-tools-reset-gate' ) ) ) ) );
		echo '</form>';
		\Wenpai_Admin_UI::card_close();

		// 5. Official Disclosure Diagnostics Card with 1-click copy.
		$diag_items = array(
			array( 'label' => __( '数据源模式', 'wp-multisite-dashboard' ), 'value' => 'core_bridge' === $provider->get_source() ? __( '多站点核心桥接', 'wp-multisite-dashboard' ) : __( '独立轻量模式', 'wp-multisite-dashboard' ) ),
			array( 'label' => __( 'WordPress', 'wp-multisite-dashboard' ), 'value' => (string) ( $env['wp_version'] ?? '' ) ),
			array( 'label' => __( 'PHP 运行时', 'wp-multisite-dashboard' ), 'value' => (string) ( $env['php_version'] ?? PHP_VERSION ) ),
			array( 'label' => __( '数据库引擎', 'wp-multisite-dashboard' ), 'value' => 'sqlite' === strtolower( (string) ( $env['db_engine'] ?? '' ) ) ? 'SQLite' : strtoupper( (string) ( $env['db_engine'] ?? 'SQL' ) ) ),
		);
		$copy_lines = array();
		foreach ( $diag_items as $di ) { $copy_lines[] = $di['label'] . ': ' . $di['value']; }
		\Wenpai_Admin_UI::disclosure( array(
			'title'        => __( '运行环境诊断', 'wp-multisite-dashboard' ),
			'desc'         => __( '排查兼容性问题时可复制当前环境摘要。', 'wp-multisite-dashboard' ),
			'icon'         => 'info',
			'open'         => false,
			'body_html'    => \Wenpai_Admin_UI::status_list_html( array( 'compact' => true, 'items' => $diag_items ) ),
			'control_html' => \Wenpai_Admin_UI::copy_button_html( array( 'text' => implode( "\n", $copy_lines ), 'label' => __( '复制环境信息', 'wp-multisite-dashboard' ), 'variant' => 'secondary', 'class' => 'btn-sm' ) ),
		) );
		echo '</div>';
	}

	private static function confirm_gate_switch_html( string $text_id, string $label ): string {
		return '<div class="wenpai-gate wpmud-gate-switch"><label class="wpmud-gate-label"><span class="wenpai-switch"><input type="checkbox" role="switch" name="wenpai_confirm" value="1" class="wenpai-switch__input" aria-labelledby="' . esc_attr( $text_id ) . '" /><span class="wenpai-switch__track" aria-hidden="true"></span></span><span id="' . esc_attr( $text_id ) . '">' . esc_html( $label ) . '</span></label></div>';
	}
}
