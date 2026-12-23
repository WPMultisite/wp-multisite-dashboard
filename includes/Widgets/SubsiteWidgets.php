<?php
/**
 * Composable Subsite Dashboard widgets renderer for `wp-admin/index.php`.
 *
 * Adapts automatically to WooCommerce store subsites or standard editorial subsites using
 * ONLY real WordPress / WooCommerce counts (zero fake seed data). Strictly honors WPCY S2
 * white-label zero-leak mode and WidgetRegistry enabled widget lists.
 *
 * @package WPMU_Dashboard\Widgets
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Widgets;

use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Ecosystem\AccountGate;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Renders the modern Subsite Dashboard client/store workspace.
 */
final class SubsiteWidgets {

	private WidgetRegistry $registry;
	private AccountGate $account_gate;

	public function __construct( WidgetRegistry $registry, AccountGate $account_gate ) {
		$this->registry     = $registry;
		$this->account_gate = $account_gate;
	}

	public function register_hooks(): void {
		if ( function_exists( 'add_action' ) ) {
			add_action( 'wp_dashboard_setup', array( $this, 'register_subsite_meta_box' ), 20 );
		}
	}

	public function register_subsite_meta_box(): void {
		if ( ( function_exists( 'is_network_admin' ) && is_network_admin() ) || ! function_exists( 'wp_add_dashboard_widget' ) ) {
			return;
		}
		$site_name = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : __( '站点工作台', 'wp-multisite-dashboard' );
		$title     = '' !== $site_name ? $site_name : __( '站点工作台', 'wp-multisite-dashboard' );
		wp_add_dashboard_widget( 'wpmud_subsite_workspace', esc_html( $title ), array( $this, 'render_workspace' ), null, null, 'normal', 'high' );
	}

	public function render_workspace(): void {
		echo $this->render_workspace_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- All output escaped inside builder.
	}

