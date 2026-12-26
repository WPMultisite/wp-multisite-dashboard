<?php
/**
 * Workspace Quick Links visual editor card & POST extractor for `tab=workspace`.
 *
 * Extracted from SettingsTabs to keep every PHP file comfortably under 400 lines.
 *
 * @package WPMU_Dashboard\Admin
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Admin;

use WPMU_Dashboard\Core\Options;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Renders and extracts the repeatable `quick_links` editor rows in the Workspace tab.
 */
final class WorkspaceQuickLinksSection {

	/**
	 * Supported safe icon keys matching GutenbergIcons::PATHS.
	 *
	 * @return array<string, string>
	 */
	public static function icon_options(): array {
		return array(
			'link'      => __( '链接', 'wp-multisite-dashboard' ),
			'globe'     => __( '站点', 'wp-multisite-dashboard' ),
			'pages'     => __( '文档', 'wp-multisite-dashboard' ),
			'cog'       => __( '设置', 'wp-multisite-dashboard' ),
			'shield'    => __( '安全', 'wp-multisite-dashboard' ),
			'chart_bar' => __( '报表', 'wp-multisite-dashboard' ),
			'cloud'     => __( '服务', 'wp-multisite-dashboard' ),
			'comment'   => __( '工单', 'wp-multisite-dashboard' ),
		);
	}

	/**
	 * Renders the `自定义快捷入口` card inside the Workspace tab form.
	 *
	 * @param array<int, array<string, mixed>> $links Existing saved quick_links.
	 * @return void
	 */
	public static function render_card( array $links ): void {
		if ( class_exists( '\\Wenpai_Admin_UI', false ) ) {
			\Wenpai_Admin_UI::card_open(
				array(
					'title' => __( '自定义快捷入口', 'wp-multisite-dashboard' ),
					'sub'   => __( '维护显示在网络仪表盘「自定义快捷入口」挂件中的常用链接，支持 HTTPS 外部地址或 /wp-admin/ 内部路径。', 'wp-multisite-dashboard' ),
					'tile'  => false,
					'attrs' => array( 'id' => 'wpmud-quick-links-card' ),
				)
			);
		}
		echo '<input type="hidden" name="wpmud_quick_links_present" value="1" />';
		echo '<div class="wpmud-ql-wrap" data-wpmud-ql-editor="1">';
		echo '<div class="wpmud-ql-list" data-wpmud-ql-list="1">';
		$idx = 0;
		foreach ( $links as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			self::render_row( (string) $idx, $item );
			++$idx;
		}
		echo '</div>';
		echo '<p class="meta wpmud-ql-hint" data-wpmud-ql-empty="1"' . ( $idx > 0 ? ' hidden' : '' ) . '>' . esc_html__( '暂未添加快捷入口链接，点击下方按钮新增。', 'wp-multisite-dashboard' ) . '</p>';
		echo '<div class="wpmud-ql-toolbar"><button type="button" class="btn btn-secondary btn-sm" data-wpmud-ql-add="1">' . esc_html__( '添加快捷链接', 'wp-multisite-dashboard' ) . '</button></div>';
		echo '<template id="wpmud-ql-row-tpl">';
		self::render_row( '__IDX__', array() );
		echo '</template>';
		echo '</div>';
		SettingsTabs::primary_save_foot();
		if ( class_exists( '\\Wenpai_Admin_UI', false ) ) {
			\Wenpai_Admin_UI::card_close();
		}
	}

