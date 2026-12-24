<?php
/**
 * Read-only WordPress 7.0 Abilities API & WPBee MCP tool registration.
 *
 * Registers 3 strictly read-only abilities:
 * - `wpmu-dashboard/summary`
 * - `wpmu-dashboard/view-config`
 * - `wpmu-dashboard/site-quick-jump`
 *
 * Gracefully no-ops on WordPress < 7.0 when `wp_register_ability()` is unavailable.
 *
 * @package WPMU_Dashboard\Abilities
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Abilities;

use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Data\DataProviderInterface;
use WPMU_Dashboard\Ecosystem\SuiteIntegration;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Registers and executes read-only multisite dashboard abilities with fail-closed auth.
 */
final class DashboardAbilities {

	public const CATEGORY          = 'wpmu-dashboard';
	public const MAX_PAYLOAD_BYTES = 16384;

	private DataProviderInterface $provider;
	private SuiteIntegration $suite;

	public function __construct( DataProviderInterface $provider, SuiteIntegration $suite ) {
		$this->provider = $provider;
		$this->suite    = $suite;
	}

	public function register_hooks(): void {
		if ( ! function_exists( 'add_action' ) || ! function_exists( 'add_filter' ) ) {
			return;
		}
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
		add_filter( 'wpbee_connect_external_tools', array( $this, 'filter_wpbee_tools' ), 20 );
	}

