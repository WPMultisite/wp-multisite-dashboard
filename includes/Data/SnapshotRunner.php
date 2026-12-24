<?php
/**
 * 50-site batched asynchronous snapshot engine backed by BatchLock.
 *
 * Eliminates synchronous switch_to_blog() loops, RecursiveDirectoryIterator scans,
 * and blocking wp_remote_head() favicon calls. Compatible with MySQL 8.4,
 * MariaDB 11.4, and SQLite AST 3.0.
 *
 * @package WPMU_Dashboard\Data
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Data;

use WenPai\PluginCore\Jobs\BatchLock;
use WPMU_Dashboard\Core\Options;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Builds and invalidates chunked network snapshots safely across 100-1,000+ sites.
 */
final class SnapshotRunner {

	public const BATCH_SIZE         = 50;
	public const MAX_INDEX_SITES    = 500;
	public const SNAPSHOT_TRANSIENT = 'wpmud_network_snapshot';
	public const STALE_TRANSIENT    = 'wpmud_network_snapshot_stale';
	public const CRON_HOOK          = 'wpmud_snapshot_batch_run';
	public const LOCK_KEY           = 'wpmud_snapshot';
	public const LOCK_TTL           = 120;

	private const SEVERITY_RANK = array( 'critical' => 3, 'warning' => 2, 'info' => 1 );

