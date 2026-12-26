<?php
/**
 * Curated legacy-inspired composable network widget bodies (v1.5 -> v2.0 clean-room rebuild).
 *
 * Renders clean inner bodies for native draggable WordPress dashboard meta boxes with real
 * site icons, real timestamps, O(1) reads, and 100% SQLite safety.
 *
 * @package WPMU_Dashboard\Widgets
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Widgets;

use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Icons\GutenbergIcons;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Renders modernized legacy composable network widget bodies.
 */
final class NetworkLegacyWidgets {

	public static function render_kpi_envbar( array $env, bool $default_open = false ): string {
		$wp_ver    = isset( $env['wp_version'] ) ? (string) $env['wp_version'] : ( function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '-' );
		$php_ver   = (string) ( $env['php_version'] ?? PHP_VERSION );
		$db_raw    = strtolower( trim( (string) ( $env['db_engine'] ?? 'sql' ) ) );
		$db_map    = array( 'sqlite' => 'SQLite', 'mysql' => 'MySQL', 'mariadb' => 'MariaDB' );
		$db_engine = $db_map[ $db_raw ] ?? strtoupper( $db_raw );
		$mode      = ( defined( 'SUBDOMAIN_INSTALL' ) && SUBDOMAIN_INSTALL ) ? __( '子域名模式', 'wp-multisite-dashboard' ) : __( '子目录模式', 'wp-multisite-dashboard' );
		$mem_limit = defined( 'WP_MEMORY_LIMIT' ) ? (string) WP_MEMORY_LIMIT : (string) ini_get( 'memory_limit' );
		$obj_cache = ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) ? __( '外部对象缓存', 'wp-multisite-dashboard' ) : __( '默认缓存', 'wp-multisite-dashboard' );
		$no_quota  = function_exists( 'get_site_option' ) ? (bool) get_site_option( 'upload_space_check_disabled', 1 ) : true;
		$space_mb  = function_exists( 'get_site_option' ) ? (int) get_site_option( 'blog_upload_space', 100 ) : 100;
		$max_kb    = function_exists( 'get_site_option' ) ? (int) get_site_option( 'fileupload_maxk', 1500 ) : 1500;
		$space_lbl = $no_quota ? __( '不限制单站空间', 'wp-multisite-dashboard' ) : sprintf( __( '单站上限 %d MB', 'wp-multisite-dashboard' ), $space_mb );
		$max_lbl   = $max_kb >= 1024 ? sprintf( '%.1f MB', $max_kb / 1024 ) : sprintf( '%d KB', $max_kb );
		$net_url   = function_exists( 'network_admin_url' ) ? (string) network_admin_url( 'settings.php' ) : '#';

		$summary_chips = array(
			array( 'WordPress', $wp_ver ),
			array( 'PHP', $php_ver ),
			array( '', $db_engine ),
			array( '', $mode ),
		);
		$detail_cells  = array(
			array( __( 'WordPress', 'wp-multisite-dashboard' ), $wp_ver ),
			array( __( 'PHP 运行时', 'wp-multisite-dashboard' ), $php_ver ),
			array( __( '数据库引擎', 'wp-multisite-dashboard' ), $db_engine ),
			array( __( '多站点架构', 'wp-multisite-dashboard' ), $mode ),
			array( __( '内存上限', 'wp-multisite-dashboard' ), $mem_limit ),
			array( __( '对象缓存', 'wp-multisite-dashboard' ), $obj_cache ),
			array( __( '空间策略', 'wp-multisite-dashboard' ), $space_lbl ),
			array( __( '上传上限', 'wp-multisite-dashboard' ), $max_lbl ),
		);

