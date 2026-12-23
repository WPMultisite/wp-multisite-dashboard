<?php
/**
 * Composable Network Dashboard widgets renderer for `wp-admin/network/index.php`.
 *
 * Strictly executes ONLY enabled widgets returned by WidgetRegistry::get_active_widgets('network').
 * Disabled widgets execute zero queries and zero DOM rendering.
 *
 * @package WPMU_Dashboard\Widgets
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Widgets;

use WPMU_Dashboard\Core\UserPreferences;
use WPMU_Dashboard\Data\DataProviderInterface;
use WPMU_Dashboard\Ecosystem\AccountGate;
use WPMU_Dashboard\Ecosystem\SuiteIntegration;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Renders the modern Network Dashboard composable workspace and primary insight widgets.
 */
final class NetworkWidgets {

	private DataProviderInterface $provider;
	private WidgetRegistry $registry;
	private SuiteIntegration $suite;
	private AccountGate $account_gate;

	public function __construct(
		DataProviderInterface $provider,
		WidgetRegistry $registry,
		SuiteIntegration $suite,
		AccountGate $account_gate
	) {
		$this->provider     = $provider;
		$this->registry     = $registry;
		$this->suite        = $suite;
		$this->account_gate = $account_gate;
	}

	public function register_hooks(): void {
		if ( function_exists( 'add_action' ) ) {
			add_action( 'wp_network_dashboard_setup', array( $this, 'register_network_meta_box' ), 20 );
		}
	}

	public function register_network_meta_box(): void {
		if ( ! function_exists( 'wp_add_dashboard_widget' ) ) {
			return;
		}
		$brand = $this->account_gate->get_brand_identity();
		wp_add_dashboard_widget(
			'wpmud_network_workspace',
			esc_html( $brand['brand_name'] ),
			array( $this, 'render_workspace' ),
			null,
			null,
			'normal',
			'high'
		);
	}

	public function render_workspace(): void {
		echo $this->render_workspace_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside builder.
	}

