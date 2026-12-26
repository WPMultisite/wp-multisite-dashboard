<?php
/**
 * Multi-plugin real data seeder & clean resetter for WP Multisite Dashboard (`DEMO-STD-2026-21`).
 *
 * Strictly guarded by local/showcase environment checks. Writes real WordPress multisite
 * sub-sites, database rows, and site options across all six WPMultisite suite plugins,
 * tracking every created entity in a manifest so `reset()` guarantees `residue=0`.
 *
 * @package WPMU_Dashboard\Cli
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Cli;

use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Core\Plugin;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

final class DemoSuiteSeeder {

	public const MANIFEST_OPTION = 'wpmud_demo_seed_manifest';

	private const TRACKED_OPTIONS = array(
		Options::OPTION_KEY, 'wpbee_connect_protected_blogs', 'wpmu_core_plugin_rules', 'wpmu_core_policy',
		'wpmu_core_jobs', 'wpmu_core_audit_log', 'dm_domain_health_results', 'wpmu_provision_blueprints',
		'wpmu_provision_jobs', 'wpmu_sync_modules', 'wpmu_sync_jobs', 'wpmu_sync_snapshots',
		'wpmu_commerce_settings', 'wpmu_commerce_price_snapshots', 'wpmu_commerce_scheduled_promos',
		'wpmu_commerce_last_probe_cache', 'wpmu_commerce_last_risk_cache',
	);

	public static function is_safe_environment( ?string $host_override = null ): bool {
		if ( defined( 'WPMUD_ALLOW_DEMO_SEED' ) && constant( 'WPMUD_ALLOW_DEMO_SEED' ) ) {
			return true;
		}
		$host = $host_override;
		if ( null === $host ) {
			$url  = function_exists( 'network_home_url' ) ? (string) network_home_url() : '';
			$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		}
		$host = strtolower( trim( (string) $host ) );
		if ( '' !== $host ) {
			if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
				return true;
			}
			foreach ( array( '.local', '.test', '.localhost' ) as $suffix ) {
				if ( strlen( $host ) > strlen( $suffix ) && substr( $host, -strlen( $suffix ) ) === $suffix ) {
					return true;
				}
			}
		}
		if ( null === $host_override && '' === $host && function_exists( 'wp_get_environment_type' ) ) {
			return in_array( (string) wp_get_environment_type(), array( 'local', 'development' ), true );
		}
		return false;
	}

	public static function seed( ?string $host_override = null ): array {
		if ( ! self::is_safe_environment( $host_override ) ) {
			return array( 'ok' => false, 'error' => 'production_guard_blocked' );
		}

		if ( self::has_manifest() ) {
			self::reset( $host_override );
		}

		$previous = array();
		foreach ( self::TRACKED_OPTIONS as $key ) {
			$previous[ $key ] = get_site_option( $key, '__WPMUD_ABSENT__' );
		}

		$sites = self::ensure_showcase_subsites();
		$ids   = $sites['map'];

		self::seed_dashboard_options();
		foreach ( DemoSuitePayloads::governance_provision_sync_options( $ids ) as $opt_key => $opt_val ) {
			update_site_option( $opt_key, $opt_val );
		}
		foreach ( DemoSuitePayloads::commerce_options( $ids ) as $opt_key => $opt_val ) {
			update_site_option( $opt_key, $opt_val );
		}

		$domains   = self::seed_domain_mapping( $ids );
		$order_ids = self::seed_commerce_orders( $ids );

		$manifest = array(
			'version'          => '2.0.0',
			'seeded_at'        => gmdate( 'c' ),
			'created_blog_ids' => array_values( $sites['created'] ),
			'site_map'         => $ids,
			'seeded_domains'   => $domains,
			'seeded_order_ids' => $order_ids,
			'previous_options' => $previous,
		);
		update_site_option( self::MANIFEST_OPTION, $manifest );

		if ( function_exists( 'delete_user_meta' ) ) {
			delete_user_meta( 1, 'closedpostboxes_dashboard-network' );
			delete_user_meta( 1, 'meta-box-order_dashboard-network' );
		}
		self::flush_caches();

		return array(
			'ok'       => true,
			'manifest' => $manifest,
			'status'   => self::status(),
		);
	}

	public static function reset( ?string $host_override = null ): array {
		if ( ! self::is_safe_environment( $host_override ) ) {
			return array( 'ok' => false, 'error' => 'production_guard_blocked' );
		}

		global $wpdb;
		$manifest = get_site_option( self::MANIFEST_OPTION, array() );
		$manifest = is_array( $manifest ) ? $manifest : array();

		$order_ids = isset( $manifest['seeded_order_ids'] ) && is_array( $manifest['seeded_order_ids'] ) ? $manifest['seeded_order_ids'] : array();
		if ( ! empty( $order_ids ) && isset( $wpdb ) && class_exists( 'WPMU_Woo_Ledger' ) && self::db_table_exists( \WPMU_Woo_Ledger::table_name() ) ) {
			$table = \WPMU_Woo_Ledger::table_name();
			$in    = implode( ',', array_map( 'intval', $order_ids ) );
			if ( '' !== $in ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( "DELETE FROM `{$table}` WHERE order_id IN ({$in})" );
			}
		}

		$domains = isset( $manifest['seeded_domains'] ) && is_array( $manifest['seeded_domains'] ) ? $manifest['seeded_domains'] : array();
		if ( ! empty( $domains ) && isset( $wpdb ) && defined( 'WP_DOMAIN_MAPPING_TABLE_DOMAINS' ) && ( ! function_exists( 'dm_table_exists' ) || dm_table_exists( 'domains' ) ) ) {
			$table = $wpdb->base_prefix . WP_DOMAIN_MAPPING_TABLE_DOMAINS;
			foreach ( $domains as $dom ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->delete( $table, array( 'domain' => (string) $dom ), array( '%s' ) );
			}
		}

		$created_blogs = isset( $manifest['created_blog_ids'] ) && is_array( $manifest['created_blog_ids'] ) ? $manifest['created_blog_ids'] : array();
		if ( function_exists( 'get_sites' ) ) {
			foreach ( array( '/east/', '/south/', '/docs/', '/global/' ) as $sp ) {
				foreach ( (array) get_sites( array( 'path' => $sp, 'fields' => 'ids' ) ) as $sbid ) {
					$created_blogs[] = (int) $sbid;
				}
			}
		}
		$created_blogs = array_values( array_unique( array_map( 'intval', $created_blogs ) ) );
		foreach ( $created_blogs as $bid ) {
			$bid = (int) $bid;
			if ( $bid <= 1 ) {
				continue;
			}
			if ( function_exists( 'wp_delete_site' ) ) {
				wp_delete_site( $bid );
			} elseif ( function_exists( 'wpmu_delete_blog' ) ) {
				wpmu_delete_blog( $bid, true );
			}
		}

		$prev = isset( $manifest['previous_options'] ) && is_array( $manifest['previous_options'] ) ? $manifest['previous_options'] : array();
		foreach ( self::TRACKED_OPTIONS as $key ) {
			if ( ! array_key_exists( $key, $prev ) || '__WPMUD_ABSENT__' === $prev[ $key ] ) {
				delete_site_option( $key );
			} else {
				update_site_option( $key, $prev[ $key ] );
			}
		}

		delete_site_option( self::MANIFEST_OPTION );
		self::flush_caches();

		return array(
			'ok'     => true,
			'status' => self::status(),
		);
	}

	public static function status(): array {
		global $wpdb;
		$manifest = get_site_option( self::MANIFEST_OPTION, array() );
		$seeded   = is_array( $manifest ) && ! empty( $manifest['seeded_at'] );

		$residue_domains = 0;
		if ( isset( $wpdb ) && defined( 'WP_DOMAIN_MAPPING_TABLE_DOMAINS' ) && ( ! function_exists( 'dm_table_exists' ) || dm_table_exists( 'domains' ) ) ) {
			$table = $wpdb->base_prefix . WP_DOMAIN_MAPPING_TABLE_DOMAINS;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$residue_domains = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE domain IN ('shop.wenpai.org','east.wenpai.org','docs.wenpai.org','global.wenpai.org')" );
		}

		$residue_orders = 0;
		if ( isset( $wpdb ) && class_exists( 'WPMU_Woo_Ledger' ) && self::db_table_exists( \WPMU_Woo_Ledger::table_name() ) ) {
			$table = \WPMU_Woo_Ledger::table_name();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$residue_orders = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE order_id BETWEEN 900101 AND 900199" );
		}

		$residue_sites = 0;
		if ( function_exists( 'get_sites' ) ) {
			foreach ( array( '/east/', '/south/', '/docs/', '/global/' ) as $path ) {
				$residue_sites += (int) get_sites( array( 'path' => $path, 'count' => true ) );
			}
		}

		return array(
			'seeded'         => $seeded,
			'seeded_at'      => $seeded ? (string) $manifest['seeded_at'] : '',
			'created_sites'  => $seeded ? count( (array) ( $manifest['created_blog_ids'] ?? array() ) ) : 0,
			'seeded_domains' => $residue_domains,
			'seeded_orders'  => $residue_orders,
			'showcase_sites' => $residue_sites,
			'residue'        => $seeded ? 0 : ( $residue_domains + $residue_orders + $residue_sites ),
		);
	}

	private static function has_manifest(): bool {
		$m = get_site_option( self::MANIFEST_OPTION, array() );
		return is_array( $m ) && ! empty( $m['seeded_at'] );
	}

	private static function ensure_showcase_subsites(): array {
		$network = function_exists( 'get_network' ) ? get_network() : null;
		$domain  = $network ? (string) $network->domain : 'localhost';
		$net_id  = $network ? (int) $network->id : 1;
		$shop_id = 3;

		if ( function_exists( 'get_sites' ) ) {
			$found_shop = get_sites( array( 'path' => '/shop/', 'fields' => 'ids', 'number' => 1 ) );
			if ( ! empty( $found_shop ) ) {
				$shop_id = (int) $found_shop[0];
			}
		}

		$map     = array( 'main' => 1, 'shop' => $shop_id );
		$created = array();

		foreach ( DemoSuitePayloads::subsites() as $slug => $spec ) {
			$existing = function_exists( 'get_sites' )
				? get_sites( array( 'domain' => $domain, 'path' => $spec['path'], 'fields' => 'ids', 'number' => 1 ) )
				: array();
			if ( ! empty( $existing ) ) {
				$bid = (int) $existing[0];
			} elseif ( function_exists( 'wp_insert_site' ) ) {
				$res = wp_insert_site( array( 'domain'     => $domain,
						'path'       => $spec['path'],
						'network_id' => $net_id,
						'public'     => 1,
						'title'      => $spec['title'],
						'user_id'    => 1,
					)
				);
				if ( is_wp_error( $res ) || ! is_int( $res ) ) {
					continue;
				}
				$bid       = $res;
				$created[] = $bid;
				if ( function_exists( 'switch_to_blog' ) ) {
					switch_to_blog( $bid );
					update_option( 'blogname', $spec['title'] );
					update_option( 'WPLANG', 'global' === $slug ? 'en_US' : 'zh_CN' );
					foreach ( (array) $spec['posts'] as $p ) {
						wp_insert_post(
							array(
								'post_title'   => $p[0],
								'post_content' => $p[1],
								'post_status'  => 'publish',
								'post_author'  => 1,
							)
						);
					}
					restore_current_blog();
				}
			} else {
				continue;
			}
			$map[ $slug ] = $bid;
		}

		return array( 'map' => $map, 'created' => $created );
	}

	private static function seed_dashboard_options(): void {
		Options::update(
			array(
				'announcement'  => array(
					'enabled' => true,
					'title'   => '例行系统巡检与备份窗口通知',
					'body'    => '本周六凌晨 02:00–03:00 执行全网例行备份与索引优化，期间子站前台访问不受影响。',
				),
				'quick_links'   => array(
					array( 'title' => '多站点使用文档', 'url' => 'https://docs.cocobook.com/', 'new_tab' => true ),
					array( 'title' => '薇晓朵技术支持', 'url' => 'https://www.weixiaoduo.com/', 'new_tab' => true ),
				),
				'network_todos' => array(
					array( 'id' => 'td_ssl_global', 'text' => '核查 global.wenpai.org 证书自动续期', 'done' => false ),
					array( 'id' => 'td_south_ship', 'text' => '补齐华南门店包邮运费区规则', 'done' => false ),
					array( 'id' => 'td_policy_q4', 'text' => '完成本季度插件权限基线复核', 'done' => true ),
				),
			),
			true
		);
	}

	private static function seed_domain_mapping( array $ids ): array {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! defined( 'WP_DOMAIN_MAPPING_TABLE_DOMAINS' ) ) {
			return array();
		}
		if ( function_exists( 'dm_create_tables' ) && ( ! function_exists( 'dm_table_exists' ) || ! dm_table_exists( 'domains' ) ) ) {
			dm_create_tables();
		}
		$table   = $wpdb->base_prefix . WP_DOMAIN_MAPPING_TABLE_DOMAINS;
		$now_str = function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' );
		$health  = (array) get_site_option( 'dm_domain_health_results', array() );
		$seeded  = array();

		foreach ( DemoSuitePayloads::domains( $ids ) as $sp ) {
			$dom = (string) $sp['domain'];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( $table, array( 'domain' => $dom ), array( '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert( $table, array( 'blog_id' => (int) $sp['blog_id'], 'domain' => $dom, 'active' => (int) $sp['active'] ), array( '%d', '%s', '%d' ) );
			$seeded[]              = $dom;
			$health[ md5( $dom ) ] = array(
				'domain'        => $dom,
				'last_check'    => $now_str,
				'dns_status'    => 'success',
				'dns_message'   => 'A 记录解析正常',
				'resolved_ip'   => '119.29.29.29',
				'ssl_valid'     => true,
				'ssl_expiry'    => gmdate( 'Y-m-d', time() + ( (int) $sp['days'] * 86400 ) ),
				'accessible'    => true,
				'response_code' => 200,
				'error'         => '',
			);
		}
		update_site_option( 'dm_domain_health_results', $health );
		return $seeded;
	}

	private static function seed_commerce_orders( array $ids ): array {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! class_exists( 'WPMU_Woo_Ledger' ) ) {
			return array();
		}
		if ( ! self::db_table_exists( \WPMU_Woo_Ledger::table_name() ) ) {
			\WPMU_Woo_Ledger::install_schema();
		}
		$table     = \WPMU_Woo_Ledger::table_name();
		$order_ids = array();
		foreach ( DemoSuitePayloads::commerce_orders( $ids ) as $o ) {
			$dt = gmdate( 'Y-m-d H:i:s', time() - ( (int) $o[6] * 86400 ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->replace(
				$table,
				array(
					'blog_id'      => (int) $o[0],
					'order_id'     => (int) $o[1],
					'status'       => (string) $o[2],
					'currency'     => (string) $o[3],
					'total_minor'  => (int) $o[4],
					'refund_minor' => (int) $o[5],
					'created_gmt'  => $dt,
					'updated_gmt'  => $dt,
				),
				array( '%d', '%d', '%s', '%s', '%d', '%d', '%s', '%s' )
			);
			$order_ids[] = (int) $o[1];
		}
		return $order_ids;
	}


	private static function db_table_exists( string $table ): bool {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $table === (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	}

	private static function flush_caches(): void {
		if ( function_exists( 'delete_site_transient' ) ) {
			delete_site_transient( 'wpmu_core_network_overview' );
			delete_site_transient( \WPMU_Dashboard\Data\SnapshotRunner::SNAPSHOT_TRANSIENT );
			delete_site_transient( \WPMU_Dashboard\Data\SnapshotRunner::STALE_TRANSIENT );
		}
		\WPMU_Dashboard\Data\CoreBridgeProvider::flush_cache();
		if ( class_exists( Plugin::class ) ) {
			Plugin::instance()->snapshot_runner()->run_batch();
		}
	}
}