	public function register_hooks(): void {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}
		add_action( self::CRON_HOOK, array( $this, 'run_batch' ) );
		foreach ( array( 'wp_initialize_site', 'wp_delete_site', 'wp_update_site' ) as $hook ) {
			add_action( $hook, array( $this, 'on_site_lifecycle_event' ), 20 );
		}
		add_action( 'activated_plugin', array( $this, 'on_plugin_toggle' ), 20, 2 );
		add_action( 'deactivated_plugin', array( $this, 'on_plugin_toggle' ), 20, 2 );
	}

	public function on_site_lifecycle_event(): void {
		$this->mark_stale( 'lifecycle_event' );
	}

	public function on_plugin_toggle( string $plugin = '', bool $network_wide = false ): void {
		unset( $plugin );
		if ( $network_wide ) {
			$this->mark_stale( 'network_plugin_toggle' );
		}
	}

	public function mark_stale( string $reason = 'manual' ): void {
		if ( function_exists( 'set_site_transient' ) ) {
			set_site_transient(
				self::STALE_TRANSIENT,
				array( 'marked_at' => time(), 'reason' => $reason ),
				defined( 'DAY_IN_SECONDS' ) ? (int) DAY_IN_SECONDS : 86400
			);
		}
		$this->schedule_refresh();
	}

	public function schedule_refresh(): bool {
		if ( function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_has_scheduled_action' ) ) {
			if ( ! as_has_scheduled_action( self::CRON_HOOK, array(), 'wpmu-dashboard' ) ) {
				as_enqueue_async_action( self::CRON_HOOK, array(), 'wpmu-dashboard' );
				return true;
			}
			return false;
		}
		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			return (bool) wp_schedule_single_event( time() + 2, self::CRON_HOOK );
		}
		return false;
	}

	/** @return array<string, mixed>|null */
	public function get_snapshot(): ?array {
		if ( ! function_exists( 'get_site_transient' ) ) {
			return null;
		}
		$raw = get_site_transient( self::SNAPSHOT_TRANSIENT );
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$prog = $this->create_lock()->get_progress();
		if ( isset( $raw['snapshot'] ) && is_array( $raw['snapshot'] ) ) {
			$raw['snapshot']['stale']       = (bool) get_site_transient( self::STALE_TRANSIENT );
			$raw['snapshot']['in_progress'] = ! empty( $prog['started_at'] );
		}
		return $raw;
	}

	/**
	 * Processes at most one chunk (<= 50 sites) under an atomic BatchLock.
	 *
	 * @param int|null $batch_size Optional batch size (clamped 1..50).
	 * @return array<string, mixed>
	 */
	public function run_batch( ?int $batch_size = null ): array {
		$limit = null !== $batch_size
			? max( 1, min( self::BATCH_SIZE, $batch_size ) )
			: max( 1, min( self::BATCH_SIZE, (int) Options::get( 'snapshot_batch_size', self::BATCH_SIZE ) ) );

		$lock = $this->create_lock();
		if ( ! $lock->acquire( self::LOCK_TTL ) ) {
			return array( 'status' => 'locked', 'processed' => 0, 'done' => false );
		}

		try {
			$progress = $this->load_or_init_progress( $lock );
			$offset   = (int) $progress['offset'];
			$sites    = $this->fetch_site_chunk( $offset, $limit );
			$fetched  = count( $sites );

			foreach ( $sites as $site ) {
				$this->accumulate_site( $progress, $site );
			}

			$progress['offset'] = $offset + $fetched;
			$is_done            = $fetched < $limit
				|| ( $progress['total_expected'] > 0 && $progress['offset'] >= $progress['total_expected'] );

			if ( ! $is_done ) {
				$lock->save_progress( $progress );
				$this->schedule_refresh();
				return array(
					'status'         => 'in_progress',
					'processed'      => $fetched,
					'offset'         => $progress['offset'],
					'total_expected' => $progress['total_expected'],
					'done'           => false,
				);
			}

			$snapshot = $this->finalize_snapshot( $progress );
			$ttl      = max( 300, min( 86400, (int) Options::get( 'snapshot_ttl', 900 ) ) );
			if ( function_exists( 'set_site_transient' ) ) {
				set_site_transient( self::SNAPSHOT_TRANSIENT, $snapshot, $ttl );
			}
			if ( function_exists( 'delete_site_transient' ) ) {
				delete_site_transient( self::STALE_TRANSIENT );
			}
			$lock->clear_progress();

			return array(
				'status'          => 'completed',
				'processed'       => $fetched,
				'total_processed' => $progress['offset'],
				'done'            => true,
				'snapshot'        => $snapshot,
			);
		} finally {
			$lock->release();
		}
	}

	public function create_lock(): BatchLock {
		return new BatchLock( self::LOCK_KEY, true );
	}

	/**
	 * Sorts anomalies by severity desc, reason count desc, blog_id asc.
	 *
	 * @param array<int, array<string, mixed>> $anomalies Unsorted anomalies.
	 * @return array<int, array<string, mixed>>
	 */
	public static function sort_anomalies( array $anomalies ): array {
		usort(
			$anomalies,
			static function ( array $a, array $b ): int {
				$rank_a = self::SEVERITY_RANK[ (string) ( $a['severity'] ?? 'info' ) ] ?? 0;
				$rank_b = self::SEVERITY_RANK[ (string) ( $b['severity'] ?? 'info' ) ] ?? 0;
				if ( $rank_a !== $rank_b ) {
					return $rank_b <=> $rank_a;
				}
				$cnt_a = isset( $a['reasons'] ) && is_array( $a['reasons'] ) ? count( $a['reasons'] ) : 0;
				$cnt_b = isset( $b['reasons'] ) && is_array( $b['reasons'] ) ? count( $b['reasons'] ) : 0;
				return $cnt_a !== $cnt_b ? ( $cnt_b <=> $cnt_a ) : ( (int) ( $a['blog_id'] ?? 0 ) <=> (int) ( $b['blog_id'] ?? 0 ) );
			}
		);
		return $anomalies;
	}

	public static function detect_db_engine(): string {
		global $wpdb;
		if ( defined( 'DB_ENGINE' ) && 'sqlite' === strtolower( (string) DB_ENGINE ) ) {
			return 'sqlite';
		}
		if ( is_object( $wpdb ) ) {
			if ( false !== strpos( strtolower( get_class( $wpdb ) ), 'sqlite' ) ) {
				return 'sqlite';
			}
			if ( method_exists( $wpdb, 'db_server_info' ) ) {
				$info = strtolower( (string) $wpdb->db_server_info() );
				if ( false !== strpos( $info, 'mariadb' ) ) {
					return 'mariadb';
				}
				if ( false !== strpos( $info, 'sqlite' ) ) {
					return 'sqlite';
				}
			}
		}
		return 'mysql';
	}

	private function load_or_init_progress( BatchLock $lock ): array {
		$saved = $lock->get_progress();
		if ( ! empty( $saved ) && isset( $saved['offset'], $saved['counts'] ) && is_array( $saved['counts'] ) ) {
			return $saved;
		}
		$expected = function_exists( 'get_sites' )
			? (int) get_sites( array( 'count' => true, 'update_site_cache' => false, 'update_site_meta_cache' => false ) )
			: 0;
		return array(
			'started_at'     => time(),
			'offset'         => 0,
			'total_expected' => $expected,
			'counts'         => array(
				'total_sites'    => 0,
				'active_sites'   => 0,
				'public_sites'   => 0,
				'archived_sites' => 0,
				'spam_sites'     => 0,
				'deleted_sites'  => 0,
				'anomaly_sites'  => 0,
			),
			'anomalies'      => array(),
			'site_index'     => array(),
		);
	}

	private function fetch_site_chunk( int $offset, int $limit ): array {
		if ( ! function_exists( 'get_sites' ) ) {
			return array();
		}
		$sites = get_sites(
			array(
				'number'                 => $limit,
				'offset'                 => $offset,
				'orderby'                => 'id',
				'order'                  => 'ASC',
				'update_site_cache'      => false,
				'update_site_meta_cache' => false,
			)
		);
		return is_array( $sites ) ? $sites : array();
	}

	private function accumulate_site( array &$progress, object $site ): void {
		$blog_id  = (int) ( $site->blog_id ?? $site->id ?? 0 );
		$domain   = (string) ( $site->domain ?? '' );
		$path     = (string) ( $site->path ?? '/' );
		$archived = ! empty( $site->archived );
		$spam     = ! empty( $site->spam );
		$deleted  = ! empty( $site->deleted );
		$public   = ! empty( $site->public );
		$active   = ! $archived && ! $spam && ! $deleted;

		++$progress['counts']['total_sites'];
		$progress['counts']['archived_sites'] += $archived ? 1 : 0;
		$progress['counts']['spam_sites']     += $spam ? 1 : 0;
		$progress['counts']['deleted_sites']  += $deleted ? 1 : 0;
		$progress['counts']['active_sites']   += $active ? 1 : 0;
		$progress['counts']['public_sites']   += ( $active && $public ) ? 1 : 0;

		$reasons  = array();
		$severity = '';
		if ( $spam ) {
			$reasons[] = 'site_spam';
			$severity  = 'critical';
		}
		if ( $deleted ) {
			$reasons[] = 'site_deleted';
			$severity  = 'critical';
		}
		if ( '' === trim( $domain ) ) {
			$reasons[] = 'missing_domain';
			$severity  = 'critical';
		}
		if ( $archived ) {
			$reasons[] = 'site_archived';
			$severity  = '' === $severity ? 'warning' : $severity;
		}
		if ( $active && ! $public ) {
			$reasons[] = 'site_non_public';
			$severity  = '' === $severity ? 'info' : $severity;
		}

		$title     = ( isset( $site->blogname ) && is_string( $site->blogname ) && '' !== trim( $site->blogname ) )
			? trim( $site->blogname )
			: ( '' !== $domain ? rtrim( $domain . $path, '/' ) : 'Site #' . $blog_id );
		$scheme    = function_exists( 'is_ssl' ) && is_ssl() ? 'https://' : 'http://';
		$site_url  = '' !== $domain ? $scheme . ltrim( $domain, '/' ) . $path : '';
		$admin_url = '' !== $site_url ? rtrim( $site_url, '/' ) . '/wp-admin/' : '';

		if ( ! empty( $reasons ) ) {
			++$progress['counts']['anomaly_sites'];
			if ( count( $progress['anomalies'] ) < 200 ) {
				$progress['anomalies'][] = array(
					'blog_id'   => $blog_id,
					'title'     => $title,
					'domain'    => $domain,
					'path'      => $path,
					'site_url'  => $site_url,
					'admin_url' => $admin_url,
					'severity'  => $severity,
					'reasons'   => $reasons,
					'metrics'   => array( 'errors_404' => 0, 'drift_count' => 0 ),
				);
			}
		}

		if ( count( $progress['site_index'] ) < self::MAX_INDEX_SITES ) {
			$progress['site_index'][] = array(
				'blog_id'     => $blog_id,
				'title'       => $title,
				'domain'      => $domain,
				'path'        => $path,
				'site_url'    => $site_url,
				'admin_url'   => $admin_url,
				'status'      => $deleted ? 'deleted' : ( $spam ? 'spam' : ( $archived ? 'archived' : 'active' ) ),
				'is_main'     => function_exists( 'get_main_site_id' ) && (int) get_main_site_id() === $blog_id,
				'initial'     => function_exists( 'mb_strtoupper' ) && function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( '' !== $title ? $title : 'S', 0, 1, 'UTF-8' ), 'UTF-8' ) : strtoupper( substr( '' !== $title ? $title : 'S', 0, 1 ) ),
				'has_anomaly' => ! empty( $reasons ),
			);
		}
	}

	private function finalize_snapshot( array $progress ): array {
		global $wp_version;
		$net_plugins = function_exists( 'get_site_option' ) ? get_site_option( 'active_sitewide_plugins', array() ) : array();
		$all_plugins = function_exists( 'get_plugins' ) ? (array) get_plugins() : array();

		return array(
			'kpi'         => array(
				'total_sites'            => (int) $progress['counts']['total_sites'],
				'active_sites'           => (int) $progress['counts']['active_sites'],
				'public_sites'           => (int) $progress['counts']['public_sites'],
				'archived_sites'         => (int) $progress['counts']['archived_sites'],
				'spam_sites'             => (int) $progress['counts']['spam_sites'],
				'deleted_sites'          => (int) $progress['counts']['deleted_sites'],
				'anomaly_sites'          => (int) $progress['counts']['anomaly_sites'],
				'total_users'            => function_exists( 'get_user_count' ) ? (int) get_user_count() : 0,
				'network_active_plugins' => is_array( $net_plugins ) ? count( $net_plugins ) : 0,
				'installed_plugins'      => count( $all_plugins ),
				'total_storage_mb'       => null,
			),
			'environment' => array(
				'wp_version'        => is_string( $wp_version ?? null ) ? $wp_version : '',
				'php_version'       => PHP_VERSION,
				'db_engine'         => self::detect_db_engine(),
				'object_cache'      => function_exists( 'wp_using_ext_object_cache' ) && (bool) wp_using_ext_object_cache(),
				'subdomain_install' => function_exists( 'is_subdomain_install' ) && (bool) is_subdomain_install(),
				'network_count'     => function_exists( 'get_networks' ) ? max( 1, (int) get_networks( array( 'count' => true ) ) ) : 1,
			),
			'anomalies'   => self::sort_anomalies( $progress['anomalies'] ),
			'site_index'  => $progress['site_index'],
			'snapshot'    => array(
				'generated_at'    => time(),
				'stale'           => false,
				'in_progress'     => false,
				'source'          => 'standalone',
				'processed_sites' => (int) $progress['offset'],
			),
		);
	}
}