	/**
	 * Builds the escaped HTML for the Network Dashboard workspace (testable offline).
	 *
	 * @return string
	 */
	public function render_workspace_html(): string {
		$active_widgets = $this->registry->get_active_widgets( 'network' );
		$brand          = $this->account_gate->get_brand_identity();
		$summary        = $this->provider->get_network_summary();
		$kpi            = is_array( $summary['kpi'] ?? null ) ? $summary['kpi'] : array();
		$snap           = is_array( $summary['snapshot'] ?? null ) ? $summary['snapshot'] : array();
		$env            = is_array( $summary['environment'] ?? null ) ? $summary['environment'] : array();

		$active_ids = array_column( $active_widgets, 'id' );
		$sites_page = ( in_array( 'network_activity_chart', $active_ids, true ) || in_array( 'site_launchpad', $active_ids, true ) )
			? $this->provider->search_sites( array( 'per_page' => 24, 'page' => 1 ) )
			: array( 'sites' => array(), 'total' => 0 );
		$sites_list = is_array( $sites_page['sites'] ?? null ) ? $sites_page['sites'] : array();
		$anomalies  = ( in_array( 'health_ring_anomalies', $active_ids, true ) || in_array( 'ai_daily_brief', $active_ids, true ) )
			? $this->provider->get_anomaly_sites( 6 )
			: array();
		$jobs       = in_array( 'recent_jobs', $active_ids, true ) ? $this->provider->get_recent_jobs( 6 ) : array();

		$add_site_url = function_exists( 'network_admin_url' ) ? (string) network_admin_url( 'site-new.php' ) : '#';
		$settings_url = function_exists( 'network_admin_url' ) ? (string) network_admin_url( 'settings.php?page=wpmud-settings' ) : '#';
		$sites_url    = function_exists( 'network_admin_url' ) ? (string) network_admin_url( 'sites.php' ) : '#';
		$gen_ts       = (int) ( $snap['generated_at'] ?? 0 );
		$fresh_text   = $gen_ts > 0
			? sprintf( __( '快照更新于 %s', 'wp-multisite-dashboard' ), function_exists( 'wp_date' ) ? wp_date( 'H:i', $gen_ts ) : gmdate( 'H:i', $gen_ts ) )
			: __( '正在后台生成首次快照', 'wp-multisite-dashboard' );

		$html  = '<div class="wpmud-scope wpmud-canvas wenpai-native" data-wpmud-scope="network">';
		$html .= '<header class="wpmud-subhead"><div class="wpmud-subhead-left">';
		$html .= '<h2 class="wpmud-page-title">' . esc_html( $brand['brand_name'] ) . '</h2>';
		$html .= '<span class="wpmud-status-line"><span class="wpmud-dot is-ok" aria-hidden="true"></span>' . esc_html( $fresh_text ) . '</span>';
		$html .= '</div><div class="wpmud-subhead-actions">';
		$html .= '<button type="button" class="wpmud-btn is-ghost" data-wpmud-open-switcher="1">' . esc_html__( '快速切站', 'wp-multisite-dashboard' ) . ' <kbd class="wpmud-kbd">⌘K</kbd></button>';
		$html .= '<button type="button" class="wpmud-btn is-ghost" data-wpmud-refresh-snapshot="1">' . esc_html__( '刷新快照', 'wp-multisite-dashboard' ) . '</button>';
		$html .= '<a class="wpmud-btn is-ghost" href="' . esc_url( $settings_url . '&tab=widgets' ) . '">' . esc_html__( '拼装挂件', 'wp-multisite-dashboard' ) . '</a>';
		$html .= '<a class="wpmud-btn is-primary" href="' . esc_url( $add_site_url ) . '">' . esc_html__( '新建站点', 'wp-multisite-dashboard' ) . '</a>';
		$html .= '</div></header><div class="wpmud-grid">';

		foreach ( $active_widgets as $widget ) {
			$wid  = (string) $widget['id'];
			$span = (string) ( $widget['span'] ?? 'half' );
			if ( isset( $widget['callback'] ) && is_callable( $widget['callback'] ) ) {
				ob_start();
				call_user_func( $widget['callback'], $summary );
				$custom = (string) ob_get_clean();
				$html  .= '<section class="wpmud-card wpmud-span-' . esc_attr( $span ) . '" data-wpmud-widget="' . esc_attr( $wid ) . '">';
				$html  .= '<div class="wpmud-card-head"><h3 class="wpmud-card-title">' . esc_html( (string) $widget['title'] ) . '</h3></div>';
				$html  .= '<div class="wpmud-card-body">' . $custom . '</div></section>';
				continue;
			}
			$html .= $this->dispatch_widget( $wid, $span, $kpi, $env, $sites_list, $anomalies, $jobs, $sites_url, $settings_url, $brand );
		}

		$html .= '</div>' . NetworkExtraWidgets::render_inspector_drawer_shell() . '</div>';
		return $html;
	}

	private function dispatch_widget(
		string $wid,
		string $span,
		array $kpi,
		array $env,
		array $sites,
		array $anomalies,
		array $jobs,
		string $sites_url,
		string $settings_url,
		array $brand
	): string {
		if ( 'kpi_strip' === $wid ) {
			return $this->render_kpi_strip( $kpi, $env );
		}
		if ( 'network_activity_chart' === $wid ) {
			return $this->render_activity_chart( $kpi, $sites, $span );
		}
		if ( 'health_ring_anomalies' === $wid ) {
			return $this->render_health_and_anomalies( $kpi, $anomalies, $sites_url, $span );
		}
		if ( 'site_launchpad' === $wid ) {
			return $this->render_site_launchpad( $sites, $sites_url, $span );
		}
		if ( 'ai_daily_brief' === $wid ) {
			return NetworkExtraWidgets::render_ai_daily_brief( $this->suite, $kpi, $anomalies, $settings_url, $brand, $span );
		}
		if ( 'recent_jobs' === $wid ) {
			return NetworkExtraWidgets::render_recent_jobs( $jobs, $span );
		}
		if ( 'announcement_board' === $wid ) {
			return NetworkExtraWidgets::render_announcement_board( $settings_url, $span );
		}
		if ( 'quick_links' === $wid ) {
			return NetworkExtraWidgets::render_quick_links( $settings_url, $span );
		}
		if ( 'ecosystem_status' === $wid ) {
			return NetworkExtraWidgets::render_ecosystem_status( $this->suite, $settings_url, $brand, $span );
		}
		return '';
	}

