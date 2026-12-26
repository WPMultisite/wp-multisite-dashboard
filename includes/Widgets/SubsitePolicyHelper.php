<?php
/**
 * WooCommerce HPOS order URL helpers and Subsite network-policy drawer renderer.
 *
 * Extracted from SubsiteWidgets to keep every PHP file comfortably under 400 lines.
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
 * Provides HPOS-safe WooCommerce order URLs and extensible Subsite policy drawer markup.
 */
final class SubsitePolicyHelper {

	/** WooCommerce HPOS admin entry script. */
	private const WC_HPOS_SCRIPT = 'admin.php';

	/**
	 * Checks whether WooCommerce High-Performance Order Storage (HPOS) is enabled.
	 *
	 * @return bool
	 */
	public static function is_wc_hpos_enabled(): bool {
		if (
			class_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil', false )
			&& method_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil', 'custom_orders_table_usage_is_enabled' )
		) {
			return (bool) \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		}
		return false;
	}

	/**
	 * Returns HPOS-aware WooCommerce orders list admin URL.
	 *
	 * @return string
	 */
	public static function wc_orders_list_url(): string {
		if ( self::is_wc_hpos_enabled() ) {
			return self::build_admin_url( self::WC_HPOS_SCRIPT, array( 'page' => 'wc-orders' ) );
		}
		return self::build_admin_url( 'edit.php', array( 'post_type' => 'shop_order' ) );
	}

	/**
	 * Returns HPOS-aware single WooCommerce order edit URL.
	 *
	 * Prefers `$order->get_edit_order_url()` when available and falls back to HPOS or legacy edit routes.
	 *
	 * @param mixed $order    WC_Order instance or null.
	 * @param int   $order_id Order ID.
	 * @return string
	 */
	public static function wc_order_edit_url( $order, int $order_id ): string {
		if ( is_object( $order ) && method_exists( $order, 'get_edit_order_url' ) ) {
			$url = (string) $order->get_edit_order_url();
			if ( '' !== trim( $url ) ) {
				return $url;
			}
		}
		if ( self::is_wc_hpos_enabled() ) {
			return self::build_admin_url(
				self::WC_HPOS_SCRIPT,
				array(
					'page'   => 'wc-orders',
					'action' => 'edit',
					'id'     => $order_id,
				)
			);
		}
		return self::build_admin_url(
			'post.php',
			array(
				'post'   => $order_id,
				'action' => 'edit',
			)
		);
	}

	/**
	 * Builds a subsite wp-admin URL with safely encoded query arguments.
	 *
	 * @param string               $script Admin script filename.
	 * @param array<string, mixed> $query  Query parameters.
	 * @return string
	 */
	private static function build_admin_url( string $script, array $query ): string {
		if ( ! function_exists( 'admin_url' ) ) {
			return '#';
		}
		$base = (string) admin_url( $script );
		if ( function_exists( 'add_query_arg' ) ) {
			return (string) add_query_arg( $query, $base );
		}
		return $base . '?' . http_build_query( $query );
	}

	/**
	 * Collects network-enforced policies for the current subsite, allowing sibling suite plugins
	 * (`wpmultisite-core`, `wpmultisite-sync`, `wpmultisite-commerce`) to contribute entries via filter.
	 *
	 * @param int $blog_id Current subsite blog ID.
	 * @return array<int, array{label: string, detail: string, source: string}>
	 */
	public static function collect_subsite_policies( int $blog_id ): array {
		$locked       = Options::get( '_network_locked', array() );
		$locked       = is_array( $locked ) ? $locked : array();
		$field_labels = array(
			'skin_enabled'           => __( '全局后台外观', 'wp-multisite-dashboard' ),
			'switcher_enabled'       => __( '顶栏站点切换器', 'wp-multisite-dashboard' ),
			'widget_layout'          => __( '仪表盘挂件布局', 'wp-multisite-dashboard' ),
			'role_isolation_enabled' => __( '客户角色菜单隔离', 'wp-multisite-dashboard' ),
			'announcement'           => __( '总部公告', 'wp-multisite-dashboard' ),
			'contact_info'           => __( '专属顾问联系方式', 'wp-multisite-dashboard' ),
			'whitelabel'             => __( '网络白标设置', 'wp-multisite-dashboard' ),
		);

		$policies = array();
		foreach ( $locked as $field ) {
			$fk         = (string) $field;
			$policies[] = array(
				'label'  => $field_labels[ $fk ] ?? $fk,
				'detail' => __( '由网络管理员统一锁定配置', 'wp-multisite-dashboard' ),
				'source' => 'dashboard',
			);
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpmu_dashboard_subsite_policies', $policies, $blog_id );
			if ( is_array( $filtered ) ) {
				$policies = self::normalize_policies( $filtered );
			}
		}

		return $policies;
	}

