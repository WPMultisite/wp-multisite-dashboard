<?php
/**
 * Secondary composable network widget bodies and Quick Site Inspector drawer shell.
 *
 * Renders clean inner bodies for native WordPress draggable dashboard meta boxes with real
 * WenPai plugin brand icons and zero redundant wrapper chrome.
 *
 * @package WPMU_Dashboard\Widgets
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Widgets;

use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Ecosystem\BrandTerminology;
use WPMU_Dashboard\Ecosystem\EcosystemServices;
use WPMU_Dashboard\Ecosystem\SuiteIntegration;
use WPMU_Dashboard\Icons\GutenbergIcons;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Renders optional network widget inner bodies and drawer shell.
 */
final class NetworkExtraWidgets {

	public static function render_ai_daily_brief_body(
		SuiteIntegration $suite,
		array $kpi,
		array $anomalies,
		string $settings_url,
		array $brand
	): string {
		$gate      = $suite->get_ai_brief_gate();
		$unlocked  = ! empty( $gate['unlocked'] );
		$active    = ! empty( $gate['effective_enabled'] );
		$cached_ai = function_exists( 'get_site_transient' ) ? get_site_transient( 'wpmud_ai_daily_brief_cache' ) : null;
		if ( function_exists( 'apply_filters' ) ) {
			$cached_ai = apply_filters( 'wpmu_dashboard_ai_brief_cached', $cached_ai, $kpi, $anomalies );
		}
		$has_real_ai = $active
			&& is_array( $cached_ai )
			&& ! empty( $cached_ai['summary'] )
			&& is_string( $cached_ai['summary'] )
			&& '' !== trim( $cached_ai['summary'] );

		$sites_url   = function_exists( 'network_admin_url' ) ? (string) network_admin_url( 'sites.php' ) : '#';
		$plugins_url = function_exists( 'network_admin_url' ) ? (string) network_admin_url( 'plugins.php' ) : '#';
		$total       = (int) ( $kpi['total_sites'] ?? 0 );
		$anom_count  = count( $anomalies );
		$net_plugins = (int) ( $kpi['network_active_plugins'] ?? 0 );
		$err_404     = (int) ( $kpi['errors_404_total'] ?? 0 );

		$html = '<div class="wpmud-card-body">';
		if ( $has_real_ai ) {
			$prov_lbl = ! empty( $cached_ai['provider'] ) && is_string( $cached_ai['provider'] )
				? (string) $cached_ai['provider']
				: (string) $gate['provider_name'];
			$gen_at   = ! empty( $cached_ai['generated_at'] ) ? (int) $cached_ai['generated_at'] : 0;
			$time_str = $gen_at > 0
				? ( function_exists( 'wp_date' ) ? wp_date( 'm-d H:i', $gen_at ) : gmdate( 'm-d H:i', $gen_at ) )
				: '';
			$html    .= '<div class="wpmud-box-foot-row"><span class="wpmud-micro-label">' . esc_html__( '智能巡检摘要', 'wp-multisite-dashboard' ) . '</span>';
			$html    .= '<span class="wpmud-pill is-ok">' . esc_html( $prov_lbl . ( '' !== $time_str ? ' · ' . $time_str : '' ) ) . '</span></div>';
			$html    .= '<p class="wpmud-brief-lead">' . esc_html( trim( (string) $cached_ai['summary'] ) ) . '</p>';
			if ( ! empty( $cached_ai['highlights'] ) && is_array( $cached_ai['highlights'] ) ) {
				$html .= '<ul class="wpmud-brief-list">';
				foreach ( array_slice( $cached_ai['highlights'], 0, 4 ) as $hl ) {
					if ( is_string( $hl ) && '' !== trim( $hl ) ) {
						$html .= '<li>' . esc_html( trim( $hl ) ) . '</li>';
					}
				}
				$html .= '</ul>';
			}
		} else {
			$html .= '<div class="wpmud-box-foot-row">';
			$html .= '<span class="wpmud-micro-label">' . esc_html__( '每日规则巡检摘要', 'wp-multisite-dashboard' ) . '</span>';
			$html .= '<span class="wpmud-pill ' . ( $anom_count > 0 ? 'is-warn' : 'is-ok' ) . '">' . esc_html__( '本地规则', 'wp-multisite-dashboard' ) . '</span></div>';
			$html .= '<p class="wpmud-brief-lead">' . esc_html( sprintf( __( '当前全网托管 %1$d 个站点，规则巡检发现 %2$d 项待关注事项。', 'wp-multisite-dashboard' ), $total, $anom_count ) ) . '</p>';
			$html .= '<ul class="wpmud-brief-list">';
			if ( $anom_count > 0 ) {
				foreach ( array_slice( $anomalies, 0, 3 ) as $item ) {
					$bid   = (int) ( $item['blog_id'] ?? 0 );
					$title = (string) ( $item['title'] ?? $item['name'] ?? ( '#' . $bid ) );
					$html .= '<li><button type="button" class="wpmud-mini-link" data-wpmud-inspect="' . esc_attr( (string) $bid ) . '">' . esc_html( sprintf( __( '核查异常站点：%s', 'wp-multisite-dashboard' ), $title ) ) . '</button></li>';
				}
			} else {
				$html .= '<li>' . esc_html__( '全网站点状态正常，未检测到归档、标记或高优先级异常。', 'wp-multisite-dashboard' ) . '</li>';
			}
			if ( $err_404 >= 10 ) {
				$html .= '<li><a class="wpmud-mini-link" href="' . esc_url( $sites_url ) . '">' . esc_html( sprintf( __( '累计检测到 %d 次 404 请求，建议核查异常站点', 'wp-multisite-dashboard' ), $err_404 ) ) . '</a></li>';
			}
			$html .= '<li>' . esc_html( sprintf( __( '网络级已启用 %d 款插件。', 'wp-multisite-dashboard' ), $net_plugins ) ) . ' <a class="wpmud-mini-link" href="' . esc_url( $plugins_url ) . '">' . esc_html__( '管理网络插件', 'wp-multisite-dashboard' ) . '</a></li>';
			$html .= '</ul>';
		}

		$foot_left = '<a class="wpmud-text-link" href="' . esc_url( $sites_url ) . '"><span>' . esc_html__( '全部站点', 'wp-multisite-dashboard' ) . '</span>' . GutenbergIcons::svg( 'chevron_right_small', 18 ) . '</a>';
		$foot_right = ( $unlocked && ! $active )
			? '<a class="wpmud-text-link" href="' . esc_url( $settings_url . '&tab=plugins' ) . '"><span>' . esc_html__( '配置智能补充', 'wp-multisite-dashboard' ) . '</span>' . GutenbergIcons::svg( 'chevron_right_small', 18 ) . '</a>'
			: ( ! $has_real_ai && empty( $brand['hide_vendor_links'] )
				? '<a class="wpmud-text-link" href="' . esc_url( $settings_url . '&tab=plugins' ) . '"><span>' . esc_html__( '巡检设置', 'wp-multisite-dashboard' ) . '</span>' . GutenbergIcons::svg( 'chevron_right_small', 18 ) . '</a>'
				: '<span></span>' );
		$html .= '<div class="wpmud-box-foot-row">' . $foot_left . $foot_right . '</div>';
		return $html . '</div>';
	}