	private function render_kpi_strip( array $kpi, array $env ): string {
		$total_sites   = (int) ( $kpi['total_sites'] ?? 0 );
		$anomaly_sites = (int) ( $kpi['anomaly_sites'] ?? 0 );
		$total_users   = (int) ( $kpi['total_users'] ?? 0 );
		$net_plugins   = (int) ( $kpi['network_active_plugins'] ?? 0 );
		$all_plugins   = (int) ( $kpi['installed_plugins'] ?? 0 );

		$items = array(
			array(
				'label' => __( '全网站点', 'wp-multisite-dashboard' ),
				'val'   => (string) $total_sites,
				'zero'  => 0 === $total_sites,
				'meta'  => sprintf( __( '公开 %d · 已归档 %d', 'wp-multisite-dashboard' ), (int) ( $kpi['public_sites'] ?? 0 ), (int) ( $kpi['archived_sites'] ?? 0 ) ),
			),
			array(
				'label' => __( '待关注站点', 'wp-multisite-dashboard' ),
				'val'   => (string) $anomaly_sites,
				'zero'  => 0 === $anomaly_sites,
				'tone'  => $anomaly_sites > 0 ? 'warn' : 'ok',
				'meta'  => $anomaly_sites > 0 ? __( '含归档、标记或巡检提醒', 'wp-multisite-dashboard' ) : __( '全部站点运行正常', 'wp-multisite-dashboard' ),
			),
			array(
				'label' => __( '全网用户', 'wp-multisite-dashboard' ),
				'val'   => (string) $total_users,
				'zero'  => 0 === $total_users,
				'meta'  => sprintf( __( '多站点网络数 %d', 'wp-multisite-dashboard' ), max( 1, (int) ( $env['network_count'] ?? 1 ) ) ),
			),
			array(
				'label' => __( '网络启用插件', 'wp-multisite-dashboard' ),
				'val'   => (string) $net_plugins,
				'zero'  => 0 === $net_plugins,
				'meta'  => sprintf( __( '共安装 %d 款插件', 'wp-multisite-dashboard' ), $all_plugins ),
			),
		);

		$html = '<section class="wpmud-kpi-strip wpmud-span-full" data-wpmud-widget="kpi_strip">';
		foreach ( $items as $it ) {
			$val_cls = 'wpmud-kpi-num' . ( ! empty( $it['zero'] ) ? ' is-zero' : '' ) . ( isset( $it['tone'] ) && 'warn' === $it['tone'] ? ' is-warn' : '' );
			$html   .= '<div class="wpmud-kpi-cell"><span class="wpmud-kpi-label">' . esc_html( $it['label'] ) . '</span>';
			$html   .= '<span class="' . esc_attr( $val_cls ) . '">' . esc_html( $it['val'] ) . '</span>';
			$html   .= '<span class="wpmud-kpi-meta">' . esc_html( $it['meta'] ) . '</span></div>';
		}
		return $html . '</section>';
	}

