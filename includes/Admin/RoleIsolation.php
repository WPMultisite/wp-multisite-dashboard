<?php
/**
 * Client role isolation, system dashboard clutter cleanup, and light `network/sites.php` enhancement.
 *
 * Super admins are never restricted by client role isolation. Native `WP_MS_Sites_List_Table`
 * is preserved intact and only lightly augmented with a Quick Site Inspector row action and
 * compact filter pills.
 *
 * @package WPMU_Dashboard\Admin
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Admin;

use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Widgets\NetworkWidgets;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Handles role-based menu simplification, clutter widget removal, and sites.php inspector hooks.
 */
final class RoleIsolation {

	/**
	 * Hooks role isolation, meta-box cleanup, and `network/sites.php` row actions.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}
		add_action( 'admin_menu', array( $this, 'apply_role_menu_isolation' ), 999 );
		add_action( 'wp_dashboard_setup', array( $this, 'remove_hidden_system_widgets' ), 99 );
		add_action( 'wp_network_dashboard_setup', array( $this, 'remove_hidden_system_widgets' ), 99 );
		add_action( 'in_admin_footer', array( $this, 'render_sites_screen_drawer' ) );

		if ( function_exists( 'add_filter' ) ) {
			add_filter( 'manage_sites_action_links', array( $this, 'add_quick_inspect_action' ), 20, 2 );
		}
	}

	/**
	 * Determines whether the given (or current) user should receive simplified client isolation.
	 *
	 * @param array<int, string>|null $roles_override Optional role list for offline testing.
	 * @return bool
	 */
	public function should_isolate_current_user( ?array $roles_override = null ): bool {
		if ( ! (bool) Options::get( 'role_isolation_enabled', false ) ) {
			return false;
		}
		if ( function_exists( 'is_super_admin' ) && is_super_admin() ) {
			return false;
		}
		if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
			return false;
		}
		$isolated = Options::get( 'isolated_roles', array() );
		if ( ! is_array( $isolated ) || array() === $isolated ) {
			return false;
		}

		$user_roles = $roles_override;
		if ( null === $user_roles ) {
			if ( ! function_exists( 'wp_get_current_user' ) ) {
				return false;
			}
			$user       = wp_get_current_user();
			$user_roles = ( is_object( $user ) && isset( $user->roles ) && is_array( $user->roles ) ) ? $user->roles : array();
		}

		foreach ( $user_roles as $role ) {
			if ( in_array( (string) $role, $isolated, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Hides technical admin menus for isolated client roles without touching super admins.
	 *
	 * @return void
	 */
	public function apply_role_menu_isolation(): void {
		if ( ! $this->should_isolate_current_user() || ! function_exists( 'remove_menu_page' ) ) {
			return;
		}
		$menus = Options::get( 'client_hidden_menus', array( 'tools.php', 'options-general.php', 'plugins.php', 'themes.php' ) );
		if ( ! is_array( $menus ) ) {
			return;
		}
		foreach ( $menus as $slug ) {
			$clean = trim( (string) $slug );
			if ( '' !== $clean ) {
				remove_menu_page( $clean );
			}
		}
	}

	/**
	 * Removes configured default WordPress clutter meta boxes cleanly.
	 *
	 * @return void
	 */
	public function remove_hidden_system_widgets(): void {
		if ( ! function_exists( 'remove_meta_box' ) ) {
			return;
		}
		$hidden = Options::get( 'hidden_system_widgets', array() );
		if ( ! is_array( $hidden ) || array() === $hidden ) {
			return;
		}
		$screen = ( function_exists( 'is_network_admin' ) && is_network_admin() ) ? 'dashboard-network' : 'dashboard';
		$map    = array(
			'dashboard_primary'         => 'side',
			'dashboard_quick_press'     => 'side',
			'dashboard_right_now'       => 'normal',
			'dashboard_activity'        => 'normal',
			'dashboard_site_health'     => 'normal',
			'network_dashboard_right_now' => 'normal',
		);
		foreach ( $hidden as $widget_id ) {
			$id = (string) $widget_id;
			if ( isset( $map[ $id ] ) ) {
				remove_meta_box( $id, $screen, $map[ $id ] );
			}
		}
	}

	/**
	 * Adds a non-invasive Quick Site Inspector trigger to each row of `network/sites.php`.
	 *
	 * @param array<string, string> $actions Existing row action links.
	 * @param int                   $blog_id Row blog ID.
	 * @return array<string, string>
	 */
	public function add_quick_inspect_action( array $actions, int $blog_id ): array {
		if ( $blog_id <= 0 ) {
			return $actions;
		}
		$actions['wpmud_inspect'] = '<button type="button" class="button-link wpmud-row-inspect" data-wpmud-inspect="' . esc_attr( (string) $blog_id ) . '">' . esc_html__( '侧栏速览', 'wp-multisite-dashboard' ) . '</button>';
		return $actions;
	}

	/**
	 * Mounts the 420px Quick Site Inspector drawer shell on `network/sites.php`.
	 *
	 * @return void
	 */
	public function render_sites_screen_drawer(): void {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! is_object( $screen ) || 'sites-network' !== (string) ( $screen->id ?? '' ) ) {
			return;
		}
		echo NetworkWidgets::render_inspector_drawer_shell(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside builder.
	}
}