	/**
	 * Renders the Subsite "策略说明" modal markup.
	 *
	 * @param array<string, mixed> $brand Resolved brand identity.
	 * @return string
	 */
	public static function render_policy_modal( array $brand ): string {
		$blog_id  = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
		$policies = self::collect_subsite_policies( $blog_id );

		$html  = '<div class="wpmud-modal-backdrop" data-wpmud-policy-backdrop="1" hidden></div>';
		$html .= '<div class="wpmud-modal wenpai-native" id="wpmud-policy-modal" role="dialog" aria-modal="true" aria-labelledby="wpmud-policy-title" hidden>';
		$html .= '<div class="wpmud-drawer-head"><h3 class="wpmud-drawer-title" id="wpmud-policy-title">' . esc_html__( '网络统一策略说明', 'wp-multisite-dashboard' ) . '</h3>';
		$html .= '<button type="button" class="wpmud-drawer-close" data-wpmud-close-policy="1" aria-label="' . esc_attr__( '关闭', 'wp-multisite-dashboard' ) . '">' . GutenbergIcons::svg( 'close_small', 20 ) . '</button></div>';
		$html .= '<div class="wpmud-drawer-body"><p class="wpmud-copy-body">' . esc_html( sprintf( __( '当前站点隶属 %s 多站点网络，部分基础外观、插件与同步策略由网络管理员统一托管。', 'wp-multisite-dashboard' ), (string) $brand['brand_name'] ) ) . '</p>';

		if ( array() !== $policies ) {
			$html .= '<p class="wpmud-micro-label">' . esc_html__( '当前生效的网络托管策略', 'wp-multisite-dashboard' ) . '</p><ul class="wpmud-brief-list">';
			foreach ( $policies as $item ) {
				$line  = $item['label'];
				$extra = '' !== $item['detail'] ? '：' . $item['detail'] : '';
				$html .= '<li>' . esc_html( $line . $extra ) . '</li>';
			}
			$html .= '</ul>';
		} else {
			$html .= '<p class="wpmud-calm-empty">' . esc_html__( '当前站点暂未附加额外的网络锁定策略。', 'wp-multisite-dashboard' ) . '</p>';
		}
		return $html . '</div></div>';
	}

	/**
	 * Normalizes heterogeneous policy entries returned by sibling plugin filters.
	 *
	 * @param array<int, mixed> $raw Raw policy list.
	 * @return array<int, array{label: string, detail: string, source: string}>
	 */
	private static function normalize_policies( array $raw ): array {
		$out = array();
		foreach ( $raw as $entry ) {
			if ( is_string( $entry ) && '' !== trim( $entry ) ) {
				$out[] = array( 'label' => trim( $entry ), 'detail' => '', 'source' => '' );
			} elseif ( is_array( $entry ) ) {
				$lbl = trim( (string) ( $entry['label'] ?? $entry['title'] ?? '' ) );
				if ( '' !== $lbl ) {
					$out[] = array(
						'label'  => $lbl,
						'detail' => trim( (string) ( $entry['detail'] ?? $entry['description'] ?? '' ) ),
						'source' => trim( (string) ( $entry['source'] ?? '' ) ),
					);
				}
			}
		}
		return $out;
	}
}
