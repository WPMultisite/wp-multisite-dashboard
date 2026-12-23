<?php
/**
 * Secondary composable network widgets and Quick Site Inspector drawer shell.
 *
 * Extracted from NetworkWidgets to keep every PHP file well below the 400-line budget.
 *
 * @package WPMU_Dashboard\Widgets
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Widgets;

use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Ecosystem\SuiteIntegration;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Renders optional network widgets (AI brief, jobs, announcement, quick links, ecosystem) and drawer shell.
 */
final class NetworkExtraWidgets {

	/**
	 * Renders the WPMind / WP 7.0 AI_Client daily brief card.
	 *
	 * @param SuiteIntegration                 $suite        Ecosystem coordinator.
	 * @param array<string, mixed>             $kpi          Numeric KPI map.
	 * @param array<int, array<string, mixed>> $anomalies    Anomaly sites.
	 * @param string                           $settings_url Settings URL.
	 * @param array<string, mixed>             $brand        Brand identity.
	 * @param string                           $span         Grid span.
	 * @return string
	 */
	public static function render_ai_daily_brief(
		SuiteIntegration $suite,
		array $kpi,
		array $anomalies,
		string $settings_url,
		array $brand,
		string $span
	): string {
		$gate     = $suite->get_ai_brief_gate();
		$unlocked = ! empty( $gate['unlocked'] );
		$active   = ! empty( $gate['effective_enabled'] );

		$html  = '<section class="wpmud-card wpmud-span-' . esc_attr( $span ) . '" data-wpmud-widget="ai_daily_brief">';
		$html .= '<div class="wpmud-card-head"><h3 class="wpmud-card-title">' . esc_html__( '每日巡检简报', 'wp-multisite-dashboard' ) . '</h3>';
		$html .= '<span class="wpmud-pill ' . ( $active ? 'is-ok' : 'is-mute' ) . '">' . esc_html( $active ? (string) $gate['provider_name'] : __( '未启用', 'wp-multisite-dashboard' ) ) . '</span></div>';
		$html .= '<div class="wpmud-card-body">';

		if ( $active ) {
			$total = (int) ( $kpi['total_sites'] ?? 0 );
			$anom  = count( $anomalies );
			$html .= '<p class="wpmud-brief-lead">' . esc_html( sprintf( __( '当前全网托管 %d 个站点，今日待关注事项 %d 项。', 'wp-multisite-dashboard' ), $total, $anom ) ) . '</p>';
			$html .= '<ul class="wpmud-brief-list">';
			$html .= '<li>' . esc_html( $anom > 0 ? __( '建议优先检查上方异常列表中的归档与标记站点。', 'wp-multisite-dashboard' ) : __( '全网运行平稳，无高优先级异常待处理。', 'wp-multisite-dashboard' ) ) . '</li>';
			$html .= '<li>' . esc_html( sprintf( __( '网络级已激活插件 %d 款，保持精简有助于降低后台内存占用。', 'wp-multisite-dashboard' ), (int) ( $kpi['network_active_plugins'] ?? 0 ) ) ) . '</li>';
			$html .= '</ul>';
		} elseif ( $unlocked ) {
			$html .= '<p class="wpmud-calm-empty">' . esc_html__( '已检测到智能简报引擎，前往生态联动设置即可开启每日巡检摘要。', 'wp-multisite-dashboard' ) . '</p>';
			$html .= '<a class="wpmud-btn is-ghost" href="' . esc_url( $settings_url . '&tab=ecosystem' ) . '">' . esc_html__( '前往开启', 'wp-multisite-dashboard' ) . '</a>';
		} else {
			$msg   = ! empty( $brand['hide_vendor_links'] )
				? __( '启用兼容的智能简报扩展或升级至 WordPress 7.0 AI Client 后，可自动生成每日巡检摘要。', 'wp-multisite-dashboard' )
				: __( '启用文派心思（WPMind）或 WordPress 7.0 AI Client 后，自动解锁每日巡检简报。', 'wp-multisite-dashboard' );
			$html .= '<p class="wpmud-calm-empty">' . esc_html( $msg ) . '</p>';
			$html .= '<a class="wpmud-btn is-ghost" href="' . esc_url( $settings_url . '&tab=ecosystem' ) . '">' . esc_html__( '查看组件联动', 'wp-multisite-dashboard' ) . '</a>';
		}
		$html .= '</div></section>';
		return $html;
	}

