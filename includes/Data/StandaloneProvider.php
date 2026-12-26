<?php
/**
 * Zero-dependency standalone multisite data provider.
 *
 * Consumes cached chunked snapshots from SnapshotRunner and performs only bounded,
 * SQLite-safe core queries for interactive site search (zero switch_to_blog loops,
 * zero wp_remote_head favicon requests).
 *
 * @package WPMU_Dashboard\Data
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Data;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Fallback data provider used when WPMultisite Core is not installed.
 */
final class StandaloneProvider implements DataProviderInterface {

	/** Async snapshot builder. */
	private SnapshotRunner $runner;

	/**
	 * Constructor.
	 *
	 * @param SnapshotRunner $runner Chunked snapshot runner instance.
	 */
	public function __construct( SnapshotRunner $runner ) {
		$this->runner = $runner;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_source(): string {
		return 'standalone';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_network_summary(): array {
		$cached = $this->runner->get_snapshot();
		if ( is_array( $cached ) && isset( $cached['kpi'], $cached['environment'], $cached['snapshot'] ) ) {
			return array(
				'kpi'         => $cached['kpi'],
				'environment' => $cached['environment'],
				'snapshot'    => $cached['snapshot'],
			);
		}

		// Cold cache: queue async 50-site batched build and return instant L1 counters.
		$this->runner->schedule_refresh();

		global $wp_version;
		$net_id          = function_exists( 'get_current_network_id' ) ? (int) get_current_network_id() : 0;
		$count_args      = array( 'count' => true );
		if ( $net_id > 0 ) {
			$count_args['network_id'] = $net_id;
		}
		$total_sites     = function_exists( 'get_sites' ) ? (int) get_sites( $count_args ) : 0;
		$network_count   = function_exists( 'get_networks' ) ? max( 1, (int) get_networks( array( 'count' => true ) ) ) : 1;
		$user_count      = function_exists( 'get_user_count' ) ? (int) get_user_count() : 0;
		$network_plugins = function_exists( 'get_site_option' ) ? get_site_option( 'active_sitewide_plugins', array() ) : array();
		$all_plugins     = function_exists( 'get_plugins' ) ? (array) get_plugins() : array();

		return array(
			'kpi'         => array(
				'total_sites'            => $total_sites,
				'active_sites'           => $total_sites,
				'public_sites'           => $total_sites,
				'archived_sites'         => 0,
				'spam_sites'             => 0,
				'deleted_sites'          => 0,
				'anomaly_sites'          => 0,
				'total_users'            => $user_count,
				'network_active_plugins' => is_array( $network_plugins ) ? count( $network_plugins ) : 0,
				'installed_plugins'      => count( $all_plugins ),
				'total_storage_mb'       => null,
			),
			'environment' => array(
				'wp_version'        => is_string( $wp_version ?? null ) ? $wp_version : '',
				'php_version'       => PHP_VERSION,
				'db_engine'         => SnapshotRunner::detect_db_engine(),
				'object_cache'      => function_exists( 'wp_using_ext_object_cache' ) && (bool) wp_using_ext_object_cache(),
				'subdomain_install' => function_exists( 'is_subdomain_install' ) && (bool) is_subdomain_install(),
				'network_count'     => $network_count,
			),
			'snapshot'    => array(
				'generated_at'    => 0,
				'stale'           => true,
				'in_progress'     => true,
				'source'          => 'standalone',
				'processed_sites' => 0,
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_anomaly_sites( int $limit = 20 ): array {
		$limit  = max( 1, min( 100, $limit ) );
		$cached = $this->runner->get_snapshot();
		if ( is_array( $cached ) && isset( $cached['anomalies'] ) && is_array( $cached['anomalies'] ) ) {
			return array_slice( SnapshotRunner::sort_anomalies( $cached['anomalies'] ), 0, $limit );
		}
		return array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function search_sites( array $args = array() ): array {
		$search   = isset( $args['search'] ) && is_string( $args['search'] ) ? trim( $args['search'] ) : '';
		$status   = isset( $args['status'] ) && is_string( $args['status'] ) ? strtolower( trim( $args['status'] ) ) : 'all';
		$page     = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
		$per_page = isset( $args['per_page'] ) ? max( 1, min( 100, (int) $args['per_page'] ) ) : 20;

		if ( ! function_exists( 'get_sites' ) ) {
			return array(
				'sites'       => array(),
				'total'       => 0,
				'page'        => $page,
				'per_page'    => $per_page,
				'total_pages' => 1,
			);
		}

		$query = array(
			'number'                 => $per_page,
			'offset'                 => ( $page - 1 ) * $per_page,
			'orderby'                => 'id',
			'order'                  => 'ASC',
			'update_site_cache'      => false,
			'update_site_meta_cache' => false,
		);
		if ( '' !== $search ) {
			$query['search'] = $search;
		}
		if ( ! empty( $args['site__in'] ) && is_array( $args['site__in'] ) ) {
			$site_in = array_values( array_filter( array_map( 'intval', $args['site__in'] ), static fn( int $id ): bool => $id > 0 ) );
			if ( array() === $site_in ) {
				return array(
					'sites'       => array(),
					'total'       => 0,
					'page'        => $page,
					'per_page'    => $per_page,
					'total_pages' => 1,
				);
			}
			$query['site__in'] = $site_in;
		}
		if ( isset( $args['network_id'] ) && (int) $args['network_id'] > 0 ) {
			$query['network_id'] = (int) $args['network_id'];
		}
		if ( 'archived' === $status ) {
			$query['archived'] = 1;
		} elseif ( 'spam' === $status ) {
			$query['spam'] = 1;
		} elseif ( 'deleted' === $status ) {
			$query['deleted'] = 1;
		} elseif ( 'active' === $status ) {
			$query['archived'] = 0;
			$query['spam']     = 0;
			$query['deleted']  = 0;
		}

		if ( function_exists( 'get_current_network_id' ) && (int) get_current_network_id() > 0 ) {
			$query['network_id'] = (int) get_current_network_id();
		}
		$count_query = $query;
		unset( $count_query['number'], $count_query['offset'] );
		$count_query['count'] = true;

		$total = (int) get_sites( $count_query );
		$rows  = get_sites( $query );
		$rows  = is_array( $rows ) ? $rows : array();

		$main_id = function_exists( 'get_main_site_id' ) ? (int) get_main_site_id() : 1;
		$scheme  = function_exists( 'is_ssl' ) && is_ssl() ? 'https://' : 'http://';
		$sites   = array();

		foreach ( $rows as $site ) {
			if ( ! is_object( $site ) ) {
				continue;
			}
			$blog_id  = (int) ( $site->blog_id ?? $site->id ?? 0 );
			$domain   = (string) ( $site->domain ?? '' );
			$path     = (string) ( $site->path ?? '/' );
			$title    = isset( $site->blogname ) && is_string( $site->blogname ) && '' !== trim( $site->blogname )
				? trim( $site->blogname )
				: rtrim( $domain . $path, '/' );
			$site_url = '' !== $domain ? $scheme . ltrim( $domain, '/' ) . $path : '';
			$st       = ! empty( $site->deleted ) ? 'deleted' : ( ! empty( $site->spam ) ? 'spam' : ( ! empty( $site->archived ) ? 'archived' : 'active' ) );

			$seed     = '' !== $title ? $title : 'S';
			$initial  = function_exists( 'mb_substr' ) ? mb_substr( $seed, 0, 1, 'UTF-8' ) : substr( $seed, 0, 1 );
			$initial  = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $initial, 'UTF-8' ) : strtoupper( $initial );
			$sites[]  = array(
				'blog_id'       => $blog_id,
				'title'         => '' !== $title ? $title : 'Site #' . $blog_id,
				'domain'        => $domain,
				'path'          => $path,
				'site_url'      => $site_url,
				'admin_url'     => '' !== $site_url ? rtrim( $site_url, '/' ) . '/wp-admin/' : '',
				'site_icon_url' => function_exists( 'get_site_icon_url' ) ? (string) get_site_icon_url( 64, '', $blog_id ) : '',
				'registered'    => (string) ( $site->registered ?? '' ),
				'last_updated'  => (string) ( $site->last_updated ?? '' ),
				'status'        => $st,
				'is_main'       => $main_id === $blog_id,
				'is_protected'  => $main_id === $blog_id,
				'tags'          => array(),
				'initial'       => $initial,
				'has_anomaly'   => 'active' !== $st,
			);
		}

		$total_pages = $total > 0 ? (int) ceil( $total / $per_page ) : 1;
		return array(
			'sites'       => $sites,
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => $total_pages,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_recent_jobs( int $limit = 10 ): array {
		$limit = max( 1, min( 50, $limit ) );
		$prog  = $this->runner->create_lock()->get_progress();
		if ( empty( $prog ) || empty( $prog['started_at'] ) ) {
			return array();
		}
		$expected = max( 1, (int) ( $prog['total_expected'] ?? 1 ) );
		$done     = (int) ( $prog['offset'] ?? 0 );
		return array_slice(
			array(
				array(
					'job_id'     => 'wpmud_snapshot_' . (int) $prog['started_at'],
					'type'       => 'network_snapshot',
					'status'     => 'running',
					'progress'   => array(
						'completed' => $done,
						'total'     => $expected,
						'percent'   => min( 100, (int) round( ( $done / $expected ) * 100 ) ),
					),
					'created_at' => (int) $prog['started_at'],
				),
			),
			0,
			$limit
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_subsite_summary( int $blog_id ): array {
		$site = function_exists( 'get_site' ) ? get_site( $blog_id ) : null;
		if ( ! is_object( $site ) ) {
			return array(
				'found'   => false,
				'blog_id' => $blog_id,
			);
		}
		$domain   = (string) ( $site->domain ?? '' );
		$path     = (string) ( $site->path ?? '/' );
		$scheme   = function_exists( 'is_ssl' ) && is_ssl() ? 'https://' : 'http://';
		$site_url = '' !== $domain ? $scheme . ltrim( $domain, '/' ) . $path : '';
		$status   = ! empty( $site->deleted ) ? 'deleted' : ( ! empty( $site->spam ) ? 'spam' : ( ! empty( $site->archived ) ? 'archived' : 'active' ) );

		return array(
			'found'        => true,
			'blog_id'      => $blog_id,
			'title'        => isset( $site->blogname ) && is_string( $site->blogname ) ? $site->blogname : $domain,
			'site_url'     => $site_url,
			'admin_url'    => '' !== $site_url ? rtrim( $site_url, '/' ) . '/wp-admin/' : '',
			'registered'   => (string) ( $site->registered ?? '' ),
			'last_updated' => (string) ( $site->last_updated ?? '' ),
			'status'       => $status,
			'kpi'       => array(
				'errors_404' => 0,
			),
			'source'    => 'standalone',
		);
	}
}