	/**
	 * Renders a single repeatable quick-link row.
	 *
	 * @param string               $index Numeric index or `__IDX__` template placeholder.
	 * @param array<string, mixed> $item  Link item data.
	 * @return void
	 */
	private static function render_row( string $index, array $item ): void {
		$title   = (string) ( $item['title'] ?? '' );
		$url     = (string) ( $item['url'] ?? '' );
		$icon    = (string) ( $item['icon'] ?? 'link' );
		$group   = (string) ( $item['group'] ?? '' );
		$new_tab = ! empty( $item['new_tab'] );
		$icons   = self::icon_options();
		if ( ! isset( $icons[ $icon ] ) ) {
			$icon = 'link';
		}

		echo '<div class="wpmud-ql-row" data-wpmud-ql-row="1">';
		echo '<input type="text" class="wpmud-ql-input-title" name="quick_links[' . esc_attr( $index ) . '][title]" value="' . esc_attr( $title ) . '" placeholder="' . esc_attr__( '链接标题', 'wp-multisite-dashboard' ) . '" aria-label="' . esc_attr__( '链接标题', 'wp-multisite-dashboard' ) . '" />';
		echo '<input type="text" class="wpmud-ql-input-url" name="quick_links[' . esc_attr( $index ) . '][url]" value="' . esc_attr( $url ) . '" placeholder="' . esc_attr__( 'https://... 或 /wp-admin/network/sites.php', 'wp-multisite-dashboard' ) . '" aria-label="' . esc_attr__( '链接地址', 'wp-multisite-dashboard' ) . '" />';
		echo '<select class="wpmud-ql-select-icon" name="quick_links[' . esc_attr( $index ) . '][icon]" aria-label="' . esc_attr__( '图标', 'wp-multisite-dashboard' ) . '">';
		foreach ( $icons as $ik => $il ) {
			echo '<option value="' . esc_attr( $ik ) . '"' . ( $ik === $icon ? ' selected' : '' ) . '>' . esc_html( $il ) . '</option>';
		}
		echo '</select>';
		echo '<input type="text" class="wpmud-ql-input-group" name="quick_links[' . esc_attr( $index ) . '][group]" value="' . esc_attr( $group ) . '" placeholder="' . esc_attr__( '分组（选填）', 'wp-multisite-dashboard' ) . '" aria-label="' . esc_attr__( '分组', 'wp-multisite-dashboard' ) . '" />';
		echo '<label class="chk wpmud-ql-newtab"><input type="checkbox" name="quick_links[' . esc_attr( $index ) . '][new_tab]" value="1"' . ( $new_tab ? ' checked' : '' ) . ' /><span>' . esc_html__( '新窗口', 'wp-multisite-dashboard' ) . '</span></label>';
		echo '<span class="wpmud-ql-row-acts">';
		echo '<button type="button" class="btn btn-ghost btn-sm" data-wpmud-ql-move="up" aria-label="' . esc_attr__( '上移', 'wp-multisite-dashboard' ) . '">↑</button>';
		echo '<button type="button" class="btn btn-ghost btn-sm" data-wpmud-ql-move="down" aria-label="' . esc_attr__( '下移', 'wp-multisite-dashboard' ) . '">↓</button>';
		echo '<button type="button" class="btn btn-ghost btn-sm" data-wpmud-ql-remove="1">' . esc_html__( '删除', 'wp-multisite-dashboard' ) . '</button>';
		echo '</span></div>';
	}

	/**
	 * Extracts sanitized `quick_links` array from Workspace POST data.
	 *
	 * @param array<string, mixed> $post Raw POST array.
	 * @return array<int, array{title: string, url: string, icon: string, group: string, new_tab: bool}>
	 */
	public static function extract_from_post( array $post ): array {
		$raw = isset( $post['quick_links'] ) && is_array( $post['quick_links'] ) ? $post['quick_links'] : array();
		$out = array();
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$out[] = array(
				'title'   => isset( $row['title'] ) && is_scalar( $row['title'] ) ? (string) wp_unslash( (string) $row['title'] ) : '',
				'url'     => isset( $row['url'] ) && is_scalar( $row['url'] ) ? (string) wp_unslash( (string) $row['url'] ) : '',
				'icon'    => isset( $row['icon'] ) && is_scalar( $row['icon'] ) ? (string) wp_unslash( (string) $row['icon'] ) : 'link',
				'group'   => isset( $row['group'] ) && is_scalar( $row['group'] ) ? (string) wp_unslash( (string) $row['group'] ) : '',
				'new_tab' => ! empty( $row['new_tab'] ),
			);
		}
		return Options::sanitize_quick_links( $out );
	}
}