	/**
	 * Renders recent asynchronous jobs table.
	 *
	 * @param array<int, array<string, mixed>> $jobs Recent jobs.
	 * @param string                           $span Grid span.
	 * @return string
	 */
	public static function render_recent_jobs( array $jobs, string $span ): string {
		$html  = '<section class="wpmud-card wpmud-span-' . esc_attr( $span ) . '" data-wpmud-widget="recent_jobs">';
		$html .= '<div class="wpmud-card-head"><h3 class="wpmud-card-title">' . esc_html__( '后台异步任务队列', 'wp-multisite-dashboard' ) . '</h3></div>';
		$html .= '<div class="wpmud-card-body">';
		if ( array() === $jobs ) {
			$html .= '<p class="wpmud-calm-empty">' . esc_html__( '暂无后台作业记录。', 'wp-multisite-dashboard' ) . '</p>';
		} else {
			$html .= '<table class="wpmud-table"><thead><tr><th>' . esc_html__( '任务名称', 'wp-multisite-dashboard' ) . '</th><th>' . esc_html__( '状态', 'wp-multisite-dashboard' ) . '</th><th>' . esc_html__( '处理数', 'wp-multisite-dashboard' ) . '</th></tr></thead><tbody>';
			foreach ( $jobs as $job ) {
				$html .= '<tr><td>' . esc_html( (string) ( $job['label'] ?? $job['id'] ?? '-' ) ) . '</td>';
				$html .= '<td><span class="wpmud-pill is-ok">' . esc_html( (string) ( $job['status'] ?? 'done' ) ) . '</span></td>';
				$html .= '<td class="wpmud-num-col">' . esc_html( (string) ( $job['processed'] ?? 0 ) ) . '</td></tr>';
			}
			$html .= '</tbody></table>';
		}
		$html .= '</div></section>';
		return $html;
	}

	public static function render_announcement_board( string $settings_url, string $span ): string {
		$ann   = Options::get( 'announcement', array() );
		$title = is_array( $ann ) ? trim( (string) ( $ann['title'] ?? '' ) ) : '';
		$body  = is_array( $ann ) ? trim( (string) ( $ann['body'] ?? '' ) ) : '';
		$html  = '<section class="wpmud-card wpmud-span-' . esc_attr( $span ) . '" data-wpmud-widget="announcement_board">';
		$html .= '<div class="wpmud-card-head"><h3 class="wpmud-card-title">' . esc_html__( '全网公告看板', 'wp-multisite-dashboard' ) . '</h3>';
		$html .= '<a class="wpmud-text-link" href="' . esc_url( $settings_url . '&tab=workspace' ) . '">' . esc_html__( '编辑公告', 'wp-multisite-dashboard' ) . '</a></div>';
		$html .= '<div class="wpmud-card-body">';
		if ( '' === $title && '' === $body ) {
			$html .= '<p class="wpmud-calm-empty">' . esc_html__( '尚未发布全网公告，前往客户工作台配置后将同步展示给子站管理员。', 'wp-multisite-dashboard' ) . '</p>';
		} else {
			if ( '' !== $title ) {
				$html .= '<p class="wpmud-brief-lead">' . esc_html( $title ) . '</p>';
			}
			$html .= '<p class="wpmud-copy-body">' . esc_html( $body ) . '</p>';
		}
		$html .= '</div></section>';
		return $html;
	}

	public static function render_quick_links( string $settings_url, string $span ): string {
		$links = Options::get( 'quick_links', array() );
		$links = is_array( $links ) ? $links : array();
		$html  = '<section class="wpmud-card wpmud-span-' . esc_attr( $span ) . '" data-wpmud-widget="quick_links">';
		$html .= '<div class="wpmud-card-head"><h3 class="wpmud-card-title">' . esc_html__( '自定义快捷入口', 'wp-multisite-dashboard' ) . '</h3>';
		$html .= '<a class="wpmud-text-link" href="' . esc_url( $settings_url . '&tab=workspace' ) . '">' . esc_html__( '配置链接', 'wp-multisite-dashboard' ) . '</a></div>';
		$html .= '<div class="wpmud-card-body">';
		if ( array() === $links ) {
			$html .= '<p class="wpmud-calm-empty">' . esc_html__( '暂未添加自定义快捷入口。', 'wp-multisite-dashboard' ) . '</p>';
		} else {
			$html .= '<div class="wpmud-link-grid">';
			foreach ( array_slice( $links, 0, 8 ) as $item ) {
				$target = ! empty( $item['new_tab'] ) ? ' target="_blank" rel="noopener noreferrer"' : '';
				$html  .= '<a class="wpmud-link-tile" href="' . esc_url( (string) $item['url'] ) . '"' . $target . '>' . esc_html( (string) $item['title'] ) . '</a>';
			}
			$html .= '</div>';
		}
		$html .= '</div></section>';
		return $html;
	}

