<?php
/**
 * Dual-edition brand & terminology resolver for the 6-plugin multisite suite.
 *
 * Precedence:
 *   1. Custom enterprise white-label (via WPCY.COM)
 *   2. Weixiaoduo commercial edition (when connected to Weixiaoduo.com): 薇晓朵站群 / 站群 / 店群
 *   3. Open-source default edition: 文派多站点 / 多站点 / 多店铺
 *
 * @package WPMU_Dashboard\Ecosystem
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Ecosystem;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Single source of truth broadcasting suite-wide brand names & terms via hooks.
 */
final class BrandTerminology {

	private AccountGate $gate;

	public function __construct( AccountGate $gate ) {
		$this->gate = $gate;
	}

	/**
	 * Registers low-priority display & context hooks so WPCY custom white-label still wins at priority >=10.
	 */
	public function register_hooks(): void {
		if ( ! function_exists( 'add_filter' ) ) {
			return;
		}
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite brand hooks.
		add_filter( 'wenpai_plugin_display', array( $this, 'filter_plugin_display' ), 5, 2 );
		add_filter( 'wpmultisite_brand_context', array( $this, 'filter_brand_context' ), 10, 1 );
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	}

	/**
	 * Determines whether the network is running a verified Weixiaoduo commercial edition.
	 */
	public function is_commercial_edition(): bool {
		$status  = $this->gate->get_wxd_account_status();
		$allowed = $this->gate->get_allowed_commercial_editions();
		$active  = ! empty( $status['connected'] ) && array() !== $allowed;
		if ( function_exists( 'apply_filters' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite edition hook.
			return (bool) apply_filters( 'wpmultisite_is_commercial_edition', $active, $status );
		}
		return $active;
	}

	/**
	 * Returns complete brand & terminology map for all 6 suite plugins.
	 *
	 * @return array<string, mixed>
	 */
	public function get_context(): array {
		$commercial = $this->is_commercial_edition();
		if ( $commercial ) {
			return array(
				'edition'       => 'weixiaoduo_commercial',
				'commercial'    => true,
				'brand_name'    => __( '薇晓朵站群', 'wp-multisite-dashboard' ), // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
				'suite_term'    => __( '站群', 'wp-multisite-dashboard' ), // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
				'commerce_term' => __( '店群', 'wp-multisite-dashboard' ),
				'plugin_names'  => array(
					'wp-multisite-dashboard' => __( '薇晓朵站群', 'wp-multisite-dashboard' ), // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
					'wpmultisite-core'       => __( '薇晓朵站群核心', 'wp-multisite-dashboard' ), // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
					'wp-domain-mapping'      => __( '薇晓朵站群域名', 'wp-multisite-dashboard' ), // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
					'wpmultisite-provision'  => __( '薇晓朵站群蓝图', 'wp-multisite-dashboard' ), // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
					'wpmultisite-sync'       => __( '薇晓朵站群同步', 'wp-multisite-dashboard' ), // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
					'wpmultisite-commerce'   => __( '薇晓朵店群', 'wp-multisite-dashboard' ),
					'wpmultisite-directory'  => __( '薇晓朵站群目录', 'wp-multisite-dashboard' ), // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology
				),
				'menu_labels'   => array(
					'wpmultisite-core'      => __( '核心', 'wp-multisite-dashboard' ),
					'domain-mapping'        => __( '域名', 'wp-multisite-dashboard' ),
					'wp-domain-mapping'     => __( '域名', 'wp-multisite-dashboard' ),
					'wpmultisite-provision' => __( '蓝图', 'wp-multisite-dashboard' ),
					'wpmultisite-sync'      => __( '同步', 'wp-multisite-dashboard' ),
					'wpmultisite-commerce'  => __( '店群', 'wp-multisite-dashboard' ),
					'wpmultisite-directory' => __( '目录', 'wp-multisite-dashboard' ),
				),
			);
		}

		return array(
			'edition'       => 'open_source',
			'commercial'    => false,
			'brand_name'    => __( '文派多站点', 'wp-multisite-dashboard' ),
			'suite_term'    => __( '多站点', 'wp-multisite-dashboard' ),
			'commerce_term' => __( '多店铺', 'wp-multisite-dashboard' ),
			'plugin_names'  => array(
				'wp-multisite-dashboard' => __( '文派多站点', 'wp-multisite-dashboard' ),
				'wpmultisite-core'       => __( '文派多站点核心', 'wp-multisite-dashboard' ),
				'wp-domain-mapping'      => __( '文派多站点域名绑定', 'wp-multisite-dashboard' ),
				'wpmultisite-provision'  => __( '文派多站点蓝图', 'wp-multisite-dashboard' ),
				'wpmultisite-sync'       => __( '文派多站点同步', 'wp-multisite-dashboard' ),
				'wpmultisite-commerce'   => __( '文派多站点电商', 'wp-multisite-dashboard' ),
				'wpmultisite-directory'  => __( '文派多站点目录', 'wp-multisite-dashboard' ),
			),
			'menu_labels'   => array(
				'wpmultisite-core'      => __( '核心', 'wp-multisite-dashboard' ),
				'domain-mapping'        => __( '域名', 'wp-multisite-dashboard' ),
				'wp-domain-mapping'     => __( '域名', 'wp-multisite-dashboard' ),
				'wpmultisite-provision' => __( '蓝图', 'wp-multisite-dashboard' ),
				'wpmultisite-sync'      => __( '同步', 'wp-multisite-dashboard' ),
				'wpmultisite-commerce'  => __( '电商', 'wp-multisite-dashboard' ),
				'wpmultisite-directory' => __( '目录', 'wp-multisite-dashboard' ),
			),
		);
	}

	/**
	 * Adapts suite-plugin `wenpai_plugin_display` defaults when commercial edition is active.
	 *
	 * @param mixed  $display Existing display config.
	 * @param string $slug    Target plugin slug.
	 * @return array<string, mixed>
	 */
	public function filter_plugin_display( $display, string $slug = '' ): array {
		$out = is_array( $display ) ? $display : array();
		if ( ! $this->is_commercial_edition() || '' === $slug ) {
			return $out;
		}
		if ( ! empty( $out['whitelabel'] ) ) {
			return $out;
		}
		$ctx   = $this->get_context();
		$names = $ctx['plugin_names'] ?? array();
		if ( isset( $names[ $slug ] ) && is_string( $names[ $slug ] ) ) {
			$out['name']    = $names[ $slug ];
			$out['brand']   = $names[ $slug ];
			$out['edition'] = 'weixiaoduo_commercial';
		}
		return $out;
	}

	/**
	 * Exposes full brand context to sibling plugins & widgets via `wpmultisite_brand_context`.
	 *
	 * @param mixed $context Existing context array.
	 * @return array<string, mixed>
	 */
	public function filter_brand_context( $context = array() ): array {
		$base = is_array( $context ) ? $context : array();
		return array_merge( $base, $this->get_context() );
	}

	/**
	 * Adapts open-source multisite prose to commercial Weixiaoduo terminology when enabled.
	 */
	public static function adapt_copy( string $text, bool $commercial ): string {
		if ( ! $commercial || '' === $text ) {
			return $text;
		}
		return strtr(
			$text,
			array(
				'文派多站点电商'   => '薇晓朵店群',
				'文派多站点目录'   => '薇晓朵站群目录', // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology
				'文派多站点域名绑定' => '薇晓朵站群域名', // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
				'文派多站点'       => '薇晓朵站群', // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
				'多站点电商'       => '店群',
				'多店铺'           => '店群',
				'多站点'           => '站群', // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
			)
		);
	}

	/**
	 * Resolves commercial menu label for an absorbed hub submenu slug, or empty string if unchanged.
	 */
	public static function commercial_menu_label( string $slug ): string {
		if ( ! function_exists( 'apply_filters' ) ) {
			return '';
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite brand hook.
		$ctx = apply_filters( 'wpmultisite_brand_context', array() );
		if ( ! is_array( $ctx ) || empty( $ctx['commercial'] ) ) {
			return '';
		}
		$labels = isset( $ctx['menu_labels'] ) && is_array( $ctx['menu_labels'] ) ? $ctx['menu_labels'] : array();
		return isset( $labels[ $slug ] ) && is_string( $labels[ $slug ] ) ? $labels[ $slug ] : '';
	}

	/**
	 * Resolves topbar shell brand mark HTML without leaking WenPai SVG under white-label.
	 *
	 * @param array<string, mixed> $brand Resolved brand identity from AccountGate::get_brand_identity().
	 * @return string Safe HTML markup for `Wenpai_Admin_Shell::open( 'mark_html' )`.
	 */
	public static function resolve_shell_mark_html( array $brand ): string {
		$is_wl = ! empty( $brand['whitelabel_active'] ) || ! empty( $brand['hide_vendor_links'] );
		if ( ! $is_wl ) {
			return \WPMU_Dashboard\Icons\GutenbergIcons::brand_mark_svg( 18 );
		}
		$logo_url = isset( $brand['logo_url'] ) && is_string( $brand['logo_url'] ) ? trim( $brand['logo_url'] ) : '';
		if ( '' !== $logo_url && 1 === preg_match( '#^https?://#i', $logo_url ) ) {
			$safe = function_exists( 'esc_url' ) ? esc_url( $logo_url ) : htmlspecialchars( $logo_url, ENT_QUOTES, 'UTF-8' );
			if ( '' !== $safe ) {
				$alt = isset( $brand['brand_name'] ) && is_string( $brand['brand_name'] ) ? $brand['brand_name'] : '';
				return '<img class="wpmud-wl-brand-logo" src="' . $safe . '" alt="' . esc_attr( $alt ) . '" width="22" height="22" data-wenpai-art="1" />';
			}
		}
		$seed    = isset( $brand['brand_name'] ) && is_string( $brand['brand_name'] ) ? trim( $brand['brand_name'] ) : '';
		$initial = '' !== $seed ? ( function_exists( 'mb_substr' ) ? (string) mb_substr( $seed, 0, 1, 'UTF-8' ) : substr( $seed, 0, 1 ) ) : 'M';
		$initial = function_exists( 'mb_strtoupper' ) ? (string) mb_strtoupper( $initial, 'UTF-8' ) : strtoupper( $initial );
		return '<span class="wpmud-wl-monogram" aria-hidden="true">' . esc_html( $initial ) . '</span>';
	}
}
