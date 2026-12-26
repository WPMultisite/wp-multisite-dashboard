<?php
/**
 * Top-level Network Admin hub menu collector & canonical redirect bridge.
 *
 * Promotes WP Multisite Dashboard to a top-level Network Admin menu (`文派多站点`)
 * and automatically absorbs active WPMultisite suite plugin pages into its submenus
 * while preserving original hook callbacks, capabilities, and backward-compatible URLs.
 *
 * @package WPMU_Dashboard\Admin
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Admin;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Collects active multisite suite plugins under the top-level `wpmud-settings` hub menu.
 */
final class SuiteMenuCollector {

	private const NETWORK_HUB_SCRIPT = 'admin.php';

	/**
	 * Explicit known network menu slugs belonging to the WPMultisite suite.
	 *
	 * @var array<int, string>
	 */
	private const KNOWN_SLUGS = array(
		'wpmultisite-core',
		'wp-domain-mapping',
		'domain-mapping',
		'domains',
		'wpmu-domain-mapping',
		'dm_domains_admin',
		'wpmultisite-provision',
		'wpmultisite-sync',
		'wpmultisite-commerce',
		'wpmultisite-directory',
		'wp-multisite-activator',
		'wp-multisite-cache',
		'wp-multisite-marketing',
		'wp-multisite-seo-toolkit',
		'wp-multisite-subscriptions',
		'wp-multisite-support',
		'wp-hyperdb-manager',
	);

	/**
	 * Slug prefixes matched automatically for active WPMultisite org plugins.
	 *
	 * @var array<int, string>
	 */
	private const SLUG_PREFIXES = array(
		'wpmultisite-',
		'wp-multisite-',
		'multisite-',
	);

	/**
	 * Map of absorbed plugin slug => original parent file (for canonical URL redirects).
	 *
	 * @var array<string, string>
	 */
	private static array $absorbed_origins = array();

	/**
	 * Map of absorbed plugin slug => required capability.
	 *
	 * @var array<string, string>
	 */
	private static array $absorbed_caps = array();

	/**
	 * Registers hub parent filter, late menu absorption, and legacy URL redirects.
	 */
	public static function register_hooks(): void {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}
		if ( function_exists( 'add_filter' ) ) {
			add_filter( 'wpmultisite_hub_parent_slug', array( __CLASS__, 'filter_hub_parent_slug' ), 10 );
		}
		add_action( 'network_admin_menu', array( __CLASS__, 'collect_suite_submenus' ), 999 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect_legacy_network_url' ), 1 );
		add_action( 'admin_page_access_denied', array( __CLASS__, 'maybe_redirect_legacy_network_url' ), 1 );
		add_action( 'wp_admin_page_not_found', array( __CLASS__, 'maybe_redirect_legacy_network_url' ), 1 );
	}

	/**
	 * Builds a canonical Network Admin URL for a top-level or absorbed hub page.
	 *
	 * @param string               $slug Page slug.
	 * @param array<string, mixed> $args Optional extra query arguments.
	 * @return string
	 */
	public static function network_page_url( string $slug, array $args = array() ): string {
		$query = array_merge( array( 'page' => $slug ), $args );
		if ( function_exists( 'network_admin_url' ) && function_exists( 'add_query_arg' ) ) {
			return (string) add_query_arg( $query, network_admin_url( self::NETWORK_HUB_SCRIPT ) );
		}
		return '?' . http_build_query( $query );
	}