	public static function render_recent_jobs_body( array $jobs ): string {
		$html = '<div class="wpmud-card-body">';
		if ( array() === $jobs ) {
			$html .= '<p class="wpmud-calm-empty">' . esc_html__( '还没有后台作业记录。', 'wp-multisite-dashboard' ) . '</p>';
		} else {
			$html .= '<table class="wpmud-table"><thead><tr><th>' . esc_html__( '任务名称', 'wp-multisite-dashboard' ) . '</th><th>' . esc_html__( '状态', 'wp-multisite-dashboard' ) . '</th><th class="wpmud-num-col">' . esc_html__( '处理数', 'wp-multisite-dashboard' ) . '</th></tr></thead><tbody>';
			$st_map = array(
				'queued'    => array( __( '排队中', 'wp-multisite-dashboard' ), 'is-mute' ),
				'running'   => array( __( '执行中', 'wp-multisite-dashboard' ), 'is-warn' ),
				'completed' => array( __( '已完成', 'wp-multisite-dashboard' ), 'is-ok' ),
				'done'      => array( __( '已完成', 'wp-multisite-dashboard' ), 'is-ok' ),
				'failed'    => array( __( '失败', 'wp-multisite-dashboard' ), 'is-bad' ),
				'cancelled' => array( __( '已取消', 'wp-multisite-dashboard' ), 'is-mute' ),
			);
			$type_map = array(
				'network_snapshot'      => __( '网络快照同步', 'wp-multisite-dashboard' ),
				'policy_drift_audit'    => __( '配置漂移审计', 'wp-multisite-dashboard' ),
				'audit_drift'           => __( '配置漂移审计', 'wp-multisite-dashboard' ),
				'plugin_batch_activate' => __( '批量启用插件', 'wp-multisite-dashboard' ),
				'batch_create'          => __( '批量开站任务', 'wp-multisite-dashboard' ),
				'clone_site'            => __( '站点克隆任务', 'wp-multisite-dashboard' ),
			);
			foreach ( $jobs as $job ) {
				$raw_st   = strtolower( (string) ( $job['status'] ?? 'done' ) );
				$meta     = $st_map[ $raw_st ] ?? array( $raw_st, 'is-mute' );
				$raw_type = (string) ( $job['type'] ?? '' );
				$label    = (string) ( $job['label'] ?? ( is_array( $job['meta'] ?? null ) ? ( $job['meta']['title'] ?? '' ) : '' ) );
				if ( '' === trim( $label ) ) {
					$label = $type_map[ $raw_type ] ?? ( '' !== $raw_type ? $raw_type : (string) ( $job['job_id'] ?? $job['id'] ?? '-' ) );
				}
				$prog     = is_array( $job['progress'] ?? null ) ? $job['progress'] : array();
				$proc_str = isset( $job['processed'] ) ? (string) (int) $job['processed'] : ( isset( $prog['total'] ) && (int) $prog['total'] > 0 ? ( (int) ( $prog['completed'] ?? 0 ) . '/' . (int) $prog['total'] ) : (string) (int) ( $prog['completed'] ?? 0 ) );
				$html    .= '<tr><td>' . esc_html( $label ) . '</td>';
				$html    .= '<td><span class="wpmud-pill ' . esc_attr( $meta[1] ) . '">' . esc_html( $meta[0] ) . '</span></td>';
				$html    .= '<td class="wpmud-num-col">' . esc_html( $proc_str ) . '</td></tr>';
			}
			$html .= '</tbody></table>';
		}
		return $html . '</div>';
	}

