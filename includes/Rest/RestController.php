<?php
/**
 * Authenticated REST API endpoints for WP Multisite Dashboard v2.0.0.
 *
 * All endpoints enforce fail-closed authentication, capability checks, and per-user
 * blog membership checks (zero IDOR, zero unauthenticated disclosure).
 *
 * @package WPMU_Dashboard\Rest
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Rest;

use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Core\UserPreferences;
use WPMU_Dashboard\Data\DataProviderInterface;
use WPMU_Dashboard\Data\SnapshotRunner;
use WPMU_Dashboard\Ecosystem\AccountGate;
use WPMU_Dashboard\Widgets\WidgetRegistry;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Registers and serves `/wpmud/v1/*` REST routes.
 */
final class RestController {

	public const REST_NAMESPACE = 'wpmud/v1';

	private DataProviderInterface $provider;
	private SnapshotRunner $runner;
	private WidgetRegistry $registry;
	private AccountGate $account_gate;

	/**
	 * Constructor.
	 *
	 * @param DataProviderInterface $provider     Active multisite data provider.
	 * @param SnapshotRunner        $runner       Async snapshot runner.
	 * @param WidgetRegistry        $registry     Composable widget registry.
	 * @param AccountGate           $account_gate Weixiaoduo account gate.
	 */
	public function __construct(
		DataProviderInterface $provider,
		SnapshotRunner $runner,
		WidgetRegistry $registry,
		AccountGate $account_gate
	) {
		$this->provider     = $provider;
		$this->runner       = $runner;
		$this->registry     = $registry;
		$this->account_gate = $account_gate;
	}