		$html  = '<details class="wpmud-kpi-envbar"' . ( $default_open ? ' open' : '' ) . '>';
		$html .= '<summary class="wpmud-kpi-envbar-head"><span class="wpmud-kpi-env-items">';
		$html .= GutenbergIcons::svg( 'cog', 16, 'wpmud-muted-ico' );
		$html .= '<span class="wpmud-kpi-env-open-title">' . esc_html__( '运行环境', 'wp-multisite-dashboard' ) . '</span>';
		$html .= '<span class="wpmud-kpi-env-chips">';
		foreach ( $summary_chips as $ch ) {
			$html .= '<span class="wpmud-env-chip">';
			if ( '' !== $ch[0] ) {
				$html .= '<span class="wpmud-env-chip-k">' . esc_html( $ch[0] ) . '</span>';
			}
			$html .= '<span class="wpmud-env-chip-v">' . esc_html( $ch[1] ) . '</span></span>';
		}
		$html .= '</span></span><span class="wpmud-envbar-toggle"><span class="wpmud-envbar-lbl-closed">' . esc_html__( '环境详情', 'wp-multisite-dashboard' ) . '</span><span class="wpmud-envbar-lbl-open">' . esc_html__( '收起详情', 'wp-multisite-dashboard' ) . '</span>' . GutenbergIcons::svg( 'chevron_right_small', 16, 'wpmud-envbar-chev' ) . '</span></summary>';
		$html .= '<div class="wpmud-kpi-envbar-body"><dl class="wpmud-envbar-grid">';
		foreach ( $detail_cells as $cell ) {
			$html .= '<div class="wpmud-envbar-cell"><dt>' . esc_html( $cell[0] ) . '</dt><dd>' . esc_html( $cell[1] ) . '</dd></div>';
		}
		$html .= '</dl><div class="wpmud-envbar-foot"><span class="wpmud-calm-empty">' . esc_html__( '按需异步快照机制，避免多站点实时扫盘超时。', 'wp-multisite-dashboard' ) . '</span>';
		$html .= '<a class="wpmud-text-link" href="' . esc_url( $net_url ) . '"><span>' . esc_html__( '网络设置', 'wp-multisite-dashboard' ) . '</span>' . GutenbergIcons::svg( 'chevron_right_small', 16 ) . '</a></div></div></details>';
		return $html;
	}

	public static function render_server_environment_body( array $env ): string {
		$wp_ver    = isset( $env['wp_version'] ) ? (string) $env['wp_version'] : ( function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '-' );
		$php_ver   = (string) ( $env['php_version'] ?? PHP_VERSION );
		$db_raw    = strtolower( trim( (string) ( $env['db_engine'] ?? 'sql' ) ) );
		$db_map    = array( 'sqlite' => 'SQLite', 'mysql' => 'MySQL', 'mariadb' => 'MariaDB' );
		$db_engine = $db_map[ $db_raw ] ?? strtoupper( $db_raw );
		$mode      = ( defined( 'SUBDOMAIN_INSTALL' ) && SUBDOMAIN_INSTALL )
			? __( '子域名模式', 'wp-multisite-dashboard' )
			: __( '子目录模式', 'wp-multisite-dashboard' );
		$mem_limit = defined( 'WP_MEMORY_LIMIT' ) ? (string) WP_MEMORY_LIMIT : (string) ini_get( 'memory_limit' );
		$obj_cache = ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() )
			? __( '外部对象缓存', 'wp-multisite-dashboard' )
			: __( '默认缓存', 'wp-multisite-dashboard' );

		$rows = array(
			array( __( 'WordPress', 'wp-multisite-dashboard' ), $wp_ver ),
			array( __( 'PHP 运行时', 'wp-multisite-dashboard' ), $php_ver ),
			array( __( '数据库引擎', 'wp-multisite-dashboard' ), $db_engine ),
			array( __( '多站点架构', 'wp-multisite-dashboard' ), $mode ),
			array( __( '内存上限', 'wp-multisite-dashboard' ), $mem_limit ),
			array( __( '对象缓存', 'wp-multisite-dashboard' ), $obj_cache ),
		);

		$html = '<div class="wpmud-card-body"><dl class="wpmud-env-grid">';
		foreach ( $rows as $row ) {
			$html .= '<div class="wpmud-env-cell"><dt>' . esc_html( $row[0] ) . '</dt><dd>' . esc_html( $row[1] ) . '</dd></div>';
		}
		return $html . '</dl></div>';
	}

	public static function render_network_todo_body(): string {
		$todos = Options::get( 'network_todos', array() );
		$todos = is_array( $todos ) ? $todos : array();
		$open  = 0;
		foreach ( $todos as $td ) {
			if ( empty( $td['done'] ) ) {
				++$open;
			}
		}

		$html  = '<div class="wpmud-card-body">';
		$html .= '<form class="wpmud-todo-form" data-wpmud-todo-form="1">';
		$html .= '<input type="text" class="wpmud-todo-input" maxlength="140" placeholder="' . esc_attr__( '记录一项网络巡检或发布待办，回车添加...', 'wp-multisite-dashboard' ) . '" />';
		$html .= '<button type="submit" class="wpmud-btn is-ghost">' . GutenbergIcons::svg( 'plus', 17 ) . '<span>' . esc_html__( '添加', 'wp-multisite-dashboard' ) . '</span></button>';
		$html .= '</form><ul class="wpmud-todo-list" data-wpmud-todo-list="1">';
		if ( array() === $todos ) {
			$html .= '<li class="wpmud-todo-empty">' . esc_html__( '还没有运维待办，可随时记录版本升级、证书续期或子站核查事项。', 'wp-multisite-dashboard' ) . '</li>';
		} else {
			foreach ( array_slice( $todos, 0, 12 ) as $item ) {
				$tid   = (string) ( $item['id'] ?? '' );
				$done  = ! empty( $item['done'] );
				$text  = (string) ( $item['text'] ?? '' );
				$html .= '<li class="wpmud-todo-item' . ( $done ? ' is-done' : '' ) . '" data-todo-id="' . esc_attr( $tid ) . '">';
				$html .= '<label class="wpmud-todo-label"><input type="checkbox" data-wpmud-todo-toggle="' . esc_attr( $tid ) . '"' . ( $done ? ' checked' : '' ) . ' /><span>' . esc_html( $text ) . '</span></label>';
				$html .= '<button type="button" class="wpmud-todo-del" data-wpmud-todo-delete="' . esc_attr( $tid ) . '" aria-label="' . esc_attr__( '删除', 'wp-multisite-dashboard' ) . '">' . GutenbergIcons::svg( 'close_small', 16 ) . '</button></li>';
			}
		}
		return $html . '</ul></div>';
	}

	public static function render_recent_network_activity_body( array $sites, string $sites_url ): string {
		usort(
			$sites,
			static function ( array $a, array $b ): int {
				$ta = (string) ( $a['last_updated'] ?? $a['registered'] ?? '' );
				$tb = (string) ( $b['last_updated'] ?? $b['registered'] ?? '' );
				return strcmp( $tb, $ta );
			}
		);
		$recent = array_slice( $sites, 0, 5 );
		$html   = '<div class="wpmud-card-body">';
		if ( array() === $recent ) {
			$html .= '<p class="wpmud-calm-empty">' . esc_html__( '还没有近期站点更新记录。', 'wp-multisite-dashboard' ) . '</p>';
		} else {
			$html .= '<ul class="wpmud-activity-list">';
			foreach ( $recent as $site ) {
				$bid      = (int) ( $site['blog_id'] ?? 0 );
				$name     = (string) ( $site['title'] ?? $site['name'] ?? ( '#' . $bid ) );
				$host     = (string) ( ( $site['domain'] ?? '' ) . ( $site['path'] ?? '/' ) );
				$icon_url = (string) ( $site['site_icon_url'] ?? '' );
				$raw_when = (string) ( $site['last_updated'] ?? '' );
				if ( '' === $raw_when || '0000-00-00 00:00:00' === $raw_when ) {
					$raw_when = (string) ( $site['registered'] ?? '' );
				}
				$when   = '' !== $raw_when ? substr( $raw_when, 0, 10 ) : '-';
				$admin  = (string) ( $site['admin_url'] ?? '#' );
				$visual = '' !== $icon_url
					? '<img class="wpmud-site-avatar" src="' . esc_url( $icon_url ) . '" width="22" height="22" alt="" />'
					: GutenbergIcons::svg( 'globe', 19, 'wpmud-site-ico is-muted' );
				$html  .= '<li class="wpmud-activity-row"><div class="wpmud-activity-left">' . $visual . '<div class="wpmud-activity-main"><a class="wpmud-row-link" href="' . esc_url( $admin ) . '">' . esc_html( $name ) . '</a><span class="wpmud-site-host">' . esc_html( $host ) . '</span></div></div>';
				$html  .= '<span class="wpmud-num-col">' . esc_html( $when ) . '</span></li>';
			}
			$html .= '</ul>';
		}
		$html .= '<div class="wpmud-box-foot-row"><span></span><a class="wpmud-text-link" href="' . esc_url( $sites_url ) . '"><span>' . esc_html__( '全部站点', 'wp-multisite-dashboard' ) . '</span>' . GutenbergIcons::svg( 'chevron_right_small', 18 ) . '</a></div></div>';
		return $html;
	}

	public static function render_storage_quota_body( array $kpi, string $settings_url ): string {
		$quota_disabled = function_exists( 'get_site_option' ) ? (bool) get_site_option( 'upload_space_check_disabled', 1 ) : true;
		$space_mb       = function_exists( 'get_site_option' ) ? (int) get_site_option( 'blog_upload_space', 100 ) : 100;
		$max_file_kb    = function_exists( 'get_site_option' ) ? (int) get_site_option( 'fileupload_maxk', 1500 ) : 1500;
		$total_sites    = max( 1, (int) ( $kpi['total_sites'] ?? 1 ) );
		$net_settings   = function_exists( 'network_admin_url' ) ? (string) network_admin_url( 'settings.php' ) : $settings_url;

		$rows = array(
			array( __( '上传空间策略', 'wp-multisite-dashboard' ), $quota_disabled ? __( '不限制单站空间', 'wp-multisite-dashboard' ) : sprintf( __( '单站上限 %d MB', 'wp-multisite-dashboard' ), $space_mb ) ),
			array( __( '单文件上传上限', 'wp-multisite-dashboard' ), $max_file_kb >= 1024 ? sprintf( '%.1f MB', $max_file_kb / 1024 ) : sprintf( '%d KB', $max_file_kb ) ),
			array( __( '已统计站点数', 'wp-multisite-dashboard' ), (string) $total_sites ),
		);

		$html = '<div class="wpmud-card-body"><dl class="wpmud-env-grid is-three">';
		foreach ( $rows as $row ) {
			$html .= '<div class="wpmud-env-cell"><dt>' . esc_html( $row[0] ) . '</dt><dd>' . esc_html( $row[1] ) . '</dd></div>';
		}
		$html .= '</dl><div class="wpmud-box-foot-row"><p class="wpmud-calm-empty">' . esc_html__( '按需异步快照机制，避免多站点实时扫盘超时。', 'wp-multisite-dashboard' ) . '</p>';
		$html .= '<a class="wpmud-text-link" href="' . esc_url( $net_settings ) . '"><span>' . esc_html__( '网络设置', 'wp-multisite-dashboard' ) . '</span>' . GutenbergIcons::svg( 'chevron_right_small', 18 ) . '</a></div></div>';
		return $html;
	}
}