	public static function render_announcement_body( string $settings_url ): string {
		$ann   = Options::get( 'announcement', array() );
		$title = is_array( $ann ) ? trim( (string) ( $ann['title'] ?? '' ) ) : '';
		$body  = is_array( $ann ) ? trim( (string) ( $ann['body'] ?? '' ) ) : '';
		$html  = '<div class="wpmud-card-body">';
		if ( '' === $title && '' === $body ) {
			$html .= '<p class="wpmud-calm-empty">' . esc_html__( '尚未发布全网公告，在客户工作台配置后将同步展示给子站管理员。', 'wp-multisite-dashboard' ) . '</p>';
		} else {
			if ( '' !== $title ) {
				$html .= '<p class="wpmud-brief-lead">' . esc_html( $title ) . '</p>';
			}
			$html .= '<p class="wpmud-copy-body">' . esc_html( $body ) . '</p>';
		}
		$html .= '<div class="wpmud-box-foot-row"><span></span><a class="wpmud-text-link" href="' . esc_url( $settings_url . '&tab=workspace' ) . '"><span>' . esc_html__( '编辑公告', 'wp-multisite-dashboard' ) . '</span>' . GutenbergIcons::svg( 'chevron_right_small', 18 ) . '</a></div>';
		return $html . '</div>';
	}