	private function render_activity_chart( array $kpi, array $sites, string $span ): string {
		$total   = max( 0, (int) ( $kpi['total_sites'] ?? 0 ) );
		$public  = max( 0, (int) ( $kpi['public_sites'] ?? 0 ) );
		$labels  = array();
		$buckets = array();
		$now     = time();

		for ( $d = 6; $d >= 0; $d-- ) {
			$ts                               = $now - ( $d * 86400 );
			$labels[]                         = gmdate( 'm/d', $ts );
			$buckets[ gmdate( 'Y-m-d', $ts ) ] = 0;
		}
		foreach ( $sites as $s ) {
			$reg = isset( $s['registered'] ) && is_string( $s['registered'] ) ? substr( $s['registered'], 0, 10 ) : '';
			if ( '' !== $reg && array_key_exists( $reg, $buckets ) ) {
				++$buckets[ $reg ];
			}
		}
		$running = max( 0, $public - array_sum( $buckets ) );
		$series  = array();
		$bars    = array();
		foreach ( $buckets as $delta ) {
			$running += $delta;
			$series[] = $running;
			$bars[]   = $delta;
		}

		$html  = '<section class="wpmud-card wpmud-span-' . esc_attr( $span ) . '" data-wpmud-widget="network_activity_chart">';
		$html .= '<div class="wpmud-card-head"><div><h3 class="wpmud-card-title">' . esc_html__( '全网站点趋势与实时脉搏', 'wp-multisite-dashboard' ) . '</h3>';
		$html .= '<p class="wpmud-card-sub">' . esc_html( sprintf( __( '公开可用 %d / 共 %d 个站点 · 点击刻度快速检视', 'wp-multisite-dashboard' ), $public, $total ) ) . '</p></div></div>';
		$html .= '<div class="wpmud-card-body">' . ChartRenderer::render_smooth_spline( $series, $labels, $bars, __( '个可用站点', 'wp-multisite-dashboard' ), 'net' );
		$html .= '<div class="wpmud-pulse-block"><span class="wpmud-micro-label">' . esc_html__( '站点健康脉搏', 'wp-multisite-dashboard' ) . '</span>';
		return $html . ChartRenderer::render_pulse_strip( $sites ) . '</div></div></section>';
	}

	private function render_health_and_anomalies( array $kpi, array $anomalies, string $sites_url, string $span ): string {
		$total    = (int) ( $kpi['total_sites'] ?? 0 );
		$segments = array(
			array( 'label' => __( '公开正常', 'wp-multisite-dashboard' ), 'count' => (int) ( $kpi['public_sites'] ?? 0 ), 'tone' => 'ok' ),
			array( 'label' => __( '已归档', 'wp-multisite-dashboard' ), 'count' => (int) ( $kpi['archived_sites'] ?? 0 ), 'tone' => 'warn' ),
			array( 'label' => __( '异常标记', 'wp-multisite-dashboard' ), 'count' => (int) ( $kpi['spam_sites'] ?? 0 ) + (int) ( $kpi['deleted_sites'] ?? 0 ), 'tone' => 'bad' ),
		);

		$html  = '<section class="wpmud-card wpmud-span-' . esc_attr( $span ) . '" data-wpmud-widget="health_ring_anomalies">';
		$html .= '<div class="wpmud-card-head"><h3 class="wpmud-card-title">' . esc_html__( '站点健康与异常聚焦', 'wp-multisite-dashboard' ) . '</h3>';
		$html .= '<a class="wpmud-text-link" href="' . esc_url( $sites_url ) . '">' . esc_html__( '全部站点', 'wp-multisite-dashboard' ) . '</a></div>';
		$html .= '<div class="wpmud-card-body">' . ChartRenderer::render_segmented_ring( $segments, $total, __( '站点数', 'wp-multisite-dashboard' ) );
		$html .= '<div class="wpmud-anomaly-list">';
		if ( array() === $anomalies ) {
			$html .= '<p class="wpmud-calm-empty">' . esc_html__( '当前未发现异常站点，全部子站状态稳定。', 'wp-multisite-dashboard' ) . '</p>';
		} else {
			foreach ( array_slice( $anomalies, 0, 4 ) as $item ) {
				$bid   = (int) ( $item['blog_id'] ?? 0 );
				$html .= '<button type="button" class="wpmud-anomaly-row" data-wpmud-inspect="' . esc_attr( (string) $bid ) . '">';
				$html .= '<span class="wpmud-anomaly-name">' . esc_html( (string) ( $item['name'] ?? ( '#' . $bid ) ) ) . '</span>';
				$html .= '<span class="wpmud-pill is-warn">' . esc_html( (string) ( $item['reason'] ?? __( '需要核查', 'wp-multisite-dashboard' ) ) ) . '</span></button>';
			}
		}
		return $html . '</div></div></section>';
	}

