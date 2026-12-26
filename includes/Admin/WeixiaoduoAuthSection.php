<?php
/**
 * Weixiaoduo commercial edition authorization row (Connect-Latch PKCE v3) and choice cards.
 *
 * Mirrors `wei-alipay` / `wei-wechat` Connect-Latch flow: renders a calm single row when
 * disconnected and launches verified PKCE S256 authorization on `account.weixiaoduo.com`
 * (zero unverified local password forms), directly revealing the 3 native `.choice-cards`
 * editions once connected or inherited.
 *
 * @package WPMU_Dashboard\Admin
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Admin;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Renders the Weixiaoduo Connect-Latch authorization section inside the Widgets tab.
 */
final class WeixiaoduoAuthSection {

	public const NONCE_ACTION = 'wpmud_wxd_account';

	/**
	 * Renders the Weixiaoduo butterfly row, inline Connect-Latch panel, and (when connected) 3 choice cards.
	 *
	 * @param array<string, array<string, mixed>> $presets     All registered presets.
	 * @param string                              $active_id   Currently active preset ID.
	 * @param array<string, mixed>                $account     Resolved Weixiaoduo account status.
	 * @param array<string, mixed>                $suite_match Detected WPMultisite suite edition match.
	 */
	public static function render_row_and_cards( array $presets, string $active_id, array $account, array $suite_match, bool $hide_wl = false ): void {
		if ( $hide_wl ) {
			return;
		}
		$connected     = ! empty( $account['connected'] );
		$workspace_url = isset( $account['workspace_url'] ) && is_string( $account['workspace_url'] ) ? trim( $account['workspace_url'] ) : '';
		$wxd_logo      = defined( 'WP_MSD_PLUGIN_URL' )
			? '<img class="wpmud-wxd-wordmark" src="' . esc_url( WP_MSD_PLUGIN_URL . 'assets/images/weixiaoduo-logo.svg' ) . '" alt="' . esc_attr__( '薇晓朵', 'wp-multisite-dashboard' ) . '" />'
			: '';
		$wxd_tip       = __( '包含企业站群版、电商与零售版与多城市分站版。通过薇晓朵账户中心完成安全授权连接后解锁商业预设；也可直接进入工作空间管理多站点。', 'wp-multisite-dashboard' ); // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)

		$wxd_ctl = '<button type="button" class="btn ' . ( $connected ? 'btn-ghost' : 'btn-secondary' ) . ' btn-sm" data-wpmud-toggle-panel="wpmud-wxd-panel" aria-controls="wpmud-wxd-panel" aria-expanded="false">'
			. esc_html( $connected ? __( '管理授权', 'wp-multisite-dashboard' ) : __( '连接授权', 'wp-multisite-dashboard' ) )
			. '</button>';
		if ( '' !== $workspace_url ) {
			$ws_cls   = $connected ? 'btn btn-secondary btn-sm' : 'btn btn-ghost btn-sm';
			$ws_label = $connected ? __( '站群管理', 'wp-multisite-dashboard' ) : __( '工作空间', 'wp-multisite-dashboard' ); // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
			$wxd_ctl .= self::external_link_html( $workspace_url, $ws_label, $ws_cls );
		}

		if ( class_exists( '\\Wenpai_Admin_UI', false ) ) {
			$row_args = array(
				'logo_html'    => $wxd_logo,
				'title'        => __( '薇晓朵站群版本', 'wp-multisite-dashboard' ), // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
				'tip'          => $wxd_tip,
				'control_html' => $wxd_ctl,
			);
			if ( $connected ) {
				$row_args['pill'] = array(
					'text'  => (string) ( $account['source_label'] ?? __( '已连接', 'wp-multisite-dashboard' ) ),
					'state' => 'ok',
				);
			}
			\Wenpai_Admin_UI::row( $row_args );
		}

		echo '<div id="wpmud-wxd-panel" class="wpmud-wxd-panel" hidden>';
		if ( $connected && empty( $account['can_disconnect'] ) ) {
			echo '<p class="meta">' . esc_html( sprintf( __( '当前授权账号：%1$s（%2$s）。如需更换或解绑，请在对应插件的授权页管理。', 'wp-multisite-dashboard' ), (string) $account['account_label'], (string) $account['source_label'] ) ) . '</p>';
		} elseif ( $connected ) {
			echo '<p class="meta">' . esc_html( sprintf( __( '当前已通过薇晓朵账户中心连接：%s。断开连接不会影响已保存的开源挂件布局。', 'wp-multisite-dashboard' ), (string) $account['account_label'] ) ) . '</p>';
			$disc_confirm = class_exists( '\\Wenpai_Admin_UI', false ) && method_exists( '\\Wenpai_Admin_UI', 'confirm_attrs' )
				? \Wenpai_Admin_UI::confirm_attrs( __( '断开后将停用薇晓朵站群预设并保留开源挂件布局，确认断开？', 'wp-multisite-dashboard' ), array( 'title' => __( '确认断开连接', 'wp-multisite-dashboard' ), 'danger' => true, 'ok_label' => __( '确认断开', 'wp-multisite-dashboard' ) ) ) // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
				: '';
			echo '<div class="wpmud-wxd-panel__foot"><button type="submit" form="wpmud-wxd-disconnect-form" class="btn btn-ghost btn-sm"' . $disc_confirm . '>' . esc_html__( '断开连接', 'wp-multisite-dashboard' ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo self::external_link_html( (string) $account['connect_url'], __( '管理账户', 'wp-multisite-dashboard' ), 'btn btn-ghost btn-sm' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo '<p class="meta">' . esc_html__( '点击下方按钮将跳转至 account.weixiaoduo.com 完成安全授权确认，无需在后台手动输入密码或明文密钥。', 'wp-multisite-dashboard' ) . '</p>';
			echo '<div class="wpmud-wxd-panel__foot"><button type="submit" form="wpmud-wxd-connect-form" class="btn btn-primary btn-sm">' . esc_html__( '连接授权', 'wp-multisite-dashboard' ) . '</button>';
			echo self::external_link_html( (string) $account['connect_url'], __( '查看账户中心', 'wp-multisite-dashboard' ), 'btn btn-ghost btn-sm' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div>';

		if ( $connected ) {
			echo '<div class="wpmud-choice-wrap wpmud-choice-wrap--sub"><div class="choice-cards">';
			foreach ( $presets as $preset ) {
				if ( 'weixiaoduo' === (string) $preset['tier'] ) {
					$matched = (string) $preset['id'] === (string) ( $suite_match['matched_edition'] ?? '' ) ? __( '适配已装套件', 'wp-multisite-dashboard' ) : '';
					self::render_choice_card( $preset, $preset['id'] === $active_id, $matched );
				}
			}
			echo '</div></div>';
		}
	}

	/**
	 * Renders a native kit `label.choice` radio card.
	 *
	 * @param array<string, mixed> $preset Preset metadata.
	 * @param bool                 $is_cur Whether currently selected.
	 * @param string               $hint   Optional short inline badge.
	 */
	public static function render_choice_card( array $preset, bool $is_cur, string $hint = '' ): void {
		$pid = (string) $preset['id'];
		echo '<label class="choice' . ( $is_cur ? ' is-on' : '' ) . '"><input type="radio" name="wpmud_preset_choice" value="' . esc_attr( $pid ) . '" data-wpmud-preset="' . esc_attr( $pid ) . '"' . checked( $is_cur, true, false ) . ' />';
		echo '<span><span class="t">' . esc_html( (string) $preset['name'] ) . ( '' !== $hint ? ' ' . SettingsTabs::pill_badge( $hint, 'info' ) : '' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<span class="d">' . esc_html( (string) $preset['description'] ) . '</span></span></label>';
	}

	/**
	 * Emits hidden standalone POST forms for Connect-Latch authorization outside the widget-layout form.
	 */
	public static function render_hidden_forms(): void {
		$post_url  = function_exists( 'admin_url' ) ? (string) admin_url( 'admin-post.php' ) : '';
		$wxd_nonce = function_exists( 'wp_create_nonce' ) ? (string) wp_create_nonce( self::NONCE_ACTION ) : '';
		echo '<form id="wpmud-wxd-connect-form" method="post" action="' . esc_url( $post_url ) . '" hidden><input type="hidden" name="action" value="wpmud_connect_wxd" /><input type="hidden" name="_wpnonce" value="' . esc_attr( $wxd_nonce ) . '" /></form>';
		echo '<form id="wpmud-wxd-disconnect-form" method="post" action="' . esc_url( $post_url ) . '" hidden><input type="hidden" name="action" value="wpmud_disconnect_wxd" /><input type="hidden" name="_wpnonce" value="' . esc_attr( $wxd_nonce ) . '" /></form>';
	}

	/**
	 * Renders a standard WenPai external action link/button with a clean `↗` indicator and a11y label.
	 *
	 * @param string $url       Target external URL.
	 * @param string $label     Visible Chinese action label.
	 * @param string $btn_class Kit button class list.
	 * @return string
	 */
	public static function external_link_html( string $url, string $label, string $btn_class = 'btn btn-ghost btn-sm' ): string {
		if ( class_exists( '\\Wenpai_Admin_UI', false ) && method_exists( '\\Wenpai_Admin_UI', 'external_link_html' ) ) {
			return \Wenpai_Admin_UI::external_link_html( $url, $label, array( 'class' => $btn_class ) );
		}
		return '<a class="' . esc_attr( $btn_class ) . '" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">'
			. esc_html( $label ) . '<span aria-hidden="true"> ↗</span>'
			. '<span class="screen-reader-text">' . esc_html__( '（在新标签页打开）', 'wp-multisite-dashboard' ) . '</span>'
			. '</a>';
	}
}