	public function register_category(): bool {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return false;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => '文派多站点仪表盘 / WPMultisite Dashboard',
				'description' => '只读多站点概览摘要、视图配置与站点直达能力。Read-only multisite overview, view configuration, and site quick-jump abilities.',
			)
		);
		return true;
	}

	public function register_abilities(): int {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return 0;
		}
		$count = 0;
		foreach ( $this->get_definitions() as $name => $def ) {
			wp_register_ability(
				$name,
				array(
					'label'               => $def['label'],
					'description'         => $def['description'],
					'category'            => self::CATEGORY,
					'input_schema'        => $def['input_schema'],
					'output_schema'       => array( 'type' => 'object' ),
					'execute_callback'    => $def['execute_callback'],
					'permission_callback' => $def['permission_callback'],
					'meta'                => array(
						'annotations'  => array(
							'readonly'    => true,
							'destructive' => false,
							'idempotent'  => true,
						),
						'show_in_rest' => true,
					),
				)
			);
			++$count;
		}
		return $count;
	}

	/** @return array<string, mixed> */
	public function filter_wpbee_tools( $tools ): array {
		$tools = is_array( $tools ) ? $tools : array();
		foreach ( $this->get_definitions() as $name => $def ) {
			$tools[ $name ] = array(
				'name'                => $name,
				'label'               => $def['label'],
				'description'         => $def['description'],
				'readonly'            => true,
				'input_schema'        => $def['input_schema'],
				'permission_callback' => $def['permission_callback'],
				'execute_callback'    => $def['execute_callback'],
			);
		}
		return $tools;
	}

	/** @return array<string, array<string, mixed>> */
	public function get_definitions(): array {
		return array(
			'wpmu-dashboard/summary'         => array(
				'label'               => '多站点概览摘要 / Multisite Dashboard Summary',
				'description'         => '返回多站点网络或指定子站的只读概览 KPI、异常子站优先列表与快照状态。Returns read-only network or subsite KPI summary, anomaly-first site list, and snapshot status.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'scope'   => array( 'type' => 'string', 'enum' => array( 'network', 'subsite' ), 'default' => 'network', 'description' => '查询作用域 / Target scope.' ),
						'blog_id' => array( 'type' => 'integer', 'minimum' => 1, 'description' => '子站 ID / Target subsite blog ID.' ),
						'limit'   => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 10, 'description' => '异常子站最大条数 / Max anomaly sites.' ),
					),
				),
				'permission_callback' => array( $this, 'can_read_summary' ),
				'execute_callback'    => array( $this, 'execute_summary' ),
			),
			'wpmu-dashboard/view-config'     => array(
				'label'               => '仪表盘视图配置 / Dashboard View Configuration',
				'description'         => '只读返回三角色工作台开关、字段继承来源（provenance）、S2 生态门控与多站点模式。Returns read-only workspace toggles, field provenance, S2 ecosystem gates, and multisite profile.',
				'input_schema'        => array( 'type' => 'object', 'properties' => array() ),
				'permission_callback' => array( $this, 'can_read_network_config' ),
				'execute_callback'    => array( $this, 'execute_view_config' ),
			),
			'wpmu-dashboard/site-quick-jump' => array(
				'label'               => '站点快捷直达检索 / Site Quick-Jump Search',
				'description'         => '按关键词检索当前用户有权访问的多站点子站并返回后台直达链接与健康标记。Searches accessible multisite subsites by keyword and returns admin quick-jump URLs and health flags.',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'search' => array( 'type' => 'string', 'description' => '站点名称、域名或路径关键词 / Site search keyword.' ),
						'status' => array( 'type' => 'string', 'enum' => array( 'all', 'active', 'archived', 'spam', 'deleted' ), 'default' => 'active', 'description' => '站点状态筛选 / Status filter.' ),
						'limit'  => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20, 'description' => '最大返回站点数 / Max results.' ),
					),
				),
				'permission_callback' => array( $this, 'can_read_quick_jump' ),
				'execute_callback'    => array( $this, 'execute_site_quick_jump' ),
			),
		);
	}

	public function can_read_summary( $input = array() ): bool {
		if ( ! $this->is_authenticated() ) {
			return false;
		}
		$args  = is_array( $input ) ? $input : array();
		$scope = isset( $args['scope'] ) && is_string( $args['scope'] ) ? strtolower( trim( $args['scope'] ) ) : 'network';

		if ( function_exists( 'current_user_can' ) && true === current_user_can( 'manage_network' ) ) {
			return true;
		}
		if ( 'subsite' !== $scope || ! function_exists( 'current_user_can' ) || true !== current_user_can( 'read' ) ) {
			return false;
		}
		$blog_id = isset( $args['blog_id'] ) ? (int) $args['blog_id'] : ( function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0 );
		return $this->user_can_access_blog( $blog_id );
	}

	public function can_read_network_config(): bool {
		return $this->is_authenticated()
			&& function_exists( 'current_user_can' )
			&& true === current_user_can( 'manage_network' );
	}

	public function can_read_quick_jump(): bool {
		if ( ! $this->is_authenticated() || ! function_exists( 'current_user_can' ) ) {
			return false;
		}
		return true === current_user_can( 'manage_network' ) || true === current_user_can( 'read' );
	}

	/** @return array<string, mixed>|\WP_Error */
	public function execute_summary( $input = array() ) {
		$args = is_array( $input ) ? $input : array();
		if ( ! $this->can_read_summary( $args ) ) {
			return new \WP_Error( 'wpmud_forbidden', 'Insufficient permissions to read multisite summary.', array( 'status' => 403 ) );
		}
		$scope = isset( $args['scope'] ) && is_string( $args['scope'] ) ? strtolower( trim( $args['scope'] ) ) : 'network';
		if ( 'subsite' === $scope ) {
			$blog_id = isset( $args['blog_id'] ) ? max( 1, (int) $args['blog_id'] ) : ( function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1 );
			return $this->provider->get_subsite_summary( $blog_id );
		}

		$limit   = isset( $args['limit'] ) ? max( 1, min( 50, (int) $args['limit'] ) ) : 10;
		$summary = $this->provider->get_network_summary();
		return $this->enforce_payload_budget(
			array(
				'scope'       => 'network',
				'provider'    => $this->provider->get_source(),
				'kpi'         => $summary['kpi'] ?? array(),
				'environment' => $summary['environment'] ?? array(),
				'snapshot'    => $summary['snapshot'] ?? array(),
				'anomalies'   => $this->provider->get_anomaly_sites( $limit ),
				'recent_jobs' => $this->provider->get_recent_jobs( 5 ),
			)
		);
	}

	/** @return array<string, mixed>|\WP_Error */
	public function execute_view_config() {
		if ( ! $this->can_read_network_config() ) {
			return new \WP_Error( 'wpmud_forbidden', 'Network administrator capability (manage_network) is required.', array( 'status' => 403 ) );
		}

		$settings   = Options::get_all();
		$provenance = array();
		foreach ( Options::inspect_fields() as $key => $meta ) {
			$provenance[ $key ] = array(
				'source'   => (string) ( $meta['source'] ?? 'network_default' ),
				'readonly' => ! empty( $meta['readonly'] ),
			);
		}

		return array(
			'schema_version'         => (string) ( $settings['schema_version'] ?? Options::SCHEMA_VERSION ),
			'multisite_profile'      => $this->suite->get_multisite_profile(),
			'skin_enabled'           => ! empty( $settings['skin_enabled'] ),
			'upgrade_skin_banner'    => ! empty( $settings['upgrade_skin_banner'] ),
			'switcher_enabled'       => ! empty( $settings['switcher_enabled'] ),
			'role_isolation_enabled' => ! empty( $settings['role_isolation_enabled'] ),
			'isolated_roles'         => is_array( $settings['isolated_roles'] ?? null ) ? $settings['isolated_roles'] : array(),
			'hidden_system_widgets'  => is_array( $settings['hidden_system_widgets'] ?? null ) ? $settings['hidden_system_widgets'] : array(),
			'ecosystem'              => $this->suite->detect_ecosystem(),
			's2_gates'               => $this->suite->get_all_gates(),
			'provenance'             => $provenance,
		);
	}

	/** @return array<string, mixed>|\WP_Error */
	public function execute_site_quick_jump( $input = array() ) {
		if ( ! $this->can_read_quick_jump() ) {
			return new \WP_Error( 'wpmud_forbidden', 'Authentication and read permission are required.', array( 'status' => 403 ) );
		}

		$args   = is_array( $input ) ? $input : array();
		$search = isset( $args['search'] ) && is_string( $args['search'] ) ? trim( $args['search'] ) : '';
		$status = isset( $args['status'] ) && is_string( $args['status'] ) ? strtolower( trim( $args['status'] ) ) : 'active';
		$limit  = isset( $args['limit'] ) ? max( 1, min( 50, (int) $args['limit'] ) ) : 20;

		if ( function_exists( 'current_user_can' ) && true === current_user_can( 'manage_network' ) ) {
			$res = $this->provider->search_sites( array( 'search' => $search, 'status' => $status, 'page' => 1, 'per_page' => $limit ) );
			return array(
				'scope' => 'network',
				'total' => (int) ( $res['total'] ?? 0 ),
				'sites' => is_array( $res['sites'] ?? null ) ? $res['sites'] : array(),
			);
		}

		$user_id    = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$user_blogs = ( $user_id > 0 && function_exists( 'get_blogs_of_user' ) ) ? get_blogs_of_user( $user_id ) : array();
		$matched    = array();
		$needle     = strtolower( $search );

		if ( is_array( $user_blogs ) ) {
			foreach ( $user_blogs as $blog ) {
				if ( ! is_object( $blog ) ) {
					continue;
				}
				$bid    = (int) ( $blog->userblog_id ?? $blog->blog_id ?? 0 );
				$title  = (string) ( $blog->blogname ?? '' );
				$domain = (string) ( $blog->domain ?? '' );
				$path   = (string) ( $blog->path ?? '/' );
				$url    = (string) ( $blog->siteurl ?? '' );
				if ( '' !== $needle && false === strpos( strtolower( $title . ' ' . $domain . $path ), $needle ) ) {
					continue;
				}
				$matched[] = array(
					'blog_id'     => $bid,
					'title'       => '' !== $title ? $title : 'Site #' . $bid,
					'domain'      => $domain,
					'path'        => $path,
					'site_url'    => $url,
					'admin_url'   => '' !== $url ? rtrim( $url, '/' ) . '/wp-admin/' : '',
					'status'      => 'active',
					'has_anomaly' => false,
				);
				if ( count( $matched ) >= $limit ) {
					break;
				}
			}
		}

		return array( 'scope' => 'user_blogs', 'total' => count( $matched ), 'sites' => $matched );
	}

	private function is_authenticated(): bool {
		return ! function_exists( 'is_user_logged_in' ) || true === is_user_logged_in();
	}

	private function user_can_access_blog( int $blog_id ): bool {
		if ( $blog_id <= 0 ) {
			return false;
		}
		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		if ( $user_id <= 0 ) {
			return false;
		}
		if ( function_exists( 'is_user_member_of_blog' ) ) {
			return (bool) is_user_member_of_blog( $user_id, $blog_id );
		}
		if ( function_exists( 'get_blogs_of_user' ) ) {
			$blogs = get_blogs_of_user( $user_id );
			return is_array( $blogs ) && isset( $blogs[ $blog_id ] );
		}
		return function_exists( 'get_current_blog_id' ) && (int) get_current_blog_id() === $blog_id;
	}

	private function enforce_payload_budget( array $payload ): array {
		$encoded = json_encode( $payload );
		if ( is_string( $encoded ) && strlen( $encoded ) <= self::MAX_PAYLOAD_BYTES ) {
			return $payload;
		}
		if ( isset( $payload['anomalies'] ) && is_array( $payload['anomalies'] ) ) {
			$payload['anomalies'] = array_slice( $payload['anomalies'], 0, 5 );
		}
		if ( isset( $payload['recent_jobs'] ) && is_array( $payload['recent_jobs'] ) ) {
			$payload['recent_jobs'] = array_slice( $payload['recent_jobs'], 0, 2 );
		}
		$payload['truncated'] = true;
		return $payload;
	}
}