	private function render_site_launchpad( array $sites, string $sites_url, string $span ): string {
		$starred = UserPreferences::get_starred_sites();
		usort(
			$sites,
			static function ( array $a, array $b ) use ( $starred ): int {
				$as = in_array( (int) ( $a['blog_id'] ?? 0 ), $starred, true ) ? 0 : 1;
				$bs = in_array( (int) ( $b['blog_id'] ?? 0 ), $starred, true ) ? 0 : 1;
				return $as <=> $bs;
			}
		);
		$top = array_slice( $sites, 0, 6 );

		$html  = '<section class="wpmud-card wpmud-span-' . esc_attr( $span ) . '" data-wpmud-widget="site_launchpad">';
		$html .= '<div class="wpmud-card-head"><h3 class="wpmud-card-title">' . esc_html__( '站点快捷启动台', 'wp-multisite-dashboard' ) . '</h3>';
		$html .= '<a class="wpmud-text-link" href="' . esc_url( $sites_url ) . '">' . esc_html__( '管理全部站点', 'wp-multisite-dashboard' ) . '</a></div>';

		if ( array() === $top ) {
			return $html . '<div class="wpmud-card-body"><p class="wpmud-calm-empty">' . esc_html__( '暂无可显示的站点。', 'wp-multisite-dashboard' ) . '</p></div></section>';
		}

		$html .= '<div class="wpmud-site-matrix">';
		foreach ( $top as $site ) {
			$bid     = (int) ( $site['blog_id'] ?? 0 );
			$name    = (string) ( $site['title'] ?? $site['name'] ?? ( '#' . $bid ) );
			$host    = (string) ( ( $site['domain'] ?? '' ) . ( $site['path'] ?? '/' ) );
			$admin   = (string) ( $site['admin_url'] ?? '#' );
			$is_star = in_array( $bid, $starred, true );
			$status  = (string) ( $site['status'] ?? 'active' );
			$dot_cls = ( 'active' === $status || 'public' === $status ) ? 'is-ok' : ( 'archived' === $status ? 'is-warn' : 'is-bad' );
			$html   .= '<div class="wpmud-site-cell"><div class="wpmud-site-cell-top">';
			$html   .= '<span class="wpmud-dot ' . esc_attr( $dot_cls ) . '" aria-hidden="true"></span>';
			$html   .= '<a class="wpmud-site-name" href="' . esc_url( $admin ) . '">' . esc_html( $name ) . '</a>';
			$html   .= '<button type="button" class="wpmud-star-btn' . ( $is_star ? ' is-starred' : '' ) . '" data-wpmud-star="' . esc_attr( (string) $bid ) . '" aria-label="' . esc_attr__( '星标站点', 'wp-multisite-dashboard' ) . '">' . ( $is_star ? '★' : '☆' ) . '</button>';
			$html   .= '</div><div class="wpmud-site-host">' . esc_html( $host ) . '</div><div class="wpmud-site-cell-foot">';
			$html   .= '<a class="wpmud-cell-act" href="' . esc_url( $admin ) . '">' . esc_html__( '进后台', 'wp-multisite-dashboard' ) . '</a>';
			$html   .= '<button type="button" class="wpmud-cell-act" data-wpmud-inspect="' . esc_attr( (string) $bid ) . '">' . esc_html__( '侧栏速览', 'wp-multisite-dashboard' ) . '</button></div></div>';
		}
		return $html . '</div></section>';
	}

	/**
	 * Back-compat proxy for RoleIsolation drawer mounting.
	 *
	 * @return string
	 */
	public static function render_inspector_drawer_shell(): string {
		return NetworkExtraWidgets::render_inspector_drawer_shell();
	}
}