	/**
	 * Hooks REST route registration onto `rest_api_init`.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		if ( function_exists( 'add_action' ) ) {
			add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		}
	}

	/**
	 * Registers all `/wpmud/v1/*` endpoints.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}

		$routes = array(
			array( '/sites/search', 'GET', 'handle_sites_search', 'can_search_sites' ),
			array( '/sites/(?P<id>\d+)/inspect', 'GET', 'handle_site_inspect', 'can_inspect_site' ),
			array( '/sites/(?P<id>\d+)/star', 'POST', 'handle_site_star', 'can_star_site' ),
			array( '/snapshot/refresh', 'POST', 'handle_snapshot_refresh', 'can_manage_network' ),
			array( '/settings/preset', 'POST', 'handle_apply_preset', 'can_manage_network_options' ),
			array( '/settings/widgets', 'POST', 'handle_save_widgets', 'can_manage_network_options' ),
			array( '/settings/banner-dismiss', 'POST', 'handle_banner_dismiss', 'can_search_sites' ),
		);
		foreach ( $routes as $r ) {
			register_rest_route(
				self::REST_NAMESPACE,
				$r[0],
				array(
					'methods'             => $r[1],
					'callback'            => array( $this, $r[2] ),
					'permission_callback' => array( $this, $r[3] ),
				)
			);
		}
	}

	/** @return bool|\WP_Error */
	public function can_search_sites() {
		if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ) {
			return new \WP_Error( 'wpmud_unauthorized', __( '需要登录后访问。', 'wp-multisite-dashboard' ), array( 'status' => 401 ) );
		}
		return true;
	}

	/**
	 * @param mixed $request REST request or array.
	 * @return bool|\WP_Error
	 */
	public function can_inspect_site( $request ) {
		$auth = $this->can_search_sites();
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}
		$blog_id = $this->param_int( $request, 'id' );
		if ( $blog_id <= 0 ) {
			return new \WP_Error( 'wpmud_invalid_site', __( '无效的站点编号。', 'wp-multisite-dashboard' ), array( 'status' => 400 ) );
		}
		if ( function_exists( 'is_super_admin' ) && is_super_admin() && function_exists( 'current_user_can' ) && current_user_can( 'manage_network' ) ) {
			return true;
		}
		$uid = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		if ( $uid > 0 && function_exists( 'is_user_member_of_blog' ) && is_user_member_of_blog( $uid, $blog_id ) ) {
			if ( function_exists( 'current_user_can_for_blog' ) ) {
				if ( current_user_can_for_blog( $blog_id, 'manage_options' ) ) {
					return true;
				}
			} elseif ( function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) ) {
				return true;
			}
		}
		return new \WP_Error( 'wpmud_forbidden', __( '无权查看该站点详情。', 'wp-multisite-dashboard' ), array( 'status' => 403 ) );
	}

	/**
	 * @param mixed $request REST request or array.
	 * @return bool|\WP_Error
	 */
	public function can_star_site( $request ) {
		$auth = $this->can_search_sites();
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}
		$blog_id = $this->param_int( $request, 'id' );
		if ( $blog_id <= 0 ) {
			return new \WP_Error( 'wpmud_invalid_site', __( '无效的站点编号。', 'wp-multisite-dashboard' ), array( 'status' => 400 ) );
		}
		if ( function_exists( 'is_super_admin' ) && is_super_admin() ) {
			return true;
		}
		$uid = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		if ( $uid > 0 && function_exists( 'is_user_member_of_blog' ) && is_user_member_of_blog( $uid, $blog_id ) ) {
			return true;
		}
		return new \WP_Error( 'wpmud_forbidden', __( '无权收藏该站点。', 'wp-multisite-dashboard' ), array( 'status' => 403 ) );
	}

	/** @return bool|\WP_Error */
	public function can_manage_network() {
		$auth = $this->can_search_sites();
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}
		if ( function_exists( 'is_super_admin' ) && is_super_admin() && function_exists( 'current_user_can' ) && current_user_can( 'manage_network' ) ) {
			return true;
		}
		return new \WP_Error( 'wpmud_forbidden', __( '需要网络管理员权限。', 'wp-multisite-dashboard' ), array( 'status' => 403 ) );
	}

	/** @return bool|\WP_Error */
	public function can_manage_network_options() {
		$auth = $this->can_search_sites();
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}
		if ( function_exists( 'is_super_admin' ) && is_super_admin() && function_exists( 'current_user_can' ) && current_user_can( 'manage_network_options' ) ) {
			return true;
		}
		return new \WP_Error( 'wpmud_forbidden', __( '需要网络设置管理权限。', 'wp-multisite-dashboard' ), array( 'status' => 403 ) );
	}

	/**
	 * Searches sites scoped strictly to the caller authorization boundary.
	 *
	 * @param mixed $request REST request or array.
	 * @return array<string, mixed>
	 */
	public function handle_sites_search( $request ): array {
		$search   = trim( $this->param_string( $request, 'search' ) );
		$status   = trim( $this->param_string( $request, 'status', 'all' ) );
		$page     = max( 1, $this->param_int( $request, 'page', 1 ) );
		$per_page = max( 1, min( 50, $this->param_int( $request, 'per_page', 12 ) ) );
		$starred  = UserPreferences::get_starred_sites();
		$recent   = UserPreferences::get_recent_sites();

		if ( function_exists( 'is_super_admin' ) && is_super_admin() && function_exists( 'current_user_can' ) && current_user_can( 'manage_network' ) ) {
			$result = $this->provider->search_sites(
				array(
					'search'   => $search,
					'status'   => $status,
					'page'     => $page,
					'per_page' => $per_page,
				)
			);
			foreach ( $result['sites'] as &$site ) {
				$bid             = (int) ( $site['blog_id'] ?? 0 );
				$site['starred'] = in_array( $bid, $starred, true );
				$site['recent']  = in_array( $bid, $recent, true );
			}
			unset( $site );
			return $result;
		}

		$uid   = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$blogs = ( $uid > 0 && function_exists( 'get_blogs_of_user' ) ) ? (array) get_blogs_of_user( $uid ) : array();
		$items = array();
		foreach ( $blogs as $blog ) {
			if ( ! is_object( $blog ) ) {
				continue;
			}
			$bid    = (int) ( $blog->userblog_id ?? 0 );
			$name   = (string) ( $blog->blogname ?? '' );
			$domain = (string) ( $blog->domain ?? '' );
			$path   = (string) ( $blog->path ?? '/' );
			$hay    = strtolower( $name . ' ' . $domain . $path );
			if ( '' !== $search && false === strpos( $hay, strtolower( $search ) ) ) {
				continue;
			}
			$items[] = array(
				'blog_id'   => $bid,
				'name'      => '' !== $name ? $name : ( $domain . $path ),
				'domain'    => $domain,
				'path'      => $path,
				'status'    => 'public',
				'home_url'  => (string) ( $blog->siteurl ?? '' ),
				'admin_url' => function_exists( 'get_admin_url' ) ? (string) get_admin_url( $bid ) : '',
				'starred'   => in_array( $bid, $starred, true ),
				'recent'    => in_array( $bid, $recent, true ),
			);
		}
		$total = count( $items );
		return array(
			'sites'       => array_slice( $items, ( $page - 1 ) * $per_page, $per_page ),
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => max( 1, (int) ceil( $total / $per_page ) ),
		);
	}

	/**
	 * Returns single site quick-inspector details.
	 *
	 * @param mixed $request REST request or array.
	 * @return array<string, mixed>
	 */
	public function handle_site_inspect( $request ): array {
		$blog_id             = $this->param_int( $request, 'id' );
		$summary             = $this->provider->get_subsite_summary( $blog_id );
		$site_obj            = function_exists( 'get_site' ) ? get_site( $blog_id ) : null;
		$starred             = UserPreferences::get_starred_sites();
		$summary['starred']  = in_array( $blog_id, $starred, true );
		$summary['name']     = (string) ( $summary['title'] ?? $summary['name'] ?? ( '#' . $blog_id ) );
		$summary['home_url'] = (string) ( $summary['site_url'] ?? $summary['home_url'] ?? '' );
		if ( is_object( $site_obj ) ) {
			$summary['domain']     = (string) ( $site_obj->domain ?? '' );
			$summary['path']       = (string) ( $site_obj->path ?? '/' );
			$summary['registered'] = substr( (string) ( $site_obj->registered ?? '' ), 0, 10 );
		}
		$summary['status_label'] = \WPMU_Dashboard\Widgets\ChartRenderer::status_label( (string) ( $summary['status'] ?? 'active' ) );
		$summary['edit_url']     = function_exists( 'network_admin_url' )
			? (string) network_admin_url( 'site-info.php?id=' . $blog_id )
			: '';
		return $summary;
	}

	/**
	 * Toggles star state for a site.
	 *
	 * @param mixed $request REST request or array.
	 * @return array<string, mixed>
	 */
	public function handle_site_star( $request ): array {
		$blog_id = $this->param_int( $request, 'id' );
		return UserPreferences::toggle_starred_site( $blog_id );
	}

	/**
	 * Triggers a bounded snapshot batch refresh.
	 *
	 * @return array<string, mixed>
	 */
	public function handle_snapshot_refresh(): array {
		$this->runner->schedule_refresh( true );
		$batch = $this->runner->run_batch();
		return array(
			'ok'        => true,
			'completed' => ! empty( $batch['completed'] ),
			'processed' => (int) ( $batch['processed'] ?? 0 ),
			'summary'   => $this->provider->get_network_summary(),
		);
	}

	/**
	 * Applies a preset with server-side Scheme 1 commercial account enforcement.
	 *
	 * @param mixed $request REST request or array.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function handle_apply_preset( $request ) {
		$preset_id = strtolower( (string) preg_replace( '/[^a-z0-9_-]/', '', $this->param_string( $request, 'preset_id' ) ) );
		$res       = $this->registry->apply_preset( $preset_id );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array(
			'ok'             => true,
			'active_preset'  => $preset_id,
			'widget_layout'  => $res['widget_layout'] ?? array(),
			'account_status' => $this->account_gate->get_wxd_account_status(),
		);
	}

	/**
	 * Saves per-scope widget ordering and enabled selection.
	 *
	 * @param mixed $request REST request or array.
	 * @return array<string, mixed>
	 */
	public function handle_save_widgets( $request ): array {
		$scope = 'subsite' === $this->param_string( $request, 'scope', 'network' ) ? 'subsite' : 'network';
		$raw   = $this->param_raw( $request, 'widgets' );
		$ids   = is_array( $raw ) ? $raw : array();
		$valid = array_keys( $this->registry->get_widgets( $scope ) );
		$clean = array();
		foreach ( $ids as $item ) {
			$slug = strtolower( (string) preg_replace( '/[^a-z0-9_-]/', '', (string) $item ) );
			if ( in_array( $slug, $valid, true ) && ! in_array( $slug, $clean, true ) ) {
				$clean[] = $slug;
			}
		}
		$layout           = Options::get( 'widget_layout', array( 'network' => array(), 'subsite' => array() ) );
		$layout           = is_array( $layout ) ? $layout : array();
		$layout[ $scope ] = $clean;
		$updated          = Options::update( array( 'widget_layout' => $layout ) );
		return array(
			'ok'            => true,
			'scope'         => $scope,
			'widget_layout' => $updated['widget_layout'] ?? $layout,
		);
	}

	/**
	 * Dismisses the v2 upgrade notice for the current user.
	 *
	 * @return array{ok: bool}
	 */
	public function handle_banner_dismiss(): array {
		UserPreferences::dismiss_upgrade_banner();
		return array( 'ok' => true );
	}

	/**
	 * @param mixed  $request REST request or array.
	 * @param string $key     Param name.
	 * @param mixed  $default Default fallback.
	 * @return mixed
	 */
	private function param_raw( $request, string $key, $default = null ) {
		if ( is_object( $request ) && method_exists( $request, 'get_param' ) ) {
			$val = $request->get_param( $key );
			return null !== $val ? $val : $default;
		}
		if ( is_array( $request ) && array_key_exists( $key, $request ) ) {
			return $request[ $key ];
		}
		return $default;
	}

	private function param_string( $request, string $key, string $default = '' ): string {
		$val = $this->param_raw( $request, $key, $default );
		return is_scalar( $val ) ? (string) $val : $default;
	}

	private function param_int( $request, string $key, int $default = 0 ): int {
		$val = $this->param_raw( $request, $key, $default );
		return is_numeric( $val ) ? (int) $val : $default;
	}
}