	/**
	 * Builds the escaped HTML for the Subsite Dashboard workspace.
	 *
	 * @return string
	 */
	public function render_workspace_html(): string {
		$active_widgets = $this->registry->get_active_widgets( 'subsite' );
		$brand          = $this->account_gate->get_brand_identity();
		$is_woo         = class_exists( 'WooCommerce', false ) || defined( 'WC_VERSION' );
		$metrics        = $this->collect_real_subsite_metrics( $is_woo );

		$site_title  = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : __( '当前站点', 'wp-multisite-dashboard' );
		$home_url    = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '#';
		$primary_url = $is_woo
			? ( function_exists( 'admin_url' ) ? (string) admin_url( 'post-new.php?post_type=product' ) : '#' )
			: ( function_exists( 'admin_url' ) ? (string) admin_url( 'post-new.php' ) : '#' );
		$primary_lbl = $is_woo ? __( '新增商品', 'wp-multisite-dashboard' ) : __( '撰写文章', 'wp-multisite-dashboard' );

		$html  = '<div class="wpmud-scope wpmud-canvas wenpai-native" data-wpmud-scope="subsite">';
		$html .= '<header class="wpmud-subhead">';
		$html .= '<div class="wpmud-subhead-left">';
		$html .= '<h2 class="wpmud-page-title">' . esc_html( '' !== $site_title ? $site_title : $brand['brand_name'] ) . '</h2>';
		$html .= '<span class="wpmud-status-line"><span class="wpmud-dot is-ok" aria-hidden="true"></span>' . esc_html( $is_woo ? __( '店铺运行正常', 'wp-multisite-dashboard' ) : __( '站点运行正常', 'wp-multisite-dashboard' ) ) . '</span>';
		$html .= '</div>';
		$html .= '<div class="wpmud-subhead-actions">';
		$html .= '<a class="wpmud-btn is-ghost" href="' . esc_url( $home_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( '访问前台', 'wp-multisite-dashboard' ) . '</a>';
		$html .= '<a class="wpmud-btn is-primary" href="' . esc_url( $primary_url ) . '">' . esc_html( $primary_lbl ) . '</a>';
		$html .= '</div></header>';

		$html .= '<div class="wpmud-grid">';
		foreach ( $active_widgets as $widget ) {
			$wid  = (string) $widget['id'];
			$span = (string) ( $widget['span'] ?? 'half' );
			if ( isset( $widget['callback'] ) && is_callable( $widget['callback'] ) ) {
				ob_start();
				call_user_func( $widget['callback'], $metrics );
				$custom = (string) ob_get_clean();
				$html  .= '<section class="wpmud-card wpmud-span-' . esc_attr( $span ) . '" data-wpmud-widget="' . esc_attr( $wid ) . '">';
				$html  .= '<div class="wpmud-card-head"><h3 class="wpmud-card-title">' . esc_html( (string) $widget['title'] ) . '</h3></div>';
				$html  .= '<div class="wpmud-card-body">' . $custom . '</div></section>';
				continue;
			}
			$html .= $this->render_builtin_widget( $wid, $span, $is_woo, $metrics, $brand );
		}
		$html .= '</div>';
		$html .= $this->render_policy_modal( $brand );
		$html .= '</div>';
		return $html;
	}

	/**
	 * Collects real, bounded local subsite counts without any fake seed numbers.
	 *
	 * @param bool $is_woo Whether WooCommerce is active on this subsite.
	 * @return array<string, mixed>
	 */
	private function collect_real_subsite_metrics( bool $is_woo ): array {
		$posts    = function_exists( 'wp_count_posts' ) ? wp_count_posts( 'post' ) : null;
		$pages    = function_exists( 'wp_count_posts' ) ? wp_count_posts( 'page' ) : null;
		$comments = function_exists( 'wp_count_comments' ) ? wp_count_comments() : null;
		$products = ( $is_woo && function_exists( 'wp_count_posts' ) ) ? wp_count_posts( 'product' ) : null;

		$published_posts  = is_object( $posts ) ? (int) ( $posts->publish ?? 0 ) : 0;
		$draft_posts      = is_object( $posts ) ? (int) ( $posts->draft ?? 0 ) : 0;
		$published_pages  = is_object( $pages ) ? (int) ( $pages->publish ?? 0 ) : 0;
		$pending_comments = is_object( $comments ) ? (int) ( $comments->moderated ?? 0 ) : 0;
		$published_prods  = is_object( $products ) ? (int) ( $products->publish ?? 0 ) : 0;

		$processing_orders = 0;
		if ( $is_woo && function_exists( 'wc_orders_count' ) ) {
			$processing_orders = (int) wc_orders_count( 'processing' );
		}

		return array(
			'is_woo'            => $is_woo,
			'published_posts'   => $published_posts,
			'draft_posts'       => $draft_posts,
			'published_pages'   => $published_pages,
			'pending_comments'  => $pending_comments,
			'published_prods'   => $published_prods,
			'processing_orders' => $processing_orders,
		);
	}

	private function render_builtin_widget( string $wid, string $span, bool $is_woo, array $m, array $brand ): string {
		if ( 'store_kpi_strip' === $wid ) {
			return $this->render_kpi_strip( $is_woo, $m );
		}
		if ( 'store_revenue_chart' === $wid ) {
			return $this->render_trend_chart( $is_woo, $span );
		}
		if ( 'quick_shortcuts' === $wid ) {
			return $this->render_shortcuts( $is_woo, $span );
		}
		if ( 'pending_queue' === $wid ) {
			return $this->render_pending_queue( $is_woo, $span );
		}
		if ( 'hq_notice_support' === $wid ) {
			return $this->render_hq_notice_support( $brand, $span );
		}
		return '';
	}

	private function render_kpi_strip( bool $is_woo, array $m ): string {
		$items = $is_woo
			? array(
				array( 'label' => __( '待处理订单', 'wp-multisite-dashboard' ), 'val' => (int) $m['processing_orders'], 'meta' => __( '等待发货或确认', 'wp-multisite-dashboard' ) ),
				array( 'label' => __( '在售商品', 'wp-multisite-dashboard' ), 'val' => (int) $m['published_prods'], 'meta' => __( '已发布商品总数', 'wp-multisite-dashboard' ) ),
				array( 'label' => __( '已发布页面', 'wp-multisite-dashboard' ), 'val' => (int) $m['published_pages'], 'meta' => __( '含店铺专题与说明页', 'wp-multisite-dashboard' ) ),
				array( 'label' => __( '待审评论', 'wp-multisite-dashboard' ), 'val' => (int) $m['pending_comments'], 'meta' => __( '客户留言与商品评价', 'wp-multisite-dashboard' ) ),
			)
			: array(
				array( 'label' => __( '已发布文章', 'wp-multisite-dashboard' ), 'val' => (int) $m['published_posts'], 'meta' => sprintf( __( '草稿箱 %d 篇', 'wp-multisite-dashboard' ), (int) $m['draft_posts'] ) ),
				array( 'label' => __( '已发布页面', 'wp-multisite-dashboard' ), 'val' => (int) $m['published_pages'], 'meta' => __( '独立栏目与落地页', 'wp-multisite-dashboard' ) ),
				array( 'label' => __( '待审评论', 'wp-multisite-dashboard' ), 'val' => (int) $m['pending_comments'], 'meta' => __( '等待审核的访客评论', 'wp-multisite-dashboard' ) ),
				array( 'label' => __( '草稿待完成', 'wp-multisite-dashboard' ), 'val' => (int) $m['draft_posts'], 'meta' => __( '尚未发布的草稿内容', 'wp-multisite-dashboard' ) ),
			);

		$html = '<section class="wpmud-kpi-strip wpmud-span-full" data-wpmud-widget="store_kpi_strip">';
		foreach ( $items as $it ) {
			$cls   = 'wpmud-kpi-num' . ( 0 === $it['val'] ? ' is-zero' : '' );
			$html .= '<div class="wpmud-kpi-cell">';
			$html .= '<span class="wpmud-kpi-label">' . esc_html( $it['label'] ) . '</span>';
			$html .= '<span class="' . esc_attr( $cls ) . '">' . esc_html( (string) $it['val'] ) . '</span>';
			$html .= '<span class="wpmud-kpi-meta">' . esc_html( $it['meta'] ) . '</span>';
			$html .= '</div>';
		}
		$html .= '</section>';
		return $html;
	}

	private function render_trend_chart( bool $is_woo, string $span ): string {
		$labels  = array();
		$series  = array();
		$now     = time();
		$buckets = array();
		for ( $d = 6; $d >= 0; $d-- ) {
			$ts              = $now - ( $d * 86400 );
			$buckets[ gmdate( 'Y-m-d', $ts ) ] = 0;
			$labels[]        = gmdate( 'm/d', $ts );
		}

		// Real local 7-day publish count (bounded query, SQLite safe).
		if ( function_exists( 'get_posts' ) ) {
			$post_type = $is_woo ? 'product' : 'post';
			$recent    = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => array( 'publish', 'draft' ),
					'posts_per_page' => 50,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			foreach ( (array) $recent as $pid ) {
				$dt = function_exists( 'get_post_field' ) ? substr( (string) get_post_field( 'post_date_gmt', (int) $pid ), 0, 10 ) : '';
				if ( '' !== $dt && array_key_exists( $dt, $buckets ) ) {
					++$buckets[ $dt ];
				}
			}
		}
		$series = array_values( $buckets );

		$title = $is_woo ? __( '近 7 日商品与更新趋势', 'wp-multisite-dashboard' ) : __( '近 7 日内容更新趋势', 'wp-multisite-dashboard' );
		$unit  = $is_woo ? __( '件更新', 'wp-multisite-dashboard' ) : __( '篇内容', 'wp-multisite-dashboard' );

		$html  = '<section class="wpmud-card wpmud-span-' . esc_attr( $span ) . '" data-wpmud-widget="store_revenue_chart">';
		$html .= '<div class="wpmud-card-head"><h3 class="wpmud-card-title">' . esc_html( $title ) . '</h3></div>';
		$html .= '<div class="wpmud-card-body">';
		$html .= ChartRenderer::render_smooth_spline( $series, $labels, array(), $unit, 'sub' );
		$html .= '</div></section>';
		return $html;
	}

	private function render_shortcuts( bool $is_woo, string $span ): string {
		$admin = static function ( string $path ): string {
			return function_exists( 'admin_url' ) ? (string) admin_url( $path ) : '#';
		};
		$links = $is_woo
			? array(
				array( 'title' => __( '新增商品', 'wp-multisite-dashboard' ), 'sub' => __( '上架新商品与规格', 'wp-multisite-dashboard' ), 'url' => $admin( 'post-new.php?post_type=product' ) ),
				array( 'title' => __( '订单管理', 'wp-multisite-dashboard' ), 'sub' => __( '处理待发货与退款', 'wp-multisite-dashboard' ), 'url' => $admin( 'edit.php?post_type=shop_order' ) ),
				array( 'title' => __( '页面装修', 'wp-multisite-dashboard' ), 'sub' => __( '编辑首页与活动专题', 'wp-multisite-dashboard' ), 'url' => $admin( 'edit.php?post_type=page' ) ),
				array( 'title' => __( '媒体素材', 'wp-multisite-dashboard' ), 'sub' => __( '上传海报与商品图', 'wp-multisite-dashboard' ), 'url' => $admin( 'upload.php' ) ),
			)
			: array(
				array( 'title' => __( '撰写文章', 'wp-multisite-dashboard' ), 'sub' => __( '发布新闻或公告动态', 'wp-multisite-dashboard' ), 'url' => $admin( 'post-new.php' ) ),
				array( 'title' => __( '页面管理', 'wp-multisite-dashboard' ), 'sub' => __( '维护栏目与介绍页面', 'wp-multisite-dashboard' ), 'url' => $admin( 'edit.php?post_type=page' ) ),
				array( 'title' => __( '媒体素材', 'wp-multisite-dashboard' ), 'sub' => __( '集中管理图片与附件', 'wp-multisite-dashboard' ), 'url' => $admin( 'upload.php' ) ),
				array( 'title' => __( '评论审核', 'wp-multisite-dashboard' ), 'sub' => __( '回复与管理访客留言', 'wp-multisite-dashboard' ), 'url' => $admin( 'edit-comments.php' ) ),
			);

		$custom = Options::get( 'quick_links', array() );
		if ( is_array( $custom ) && array() !== $custom ) {
			foreach ( array_slice( $custom, 0, 2 ) as $cl ) {
				$links[] = array(
					'title'   => (string) $cl['title'],
					'sub'     => __( '总部推荐入口', 'wp-multisite-dashboard' ),
					'url'     => (string) $cl['url'],
					'new_tab' => ! empty( $cl['new_tab'] ),
				);
			}
		}

		$html  = '<section class="wpmud-card wpmud-span-' . esc_attr( $span ) . '" data-wpmud-widget="quick_shortcuts">';
		$html .= '<div class="wpmud-card-head"><h3 class="wpmud-card-title">' . esc_html__( '常用工作入口', 'wp-multisite-dashboard' ) . '</h3></div>';
		$html .= '<div class="wpmud-shortcut-matrix">';
		foreach ( array_slice( $links, 0, 4 ) as $lk ) {
			$target = ! empty( $lk['new_tab'] ) ? ' target="_blank" rel="noopener noreferrer"' : '';
			$html  .= '<a class="wpmud-shortcut-cell" href="' . esc_url( $lk['url'] ) . '"' . $target . '>';
			$html  .= '<span class="wpmud-shortcut-title">' . esc_html( $lk['title'] ) . '</span>';
			$html  .= '<span class="wpmud-shortcut-sub">' . esc_html( $lk['sub'] ) . '</span>';
			$html  .= '</a>';
		}
		$html .= '</div></section>';
		return $html;
	}

	private function render_pending_queue( bool $is_woo, string $span ): string {
		$items = array();
		if ( function_exists( 'get_posts' ) ) {
			$posts = get_posts(
				array(
					'post_type'      => $is_woo ? array( 'product', 'post' ) : array( 'post', 'page' ),
					'post_status'    => array( 'draft', 'pending', 'publish' ),
					'posts_per_page' => 5,
					'no_found_rows'  => true,
				)
			);
			foreach ( (array) $posts as $post ) {
				if ( ! is_object( $post ) ) {
					continue;
				}
				$items[] = array(
					'title'  => (string) ( $post->post_title ?: __( '（无标题）', 'wp-multisite-dashboard' ) ),
					'status' => (string) ( $post->post_status ?? 'publish' ),
					'date'   => substr( (string) ( $post->post_modified ?? '' ), 0, 10 ),
					'url'    => function_exists( 'get_edit_post_link' ) ? (string) get_edit_post_link( (int) $post->ID, 'raw' ) : '#',
				);
			}
		}

		$html  = '<section class="wpmud-card wpmud-span-' . esc_attr( $span ) . '" data-wpmud-widget="pending_queue">';
		$html .= '<div class="wpmud-card-head"><h3 class="wpmud-card-title">' . esc_html__( '近期更新与待办', 'wp-multisite-dashboard' ) . '</h3></div>';
		$html .= '<div class="wpmud-card-body">';
		if ( array() === $items ) {
			$html .= '<p class="wpmud-calm-empty">' . esc_html__( '当前没有待处理内容。', 'wp-multisite-dashboard' ) . '</p>';
		} else {
			$html .= '<table class="wpmud-table"><thead><tr><th>' . esc_html__( '标题', 'wp-multisite-dashboard' ) . '</th><th>' . esc_html__( '状态', 'wp-multisite-dashboard' ) . '</th><th>' . esc_html__( '更新时间', 'wp-multisite-dashboard' ) . '</th></tr></thead><tbody>';
			foreach ( $items as $it ) {
				$st_label = 'draft' === $it['status'] ? __( '草稿', 'wp-multisite-dashboard' ) : ( 'pending' === $it['status'] ? __( '待审', 'wp-multisite-dashboard' ) : __( '已发布', 'wp-multisite-dashboard' ) );
				$st_cls   = 'publish' === $it['status'] ? 'is-ok' : 'is-warn';
				$html    .= '<tr><td><a class="wpmud-row-link" href="' . esc_url( $it['url'] ) . '">' . esc_html( $it['title'] ) . '</a></td>';
				$html    .= '<td><span class="wpmud-pill ' . esc_attr( $st_cls ) . '">' . esc_html( $st_label ) . '</span></td>';
				$html    .= '<td class="wpmud-num-col">' . esc_html( $it['date'] ) . '</td></tr>';
			}
			$html .= '</tbody></table>';
		}
		$html .= '</div></section>';
		return $html;
	}

	private function render_hq_notice_support( array $brand, string $span ): string {
		$ann     = Options::get( 'announcement', array() );
		$contact = Options::get( 'contact_info', array() );
		$ann     = is_array( $ann ) ? $ann : array();
		$contact = is_array( $contact ) ? $contact : array();

		$html  = '<section class="wpmud-card wpmud-span-' . esc_attr( $span ) . '" data-wpmud-widget="hq_notice_support">';
		$html .= '<div class="wpmud-card-head"><h3 class="wpmud-card-title">' . esc_html__( '总部通知与服务支持', 'wp-multisite-dashboard' ) . '</h3>';
		$html .= '<button type="button" class="wpmud-text-link" data-wpmud-open-policy="1">' . esc_html__( '策略说明', 'wp-multisite-dashboard' ) . '</button></div>';
		$html .= '<div class="wpmud-card-body">';

		if ( ! empty( $ann['enabled'] ) && ( '' !== trim( (string) ( $ann['title'] ?? '' ) ) || '' !== trim( (string) ( $ann['body'] ?? '' ) ) ) ) {
			$html .= '<div class="wpmud-hq-notice">';
			if ( '' !== trim( (string) ( $ann['title'] ?? '' ) ) ) {
				$html .= '<p class="wpmud-brief-lead">' . esc_html( (string) $ann['title'] ) . '</p>';
			}
			$html .= '<p class="wpmud-copy-body">' . esc_html( (string) ( $ann['body'] ?? '' ) ) . '</p>';
			$html .= '</div>';
		}

		$has_contact = '' !== trim( (string) ( $contact['name'] ?? '' ) ) || '' !== trim( (string) ( $contact['email'] ?? '' ) ) || '' !== trim( (string) ( $contact['phone'] ?? '' ) );
		if ( $has_contact ) {
			$html .= '<dl class="wpmud-contact-dl">';
			if ( '' !== trim( (string) ( $contact['name'] ?? '' ) ) ) {
				$html .= '<dt>' . esc_html__( '专属顾问', 'wp-multisite-dashboard' ) . '</dt><dd>' . esc_html( (string) $contact['name'] ) . '</dd>';
			}
			if ( '' !== trim( (string) ( $contact['phone'] ?? '' ) ) ) {
				$html .= '<dt>' . esc_html__( '联系电话', 'wp-multisite-dashboard' ) . '</dt><dd>' . esc_html( (string) $contact['phone'] ) . '</dd>';
			}
			if ( '' !== trim( (string) ( $contact['email'] ?? '' ) ) ) {
				$html .= '<dt>' . esc_html__( '支持邮箱', 'wp-multisite-dashboard' ) . '</dt><dd>' . esc_html( (string) $contact['email'] ) . '</dd>';
			}
			if ( '' !== trim( (string) ( $contact['wechat'] ?? '' ) ) ) {
				$html .= '<dt>' . esc_html__( '微信', 'wp-multisite-dashboard' ) . '</dt><dd>' . esc_html( (string) $contact['wechat'] ) . '</dd>';
			}
			$html .= '</dl>';
		} else {
			$html .= '<p class="wpmud-calm-empty">' . esc_html( sprintf( __( '由 %s 统一维护托管。如需协助，请联系您的网络管理员。', 'wp-multisite-dashboard' ), (string) $brand['brand_name'] ) ) . '</p>';
		}
		$html .= '</div></section>';
		return $html;
	}

	private function render_policy_modal( array $brand ): string {
		$locked = Options::get( '_network_locked', array() );
		$locked = is_array( $locked ) ? $locked : array();
		$html   = '<div class="wpmud-modal-backdrop" data-wpmud-policy-backdrop="1" hidden></div>';
		$html  .= '<div class="wpmud-modal wenpai-native" id="wpmud-policy-modal" role="dialog" aria-modal="true" aria-labelledby="wpmud-policy-title" hidden>';
		$html  .= '<div class="wpmud-drawer-head"><h3 class="wpmud-drawer-title" id="wpmud-policy-title">' . esc_html__( '网络统一策略说明', 'wp-multisite-dashboard' ) . '</h3>';
		$html  .= '<button type="button" class="wpmud-drawer-close" data-wpmud-close-policy="1" aria-label="' . esc_attr__( '关闭', 'wp-multisite-dashboard' ) . '">×</button></div>';
		$html  .= '<div class="wpmud-drawer-body"><p class="wpmud-copy-body">' . esc_html( sprintf( __( '当前站点隶属 %s 多站点网络，部分基础外观与安全配置由网络管理员统一托管。', 'wp-multisite-dashboard' ), (string) $brand['brand_name'] ) ) . '</p>';
		if ( array() !== $locked ) {
			$html .= '<p class="wpmud-micro-label">' . esc_html__( '当前已锁定项', 'wp-multisite-dashboard' ) . '</p><ul class="wpmud-brief-list">';
			foreach ( $locked as $field ) {
				$html .= '<li>' . esc_html( (string) $field ) . '</li>';
			}
			$html .= '</ul>';
		}
		$html .= '</div></div>';
		return $html;
	}
}
