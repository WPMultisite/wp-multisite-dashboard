<?php
/**
 * Composable Network Dashboard widgets renderer for `wp-admin/network/index.php`.
 *
 * Renders the full-width top header + 4-column watermark KPI strip above WordPress's native
 * `#dashboard-widgets` sortable grid, and registers each active composable widget as its own
 * native draggable WordPress dashboard meta box (disabled widgets execute zero queries).
 *
 * @package WPMU_Dashboard\Widgets
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Widgets;

use WPMU_Dashboard\Core\UserPreferences;
use WPMU_Dashboard\Data\DataProviderInterface;
use WPMU_Dashboard\Ecosystem\AccountGate;
use WPMU_Dashboard\Ecosystem\SuiteIntegration;
use WPMU_Dashboard\Icons\GutenbergIcons;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Coordinates Network Dashboard hero strip and native draggable composable meta boxes.
 */
final class NetworkWidgets {

	private DataProviderInterface $provider;
	private WidgetRegistry $registry;
	private SuiteIntegration $suite;
	private AccountGate $account_gate;

	/** @var array<string, mixed>|null Per-request memoized context for native meta boxes. */
	private ?array $ctx = null;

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
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}
		add_action( 'wp_network_dashboard_setup', array( $this, 'register_network_meta_box' ), 20 );
		add_action( 'network_admin_notices', array( $this, 'render_network_hero' ), 5 );
	}

	/**
	 * Outputs the full-width flush header + 4-column KPI watermark strip on network index.php.
	 *
	 * @return void
	 */
	public function render_network_hero(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! is_object( $screen ) || ! in_array( (string) ( $screen->id ?? '' ), array( 'dashboard-network' ), true ) ) {
			return;
		}
		$c = $this->load_context();
		echo '<div class="wpmud-scope wpmud-hero-wrap wenpai-native" data-wpmud-scope="network">';
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only flash notice flag after PRG POST.
		$activated_slug = isset( $_GET['wpmud_activated'] ) ? sanitize_key( (string) wp_unslash( $_GET['wpmud_activated'] ) ) : '';
		$raw_installed  = $_GET['wpmud_installed'] ?? $_GET['installed'] ?? '';
		$installed_slug = is_string( $raw_installed ) ? sanitize_key( (string) wp_unslash( $raw_installed ) ) : '';
		$activate_err   = ! empty( $_GET['wpmud_activate_err'] );
		$install_err    = ! empty( $_GET['wpmud_install_err'] ) || ! empty( $_GET['install_err'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( '' !== $activated_slug ) {
			$all  = \WPMU_Dashboard\Ecosystem\EcosystemServices::companion_plugins();
			$name = $all[ $activated_slug ]['name'] ?? $activated_slug;
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( __( '已在全网启用「%s」。', 'wp-multisite-dashboard' ), (string) $name ) ) . '</p></div>';
		} elseif ( '' !== $installed_slug ) {
			$all  = \WPMU_Dashboard\Ecosystem\EcosystemServices::companion_plugins();
			$name = $all[ $installed_slug ]['name'] ?? $installed_slug;
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( __( '已安装「%s」，点击启用即可生效。', 'wp-multisite-dashboard' ), (string) $name ) ) . '</p></div>';
		} elseif ( $activate_err || $install_err ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( '操作未完成，请检查目录写权限或在「插件 → 安装插件 → 文派」重试。', 'wp-multisite-dashboard' ) . '</p></div>';
		}
		echo $this->render_subhead_html( $c ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside builder.
		if ( in_array( 'kpi_strip', $c['active_ids'], true ) ) {
			echo $this->render_kpi_strip( $c['kpi'], $c['env'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside builder.
		}
		echo NetworkExtraWidgets::render_inspector_drawer_shell(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside builder.
		echo '</div>';
	}

	/**
	 * Registers each active composable widget as a native draggable WordPress dashboard widget.
	 *
	 * @return void
	 */
	public function register_network_meta_box(): void {
		if ( ! function_exists( 'wp_add_dashboard_widget' ) ) {
			return;
		}
		$c          = $this->load_context();
		$hero_ids   = array( 'network_activity_chart', 'health_ring_anomalies', 'site_launchpad' );
		$side_slots = array( 'health_ring_anomalies', 'ai_daily_brief', 'server_environment', 'storage_quota_overview', 'quick_links', 'ecosystem_status' );
		$icon_map   = array(
			'network_activity_chart'  => 'chart_bar',
			'health_ring_anomalies'   => 'published',
			'site_launchpad'          => 'category',
			'ai_daily_brief'          => 'tip',
			'recent_jobs'             => 'scheduled',
			'announcement_board'      => 'comment',
			'quick_links'             => 'link',
			'ecosystem_status'        => 'plugins',
			'server_environment'      => 'cog',
			'network_todo'            => 'post_list',
			'recent_network_activity' => 'time',
			'storage_quota_overview'  => 'cloud',
		);

		foreach ( $c['active_widgets'] as $widget ) {
			$wid = (string) $widget['id'];
			if ( 'kpi_strip' === $wid ) {
				continue;
			}
			$ext_col = isset( $widget['column'] ) && in_array( $widget['column'], array( 'normal', 'side' ), true ) ? (string) $widget['column'] : '';
			$context = '' !== $ext_col ? $ext_col : ( in_array( $wid, $side_slots, true ) ? 'side' : 'normal' );
			$ico_key = $icon_map[ $wid ] ?? ( isset( $widget['icon'] ) && is_string( $widget['icon'] ) ? $widget['icon'] : 'plugins' );
			$ico   = GutenbergIcons::svg( $ico_key, 20, 'wpmud-card-ico' ) ?: GutenbergIcons::svg( 'plugins', 20, 'wpmud-card-ico' );
			$title = $ico . '<span>' . esc_html( (string) $widget['title'] ) . '</span>';

			$is_ext = 'ecosystem' === (string) ( $widget['category'] ?? '' ) || ! empty( $widget['callback'] );
			$prio   = ( ! $is_ext && in_array( $wid, $hero_ids, true ) ) ? 'high' : 'low';
			wp_add_dashboard_widget(
				'wpmud_box_' . $wid,
				$title,
				function () use ( $widget ): void {
					echo $this->render_single_box_body( $widget ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside builder.
				},
				null,
				null,
				$context,
				$prio
			);
		}
	}

	/** Builds the full workspace HTML (offline tests & standalone previews). */
	public function render_workspace_html(): string {
		$c     = $this->load_context();
		$html  = '<div class="wpmud-scope wpmud-canvas wenpai-native" data-wpmud-scope="network">';
		$html .= $this->render_subhead_html( $c );
		$html .= '<div class="wpmud-grid">';
		foreach ( $c['active_widgets'] as $widget ) {
			$wid  = (string) $widget['id'];
			$span = (string) ( $widget['span'] ?? 'half' );
			if ( 'kpi_strip' === $wid ) {
				$html .= $this->render_kpi_strip( $c['kpi'], $c['env'] );
				continue;
			}
			if ( isset( $widget['callback'] ) && is_callable( $widget['callback'] ) ) {
				ob_start();
				call_user_func( $widget['callback'], $c['summary'] );
				$custom = (string) ob_get_clean();
				$html  .= '<section class="wpmud-card wpmud-span-' . esc_attr( $span ) . '" data-wpmud-widget="' . esc_attr( $wid ) . '"><div class="wpmud-card-head"><h3 class="wpmud-card-title">' . esc_html( (string) $widget['title'] ) . '</h3></div><div class="wpmud-card-body">' . $custom . '</div></section>';
				continue;
			}
			$html .= '<section class="wpmud-card wpmud-span-' . esc_attr( $span ) . '" data-wpmud-widget="' . esc_attr( $wid ) . '">';
			$html .= '<div class="wpmud-card-head"><h3 class="wpmud-card-title">' . esc_html( (string) $widget['title'] ) . '</h3></div>';
			$html .= $this->render_single_box_body( $widget, false ) . '</section>';
		}
		return $html . '</div>' . NetworkExtraWidgets::render_inspector_drawer_shell() . '</div>';
	}

	/** @return array<string, mixed> */
	private function load_context(): array {
		if ( null !== $this->ctx ) {
			return $this->ctx;
		}
		$active_widgets = $this->registry->get_active_widgets( 'network' );
		$brand          = $this->account_gate->get_brand_identity();
		$summary        = $this->provider->get_network_summary();
		$active_ids     = array_column( $active_widgets, 'id' );
		$sites_page     = ( in_array( 'network_activity_chart', $active_ids, true ) || in_array( 'site_launchpad', $active_ids, true ) || in_array( 'recent_network_activity', $active_ids, true ) )
			? $this->provider->search_sites( array( 'per_page' => 24, 'page' => 1 ) )
			: array( 'sites' => array(), 'total' => 0 );

		$this->ctx = array(
			'active_widgets' => $active_widgets,
			'active_ids'     => $active_ids,
			'brand'          => $brand,
			'summary'        => $summary,
			'kpi'            => is_array( $summary['kpi'] ?? null ) ? $summary['kpi'] : array(),
			'snap'           => is_array( $summary['snapshot'] ?? null ) ? $summary['snapshot'] : array(),
			'env'            => is_array( $summary['environment'] ?? null ) ? $summary['environment'] : array(),
			'sites'          => is_array( $sites_page['sites'] ?? null ) ? $sites_page['sites'] : array(),
			'anomalies'      => ( in_array( 'health_ring_anomalies', $active_ids, true ) || in_array( 'ai_daily_brief', $active_ids, true ) ) ? $this->provider->get_anomaly_sites( 6 ) : array(),
			'jobs'           => in_array( 'recent_jobs', $active_ids, true ) ? $this->provider->get_recent_jobs( 6 ) : array(),
			'add_site_url'   => function_exists( 'network_admin_url' ) ? (string) network_admin_url( 'site-new.php' ) : '#',
			'settings_url'   => \WPMU_Dashboard\Admin\SettingsPage::network_url(),
			'sites_url'      => function_exists( 'network_admin_url' ) ? (string) network_admin_url( 'sites.php' ) : '#',
		);
		return $this->ctx;
	}

	private function render_subhead_html( array $c ): string {
		$gen_ts     = (int) ( $c['snap']['generated_at'] ?? 0 );
		$fresh_text = $gen_ts > 0
			? sprintf( __( '快照同步于 %s', 'wp-multisite-dashboard' ), function_exists( 'wp_date' ) ? wp_date( 'H:i', $gen_ts ) : gmdate( 'H:i', $gen_ts ) )
			: __( '实时概览就绪', 'wp-multisite-dashboard' );
		$crumb      = ! empty( $c['brand']['whitelabel_active'] ) ? (string) $c['brand']['brand_name'] : __( '网络管理', 'wp-multisite-dashboard' );

		$html  = '<header class="wpmud-subhead"><div class="wpmud-subhead-left">';
		$html .= '<h2 class="wpmud-page-title">' . esc_html__( '仪表盘', 'wp-multisite-dashboard' ) . '</h2>';
		$html .= '<span class="wpmud-crumb">' . esc_html( $crumb ) . '</span>';
		$html .= '<span class="wpmud-status-line">' . GutenbergIcons::svg( 'published', 16, 'wpmud-tone-ico is-ok' ) . '<span>' . esc_html( $fresh_text ) . '</span></span>';
		$html .= '</div><div class="wpmud-subhead-actions">';
		$html .= '<button type="button" class="wpmud-btn is-ghost" data-wpmud-refresh-snapshot="1">' . GutenbergIcons::svg( 'rotate_right', 18 ) . '<span>' . esc_html__( '刷新快照', 'wp-multisite-dashboard' ) . '</span></button>';
		$html .= '<a class="wpmud-btn is-primary" href="' . esc_url( $c['add_site_url'] ) . '">' . GutenbergIcons::svg( 'plus', 18 ) . '<span>' . esc_html__( '新建站点', 'wp-multisite-dashboard' ) . '</span></a>';
		return $html . '</div></header>';
	}

	private function render_single_box_body( array $widget, bool $wrap_scope = true ): string {
		$c   = $this->load_context();
		$wid = (string) $widget['id'];
		if ( isset( $widget['callback'] ) && is_callable( $widget['callback'] ) ) {
			ob_start();
			call_user_func( $widget['callback'], $c['summary'] );
			$inner = '<div class="wpmud-card-body">' . (string) ob_get_clean() . '</div>';
		} elseif ( 'network_activity_chart' === $wid ) {
			$inner = $this->render_activity_chart_body( $c['kpi'], $c['sites'] );
		} elseif ( 'health_ring_anomalies' === $wid ) {
			$inner = $this->render_health_body( $c['kpi'], $c['anomalies'], $c['sites_url'] );
		} elseif ( 'site_launchpad' === $wid ) {
			$inner = $this->render_site_launchpad_body( $c['sites'], $c['sites_url'] );
		} elseif ( 'ai_daily_brief' === $wid ) {
			$inner = NetworkExtraWidgets::render_ai_daily_brief_body( $this->suite, $c['kpi'], $c['anomalies'], $c['settings_url'], $c['brand'] );
		} elseif ( 'recent_jobs' === $wid ) {
			$inner = NetworkExtraWidgets::render_recent_jobs_body( $c['jobs'] );
		} elseif ( 'announcement_board' === $wid ) {
			$inner = NetworkExtraWidgets::render_announcement_body( $c['settings_url'] );
		} elseif ( 'quick_links' === $wid ) {
			$inner = NetworkExtraWidgets::render_quick_links_body( $c['settings_url'] );
		} elseif ( 'ecosystem_status' === $wid ) {
			$inner = NetworkExtraWidgets::render_ecosystem_status_body( $this->suite, $c['settings_url'], $c['brand'] );
		} elseif ( 'server_environment' === $wid ) {
			$inner = NetworkLegacyWidgets::render_server_environment_body( $c['env'] );
		} elseif ( 'network_todo' === $wid ) {
			$inner = NetworkLegacyWidgets::render_network_todo_body();
		} elseif ( 'recent_network_activity' === $wid ) {
			$inner = NetworkLegacyWidgets::render_recent_network_activity_body( $c['sites'], $c['sites_url'] );
		} elseif ( 'storage_quota_overview' === $wid ) {
			$inner = NetworkLegacyWidgets::render_storage_quota_body( $c['kpi'], $c['settings_url'] );
		} else {
			$inner = '';
		}
		return $wrap_scope ? '<div class="wpmud-scope wpmud-box-inner" data-wpmud-widget="' . esc_attr( $wid ) . '">' . $inner . '</div>' : $inner;
	}

	private function render_kpi_strip( array $kpi, array $env ): string {
		$total_sites   = (int) ( $kpi['total_sites'] ?? 0 );
		$anomaly_sites = (int) ( $kpi['anomaly_sites'] ?? 0 );
		$total_users   = (int) ( $kpi['total_users'] ?? 0 );
		$net_plugins   = (int) ( $kpi['network_active_plugins'] ?? 0 );
		$all_plugins   = (int) ( $kpi['installed_plugins'] ?? 0 );

		$items = array(
			array( 'icon' => 'globe', 'label' => __( '全网站点', 'wp-multisite-dashboard' ), 'val' => (string) $total_sites, 'zero' => 0 === $total_sites, 'meta' => sprintf( __( '公开 %d · 已归档 %d', 'wp-multisite-dashboard' ), (int) ( $kpi['public_sites'] ?? 0 ), (int) ( $kpi['archived_sites'] ?? 0 ) ) ),
			array( 'icon' => 'caution', 'label' => __( '待关注站点', 'wp-multisite-dashboard' ), 'val' => (string) $anomaly_sites, 'zero' => 0 === $anomaly_sites, 'tone' => $anomaly_sites > 0 ? 'warn' : 'ok', 'meta' => $anomaly_sites > 0 ? __( '含归档、标记或巡检提醒', 'wp-multisite-dashboard' ) : __( '全部站点运行正常', 'wp-multisite-dashboard' ) ),
			array( 'icon' => 'comment_author_avatar', 'label' => __( '全网用户', 'wp-multisite-dashboard' ), 'val' => (string) $total_users, 'zero' => 0 === $total_users, 'meta' => sprintf( __( '多站点网络数 %d', 'wp-multisite-dashboard' ), max( 1, (int) ( $env['network_count'] ?? 1 ) ) ) ),
			array( 'icon' => 'plugins', 'label' => __( '网络启用插件', 'wp-multisite-dashboard' ), 'val' => (string) $net_plugins, 'zero' => 0 === $net_plugins, 'meta' => sprintf( __( '共安装 %d 款插件', 'wp-multisite-dashboard' ), $all_plugins ) ),
		);

		$html = '<section class="wpmud-kpi-card wpmud-span-full" data-wpmud-widget="kpi_strip"><div class="wpmud-kpi-strip">';
		foreach ( $items as $it ) {
			$val_cls = 'wpmud-kpi-num' . ( ! empty( $it['zero'] ) ? ' is-zero' : '' ) . ( isset( $it['tone'] ) && 'warn' === $it['tone'] ? ' is-warn' : '' );
			$html   .= '<div class="wpmud-kpi-cell"><span class="wpmud-kpi-label">' . esc_html( $it['label'] ) . '</span>';
			$html   .= '<span class="' . esc_attr( $val_cls ) . '">' . esc_html( $it['val'] ) . '</span>';
			$html   .= '<span class="wpmud-kpi-meta">' . esc_html( $it['meta'] ) . '</span>';
			$html   .= GutenbergIcons::svg( $it['icon'], 76, 'wpmud-kpi-watermark' ) . '</div>';
		}
		return $html . '</div>' . NetworkLegacyWidgets::render_kpi_envbar( $env ) . '</section>';
	}

	private function render_activity_chart_body( array $kpi, array $sites ): string {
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

		$html  = '<div class="wpmud-card-body"><p class="wpmud-card-sub">' . esc_html( sprintf( __( '公开可用 %d / 共 %d 个站点 · 点击刻度快速检视', 'wp-multisite-dashboard' ), $public, $total ) ) . '</p>';
		$html .= ChartRenderer::render_smooth_spline( $series, $labels, $bars, __( '个可用站点', 'wp-multisite-dashboard' ), 'net' );
		$html .= '<div class="wpmud-pulse-block"><span class="wpmud-micro-label">' . esc_html__( '站点健康脉搏', 'wp-multisite-dashboard' ) . '</span>';
		return $html . ChartRenderer::render_pulse_strip( $sites ) . '</div></div>';
	}

	private function render_health_body( array $kpi, array $anomalies, string $sites_url ): string {
		$total    = (int) ( $kpi['total_sites'] ?? 0 );
		$segments = array(
			array( 'label' => __( '公开正常', 'wp-multisite-dashboard' ), 'count' => (int) ( $kpi['public_sites'] ?? 0 ), 'tone' => 'ok' ),
			array( 'label' => __( '已归档', 'wp-multisite-dashboard' ), 'count' => (int) ( $kpi['archived_sites'] ?? 0 ), 'tone' => 'warn' ),
			array( 'label' => __( '异常标记', 'wp-multisite-dashboard' ), 'count' => (int) ( $kpi['spam_sites'] ?? 0 ) + (int) ( $kpi['deleted_sites'] ?? 0 ), 'tone' => 'bad' ),
		);
		$html  = '<div class="wpmud-card-body">' . ChartRenderer::render_segmented_ring( $segments, $total, __( '站点数', 'wp-multisite-dashboard' ) );
		$html .= '<div class="wpmud-anomaly-list">';
		if ( array() === $anomalies ) {
			$html .= '<div class="wpmud-box-foot-row"><p class="wpmud-calm-empty">' . esc_html__( '当前未发现异常站点，全部子站状态稳定。', 'wp-multisite-dashboard' ) . '</p>';
			$html .= '<a class="wpmud-text-link" href="' . esc_url( $sites_url ) . '"><span>' . esc_html__( '全部站点', 'wp-multisite-dashboard' ) . '</span>' . GutenbergIcons::svg( 'chevron_right_small', 18 ) . '</a></div>';
		} else {
			$reason_map = array(
				'site_spam'       => __( '垃圾站点', 'wp-multisite-dashboard' ),
				'site_deleted'    => __( '已删除', 'wp-multisite-dashboard' ),
				'site_archived'   => __( '已归档', 'wp-multisite-dashboard' ),
				'policy_drift'    => __( '配置漂移', 'wp-multisite-dashboard' ),
				'high_404_errors' => __( '404 异常', 'wp-multisite-dashboard' ),
				'site_non_public' => __( '非公开', 'wp-multisite-dashboard' ),
			);
			foreach ( array_slice( $anomalies, 0, 4 ) as $item ) {
				$bid        = (int) ( $item['blog_id'] ?? 0 );
				$label      = (string) ( $item['title'] ?? $item['name'] ?? ( '#' . $bid ) );
				$raw_reason = '';
				if ( ! empty( $item['reason'] ) && is_string( $item['reason'] ) ) {
					$raw_reason = $item['reason'];
				} elseif ( ! empty( $item['reasons'] ) && is_array( $item['reasons'] ) ) {
					$raw_reason = (string) reset( $item['reasons'] );
				}
				$reason_txt = $reason_map[ $raw_reason ] ?? ( '' !== $raw_reason ? $raw_reason : __( '需要核查', 'wp-multisite-dashboard' ) );
				$html      .= '<button type="button" class="wpmud-anomaly-row" data-wpmud-inspect="' . esc_attr( (string) $bid ) . '"><span class="wpmud-anomaly-name">' . esc_html( $label ) . '</span><span class="wpmud-pill is-warn">' . esc_html( $reason_txt ) . '</span></button>';
			}
		}
		return $html . '</div></div>';
	}

	private function render_site_launchpad_body( array $sites, string $sites_url ): string {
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
		if ( array() === $top ) {
			return '<div class="wpmud-card-body"><p class="wpmud-calm-empty">' . esc_html__( '暂无可显示的站点。', 'wp-multisite-dashboard' ) . '</p></div>';
		}
		$html = '<div class="wpmud-site-matrix is-compact">';
		foreach ( $top as $site ) {
			$bid      = (int) ( $site['blog_id'] ?? 0 );
			$name     = (string) ( $site['title'] ?? $site['name'] ?? ( '#' . $bid ) );
			$host     = (string) ( ( $site['domain'] ?? '' ) . ( $site['path'] ?? '/' ) );
			$admin    = (string) ( $site['admin_url'] ?? '#' );
			$icon_url = (string) ( $site['site_icon_url'] ?? '' );
			$is_star  = in_array( $bid, $starred, true );
			$status   = (string) ( $site['status'] ?? 'active' );
			$tone_cls = ( 'active' === $status || 'public' === $status ) ? 'is-muted' : ( 'archived' === $status ? 'is-warn' : 'is-bad' );
			$visual   = '' !== $icon_url
				? '<img class="wpmud-site-avatar" src="' . esc_url( $icon_url ) . '" width="22" height="22" alt="" />'
				: GutenbergIcons::svg( 'globe', 19, 'wpmud-site-ico ' . $tone_cls );
			$html    .= '<div class="wpmud-site-cell"><div class="wpmud-site-cell-top">' . $visual;
			$html    .= '<a class="wpmud-site-name" href="' . esc_url( $admin ) . '">' . esc_html( $name ) . '</a>';
			$html    .= '<button type="button" class="wpmud-star-btn' . ( $is_star ? ' is-starred' : '' ) . '" data-wpmud-star="' . esc_attr( (string) $bid ) . '" aria-label="' . esc_attr__( '星标站点', 'wp-multisite-dashboard' ) . '">';
			$html    .= GutenbergIcons::svg( 'star_empty', 19, 'wpmud-ico-empty' ) . GutenbergIcons::svg( 'star_filled', 19, 'wpmud-ico-filled' ) . '</button></div>';
			$html    .= '<div class="wpmud-site-host">' . esc_html( $host ) . '</div><div class="wpmud-site-cell-foot">';
			$html    .= '<a class="wpmud-cell-act" href="' . esc_url( $admin ) . '">' . GutenbergIcons::svg( 'arrow_right', 16 ) . '<span>' . esc_html__( '进后台', 'wp-multisite-dashboard' ) . '</span></a>';
			$html    .= '<button type="button" class="wpmud-cell-act" data-wpmud-inspect="' . esc_attr( (string) $bid ) . '">' . GutenbergIcons::svg( 'drawer_right', 16 ) . '<span>' . esc_html__( '侧栏速览', 'wp-multisite-dashboard' ) . '</span></button></div></div>';
		}
		$html .= '</div><div class="wpmud-box-foot-bar"><a class="wpmud-text-link" href="' . esc_url( $sites_url ) . '"><span>' . esc_html__( '管理全部站点', 'wp-multisite-dashboard' ) . '</span>' . GutenbergIcons::svg( 'chevron_right_small', 18 ) . '</a></div>';
		return $html;
	}

	public static function render_inspector_drawer_shell(): string {
		return NetworkExtraWidgets::render_inspector_drawer_shell();
	}
}