	/**
	 * Registers the top-level Network Admin hub menu (`主控`) and its primary submenu.
	 *
	 * @param array<string, mixed> $brand    Resolved brand identity.
	 * @param callable             $callback Settings page render callback.
	 * @return string Registered hook suffix.
	 */
	public static function register_hub_menu( array $brand, callable $callback ): string {
		$label = __( '主控', 'wp-multisite-dashboard' );
		$title = ! empty( $brand['brand_name'] )
			? (string) $brand['brand_name']
			: __( '文派多站点', 'wp-multisite-dashboard' );

		$hook = '';
		if ( class_exists( '\\Wenpai_Admin_Menu', false ) ) {
			$hook = (string) \Wenpai_Admin_Menu::register(
				array(
					'slug'       => SettingsPage::PAGE_SLUG,
					'label'      => $label,
					'title'      => $title,
					'capability' => 'manage_network_options',
					'render'     => $callback,
					'top_level'  => true,
					'network'    => true,
					'icon'       => ! empty( $brand['whitelabel_active'] ) || ! empty( $brand['hide_vendor_links'] )
						? 'dashicons-networking'
						: \WPMU_Dashboard\Icons\GutenbergIcons::brand_mark_data_uri(),
					'position'   => 3,
					'submenus'   => array(
						array(
							'slug'       => SettingsPage::PAGE_SLUG,
							'label'      => __( '仪表盘设置', 'wp-multisite-dashboard' ),
							'title'      => $title,
							'capability' => 'manage_network_options',
							'render'     => $callback,
						),
					),
				)
			);
			return $hook;
		}
		if ( function_exists( 'add_submenu_page' ) ) {
			return (string) add_submenu_page(
				'settings.php',
				$title,
				$label,
				'manage_network_options',
				SettingsPage::PAGE_SLUG,
				$callback
			);
		}
		return $hook;
	}

	/**
	 * Exposes the top-level hub slug to cooperating WPMultisite plugins.
	 */
	public static function filter_hub_parent_slug(): string {
		return SettingsPage::PAGE_SLUG;
	}