	public static function render_quick_links_body( string $settings_url ): string {
		$links = Options::get( 'quick_links', array() );
		$links = is_array( $links ) ? $links : array();
		$html  = '<div class="wpmud-card-body">';
		if ( array() === $links ) {
			$html .= '<p class="wpmud-calm-empty">' . esc_html__( '暂未添加自定义快捷入口。', 'wp-multisite-dashboard' ) . '</p>';
		} else {
			$html .= '<div class="wpmud-link-grid">';
			foreach ( array_slice( $links, 0, 8 ) as $item ) {
				$is_ext   = ! empty( $item['new_tab'] );
				$target   = $is_ext ? ' target="_blank" rel="noopener noreferrer"' : '';
				$suffix   = $is_ext ? '<span aria-hidden="true">↗</span><span class="screen-reader-text">' . esc_html__( '（在新标签页打开）', 'wp-multisite-dashboard' ) . '</span>' : '';
				$ico_name = ! empty( $item['icon'] ) && is_string( $item['icon'] ) ? (string) $item['icon'] : 'link';
				$ico_svg  = GutenbergIcons::svg( $ico_name, 16, 'wpmud-muted-ico' );
				if ( '' === $ico_svg ) {
					$ico_svg = GutenbergIcons::svg( 'link', 16, 'wpmud-muted-ico' );
				}
				$grp_str  = isset( $item['group'] ) && is_string( $item['group'] ) ? trim( $item['group'] ) : '';
				$grp_html = '' !== $grp_str ? '<span class="wpmud-link-group">' . esc_html( $grp_str ) . '</span>' : '';
				$html    .= '<a class="wpmud-link-tile" href="' . esc_url( (string) $item['url'] ) . '"' . $target . '>' . $ico_svg . '<span>' . esc_html( (string) $item['title'] ) . '</span>' . $grp_html . $suffix . '</a>';
			}
			$html .= '</div>';
		}
		$html .= '<div class="wpmud-box-foot-row"><span></span><a class="wpmud-text-link" href="' . esc_url( $settings_url . '&tab=workspace#wpmud-quick-links-card' ) . '"><span>' . esc_html__( '配置链接', 'wp-multisite-dashboard' ) . '</span>' . GutenbergIcons::svg( 'chevron_right_small', 18 ) . '</a></div>';
		return $html . '</div>';
	}

