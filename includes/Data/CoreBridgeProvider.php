<?php
/**
 * Weakly-coupled data provider bridging WPMultisite Core v1.1.0+.
 *
 * Detects WPMU_Core at runtime without hard class dependencies or PHP 8.1+ syntax,
 * reading real WPMU_Health, WPMU_Inventory, WPMU_Jobs, and cached 404/drift records.
 *
 * @package WPMU_Dashboard\Data
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Data;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Consumes WPMultisite Core read-only APIs and normalizes to split-track KPI schema.
 */
final class CoreBridgeProvider implements DataProviderInterface {

	/** Site transient key caching short-lived Core bridge network summaries. */
	public const CACHE_TRANSIENT = 'wpmud_core_bridge_summary';

	/** Real option key used by WPMU_Health for bounded 404 counters. */
	public const CORE_404_OPTION = 'wpmu_core_404_summary';

	/**
	 * Checks whether WPMultisite Core is active and exposes its singleton instance.
	 *
	 * @return bool
	 */
	public static function is_available(): bool {
		return class_exists( 'WPMU_Core', false ) && method_exists( 'WPMU_Core', 'instance' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_source(): string {
		return 'core_bridge';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_network_summary( bool $force_refresh = false ): array {
		$core = $this->core();
		if ( null === $core ) {
			return ( new StandaloneProvider( new SnapshotRunner() ) )->get_network_summary();
		}
		if ( ! $force_refresh && ! defined( 'WPMUD_UNIT_TEST' ) && function_exists( 'get_site_transient' ) ) {
			$cached = get_site_transient( self::CACHE_TRANSIENT );
			if ( is_array( $cached ) && isset( $cached['kpi'], $cached['environment'], $cached['snapshot'] ) ) {
				return $cached;
			}
		}

		$overview  = method_exists( $core->health(), 'get_network_overview' )
			? (array) $core->health()->get_network_overview()
			: array();
		$sites     = isset( $overview['sites'] ) && is_array( $overview['sites'] ) ? $overview['sites'] : array();
		$plugins   = isset( $overview['plugins'] ) && is_array( $overview['plugins'] ) ? $overview['plugins'] : array();
		$networks  = isset( $overview['networks'] ) && is_array( $overview['networks'] ) ? $overview['networks'] : array();
		$anomalies = $this->get_anomaly_sites( 100 );

		$error_404 = method_exists( $core->health(), 'get_404_summary' )
			? (array) $core->health()->get_404_summary( null )
			: array();
		$err_log   = method_exists( $core->health(), 'get_error_log_summary' )
			? (array) $core->health()->get_error_log_summary( 50 )
			: array();

		$summary = array(
			'kpi'         => array(
				'total_sites'            => (int) ( $sites['total'] ?? 0 ),
				'active_sites'           => (int) ( $sites['active'] ?? 0 ),
				'public_sites'           => (int) ( $sites['public'] ?? 0 ),
				'archived_sites'         => (int) ( $sites['archived'] ?? 0 ),
				'spam_sites'             => (int) ( $sites['spam'] ?? 0 ),
				'deleted_sites'          => (int) ( $sites['deleted'] ?? 0 ),
				'anomaly_sites'          => count( $anomalies ),
				'total_users'            => (int) ( $overview['user_count'] ?? 0 ),
				'network_active_plugins' => (int) ( $plugins['network_active'] ?? 0 ),
				'installed_plugins'      => (int) ( $plugins['installed'] ?? 0 ),
				'total_storage_mb'       => null,
				'errors_404_total'       => (int) ( $error_404['total'] ?? 0 ),
				'fatal_log_count'        => (int) ( $err_log['fatal_count'] ?? 0 ),
			),
			'environment' => array(
				'wp_version'        => (string) ( $overview['wp_version'] ?? '' ),
				'php_version'       => (string) ( $overview['php_version'] ?? PHP_VERSION ),
				'db_engine'         => SnapshotRunner::detect_db_engine(),
				'object_cache'      => ! empty( $overview['object_cache_enabled'] ),
				'subdomain_install' => ! empty( $overview['subdomain_install'] ),
				'network_count'     => (int) ( $networks['network_count'] ?? 1 ),
				'core_version'      => (string) ( $overview['plugin_version'] ?? '' ),
			),
			'snapshot'    => array(
				'generated_at'    => time(),
				'stale'           => false,
				'in_progress'     => false,
				'source'          => 'core_bridge',
				'processed_sites' => (int) ( $sites['total'] ?? 0 ),
			),
		);
		if ( ! defined( 'WPMUD_UNIT_TEST' ) && function_exists( 'set_site_transient' ) ) {
			set_site_transient( self::CACHE_TRANSIENT, $summary, 60 );
		}
		return $summary;
	}

	public static function flush_cache(): void {
		if ( function_exists( 'delete_site_transient' ) ) {
			delete_site_transient( self::CACHE_TRANSIENT );
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_anomaly_sites( int $limit = 20 ): array {
		$limit = max( 1, min( 100, $limit ) );
		$core  = $this->core();
		if ( null === $core ) {
			return array();
		}

		$listed    = method_exists( $core->inventory(), 'list_sites' )
			? (array) $core->inventory()->list_sites(
				array(
					'status'   => 'all',
					'page'     => 1,
					'per_page' => 100,
				)
			)
			: array();
		$raw_sites = isset( $listed['sites'] ) && is_array( $listed['sites'] ) ? $listed['sites'] : array();
		$raw_404   = function_exists( 'get_site_option' ) ? get_site_option( self::CORE_404_OPTION, array() ) : array();
		$raw_404   = is_array( $raw_404 ) ? $raw_404 : array();
		$drift_map = $this->extract_latest_drift_counts( $core );

		$anomalies = array();
		foreach ( $raw_sites as $site ) {
			if ( ! is_array( $site ) ) {
				continue;
			}
			$blog_id     = (int) ( $site['blog_id'] ?? 0 );
			$status      = (string) ( $site['status'] ?? 'active' );
			$errors_404  = isset( $raw_404[ $blog_id ]['total'] ) ? (int) $raw_404[ $blog_id ]['total'] : 0;
			$drift_count = isset( $drift_map[ $blog_id ] ) ? (int) $drift_map[ $blog_id ] : 0;
			$reasons     = array();
			$severity    = '';

			if ( 'spam' === $status ) {
				$reasons[] = 'site_spam';
				$severity  = 'critical';
			} elseif ( 'deleted' === $status ) {
				$reasons[] = 'site_deleted';
				$severity  = 'critical';
			} elseif ( 'archived' === $status ) {
				$reasons[] = 'site_archived';
				$severity  = 'warning';
			}

			if ( $drift_count > 0 ) {
				$reasons[] = 'policy_drift';
				$severity  = 'critical';
			}
			if ( $errors_404 >= 10 ) {
				$reasons[] = 'high_404_errors';
				if ( '' === $severity ) {
					$severity = 'warning';
				}
			}

			if ( empty( $reasons ) ) {
				continue;
			}

			$domain = (string) ( $site['domain'] ?? '' );
			$path   = (string) ( $site['path'] ?? '/' );
			$title  = (string) ( $site['blogname'] ?? $site['name'] ?? $site['title'] ?? $domain );
			$url    = (string) ( $site['url'] ?? '' );

			$anomalies[] = array(
				'blog_id'   => $blog_id,
				'title'     => '' !== $title ? $title : 'Site #' . $blog_id,
				'domain'    => $domain,
				'path'      => $path,
				'site_url'  => $url,
				'admin_url' => '' !== $url ? rtrim( $url, '/' ) . '/wp-admin/' : '',
				'severity'  => $severity,
				'reasons'   => $reasons,
				'metrics'   => array(
					'errors_404'  => $errors_404,
					'drift_count' => $drift_count,
				),
			);
		}

		$sorted = SnapshotRunner::sort_anomalies( $anomalies );
		return array_slice( $sorted, 0, $limit );
	}

	/**
	 * {@inheritDoc}
	 */
	public function search_sites( array $args = array() ): array {
		if ( ! empty( $args['site__in'] ) && is_array( $args['site__in'] ) ) {
			return ( new StandaloneProvider( new SnapshotRunner() ) )->search_sites( $args );
		}
		$core = $this->core();
		if ( null === $core || ! method_exists( $core->inventory(), 'list_sites' ) ) {
			return array(
				'sites'       => array(),
				'total'       => 0,
				'page'        => 1,
				'per_page'    => 20,
				'total_pages' => 1,
			);
		}

		$listed = (array) $core->inventory()->list_sites( $args );
		$items  = array();
		$raw    = isset( $listed['sites'] ) && is_array( $listed['sites'] ) ? $listed['sites'] : array();
		foreach ( $raw as $site ) {
			if ( ! is_array( $site ) ) {
				continue;
			}
			$blog_id = (int) ( $site['blog_id'] ?? 0 );
			$domain  = (string) ( $site['domain'] ?? '' );
			$path    = (string) ( $site['path'] ?? '/' );
			$title   = (string) ( $site['blogname'] ?? $site['name'] ?? $site['title'] ?? $domain );
			$url     = (string) ( $site['url'] ?? '' );
			$status  = (string) ( $site['status'] ?? 'active' );
			$seed    = '' !== $title ? $title : 'S';
			$initial = function_exists( 'mb_substr' ) ? mb_substr( $seed, 0, 1, 'UTF-8' ) : substr( $seed, 0, 1 );
			$initial = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $initial, 'UTF-8' ) : strtoupper( $initial );

			$items[] = array(
				'blog_id'       => $blog_id,
				'title'         => '' !== $title ? $title : 'Site #' . $blog_id,
				'domain'        => $domain,
				'path'          => $path,
				'site_url'      => $url,
				'admin_url'     => '' !== $url ? rtrim( $url, '/' ) . '/wp-admin/' : '',
				'site_icon_url' => ! empty( $site['site_icon_url'] ) ? (string) $site['site_icon_url'] : ( function_exists( 'get_site_icon_url' ) ? (string) get_site_icon_url( 64, '', $blog_id ) : '' ),
				'registered'    => (string) ( $site['registered'] ?? '' ),
				'last_updated'  => (string) ( $site['last_updated'] ?? '' ),
				'status'        => $status,
				'is_main'       => ! empty( $site['is_main'] ) || ! empty( $site['is_main_site'] ),
				'is_protected'  => ! empty( $site['is_protected'] ) || ! empty( $site['protected'] ),
				'tags'          => isset( $site['tags'] ) && is_array( $site['tags'] ) ? array_values( $site['tags'] ) : array(),
				'initial'       => $initial,
				'has_anomaly'   => 'active' !== $status,
			);
		}

		return array(
			'sites'       => $items,
			'total'       => (int) ( $listed['total'] ?? count( $items ) ),
			'page'        => (int) ( $listed['page'] ?? 1 ),
			'per_page'    => (int) ( $listed['per_page'] ?? 20 ),
			'total_pages' => (int) ( $listed['total_pages'] ?? 1 ),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_recent_jobs( int $limit = 10 ): array {
		$limit = max( 1, min( 50, $limit ) );
		$core  = $this->core();
		if ( null === $core || ! method_exists( $core->jobs(), 'list_jobs' ) ) {
			return array();
		}
		$jobs = $core->jobs()->list_jobs( array( 'limit' => $limit ) );
		if ( ! is_array( $jobs ) ) {
			return array();
		}
		if ( isset( $jobs['jobs'] ) && is_array( $jobs['jobs'] ) ) {
			$jobs = $jobs['jobs'];
		} elseif ( isset( $jobs['items'] ) && is_array( $jobs['items'] ) ) {
			$jobs = $jobs['items'];
		}
		$rows = array_values( array_filter( $jobs, 'is_array' ) );
		return array_slice( $rows, 0, $limit );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_subsite_summary( int $blog_id ): array {
		$core = $this->core();
		if ( null === $core ) {
			return ( new StandaloneProvider( new SnapshotRunner() ) )->get_subsite_summary( $blog_id );
		}
		$site = method_exists( $core->inventory(), 'get_site_object' )
			? $core->inventory()->get_site_object( $blog_id )
			: null;
		if ( ! is_object( $site ) ) {
			return array(
				'found'   => false,
				'blog_id' => $blog_id,
			);
		}
		$err_404 = method_exists( $core->health(), 'get_404_summary' )
			? (array) $core->health()->get_404_summary( $blog_id )
			: array();
		$domain  = (string) ( $site->domain ?? '' );
		$path    = (string) ( $site->path ?? '/' );
		$scheme  = function_exists( 'is_ssl' ) && is_ssl() ? 'https://' : 'http://';
		$url     = '' !== $domain ? $scheme . ltrim( $domain, '/' ) . $path : '';

		return array(
			'found'        => true,
			'blog_id'      => $blog_id,
			'title'        => (string) ( $site->blogname ?? $domain ),
			'site_url'     => $url,
			'admin_url'    => '' !== $url ? rtrim( $url, '/' ) . '/wp-admin/' : '',
			'registered'   => (string) ( $site->registered ?? '' ),
			'last_updated' => (string) ( $site->last_updated ?? '' ),
			'status'       => ! empty( $site->deleted ) ? 'deleted' : ( ! empty( $site->spam ) ? 'spam' : ( ! empty( $site->archived ) ? 'archived' : 'active' ) ),
			'kpi'       => array(
				'errors_404' => (int) ( $err_404['total'] ?? 0 ),
			),
			'source'    => 'core_bridge',
		);
	}

	/**
	 * Extracts per-blog drift counts from latest cached audit_drift job (zero live scan).
	 *
	 * @param object $core WPMU_Core singleton instance.
	 * @return array<int, int>
	 */
	private function extract_latest_drift_counts( object $core ): array {
		if ( ! method_exists( $core->jobs(), 'list_jobs' ) ) {
			return array();
		}
		$jobs = $core->jobs()->list_jobs(
			array(
				'type'  => 'audit_drift',
				'limit' => 1,
			)
		);
		if ( ! is_array( $jobs ) || empty( $jobs ) ) {
			return array();
		}
		$items = isset( $jobs['jobs'] ) && is_array( $jobs['jobs'] )
			? $jobs['jobs']
			: ( isset( $jobs['items'] ) && is_array( $jobs['items'] ) ? $jobs['items'] : $jobs );
		$first = reset( $items );
		if ( ! is_array( $first ) ) {
			return array();
		}
		$summary = isset( $first['summary'] ) && is_array( $first['summary'] ) ? $first['summary'] : array();
		$by_site = isset( $summary['drift_by_blog'] ) && is_array( $summary['drift_by_blog'] ) ? $summary['drift_by_blog'] : array();
		$out     = array();
		foreach ( $by_site as $bid => $cnt ) {
			$out[ (int) $bid ] = (int) $cnt;
		}
		return $out;
	}

	/**
	 * Returns WPMU_Core singleton safely without hard type hints.
	 *
	 * @return object|null
	 */
	private function core() {
		if ( ! self::is_available() ) {
			return null;
		}
		$instance = call_user_func( array( 'WPMU_Core', 'instance' ) );
		return is_object( $instance ) ? $instance : null;
	}
}
