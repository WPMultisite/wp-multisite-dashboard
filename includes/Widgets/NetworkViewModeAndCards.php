<?php
/**
 * Visual-craft renderers for the Dashboard View Mode Switcher, Site Launchpad,
 * and Concentric Site Health widget.
 *
 * Keeps `NetworkWidgets.php` strictly under the 400-line file budget.
 *
 * @package WPMU_Dashboard\Widgets
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Widgets;

use WPMU_Dashboard\Core\UserPreferences;
use WPMU_Dashboard\Icons\GutenbergIcons;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

final class NetworkViewModeAndCards {

	/**
	 * Renders the compact quiet View Mode Switcher trigger + popover menu in dashboard header.
	 *
	 * @param WidgetRegistry       $registry      Widget registry.
	 * @param array<string, mixed> $brand         Brand identity map.
	 * @param string               $settings_url  Network settings base URL.
	 * @return string Safe HTML markup.
	 */
	public static function render_view_mode_switcher( WidgetRegistry $registry, array $brand, string $settings_url ): string {
		$presets       = $registry->get_presets();
		$active_id     = $registry->get_active_preset_id();
		$is_whitelabel = ! empty( $brand['whitelabel_active'] );
		$is_free_mode  = self::user_has_custom_drag_order();
		$active_name   = $is_free_mode
			? __( '自由排版', 'wp-multisite-dashboard' )
			: (string) ( $presets[ $active_id ]['name'] ?? __( '标准版', 'wp-multisite-dashboard' ) );

		$wenpai_group = array();
		$wxd_group    = array();
		foreach ( $presets as $pid => $p ) {
			if ( 'weixiaoduo' === (string) ( $p['tier'] ?? '' ) ) {
				if ( ! $is_whitelabel ) {
					$wxd_group[ $pid ] = $p;
				}
			} else {
				$wenpai_group[ $pid ] = $p;
			}
		}

		$connect_url = function_exists( 'add_query_arg' ) ? add_query_arg( array( 'tab' => 'widgets' ), $settings_url ) : ( $settings_url . '&tab=widgets' );
		$any_locked  = false;
		foreach ( $wxd_group as $p ) {
			if ( empty( $p['unlocked'] ) ) {
				$any_locked = true;
			}
		}

		$html  = '<div class="wpmud-view-switcher" data-wpmud-view-switcher="1">';
		$html .= '<button type="button" class="wpmud-btn is-ghost wpmud-view-trigger" data-wpmud-view-toggle="1" aria-haspopup="menu" aria-expanded="false">';
		$html .= '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="13" y="3" width="8" height="5" rx="1.5"/><rect x="13" y="10" width="8" height="11" rx="1.5"/><rect x="3" y="13" width="8" height="8" rx="1.5"/></svg>';
		$html .= '<span data-wpmud-view-label="1">' . esc_html( $active_name ) . '</span>';
		$html .= '<svg class="wpmud-view-caret" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
		$html .= '</button>';

		$html .= '<div class="wpmud-view-popover" role="menu" data-wpmud-view-menu="1" hidden>';
		$html .= '<div class="wpmud-view-group-title">' . esc_html__( '视图模式', 'wp-multisite-dashboard' ) . '</div>';
		foreach ( $wenpai_group as $pid => $p ) {
			$is_cur = ! $is_free_mode && $pid === $active_id;
			$html  .= self::render_preset_menu_item( (string) $pid, $p, $is_cur );
		}

		if ( ! empty( $wxd_group ) ) {
			$html .= '<div class="wpmud-view-divider"></div>';
			if ( ! $any_locked ) {
				$html .= '<div class="wpmud-view-group-title">' . esc_html__( '薇晓朵站群', 'wp-multisite-dashboard' ) . '</div>'; // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
				foreach ( $wxd_group as $pid => $p ) {
					$is_cur = ! $is_free_mode && $pid === $active_id;
					$html  .= self::render_preset_menu_item( (string) $pid, $p, $is_cur );
				}
			} else {
				$html .= '<a class="wpmud-view-link-row" role="menuitem" href="' . esc_url( $connect_url ) . '"><span>' . esc_html__( '薇晓朵站群版本', 'wp-multisite-dashboard' ) . '</span><span class="wpmud-view-link-hint">' . esc_html__( '连接解锁', 'wp-multisite-dashboard' ) . ' &rsaquo;</span></a>'; // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
			}
		}

		$html .= '<div class="wpmud-view-divider"></div>';
		if ( $is_free_mode ) {
			$html .= '<div class="wpmud-view-item is-active" role="menuitemradio" aria-checked="true"><span class="wpmud-view-item-name">' . esc_html__( '自由排版', 'wp-multisite-dashboard' ) . '</span><svg class="wpmud-view-check" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg></div>';
		}
		$html .= '<a class="wpmud-view-link-row" role="menuitem" href="' . esc_url( $connect_url ) . '"><span>' . esc_html__( '自定义挂件', 'wp-multisite-dashboard' ) . '</span><span class="wpmud-view-link-hint">&rsaquo;</span></a>';

		return $html . '</div></div>';
	}

	/**
	 * Checks whether current user has saved a custom metabox drag order on Network Dashboard.
	 */
	public static function user_has_custom_drag_order(): bool {
		if ( ! function_exists( 'get_current_user_id' ) || ! function_exists( 'get_user_meta' ) ) {
			return false;
		}
		$uid = (int) get_current_user_id();
		if ( $uid <= 0 ) {
			return false;
		}
		$order = get_user_meta( $uid, 'meta-box-order_dashboard-network', true );
		if ( ! is_array( $order ) ) {
			return false;
		}
		foreach ( $order as $slot ) {
			if ( is_string( $slot ) && '' !== trim( $slot ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Renders the redesigned visual-craft Site Health card (concentric slender ring + micro bars).
	 *
	 * @param array<string, mixed>          $kpi       Network KPI map.
	 * @param array<int, array<string,mixed>> $anomalies Anomaly site list.
	 * @param string                        $sites_url Network sites URL.
	 * @return string Safe HTML markup.
	 */
	public static function render_health_body( array $kpi, array $anomalies, string $sites_url ): string {
		$total    = max( 0, (int) ( $kpi['total_sites'] ?? 0 ) );
		$pub      = max( 0, (int) ( $kpi['public_sites'] ?? 0 ) );
		$arch     = max( 0, (int) ( $kpi['archived_sites'] ?? 0 ) );
		$bad      = max( 0, (int) ( $kpi['spam_sites'] ?? 0 ) + (int) ( $kpi['deleted_sites'] ?? 0 ) );
		$rate_pct = $total > 0 ? (int) round( ( $pub / $total ) * 100 ) : 0;

		$segments = array(
			array( 'label' => __( '公开正常', 'wp-multisite-dashboard' ), 'count' => $pub, 'tone' => 'ok' ),
			array( 'label' => __( '已归档', 'wp-multisite-dashboard' ), 'count' => $arch, 'tone' => 'warn' ),
			array( 'label' => __( '异常标记', 'wp-multisite-dashboard' ), 'count' => $bad, 'tone' => 'bad' ),
		);

		$r      = 42.0;
		$circ   = 2.0 * M_PI * $r;
		$sum    = max( 1, $total );
		$active_seg_n = 0;
		foreach ( $segments as $sg ) {
			if ( $sg['count'] > 0 ) {
				++$active_seg_n;
			}
		}
		$gap    = $active_seg_n > 1 ? 6.0 : 0.0;
		$offset = 0.0;

		$html  = '<div class="wpmud-card-body wpmud-health-v2">';
		$html .= '<div class="wpmud-health-split">';
		$html .= '<div class="wpmud-health-ring-box">';
		$html .= '<svg class="wpmud-health-svg" viewBox="0 0 108 108" role="img" aria-label="' . esc_attr__( '站点健康分布', 'wp-multisite-dashboard' ) . '">';
		$html .= '<circle class="wpmud-health-halo" cx="54" cy="54" r="34" />';
		$html .= '<circle class="wpmud-health-track" cx="54" cy="54" r="42" />';
		if ( $total > 0 ) {
			foreach ( $segments as $seg ) {
				if ( $seg['count'] <= 0 ) {
					continue;
				}
				$share  = $seg['count'] / $sum;
				$len    = max( 3.0, ( $circ * $share ) - $gap );
				$dash   = round( $len, 1 ) . ' ' . round( $circ, 1 );
				$html  .= '<circle class="wpmud-health-arc is-' . esc_attr( $seg['tone'] ) . '" cx="54" cy="54" r="42" stroke-dasharray="' . esc_attr( $dash ) . '" stroke-dashoffset="' . esc_attr( (string) round( -$offset, 1 ) ) . '" />';
				$offset += $circ * $share;
			}
		}
		$html .= '</svg>';
		$html .= '<div class="wpmud-health-center">';
		$html .= '<span class="wpmud-health-pct' . ( 0 === $total ? ' is-zero' : '' ) . '">' . esc_html( $total > 0 ? $rate_pct . '%' : '0%' ) . '</span>';
		$html .= '<span class="wpmud-health-cap">' . esc_html( sprintf( '%d / %d', $pub, $total ) ) . '</span>';
		$html .= '</div></div>';

		$html .= '<div class="wpmud-health-bars">';
		foreach ( $segments as $seg ) {
			$cnt = (int) $seg['count'];
			$pct = $total > 0 ? (int) round( ( $cnt / $total ) * 100 ) : 0;
			$bar_w = $cnt > 0 ? max( 6, $pct ) : 0;
			$html .= '<div class="wpmud-hbar-item">';
			$html .= '<div class="wpmud-hbar-top">';
			$html .= '<span class="wpmud-hbar-label"><span class="wpmud-hbar-dot is-' . esc_attr( $seg['tone'] ) . '"></span>' . esc_html( $seg['label'] ) . '</span>';
			$html .= '<span class="wpmud-hbar-vals"><span class="wpmud-hbar-cnt' . ( 0 === $cnt ? ' is-zero' : '' ) . '">' . esc_html( (string) $cnt ) . '</span><span class="wpmud-hbar-pct">' . esc_html( $pct . '%' ) . '</span></span>';
			$html .= '</div>';
			$html .= '<div class="wpmud-hbar-track"><span class="wpmud-hbar-fill is-' . esc_attr( $seg['tone'] ) . '" style="width:' . esc_attr( (string) $bar_w ) . '%"></span></div>';
			$html .= '</div>';
		}
		$html .= '</div></div>';

		if ( array() === $anomalies ) {
			$html .= '<div class="wpmud-w-foot">';
			$html .= '<span class="wpmud-w-foot-meta">' . esc_html( $total > 0 ? __( '全网运行稳定，没有异常站点', 'wp-multisite-dashboard' ) : __( '尚未检测到子站数据', 'wp-multisite-dashboard' ) ) . '</span>';
			$html .= '<a class="wpmud-text-link" href="' . esc_url( $sites_url ) . '">' . esc_html__( '全部站点', 'wp-multisite-dashboard' ) . ' &rsaquo;</a>';
			$html .= '</div>';
		} else {
			$reason_map = array(
				'site_spam'       => __( '垃圾站点', 'wp-multisite-dashboard' ),
				'site_deleted'    => __( '已删除', 'wp-multisite-dashboard' ),
				'site_archived'   => __( '已归档', 'wp-multisite-dashboard' ),
				'policy_drift'    => __( '配置漂移', 'wp-multisite-dashboard' ),
				'high_404_errors' => __( '404 异常', 'wp-multisite-dashboard' ),
				'site_non_public' => __( '非公开', 'wp-multisite-dashboard' ),
			);
			$html .= '<div class="wpmud-anomaly-list">';
			foreach ( array_slice( $anomalies, 0, 3 ) as $item ) {
				$bid        = (int) ( $item['blog_id'] ?? 0 );
				$label      = (string) ( $item['title'] ?? $item['name'] ?? ( '#' . $bid ) );
				$raw_reason = ! empty( $item['reason'] ) && is_string( $item['reason'] ) ? $item['reason'] : ( ( ! empty( $item['reasons'] ) && is_array( $item['reasons'] ) ) ? (string) reset( $item['reasons'] ) : '' );
				$reason_txt = $reason_map[ $raw_reason ] ?? ( '' !== $raw_reason ? $raw_reason : __( '需要核查', 'wp-multisite-dashboard' ) );
				$html      .= '<button type="button" class="wpmud-anomaly-row" data-wpmud-inspect="' . esc_attr( (string) $bid ) . '"><span class="wpmud-anomaly-name">' . esc_html( $label ) . '</span><span class="wpmud-w-alert">' . esc_html( $reason_txt ) . '</span></button>';
			}
			$html .= '</div>';
		}

		return $html . '</div>';
	}

	/**
	 * Renders the redesigned tactile Site Launchpad with mineral-tinted monogram avatars,
	 * mapped domain subtitles, live status dots, and hover-revealed icon actions.
	 *
	 * @param array<int, array<string, mixed>> $sites     Site list.
	 * @param string                           $sites_url Network sites URL.
	 * @return string Safe HTML markup.
	 */
	public static function render_site_launchpad_body( array $sites, string $sites_url ): string {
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
			return '<div class="wpmud-card-body"><p class="wpmud-calm-empty">' . esc_html__( '没有可显示的站点。', 'wp-multisite-dashboard' ) . '</p></div>';
		}

		$tones = array( 'is-t1', 'is-t2', 'is-t3', 'is-t4', 'is-t5', 'is-t6' );
		$html  = '<div class="wpmud-card-body wpmud-lp-v2"><div class="wpmud-lp-grid">';
		foreach ( $top as $idx => $site ) {
			$bid      = (int) ( $site['blog_id'] ?? 0 );
			$name     = (string) ( $site['title'] ?? $site['name'] ?? ( '#' . $bid ) );
			$host     = self::resolve_display_host( $bid, $site );
			$admin    = (string) ( $site['admin_url'] ?? '#' );
			$icon_url = (string) ( $site['site_icon_url'] ?? '' );
			$is_star  = in_array( $bid, $starred, true );
			$status   = (string) ( $site['status'] ?? 'active' );
			$dot_cls  = ( 'active' === $status || 'public' === $status ) ? 'is-ok' : ( 'archived' === $status ? 'is-warn' : 'is-bad' );
			$tone     = $tones[ $idx % count( $tones ) ];
			$initial  = self::extract_initial( $name );

			if ( '' === $icon_url && $bid > 0 && function_exists( 'get_site_icon_url' ) ) {
				$icon_url = (string) get_site_icon_url( 64, '', $bid );
			}
			$avatar = '' !== $icon_url
				? '<img class="wpmud-lp-img" src="' . esc_url( $icon_url ) . '" width="34" height="34" alt="" />'
				: '<span class="wpmud-lp-fallback" aria-hidden="true">' . GutenbergIcons::svg( 'globe', 18 ) . '</span>';
			$badge  = 'is-ok' !== $dot_cls
				? '<span class="wpmud-lp-dot ' . esc_attr( $dot_cls ) . '" aria-hidden="true"></span>'
				: '';

			$html .= '<div class="wpmud-lp-tile">';
			$html .= '<a class="wpmud-lp-main" href="' . esc_url( $admin ) . '">';
			$html .= '<span class="wpmud-lp-avatar">' . $avatar . $badge . '</span>';
			$html .= '<span class="wpmud-lp-text"><span class="wpmud-lp-name">' . esc_html( $name ) . '</span><span class="wpmud-lp-host">' . esc_html( $host ) . '</span></span>';
			$html .= '</a>';
			$html .= '<div class="wpmud-lp-actions">';
			$html .= '<button type="button" class="wpmud-lp-icon-btn wpmud-lp-reveal" data-wpmud-inspect="' . esc_attr( (string) $bid ) . '" title="' . esc_attr__( '侧栏速览', 'wp-multisite-dashboard' ) . '" aria-label="' . esc_attr__( '侧栏速览', 'wp-multisite-dashboard' ) . '">' . GutenbergIcons::svg( 'drawer_right', 15 ) . '</button>';
			$html .= '<a class="wpmud-lp-icon-btn wpmud-lp-reveal" href="' . esc_url( $admin ) . '" title="' . esc_attr__( '进入后台', 'wp-multisite-dashboard' ) . '" aria-label="' . esc_attr__( '进入后台', 'wp-multisite-dashboard' ) . '">' . GutenbergIcons::svg( 'arrow_right', 15 ) . '</a>';
			$html .= '<button type="button" class="wpmud-lp-icon-btn wpmud-star-btn' . ( $is_star ? ' is-starred' : '' ) . '" data-wpmud-star="' . esc_attr( (string) $bid ) . '" title="' . esc_attr__( '星标站点', 'wp-multisite-dashboard' ) . '" aria-label="' . esc_attr__( '星标站点', 'wp-multisite-dashboard' ) . '">' . GutenbergIcons::svg( 'star_empty', 15, 'wpmud-ico-empty' ) . GutenbergIcons::svg( 'star_filled', 15, 'wpmud-ico-filled' ) . '</button>';
			$html .= '</div></div>';
		}
		$html .= '</div>';
		$html .= '<div class="wpmud-w-foot">';
		$html .= '<span class="wpmud-w-foot-meta">' . esc_html( sprintf( __( '已显示 %d 个高频站点 · 悬停可速览或进后台', 'wp-multisite-dashboard' ), count( $top ) ) ) . '</span>';
		$html .= '<a class="wpmud-text-link" href="' . esc_url( $sites_url ) . '">' . esc_html__( '管理全部站点', 'wp-multisite-dashboard' ) . ' &rsaquo;</a>';
		$html .= '</div></div>';
		return $html;
	}

	/**
	 * Renders a single preset item inside the View Mode Switcher popover.
	 */
	private static function render_preset_menu_item( string $pid, array $p, bool $is_cur ): string {
		$unlocked = ! empty( $p['unlocked'] );
		$name     = (string) ( $p['name'] ?? $pid );
		if ( ! $unlocked ) {
			return '';
		}
		$check = $is_cur
			? '<svg class="wpmud-view-check" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>'
			: '';
		return '<button type="button" class="wpmud-view-item' . ( $is_cur ? ' is-active' : '' ) . '" role="menuitemradio" aria-checked="' . ( $is_cur ? 'true' : 'false' ) . '" data-wpmud-apply-preset="' . esc_attr( $pid ) . '" data-wpmud-preset-label="' . esc_attr( $name ) . '"><span class="wpmud-view-item-name">' . esc_html( $name ) . '</span>' . $check . '</button>';
	}

	private static function resolve_display_host( int $blog_id, array $site ): string {
		if ( $blog_id > 0 && function_exists( 'dm_get_domains_by_blog_id' ) ) {
			$rows = dm_get_domains_by_blog_id( $blog_id );
			if ( is_array( $rows ) && ! empty( $rows ) ) {
				foreach ( $rows as $r ) {
					if ( 1 === (int) ( $r->active ?? 0 ) && ! empty( $r->domain ) ) {
						return (string) $r->domain;
					}
				}
				if ( ! empty( $rows[0]->domain ) ) {
					return (string) $rows[0]->domain;
				}
			}
		}
		$path = (string) ( $site['path'] ?? '/' );
		$dom  = (string) ( $site['domain'] ?? '' );
		return ( '/' !== $path && '' !== $path ) ? $dom . $path : $dom;
	}

	private static function extract_initial( string $name ): string {
		$clean = trim( $name );
		if ( '' === $clean ) {
			return 'S';
		}
		return function_exists( 'mb_substr' ) ? (string) mb_substr( $clean, 0, 1, 'UTF-8' ) : substr( $clean, 0, 1 );
	}
}