	public static function render_ecosystem_status_body( SuiteIntegration $suite, string $settings_url, array $brand ): string {
		$eco        = $suite->detect_ecosystem();
		$companions = EcosystemServices::companion_plugins();
		$hide_wl    = ! empty( $brand['hide_vendor_links'] );
		$commercial = ! $hide_wl && ! empty( $brand['commercial'] );
		$can_act    = ! function_exists( 'current_user_can' ) || current_user_can( 'manage_network_plugins' );
		$state_of   = static function ( string $slug, bool $active_fallback ) use ( $companions ): string {
			if ( $active_fallback ) {
				return 'active';
			}
			return isset( $companions[ $slug ]['status'] ) ? (string) $companions[ $slug ]['status'] : 'missing';
		};
		$ai_state = ( ! empty( $eco['wpmind'] ) || ! empty( $eco['wp_ai_client'] ) )
			? 'active'
			: ( isset( $companions['wpmind']['status'] ) ? (string) $companions['wpmind']['status'] : 'missing' );
		$net_set  = static function ( string $path ): string {
			return function_exists( 'network_admin_url' ) ? (string) network_admin_url( $path ) : '';
		};
		$adapt    = static function ( string $text ) use ( $commercial ): string {
			return BrandTerminology::adapt_copy( $text, $commercial );
		};
		$hub_page = static function ( string $slug ): string {
			return \WPMU_Dashboard\Admin\SuiteMenuCollector::network_page_url( $slug );
		};

		$rows = $hide_wl
			? array(
				array( 'slug' => 'wp-multisite-dashboard', 'ico' => 'layout', 'brand' => '', 'label' => __( '多站点仪表盘', 'wp-multisite-dashboard' ), 'state' => 'active', 'manage' => $settings_url ),
				array( 'slug' => 'wpmultisite-core', 'ico' => 'category', 'brand' => '', 'label' => __( '核心治理联动', 'wp-multisite-dashboard' ), 'state' => $state_of( 'wpmultisite-core', ! empty( $eco['wpmultisite-core'] ) ), 'manage' => $hub_page( 'wpmultisite-core' ) ),
				array( 'slug' => 'wp-domain-mapping', 'ico' => 'link', 'brand' => '', 'label' => __( '多站点域名绑定', 'wp-multisite-dashboard' ), 'state' => $state_of( 'wp-domain-mapping', ! empty( $eco['wp-domain-mapping'] ) ), 'manage' => $hub_page( 'domain-mapping' ) ),
				array( 'slug' => 'wpmultisite-provision', 'ico' => 'layout', 'brand' => '', 'label' => __( '多站点蓝图', 'wp-multisite-dashboard' ), 'state' => $state_of( 'wpmultisite-provision', ! empty( $eco['wpmultisite-provision'] ) ), 'manage' => $hub_page( 'wpmultisite-provision' ) ),
				array( 'slug' => 'wpmultisite-sync', 'ico' => 'rotate_right', 'brand' => '', 'label' => __( '多站点同步', 'wp-multisite-dashboard' ), 'state' => $state_of( 'wpmultisite-sync', ! empty( $eco['wpmultisite-sync'] ) ), 'manage' => $hub_page( 'wpmultisite-sync' ) ),
				array( 'slug' => 'wpmultisite-commerce', 'ico' => 'chart_bar', 'brand' => '', 'label' => __( '多站点电商', 'wp-multisite-dashboard' ), 'state' => $state_of( 'wpmultisite-commerce', ! empty( $eco['wpmultisite-commerce'] ) ), 'manage' => $hub_page( 'wpmultisite-commerce' ) ),
				array( 'slug' => 'wpmultisite-directory', 'ico' => 'globe', 'brand' => '', 'label' => __( '多站点目录', 'wp-multisite-dashboard' ), 'state' => $state_of( 'wpmultisite-directory', ! empty( $eco['wpmultisite-directory'] ) ), 'manage' => $hub_page( 'wpmultisite-directory' ) ),
				array( 'slug' => 'wpbee', 'ico' => 'cloud', 'brand' => '', 'label' => __( '多站点远程运维连接器', 'wp-multisite-dashboard' ), 'state' => $state_of( 'wpbee', ! empty( $eco['wpbee'] ) ), 'manage' => $net_set( 'settings.php?page=wpbee-network' ) ),
				array( 'slug' => 'wp-china-yes', 'ico' => 'layout', 'brand' => '', 'label' => __( '白标视觉引擎', 'wp-multisite-dashboard' ), 'state' => $state_of( 'wp-china-yes', ! empty( $eco['wp-china-yes'] ) ), 'manage' => $settings_url . '&tab=overview' ),
				array( 'slug' => 'wpmind', 'ico' => 'tip', 'brand' => '', 'label' => __( '每日智能简报', 'wp-multisite-dashboard' ), 'state' => $ai_state, 'manage' => $net_set( 'settings.php?page=wpmind-network' ) ),
			)
			: array(
				array( 'slug' => 'wp-multisite-dashboard', 'ico' => 'layout', 'brand' => 'wpmultisite', 'label' => $adapt( __( '文派多站点仪表盘', 'wp-multisite-dashboard' ) ), 'state' => 'active', 'manage' => $settings_url ),
				array( 'slug' => 'wpmultisite-core', 'ico' => 'category', 'brand' => 'wpmultisite', 'label' => $adapt( __( '文派多站点核心', 'wp-multisite-dashboard' ) ), 'state' => $state_of( 'wpmultisite-core', ! empty( $eco['wpmultisite-core'] ) ), 'manage' => $hub_page( 'wpmultisite-core' ) ),
				array( 'slug' => 'wp-domain-mapping', 'ico' => 'link', 'brand' => 'wpmultisite', 'label' => $adapt( __( '文派多站点域名绑定', 'wp-multisite-dashboard' ) ), 'state' => $state_of( 'wp-domain-mapping', ! empty( $eco['wp-domain-mapping'] ) ), 'manage' => $hub_page( 'domain-mapping' ) ),
				array( 'slug' => 'wpmultisite-provision', 'ico' => 'layout', 'brand' => 'wpmultisite', 'label' => $adapt( __( '文派多站点蓝图', 'wp-multisite-dashboard' ) ), 'state' => $state_of( 'wpmultisite-provision', ! empty( $eco['wpmultisite-provision'] ) ), 'manage' => $hub_page( 'wpmultisite-provision' ) ),
				array( 'slug' => 'wpmultisite-sync', 'ico' => 'rotate_right', 'brand' => 'wpmultisite', 'label' => $adapt( __( '文派多站点同步', 'wp-multisite-dashboard' ) ), 'state' => $state_of( 'wpmultisite-sync', ! empty( $eco['wpmultisite-sync'] ) ), 'manage' => $hub_page( 'wpmultisite-sync' ) ),
				array( 'slug' => 'wpmultisite-commerce', 'ico' => 'chart_bar', 'brand' => 'wpmultisite', 'label' => $adapt( __( '文派多站点电商', 'wp-multisite-dashboard' ) ), 'state' => $state_of( 'wpmultisite-commerce', ! empty( $eco['wpmultisite-commerce'] ) ), 'manage' => $hub_page( 'wpmultisite-commerce' ) ),
				array( 'slug' => 'wpmultisite-directory', 'ico' => 'globe', 'brand' => 'wpmultisite', 'label' => $adapt( __( '文派多站点目录', 'wp-multisite-dashboard' ) ), 'state' => $state_of( 'wpmultisite-directory', ! empty( $eco['wpmultisite-directory'] ) ), 'manage' => $hub_page( 'wpmultisite-directory' ) ),
				array( 'slug' => 'wpbee', 'ico' => 'cloud', 'brand' => 'server', 'label' => __( '文派小蜜蜂', 'wp-multisite-dashboard' ), 'state' => $state_of( 'wpbee', ! empty( $eco['wpbee'] ) ), 'manage' => $net_set( 'settings.php?page=wpbee-network' ) ),
				array( 'slug' => 'wp-china-yes', 'ico' => 'published', 'brand' => 'wpcy', 'label' => __( '文派叶子白标能力', 'wp-multisite-dashboard' ), 'state' => $state_of( 'wp-china-yes', ! empty( $eco['wp-china-yes'] ) ), 'manage' => $settings_url . '&tab=overview' ),
				array( 'slug' => 'wpmind', 'ico' => 'tip', 'brand' => 'wpmind', 'label' => __( '文派心思 / 站内 AI 连接器', 'wp-multisite-dashboard' ), 'state' => $ai_state, 'manage' => $net_set( 'settings.php?page=wpmind-network' ) ),
			);

		$has_brand_icons = class_exists( '\\Wenpai_Admin_Icons', false );
		$can_inst        = ! function_exists( 'current_user_can' ) || current_user_can( 'install_plugins' );
		$post_url        = function_exists( 'admin_url' ) ? (string) admin_url( 'admin-post.php' ) : '';
		$act_nonce       = function_exists( 'wp_create_nonce' ) ? (string) wp_create_nonce( \WPMU_Dashboard\Admin\SettingsPage::ACTIVATE_NONCE ) : '';
		$inst_nonce      = function_exists( 'wp_create_nonce' ) ? (string) wp_create_nonce( \WPMU_Dashboard\Admin\SettingsPage::INSTALL_NONCE ) : '';
		$html            = '<div class="wpmud-card-body"><div class="wpmud-eco-stack">';
		foreach ( $rows as $row ) {
			$slug      = (string) $row['slug'];
			$icon_html = 'wpmultisite' === $row['brand']
				? '<span class="wpmud-ico" aria-hidden="true">' . GutenbergIcons::brand_logo_svg( 18 ) . '</span>'
				: ( ( '' !== $row['brand'] && $has_brand_icons && \Wenpai_Admin_Icons::has( $row['brand'] ) )
					? '<span class="wpmud-ico" aria-hidden="true">' . \Wenpai_Admin_Icons::svg( $row['brand'] ) . '</span>'
					: GutenbergIcons::svg( $row['ico'], 18, 'wpmud-muted-ico' ) );
			$state     = (string) $row['state'];
			$is_ok     = 'active' === $state;
			$st_label  = $is_ok ? __( '已启用', 'wp-multisite-dashboard' ) : ( 'installed' === $state ? __( '已安装', 'wp-multisite-dashboard' ) : __( '未安装', 'wp-multisite-dashboard' ) );
			$act_html  = '';
			if ( $is_ok && '' !== (string) $row['manage'] ) {
				$act_html = '<a class="wpmud-mini-link" href="' . esc_url( (string) $row['manage'] ) . '">' . esc_html__( '设置', 'wp-multisite-dashboard' ) . '</a>';
			} elseif ( 'installed' === $state && $can_act ) {
				$act_html = '<form class="wpmud-inline-act" method="post" action="' . esc_url( $post_url ) . '">'
					. '<input type="hidden" name="action" value="wpmud_activate_companion" />'
					. '<input type="hidden" name="companion_slug" value="' . esc_attr( $slug ) . '" />'
					. '<input type="hidden" name="return_tab" value="dashboard" />'
					. '<input type="hidden" name="_wpnonce" value="' . esc_attr( $act_nonce ) . '" />'
					. '<button type="submit" class="wpmud-mini-ghost">' . esc_html__( '启用插件', 'wp-multisite-dashboard' ) . '</button></form>';
			} elseif ( 'missing' === $state && ! $hide_wl && $can_inst ) {
				$act_html = '<form class="wpmud-inline-act" method="post" action="' . esc_url( $post_url ) . '">'
					. '<input type="hidden" name="action" value="wpmud_install_companion" />'
					. '<input type="hidden" name="companion_slug" value="' . esc_attr( $slug ) . '" />'
					. '<input type="hidden" name="return_tab" value="dashboard" />'
					. '<input type="hidden" name="_wpnonce" value="' . esc_attr( $inst_nonce ) . '" />'
					. '<button type="submit" class="wpmud-mini-btn">' . esc_html__( '安装', 'wp-multisite-dashboard' ) . '</button></form>';
			}
			$html .= '<div class="wpmud-eco-item"><span class="wpmud-eco-item-left">' . $icon_html . '<span>' . esc_html( $row['label'] ) . '</span></span>';
			$html .= '<span class="wpmud-eco-item-right"><span class="wpmud-pill ' . ( $is_ok ? 'is-ok' : ( 'installed' === $state ? 'is-warn' : 'is-mute' ) ) . '">' . esc_html( $st_label ) . '</span>' . $act_html . '</span></div>';
		}
		$dir_link = ! $hide_wl ? '<a class="wpmud-text-link" href="' . esc_url( \WPMU_Dashboard\Ecosystem\WenPaiInstallTab::install_tab_url() ) . '"><span>' . esc_html__( '文派目录', 'wp-multisite-dashboard' ) . '</span>' . GutenbergIcons::svg( 'chevron_right_small', 18 ) . '</a>' : '<span></span>';
		$html    .= '</div><div class="wpmud-box-foot-row">' . $dir_link . '<a class="wpmud-text-link" href="' . esc_url( $settings_url . '&tab=plugins' ) . '"><span>' . esc_html__( '管理扩展插件', 'wp-multisite-dashboard' ) . '</span>' . GutenbergIcons::svg( 'chevron_right_small', 18 ) . '</a></div></div>';
		return $html;
	}

	public static function render_inspector_drawer_shell(): string {
		$html  = '<div class="wpmud-drawer-backdrop" data-wpmud-drawer-backdrop="1" hidden></div>';
		$html .= '<aside class="wpmud-drawer wenpai-native" id="wpmud-site-inspector" role="dialog" aria-modal="true" aria-labelledby="wpmud-drawer-title" hidden>';
		$html .= '<div class="wpmud-drawer-head"><h3 class="wpmud-drawer-title" id="wpmud-drawer-title">' . esc_html__( '站点速览', 'wp-multisite-dashboard' ) . '</h3>';
		$html .= '<button type="button" class="wpmud-drawer-close" data-wpmud-drawer-close="1" aria-label="' . esc_attr__( '关闭', 'wp-multisite-dashboard' ) . '">' . GutenbergIcons::svg( 'close_small', 20 ) . '</button></div>';
		$html .= '<div class="wpmud-drawer-body" data-wpmud-drawer-body="1"><p class="wpmud-calm-empty">' . esc_html__( '请选择一个站点以查看详情。', 'wp-multisite-dashboard' ) . '</p></div></aside>';
		return $html;
	}
}