	/**
	 * Returns whether a network admin menu slug belongs to an absorbable WPMultisite suite plugin.
	 *
	 * @param string $slug Candidate menu slug.
	 * @return bool
	 */
	public static function matches_suite_slug( string $slug ): bool {
		$clean = strtolower( trim( $slug ) );
		if ( '' === $clean || SettingsPage::PAGE_SLUG === $clean || false !== strpos( $clean, '.php' ) ) {
			return false;
		}
		$allowed = self::KNOWN_SLUGS;
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpmu_dashboard_absorbed_menu_slugs', $allowed );
			if ( is_array( $filtered ) ) {
				$allowed = $filtered;
			}
		}
		if ( in_array( $clean, $allowed, true ) ) {
			return true;
		}
		foreach ( self::SLUG_PREFIXES as $prefix ) {
			if ( 0 === strpos( $clean, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Moves active WPMultisite suite plugin menus into submenus of `wpmud-settings`.
	 */
	public static function collect_suite_submenus(): void {
		global $menu, $submenu, $_parent_pages, $_registered_pages;

		$hub = SettingsPage::PAGE_SLUG;
		if ( ! is_array( $submenu ) || ! isset( $submenu[ $hub ] ) ) {
			return;
		}

		$existing = array();
		foreach ( (array) $submenu[ $hub ] as $item ) {
			if ( isset( $item[2] ) ) {
				$existing[ (string) $item[2] ] = true;
			}
		}

		// 1. Absorb suite submenus registered under core network parents (`settings.php`, `sites.php`, `plugins.php`).
		foreach ( array( 'settings.php', 'sites.php', 'plugins.php' ) as $parent ) {
			if ( empty( $submenu[ $parent ] ) || ! is_array( $submenu[ $parent ] ) ) {
				continue;
			}
			foreach ( $submenu[ $parent ] as $idx => $item ) {
				$slug = isset( $item[2] ) ? (string) $item[2] : '';
				if ( ! self::matches_suite_slug( $slug ) ) {
					continue;
				}
				unset( $submenu[ $parent ][ $idx ] );
				if ( ! isset( $existing[ $slug ] ) ) {
					$menu_lbl          = self::canonical_submenu_label( $slug, (string) ( $item[0] ?? $slug ) );
					$submenu[ $hub ][] = array( $menu_lbl, (string) ( $item[1] ?? 'manage_network_options' ), $slug, $menu_lbl );
					$existing[ $slug ] = true;
				}
				self::rebind_page_hooks( $slug, $parent, $hub );
				if ( is_array( $_parent_pages ) ) {
					$_parent_pages[ $slug ] = $hub;
				}
				self::$absorbed_origins[ $slug ] = $parent;
				self::$absorbed_caps[ $slug ]    = (string) ( $item[1] ?? 'manage_network_options' );
			}
		}

		// 2. Absorb top-level suite plugin menus into `wpmud-settings` submenus.
		if ( is_array( $menu ) ) {
			foreach ( $menu as $pos => $item ) {
				$slug = isset( $item[2] ) ? (string) $item[2] : '';
				if ( ! self::matches_suite_slug( $slug ) ) {
					continue;
				}
				unset( $menu[ $pos ] );
				if ( ! isset( $existing[ $slug ] ) ) {
					$menu_lbl          = self::canonical_submenu_label( $slug, (string) ( $item[0] ?? $slug ) );
					$submenu[ $hub ][] = array( $menu_lbl, (string) ( $item[1] ?? 'manage_network_options' ), $slug, $menu_lbl );
					$existing[ $slug ] = true;
				}
				self::rebind_page_hooks( $slug, '', $hub );
				if ( is_array( $_parent_pages ) ) {
					$_parent_pages[ $slug ] = $hub;
				}
				// Preserve distinct nested child submenus under the hub instead of dropping them.
				if ( isset( $submenu[ $slug ] ) && is_array( $submenu[ $slug ] ) ) {
					foreach ( $submenu[ $slug ] as $child ) {
						$child_slug = isset( $child[2] ) ? (string) $child[2] : '';
						if ( '' === $child_slug || $child_slug === $slug || isset( $existing[ $child_slug ] ) ) {
							continue;
						}
						$submenu[ $hub ][]               = $child;
						$existing[ $child_slug ]         = true;
						self::rebind_page_hooks( $child_slug, $slug, $hub );
						if ( is_array( $_parent_pages ) ) {
							$_parent_pages[ $child_slug ] = $hub;
						}
						self::$absorbed_origins[ $child_slug ] = self::NETWORK_HUB_SCRIPT;
						self::$absorbed_caps[ $child_slug ]    = (string) ( $child[1] ?? 'manage_network_options' );
					}
					unset( $submenu[ $slug ] );
				}
				self::$absorbed_origins[ $slug ] = self::NETWORK_HUB_SCRIPT;
				self::$absorbed_caps[ $slug ]    = (string) ( $item[1] ?? 'manage_network_options' );
			}
		}
		self::normalize_hub_submenus( $submenu[ $hub ] );
	}

	/**
	 * Redirects legacy settings submenu URLs for hub or absorbed suite pages to the canonical top-level hub URL.
	 */
	public static function maybe_redirect_legacy_network_url(): void {
		if ( ! function_exists( 'is_network_admin' ) || ! is_network_admin() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only canonical URL redirect.
		$page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : '';
		if ( '' === $page ) {
			return;
		}
		$script = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';
		if ( '' === $script && isset( $_SERVER['SCRIPT_NAME'] ) ) {
			$script = basename( sanitize_text_field( (string) wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) );
		}
		$is_own_legacy      = SettingsPage::PAGE_SLUG === $page && 'settings.php' === $script;
		$is_absorbed_legacy = isset( self::$absorbed_origins[ $page ] ) && $script === self::$absorbed_origins[ $page ] && self::NETWORK_HUB_SCRIPT !== $script;
		if ( ! $is_own_legacy && ! $is_absorbed_legacy ) {
			return;
		}
		$req_cap = self::$absorbed_caps[ $page ] ?? 'manage_network_options';
		if ( function_exists( 'current_user_can' ) && ! current_user_can( $req_cap ) ) {
			return;
		}

		$extra = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Preserving safe navigation params across 302.
		foreach ( $_GET as $k => $v ) {
			$ck = sanitize_key( (string) $k );
			if ( '' === $ck || 'page' === $ck || ! is_scalar( $v ) ) {
				continue;
			}
			$extra[ $ck ] = sanitize_text_field( (string) wp_unslash( (string) $v ) );
		}
		if ( function_exists( 'wp_safe_redirect' ) ) {
			wp_safe_redirect( self::network_page_url( $page, $extra ) );
			exit;
		}
	}

	/**
	 * Bridges WordPress render & load hooks from an absorbed page's old parent to the new hub parent.
	 *
	 * @param string $slug       Absorbed page slug.
	 * @param string $old_parent Previous parent file (empty string for former top-level page).
	 * @param string $new_parent New top-level hub slug.
	 */
	private static function rebind_page_hooks( string $slug, string $old_parent, string $new_parent ): void {
		global $_registered_pages;

		if ( ! function_exists( 'get_plugin_page_hookname' ) || ! function_exists( 'add_action' ) ) {
			return;
		}
		$old_hook = (string) get_plugin_page_hookname( $slug, $old_parent );
		$new_hook = (string) get_plugin_page_hookname( $slug, $new_parent );
		if ( '' === $new_hook ) {
			return;
		}
		if ( is_array( $_registered_pages ) ) {
			$_registered_pages[ $new_hook ] = true;
		}
		if ( '' !== $old_hook && $old_hook !== $new_hook ) {
			add_action(
				$new_hook,
				static function () use ( $old_hook ): void {
					do_action( $old_hook );
				}
			);
			add_action(
				'load-' . $new_hook,
				static function () use ( $old_hook ): void {
					do_action( 'load-' . $old_hook );
				}
			);
			add_action(
				'admin_enqueue_scripts',
				static function ( $hook_suffix ) use ( $new_hook, $old_hook ): void {
					if ( $hook_suffix === $new_hook ) {
						do_action( 'admin_enqueue_scripts', $old_hook );
					}
				},
				10,
				1
			);
		}
	}

	/** Resolves canonical 2-4 char submenu label per plugin-names.json and strips redundant prefixes. */
	public static function canonical_submenu_label( string $slug, string $raw_label = '' ): string {
		$comm = \WPMU_Dashboard\Ecosystem\BrandTerminology::commercial_menu_label( $slug );
		if ( '' !== $comm ) { return $comm; }
		$map = array( SettingsPage::PAGE_SLUG => __( '仪表盘设置', 'wp-multisite-dashboard' ), 'wpmultisite-core' => __( '核心', 'wp-multisite-dashboard' ), 'domain-mapping' => __( '域名', 'wp-multisite-dashboard' ), 'wp-domain-mapping' => __( '域名', 'wp-multisite-dashboard' ), 'domains' => __( '域名', 'wp-multisite-dashboard' ), 'wpmu-domain-mapping' => __( '域名', 'wp-multisite-dashboard' ), 'dm_domains_admin' => __( '域名', 'wp-multisite-dashboard' ), 'wpmultisite-provision' => __( '蓝图', 'wp-multisite-dashboard' ), 'wpmultisite-sync' => __( '同步', 'wp-multisite-dashboard' ), 'wpmultisite-commerce' => __( '电商', 'wp-multisite-dashboard' ), 'wpmultisite-directory' => __( '目录', 'wp-multisite-dashboard' ) );
		if ( isset( $map[ $slug ] ) ) { return $map[ $slug ]; }
		$clean = trim( (string) preg_replace( '/^(?:文派多站点|多站点|薇晓朵站群|站群)/u', '', trim( $raw_label ) ) ); // wenpai-lint-disable-line copy-hard-bans -- prefix stripping regex, not UI copy
		return '' !== $clean ? $clean : ( '' !== trim( $raw_label ) ? trim( $raw_label ) : $slug );
	}

	private static function normalize_hub_submenus( array &$items ): void {
		$order   = array( SettingsPage::PAGE_SLUG => 10, 'wpmultisite-core' => 20, 'domain-mapping' => 30, 'wp-domain-mapping' => 30, 'domains' => 30, 'wpmu-domain-mapping' => 30, 'dm_domains_admin' => 30, 'wpmultisite-provision' => 40, 'wpmultisite-sync' => 50, 'wpmultisite-commerce' => 60, 'wpmultisite-directory' => 70 );
		$indexed = array();
		$seq     = 0;
		foreach ( $items as $item ) {
			$slug = isset( $item[2] ) ? (string) $item[2] : '';
			if ( '' !== $slug ) { $item[0] = self::canonical_submenu_label( $slug, (string) ( $item[0] ?? '' ) ); if ( isset( $item[3] ) && '' !== (string) $item[3] ) { $item[3] = $item[0]; } }
			$indexed[] = array( 'w' => $order[ $slug ] ?? ( 100 + $seq ), 'seq' => $seq++, 'item' => $item );
		}
		usort( $indexed, static fn( array $a, array $b ): int => $a['w'] !== $b['w'] ? $a['w'] <=> $b['w'] : $a['seq'] <=> $b['seq'] );
		$items = array_column( $indexed, 'item' );
	}
}
