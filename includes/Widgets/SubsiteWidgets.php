<?php
/**
 * Composable Subsite Dashboard widgets renderer for `wp-admin/index.php`.
 *
 * Renders the full-width flush header + 4-column watermark KPI strip above WordPress's native
 * `#dashboard-widgets` sortable grid, and registers each active subsite composable widget as
 * its own native draggable WordPress meta box right alongside native WP widgets (`概览`/`动态`).
 *
 * @package WPMU_Dashboard\Widgets
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Widgets;

use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Ecosystem\AccountGate;
use WPMU_Dashboard\Icons\GutenbergIcons;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Coordinates Subsite Dashboard hero strip and native draggable composable meta boxes.
 */
final class SubsiteWidgets {

	private WidgetRegistry $registry;
	private AccountGate $account_gate;

	/** @var array<string, mixed>|null Per-request memoized context. */
	private ?array $ctx = null;

	public function __construct( WidgetRegistry $registry, AccountGate $account_gate ) {
		$this->registry     = $registry;
		$this->account_gate = $account_gate;
	}

	public function register_hooks(): void {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}
		add_action( 'wp_dashboard_setup', array( $this, 'register_subsite_meta_box' ), 20 );
		add_action( 'admin_notices', array( $this, 'render_subsite_hero' ), 5 );
	}

	/**
	 * Outputs the full-width flush header + 4-column KPI strip on subsite index.php.
	 *
	 * @return void
	 */
	public function render_subsite_hero(): void {
		if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! is_object( $screen ) || 'dashboard' !== (string) ( $screen->id ?? '' ) ) {
			return;
		}
		$c = $this->load_context();
		echo '<div class="wpmud-scope wpmud-hero-wrap wenpai-native" data-wpmud-scope="subsite">';
		echo $this->render_subhead_html( $c ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside builder.
		if ( in_array( 'store_kpi_strip', $c['active_ids'], true ) ) {
			echo $this->render_kpi_strip( $c['is_woo'], $c['metrics'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside builder.
		}
		echo $this->render_policy_modal( $c['brand'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside builder.
		echo '</div>';
	}

	/**
	 * Registers each active subsite widget as a real native draggable WP dashboard meta box.
	 *
	 * @return void
	 */
	public function register_subsite_meta_box(): void {
		if ( ( function_exists( 'is_network_admin' ) && is_network_admin() ) || ! function_exists( 'wp_add_dashboard_widget' ) ) {
			return;
		}
		$c          = $this->load_context();
		$side_slots = array( 'pending_queue', 'hq_notice_support', 'store_revenue_chart' );
		$icon_map   = array(
			'quick_shortcuts'     => 'layout',
			'pending_queue'       => 'post_list',
			'hq_notice_support'   => 'comment',
			'store_revenue_chart' => 'chart_bar',
		);

		foreach ( $c['active_widgets'] as $widget ) {
			$wid = (string) $widget['id'];
			if ( 'store_kpi_strip' === $wid ) {
				continue;
			}
			$ext_col = isset( $widget['column'] ) && in_array( $widget['column'], array( 'normal', 'side' ), true ) ? (string) $widget['column'] : '';
			$context = '' !== $ext_col ? $ext_col : ( in_array( $wid, $side_slots, true ) ? 'side' : 'normal' );
			$ico_key = $icon_map[ $wid ] ?? ( isset( $widget['icon'] ) && is_string( $widget['icon'] ) ? $widget['icon'] : 'plugins' );
			$ico     = GutenbergIcons::svg( $ico_key, 20, 'wpmud-card-ico' );
			$title   = $ico . '<span>' . esc_html( (string) $widget['title'] ) . '</span>';

			wp_add_dashboard_widget(
				'wpmud_box_' . $wid,
				$title,
				function () use ( $widget ): void {
					echo $this->render_single_box_body( $widget ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside builder.
				},
				null,
				null,
				$context,
				'high'
			);
		}

		// Balance default native Site Health card into the right column when user has no custom drag order.
		$has_custom_order = function_exists( 'get_user_option' ) && ! empty( get_user_option( 'meta-box-order_dashboard' ) );
		if ( ! $has_custom_order ) {
			global $wp_meta_boxes;
			if ( isset( $wp_meta_boxes['dashboard']['normal']['core']['dashboard_site_health'] ) ) {
				$wp_meta_boxes['dashboard']['side']['core']['dashboard_site_health'] = $wp_meta_boxes['dashboard']['normal']['core']['dashboard_site_health'];
				unset( $wp_meta_boxes['dashboard']['normal']['core']['dashboard_site_health'] );
			}
		}
	}

	/**
	 * Builds full workspace HTML (kept for offline unit tests).
	 *
	 * @return string
	 */
	public function render_workspace_html(): string {
		$c     = $this->load_context();
		$html  = '<div class="wpmud-scope wpmud-canvas wenpai-native" data-wpmud-scope="subsite">';
		$html .= $this->render_subhead_html( $c );
		$html .= '<div class="wpmud-grid">';
		foreach ( $c['active_widgets'] as $widget ) {
			$wid  = (string) $widget['id'];
			$span = (string) ( $widget['span'] ?? 'half' );
			if ( 'store_kpi_strip' === $wid ) {
				$html .= $this->render_kpi_strip( $c['is_woo'], $c['metrics'] );
				continue;
			}
			$html .= '<section class="wpmud-card wpmud-span-' . esc_attr( $span ) . '" data-wpmud-widget="' . esc_attr( $wid ) . '">';
			$html .= '<div class="wpmud-card-head"><h3 class="wpmud-card-title">' . esc_html( (string) $widget['title'] ) . '</h3></div>';
			$html .= $this->render_single_box_body( $widget, false ) . '</section>';
		}
		return $html . '</div>' . $this->render_policy_modal( $c['brand'] ) . '</div>';
	}

	/** @return array<string, mixed> */
	private function load_context(): array {
		if ( null !== $this->ctx ) {
			return $this->ctx;
		}
		$active_widgets = $this->registry->get_active_widgets( 'subsite' );
		$is_woo         = class_exists( 'WooCommerce', false ) || defined( 'WC_VERSION' );
		$this->ctx      = array(
			'active_widgets' => $active_widgets,
			'active_ids'     => array_column( $active_widgets, 'id' ),
			'brand'          => $this->account_gate->get_brand_identity(),
			'is_woo'         => $is_woo,
			'metrics'        => $this->collect_real_subsite_metrics( $is_woo ),
			'site_title'     => function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : __( '当前站点', 'wp-multisite-dashboard' ),
			'site_icon_url'  => function_exists( 'get_site_icon_url' ) ? (string) get_site_icon_url( 64 ) : '',
			'home_url'       => function_exists( 'home_url' ) ? (string) home_url( '/' ) : '#',
			'primary_url'    => $is_woo
				? ( function_exists( 'admin_url' ) ? (string) admin_url( 'post-new.php?post_type=product' ) : '#' )
				: ( function_exists( 'admin_url' ) ? (string) admin_url( 'post-new.php' ) : '#' ),
			'primary_lbl'    => $is_woo ? __( '新增商品', 'wp-multisite-dashboard' ) : __( '撰写文章', 'wp-multisite-dashboard' ),
		);
		return $this->ctx;
	}

	private function render_subhead_html( array $c ): string {
		$ico   = '' !== $c['site_icon_url'] ? '<img class="wpmud-site-avatar" src="' . esc_url( $c['site_icon_url'] ) . '" width="22" height="22" alt="" />' : '';
		$html  = '<header class="wpmud-subhead"><div class="wpmud-subhead-left">';
		$html .= '<h2 class="wpmud-page-title">' . esc_html__( '仪表盘', 'wp-multisite-dashboard' ) . '</h2>';
		$html .= '<span class="wpmud-crumb">' . $ico . '<span>' . esc_html( '' !== $c['site_title'] ? $c['site_title'] : $c['brand']['brand_name'] ) . '</span></span>';
		$html .= '<span class="wpmud-status-line">' . GutenbergIcons::svg( 'published', 16, 'wpmud-tone-ico is-ok' ) . '<span>' . esc_html( $c['is_woo'] ? __( '店铺运行正常', 'wp-multisite-dashboard' ) : __( '站点运行正常', 'wp-multisite-dashboard' ) ) . '</span></span>';
		$html .= '</div><div class="wpmud-subhead-actions">';
		$html .= '<a class="wpmud-btn is-ghost" href="' . esc_url( $c['home_url'] ) . '" target="_blank" rel="noopener noreferrer"><span>' . esc_html__( '访问前台', 'wp-multisite-dashboard' ) . '</span><span aria-hidden="true">↗</span><span class="screen-reader-text">' . esc_html__( '（在新标签页打开）', 'wp-multisite-dashboard' ) . '</span></a>';
		$html .= '<a class="wpmud-btn is-primary" href="' . esc_url( $c['primary_url'] ) . '">' . GutenbergIcons::svg( $c['is_woo'] ? 'plus' : 'pencil', 18 ) . '<span>' . esc_html( $c['primary_lbl'] ) . '</span></a>';
		return $html . '</div></header>';
	}

	private function render_single_box_body( array $widget, bool $wrap_scope = true ): string {
		$c   = $this->load_context();
		$wid = (string) $widget['id'];
		if ( isset( $widget['callback'] ) && is_callable( $widget['callback'] ) ) {
			ob_start();
			call_user_func( $widget['callback'], $c['metrics'] );
			$inner = '<div class="wpmud-card-body">' . (string) ob_get_clean() . '</div>';
		} elseif ( 'store_revenue_chart' === $wid ) {
			$inner = $this->render_trend_chart_body( $c['is_woo'] );
		} elseif ( 'quick_shortcuts' === $wid ) {
			$inner = $this->render_shortcuts_body( $c['is_woo'] );
		} elseif ( 'pending_queue' === $wid ) {
			$inner = $this->render_pending_queue_body( $c['is_woo'] );
		} elseif ( 'hq_notice_support' === $wid ) {
			$inner = $this->render_hq_notice_body( $c['brand'] );
		} else {
			$inner = '';
		}
		return $wrap_scope ? '<div class="wpmud-scope wpmud-box-inner" data-wpmud-widget="' . esc_attr( $wid ) . '">' . $inner . '</div>' : $inner;
	}

	private function collect_real_subsite_metrics( bool $is_woo ): array {
		$posts    = function_exists( 'wp_count_posts' ) ? wp_count_posts( 'post' ) : null;
		$pages    = function_exists( 'wp_count_posts' ) ? wp_count_posts( 'page' ) : null;
		$comments = function_exists( 'wp_count_comments' ) ? wp_count_comments() : null;
		$products = ( $is_woo && function_exists( 'wp_count_posts' ) ) ? wp_count_posts( 'product' ) : null;
		return array(
			'is_woo'            => $is_woo,
			'published_posts'   => is_object( $posts ) ? (int) ( $posts->publish ?? 0 ) : 0,
			'draft_posts'       => is_object( $posts ) ? (int) ( $posts->draft ?? 0 ) : 0,
			'published_pages'   => is_object( $pages ) ? (int) ( $pages->publish ?? 0 ) : 0,
			'pending_comments'  => is_object( $comments ) ? (int) ( $comments->moderated ?? 0 ) : 0,
			'published_prods'   => is_object( $products ) ? (int) ( $products->publish ?? 0 ) : 0,
			'processing_orders' => ( $is_woo && function_exists( 'wc_orders_count' ) ) ? (int) wc_orders_count( 'processing' ) : 0,
		);
	}

	private function render_kpi_strip( bool $is_woo, array $m ): string {
		$items = $is_woo
			? array(
				array( 'ico' => 'scheduled', 'label' => __( '待处理订单', 'wp-multisite-dashboard' ), 'val' => (int) $m['processing_orders'], 'meta' => __( '等待发货或确认', 'wp-multisite-dashboard' ) ),
				array( 'ico' => 'category', 'label' => __( '在售商品', 'wp-multisite-dashboard' ), 'val' => (int) $m['published_prods'], 'meta' => __( '已发布商品总数', 'wp-multisite-dashboard' ) ),
				array( 'ico' => 'pages', 'label' => __( '已发布页面', 'wp-multisite-dashboard' ), 'val' => (int) $m['published_pages'], 'meta' => __( '含店铺专题与说明页', 'wp-multisite-dashboard' ) ),
				array( 'ico' => 'comment', 'label' => __( '待审评论', 'wp-multisite-dashboard' ), 'val' => (int) $m['pending_comments'], 'meta' => __( '客户留言与商品评价', 'wp-multisite-dashboard' ) ),
			)
			: array(
				array( 'ico' => 'post', 'label' => __( '已发布文章', 'wp-multisite-dashboard' ), 'val' => (int) $m['published_posts'], 'meta' => sprintf( __( '草稿箱 %d 篇', 'wp-multisite-dashboard' ), (int) $m['draft_posts'] ) ),
				array( 'ico' => 'pages', 'label' => __( '已发布页面', 'wp-multisite-dashboard' ), 'val' => (int) $m['published_pages'], 'meta' => __( '独立栏目与落地页', 'wp-multisite-dashboard' ) ),
				array( 'ico' => 'comment', 'label' => __( '待审评论', 'wp-multisite-dashboard' ), 'val' => (int) $m['pending_comments'], 'meta' => __( '等待审核的访客评论', 'wp-multisite-dashboard' ) ),
				array( 'ico' => 'drafts', 'label' => __( '草稿待完成', 'wp-multisite-dashboard' ), 'val' => (int) $m['draft_posts'], 'meta' => __( '尚未发布的草稿内容', 'wp-multisite-dashboard' ) ),
			);

		$html = '<section class="wpmud-kpi-strip wpmud-span-full" data-wpmud-widget="store_kpi_strip">';
		foreach ( $items as $it ) {
			$cls   = 'wpmud-kpi-num' . ( 0 === $it['val'] ? ' is-zero' : '' );
			$html .= '<div class="wpmud-kpi-cell"><span class="wpmud-kpi-label">' . esc_html( $it['label'] ) . '</span>';
			$html .= '<span class="' . esc_attr( $cls ) . '">' . esc_html( (string) $it['val'] ) . '</span>';
			$html .= '<span class="wpmud-kpi-meta">' . esc_html( $it['meta'] ) . '</span>';
			$html .= GutenbergIcons::svg( $it['ico'], 76, 'wpmud-kpi-watermark' ) . '</div>';
		}
		return $html . '</section>';
	}

	private function render_trend_chart_body( bool $is_woo ): string {
		$labels  = array();
		$buckets = array();
		$now     = time();
		for ( $d = 6; $d >= 0; $d-- ) {
			$ts                               = $now - ( $d * 86400 );
			$buckets[ gmdate( 'Y-m-d', $ts ) ] = 0;
			$labels[]                         = gmdate( 'm/d', $ts );
		}
		if ( function_exists( 'get_posts' ) ) {
			$recent = get_posts( array( 'post_type' => $is_woo ? 'product' : 'post', 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => 50, 'fields' => 'ids', 'no_found_rows' => true ) );
			foreach ( (array) $recent as $pid ) {
				$dt = function_exists( 'get_post_field' ) ? substr( (string) get_post_field( 'post_date_gmt', (int) $pid ), 0, 10 ) : '';
				if ( '' !== $dt && array_key_exists( $dt, $buckets ) ) {
					++$buckets[ $dt ];
				}
			}
		}
		$unit = $is_woo ? __( '件更新', 'wp-multisite-dashboard' ) : __( '篇内容', 'wp-multisite-dashboard' );
		return '<div class="wpmud-card-body">' . ChartRenderer::render_smooth_spline( array_values( $buckets ), $labels, array(), $unit, 'sub' ) . '</div>';
	}

	private function render_shortcuts_body( bool $is_woo ): string {
		$admin = static function ( string $path ): string {
			return function_exists( 'admin_url' ) ? (string) admin_url( $path ) : '#';
		};
		$links = $is_woo
			? array(
				array( 'ico' => 'plus', 'title' => __( '新增商品', 'wp-multisite-dashboard' ), 'url' => $admin( 'post-new.php?post_type=product' ) ),
				array( 'ico' => 'scheduled', 'title' => __( '订单管理', 'wp-multisite-dashboard' ), 'url' => $admin( 'edit.php?post_type=shop_order' ) ),
				array( 'ico' => 'layout', 'title' => __( '页面装修', 'wp-multisite-dashboard' ), 'url' => $admin( 'edit.php?post_type=page' ) ),
				array( 'ico' => 'media', 'title' => __( '媒体素材', 'wp-multisite-dashboard' ), 'url' => $admin( 'upload.php' ) ),
			)
			: array(
				array( 'ico' => 'pencil', 'title' => __( '撰写文章', 'wp-multisite-dashboard' ), 'url' => $admin( 'post-new.php' ) ),
				array( 'ico' => 'pages', 'title' => __( '页面管理', 'wp-multisite-dashboard' ), 'url' => $admin( 'edit.php?post_type=page' ) ),
				array( 'ico' => 'media', 'title' => __( '媒体素材', 'wp-multisite-dashboard' ), 'url' => $admin( 'upload.php' ) ),
				array( 'ico' => 'comment', 'title' => __( '评论审核', 'wp-multisite-dashboard' ), 'url' => $admin( 'edit-comments.php' ) ),
			);
		$html = '<div class="wpmud-shortcut-matrix">';
		foreach ( array_slice( $links, 0, 4 ) as $lk ) {
			$html .= '<a class="wpmud-shortcut-cell" href="' . esc_url( $lk['url'] ) . '"><span class="wpmud-shortcut-title">' . GutenbergIcons::svg( (string) $lk['ico'], 19, 'wpmud-muted-ico' ) . '<span>' . esc_html( $lk['title'] ) . '</span></span></a>';
		}
		return $html . '</div>';
	}

	private function render_pending_queue_body( bool $is_woo ): string {
		$items = array();
		if ( function_exists( 'get_posts' ) ) {
			$posts = get_posts( array( 'post_type' => $is_woo ? array( 'product', 'post' ) : array( 'post', 'page' ), 'post_status' => array( 'draft', 'pending' ), 'posts_per_page' => 5, 'no_found_rows' => true ) );
			foreach ( (array) $posts as $post ) {
				if ( ! is_object( $post ) ) { continue; }
				$items[] = array( 'title' => (string) ( $post->post_title ?: __( '（无标题）', 'wp-multisite-dashboard' ) ), 'status' => (string) ( $post->post_status ?? 'draft' ), 'date' => substr( (string) ( $post->post_modified ?? '' ), 0, 10 ), 'url' => function_exists( 'get_edit_post_link' ) ? (string) get_edit_post_link( (int) $post->ID, 'raw' ) : '#' );
			}
		}
		if ( function_exists( 'get_comments' ) && count( $items ) < 5 ) {
			foreach ( (array) get_comments( array( 'status' => 'hold', 'number' => 5 - count( $items ) ) ) as $cm ) {
				if ( ! is_object( $cm ) ) { continue; }
				$items[] = array( 'title' => sprintf( __( '待审评论：%s', 'wp-multisite-dashboard' ), (string) ( $cm->comment_author ?: __( '访客', 'wp-multisite-dashboard' ) ) ), 'status' => 'comment_hold', 'date' => substr( (string) ( $cm->comment_date ?? '' ), 0, 10 ), 'url' => function_exists( 'admin_url' ) ? (string) admin_url( 'edit-comments.php?comment_status=moderated' ) : '#' );
			}
		}
		if ( $is_woo && function_exists( 'wc_get_orders' ) && count( $items ) < 5 ) {
			foreach ( (array) wc_get_orders( array( 'status' => array( 'pending', 'on-hold' ), 'limit' => 5 - count( $items ) ) ) as $ord ) {
				if ( ! is_object( $ord ) || ! method_exists( $ord, 'get_id' ) ) { continue; }
				$oid     = (int) $ord->get_id();
				$items[] = array( 'title' => sprintf( __( '待处理订单 #%d', 'wp-multisite-dashboard' ), $oid ), 'status' => 'order_pending', 'date' => method_exists( $ord, 'get_date_created' ) && $ord->get_date_created() ? $ord->get_date_created()->date( 'Y-m-d' ) : '-', 'url' => function_exists( 'admin_url' ) ? (string) admin_url( 'post.php?post=' . $oid . '&action=edit' ) : '#' );
			}
		}
		$html = '<div class="wpmud-card-body">';
		if ( array() === $items ) {
			$new_url = function_exists( 'admin_url' ) ? (string) admin_url( $is_woo ? 'post-new.php?post_type=product' : 'post-new.php' ) : '#';
			$new_lbl = $is_woo ? __( '新增商品', 'wp-multisite-dashboard' ) : __( '撰写文章', 'wp-multisite-dashboard' );
			return $html . '<div class="wpmud-box-foot-row"><span class="wpmud-calm-empty">' . esc_html__( '当前没有待审评论或未完成草稿，站点内容运行正常。', 'wp-multisite-dashboard' ) . '</span><a class="wpmud-text-link" href="' . esc_url( $new_url ) . '">' . esc_html( $new_lbl ) . '</a></div></div>';
		}
		$st_map = array( 'draft' => __( '草稿', 'wp-multisite-dashboard' ), 'pending' => __( '待审', 'wp-multisite-dashboard' ), 'comment_hold' => __( '待审评论', 'wp-multisite-dashboard' ), 'order_pending' => __( '待处理订单', 'wp-multisite-dashboard' ) );
		$html  .= '<table class="wpmud-table"><thead><tr><th>' . esc_html__( '事项', 'wp-multisite-dashboard' ) . '</th><th>' . esc_html__( '状态', 'wp-multisite-dashboard' ) . '</th><th class="wpmud-num-col">' . esc_html__( '更新时间', 'wp-multisite-dashboard' ) . '</th></tr></thead><tbody>';
		foreach ( $items as $it ) {
			$html .= '<tr><td><a class="wpmud-row-link" href="' . esc_url( $it['url'] ) . '">' . esc_html( $it['title'] ) . '</a></td><td><span class="wpmud-pill is-warn">' . esc_html( $st_map[ $it['status'] ] ?? __( '待处理', 'wp-multisite-dashboard' ) ) . '</span></td><td class="wpmud-num-col">' . esc_html( $it['date'] ) . '</td></tr>';
		}
		return $html . '</tbody></table></div>';
	}

	private function render_hq_notice_body( array $brand ): string {
		$ann     = Options::get( 'announcement', array() );
		$contact = Options::get( 'contact_info', array() );
		$ann     = is_array( $ann ) ? $ann : array();
		$contact = is_array( $contact ) ? $contact : array();
		$html    = '<div class="wpmud-card-body">';
		if ( ! empty( $ann['enabled'] ) && ( '' !== trim( (string) ( $ann['title'] ?? '' ) ) || '' !== trim( (string) ( $ann['body'] ?? '' ) ) ) ) {
			if ( '' !== trim( (string) ( $ann['title'] ?? '' ) ) ) { $html .= '<p class="wpmud-brief-lead">' . esc_html( (string) $ann['title'] ) . '</p>'; }
			$html .= '<p class="wpmud-copy-body">' . esc_html( (string) ( $ann['body'] ?? '' ) ) . '</p>';
		}
		$has_contact = '' !== trim( (string) ( $contact['name'] ?? '' ) ) || '' !== trim( (string) ( $contact['email'] ?? '' ) ) || '' !== trim( (string) ( $contact['phone'] ?? '' ) );
		if ( $has_contact ) {
			$html .= '<dl class="wpmud-contact-dl">';
			if ( '' !== trim( (string) ( $contact['name'] ?? '' ) ) ) { $html .= '<dt>' . esc_html__( '专属顾问', 'wp-multisite-dashboard' ) . '</dt><dd>' . esc_html( (string) $contact['name'] ) . '</dd>'; }
			if ( '' !== trim( (string) ( $contact['phone'] ?? '' ) ) ) { $html .= '<dt>' . esc_html__( '联系电话', 'wp-multisite-dashboard' ) . '</dt><dd>' . esc_html( (string) $contact['phone'] ) . '</dd>'; }
			if ( '' !== trim( (string) ( $contact['email'] ?? '' ) ) ) { $html .= '<dt>' . esc_html__( '支持邮箱', 'wp-multisite-dashboard' ) . '</dt><dd>' . esc_html( (string) $contact['email'] ) . '</dd>'; }
			if ( '' !== trim( (string) ( $contact['wechat'] ?? '' ) ) ) { $html .= '<dt>' . esc_html__( '微信', 'wp-multisite-dashboard' ) . '</dt><dd>' . esc_html( (string) $contact['wechat'] ) . '</dd>'; }
			$html .= '</dl>';
		} else {
			$html .= '<p class="wpmud-calm-empty">' . esc_html( sprintf( __( '由 %s 统一维护托管。如需协助，请联系您的网络管理员。', 'wp-multisite-dashboard' ), (string) $brand['brand_name'] ) ) . '</p>';
		}
		$html .= '<div class="wpmud-box-foot-row"><span></span><button type="button" class="wpmud-text-link" data-wpmud-open-policy="1"><span>' . esc_html__( '策略说明', 'wp-multisite-dashboard' ) . '</span>' . GutenbergIcons::svg( 'chevron_right_small', 18 ) . '</button></div></div>';
		return $html;
	}

	private function render_policy_modal( array $brand ): string {
		$locked = Options::get( '_network_locked', array() );
		$locked = is_array( $locked ) ? $locked : array();
		$html   = '<div class="wpmud-modal-backdrop" data-wpmud-policy-backdrop="1" hidden></div>';
		$html  .= '<div class="wpmud-modal wenpai-native" id="wpmud-policy-modal" role="dialog" aria-modal="true" aria-labelledby="wpmud-policy-title" hidden>';
		$html  .= '<div class="wpmud-drawer-head"><h3 class="wpmud-drawer-title" id="wpmud-policy-title">' . esc_html__( '网络统一策略说明', 'wp-multisite-dashboard' ) . '</h3>';
		$html  .= '<button type="button" class="wpmud-drawer-close" data-wpmud-close-policy="1" aria-label="' . esc_attr__( '关闭', 'wp-multisite-dashboard' ) . '">' . GutenbergIcons::svg( 'close_small', 20 ) . '</button></div>';
		$html  .= '<div class="wpmud-drawer-body"><p class="wpmud-copy-body">' . esc_html( sprintf( __( '当前站点隶属 %s 多站点网络，部分基础外观与安全配置由网络管理员统一托管。', 'wp-multisite-dashboard' ), (string) $brand['brand_name'] ) ) . '</p>';
		if ( array() !== $locked ) {
			$field_labels = array(
				'skin_enabled'           => __( '全局后台外观', 'wp-multisite-dashboard' ),
				'switcher_enabled'       => __( '顶栏站点切换器', 'wp-multisite-dashboard' ),
				'widget_layout'          => __( '仪表盘挂件布局', 'wp-multisite-dashboard' ),
				'role_isolation_enabled' => __( '客户角色菜单隔离', 'wp-multisite-dashboard' ),
				'announcement'           => __( '总部公告', 'wp-multisite-dashboard' ),
				'contact_info'           => __( '专属顾问联系方式', 'wp-multisite-dashboard' ),
				'whitelabel'             => __( '网络白标设置', 'wp-multisite-dashboard' ),
			);
			$html .= '<p class="wpmud-micro-label">' . esc_html__( '当前已锁定项', 'wp-multisite-dashboard' ) . '</p><ul class="wpmud-brief-list">';
			foreach ( $locked as $field ) {
				$fk    = (string) $field;
				$html .= '<li>' . esc_html( $field_labels[ $fk ] ?? $fk ) . '</li>';
			}
			$html .= '</ul>';
		}
		return $html . '</div></div>';
	}
}