	public static function render_ecosystem_status( SuiteIntegration $suite, string $settings_url, array $brand, string $span ): string {
		$eco  = $suite->detect_ecosystem();
		$rows = ! empty( $brand['hide_vendor_links'] )
			? array(
				array( 'label' => __( '多站点核心桥接', 'wp-multisite-dashboard' ), 'active' => ! empty( $eco['wpmultisite-core'] ) ),
				array( 'label' => __( '白标视觉引擎', 'wp-multisite-dashboard' ), 'active' => ! empty( $eco['wp-china-yes'] ) ),
				array( 'label' => __( '每日智能简报', 'wp-multisite-dashboard' ), 'active' => ! empty( $eco['wpmind'] ) || ! empty( $eco['wp_ai_client'] ) ),
			)
			: array(
				array( 'label' => __( '文派多站点核心', 'wp-multisite-dashboard' ), 'active' => ! empty( $eco['wpmultisite-core'] ) ),
				array( 'label' => __( '白标品牌能力（文派叶子）', 'wp-multisite-dashboard' ), 'active' => ! empty( $eco['wp-china-yes'] ) ),
				array( 'label' => __( '智能简报引擎（文派心思 / AI Client）', 'wp-multisite-dashboard' ), 'active' => ! empty( $eco['wpmind'] ) || ! empty( $eco['wp_ai_client'] ) ),
			);

		$html  = '<section class="wpmud-card wpmud-span-' . esc_attr( $span ) . '" data-wpmud-widget="ecosystem_status">';
		$html .= '<div class="wpmud-card-head"><h3 class="wpmud-card-title">' . esc_html__( '组件联动状态', 'wp-multisite-dashboard' ) . '</h3>';
		$html .= '<a class="wpmud-text-link" href="' . esc_url( $settings_url . '&tab=ecosystem' ) . '">' . esc_html__( '管理联动', 'wp-multisite-dashboard' ) . '</a></div>';
		$html .= '<div class="wpmud-card-body"><div class="wpmud-eco-strip">';
		foreach ( $rows as $row ) {
			$html .= '<div class="wpmud-eco-item"><span>' . esc_html( $row['label'] ) . '</span>';
			$html .= '<span class="wpmud-pill ' . ( $row['active'] ? 'is-ok' : 'is-mute' ) . '">' . esc_html( $row['active'] ? __( '已连接', 'wp-multisite-dashboard' ) : __( '未安装', 'wp-multisite-dashboard' ) ) . '</span></div>';
		}
		$html .= '</div></div></section>';
		return $html;
	}

	/**
	 * Renders the reusable 420px Quick Site Inspector slide-over drawer markup.
	 *
	 * @return string
	 */
	public static function render_inspector_drawer_shell(): string {
		$html  = '<div class="wpmud-drawer-backdrop" data-wpmud-drawer-backdrop="1" hidden></div>';
		$html .= '<aside class="wpmud-drawer wenpai-native" id="wpmud-site-inspector" role="dialog" aria-modal="true" aria-labelledby="wpmud-drawer-title" hidden>';
		$html .= '<div class="wpmud-drawer-head">';
		$html .= '<h3 class="wpmud-drawer-title" id="wpmud-drawer-title">' . esc_html__( '站点速览', 'wp-multisite-dashboard' ) . '</h3>';
		$html .= '<button type="button" class="wpmud-drawer-close" data-wpmud-drawer-close="1" aria-label="' . esc_attr__( '关闭', 'wp-multisite-dashboard' ) . '">×</button>';
		$html .= '</div>';
		$html .= '<div class="wpmud-drawer-body" data-wpmud-drawer-body="1"><p class="wpmud-calm-empty">' . esc_html__( '请选择一个站点以查看详情。', 'wp-multisite-dashboard' ) . '</p></div>';
		$html .= '</aside>';
		return $html;
	}
}
