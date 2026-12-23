<?php
/**
 * Unit tests for Options, Migration, SnapshotRunner (BatchLock), StandaloneProvider, and CoreBridgeProvider.
 *
 * @package WPMU_Dashboard\Tests
 */

use WPMU_Dashboard\Core\Migration;
use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Data\CoreBridgeProvider;
use WPMU_Dashboard\Data\SnapshotRunner;
use WPMU_Dashboard\Data\StandaloneProvider;

function wpmud_test_migration_and_options( callable $assert ): void {
	// 1. Fresh install: skin_enabled => true, upgrade_skin_banner => false.
	WPMUD_Test_State::reset();
	$res = Migration::run();
	$assert( 'migrated' === $res['status'] && 'fresh_install' === $res['mode'], 'Fresh install triggers fresh_install mode' );
	$assert( true === Options::get( 'skin_enabled' ), 'Fresh install defaults skin_enabled to true' );
	$assert( false === Options::get( 'upgrade_skin_banner' ), 'Fresh install sets upgrade_skin_banner to false' );
	$assert( 'noop' === Migration::maybe_migrate()['status'], 'Second migration call is idempotent noop' );

	// 2. Upgrade from v1.5.x: skin_enabled => false, upgrade_skin_banner => true, lossless quick_links & contact_info.
	WPMUD_Test_State::reset();
	WPMUD_Test_State::$site_options['msd_enabled_widgets']         = array( 'msd_network_overview' => 1 );
	WPMUD_Test_State::$site_options['msd_disabled_system_widgets'] = array( 'dashboard_primary', 'dashboard_site_health' );
	WPMUD_Test_State::$site_options['msd_quick_links']             = array(
		array( 'title' => 'Docs', 'url' => 'https://wpmultisite.com/docs', 'icon' => 'book', 'new_tab' => true ),
		array( 'title' => 'Admin', 'url' => '/wp-admin/network/sites.php', 'icon' => 'globe', 'new_tab' => false ),
		array( 'title' => 'XSS', 'url' => 'javascript:alert(1)', 'icon' => 'bad', 'new_tab' => false ),
	);
	WPMUD_Test_State::$site_options['msd_contact_info']            = array(
		'name'    => 'Ops Team',
		'email'   => 'ops@example.com',
		'phone'   => '400-800-9000',
		'website' => 'https://wpmultisite.com',
		'wechat'  => 'wenpai_ops',
	);
	WPMUD_Test_State::$site_options['msd_news_sources']            = array( array( 'url' => 'https://example.com/feed' ) );
	WPMUD_Test_State::$site_transients['msd_detected_widgets']     = array( 'foo' => 1 );
	WPMUD_Test_State::$scheduled_crons['msd_widget_detection_cron'] = time() + 60;
	WPMUD_Test_State::$scheduled_crons['msd_cleanup_cron']          = time() + 120;

	$up = Migration::run();
	$assert( 'upgrade_v1' === $up['mode'], 'Legacy options trigger upgrade_v1 migration mode' );
	$assert( false === Options::get( 'skin_enabled' ), 'v1.5.x upgrade defaults skin_enabled to false' );
	$assert( true === Options::get( 'upgrade_skin_banner' ), 'v1.5.x upgrade enables upgrade_skin_banner' );

	$links = Options::get( 'quick_links' );
	$assert( 2 === count( $links ), 'Lossless quick_links migration keeps 2 safe links and drops javascript: XSS' );
	$assert( 'https://wpmultisite.com/docs' === $links[0]['url'], 'HTTPS quick link preserved verbatim' );
	$assert( '/wp-admin/network/sites.php' === $links[1]['url'], 'Internal /wp-admin/ quick link preserved' );

	$contact = Options::get( 'contact_info' );
	$assert( 'Ops Team' === $contact['name'] && 'ops@example.com' === $contact['email'], 'Contact info migrated losslessly' );
	$assert( in_array( 'dashboard_site_health', Options::get( 'hidden_system_widgets' ), true ), 'Disabled system widgets migrated' );
	$assert( ! isset( WPMUD_Test_State::$site_options['msd_news_sources'] ), 'Obsolete msd_news_sources option cleaned' );
	$assert( ! isset( WPMUD_Test_State::$site_transients['msd_detected_widgets'] ), 'Obsolete msd_detected_widgets transient cleaned' );
	$assert( empty( WPMUD_Test_State::$scheduled_crons ), 'Legacy v1.5.x WP-Cron hooks unscheduled' );

	// 3. Per-user skin fallback preference (`wpmu_dashboard_disable_skin`).
	Options::update( array( 'skin_enabled' => true ) );
	$assert( true === Options::is_skin_effective( 7 ), 'Skin effective before user opt-out' );
	Options::set_skin_disabled_for_user( 7, true );
	$assert( true === Options::is_skin_disabled_for_user( 7 ), 'User meta disable_skin recorded' );
	$assert( false === Options::is_skin_effective( 7 ), 'User opt-out reverts user to native WP skin' );
	Options::set_skin_disabled_for_user( 7, false );
	$assert( true === Options::is_skin_effective( 7 ), 'Clearing user opt-out restores skin' );
}

function wpmud_test_snapshot_runner_and_providers( callable $assert ): void {
	WPMUD_Test_State::reset();
	Migration::run();

	// Seed 125 synthetic sites to force 3 chunks (50 + 50 + 25) with mixed anomalies.
	for ( $i = 1; $i <= 125; $i++ ) {
		WPMUD_Test_State::$sites[] = (object) array(
			'blog_id'  => $i,
			'domain'   => "site{$i}.example.com",
			'path'     => '/',
			'blogname' => "Site {$i}",
			'public'   => ( 12 === $i ) ? 0 : 1,
			'archived' => ( 5 === $i || 60 === $i ) ? 1 : 0,
			'spam'     => ( 110 === $i ) ? 1 : 0,
			'deleted'  => ( 120 === $i ) ? 1 : 0,
		);
	}

	$runner = new SnapshotRunner();
	$runner->register_hooks();

	// Cold cache read schedules async refresh and returns instant L1 counts.
	$standalone = new StandaloneProvider( $runner );
	$cold       = $standalone->get_network_summary();
	$assert( 125 === $cold['kpi']['total_sites'], 'Cold StandaloneProvider returns exact L1 total_sites' );
	$assert( true === $cold['snapshot']['in_progress'], 'Cold StandaloneProvider marks snapshot in_progress' );
	$assert( false !== wp_next_scheduled( SnapshotRunner::CRON_HOOK ), 'Cold read schedules async snapshot batch' );

	// Test BatchLock contention: holding an external lock blocks run_batch cleanly.
	$external_lock = $runner->create_lock();
	$assert( true === $external_lock->acquire( 120 ), 'External BatchLock acquires successfully' );
	$blocked = $runner->run_batch( 50 );
	$assert( 'locked' === $blocked['status'], 'Concurrent SnapshotRunner respects BatchLock contention' );
	$assert( true === $external_lock->release(), 'External BatchLock releases cleanly' );

	// Chunk 1: 50 sites.
	$b1 = $runner->run_batch( 50 );
	$assert( 'in_progress' === $b1['status'] && 50 === $b1['processed'] && 50 === $b1['offset'], 'Batch 1 processes first 50 sites' );

	// Chunk 2: next 50 sites.
	$b2 = $runner->run_batch( 50 );
	$assert( 'in_progress' === $b2['status'] && 50 === $b2['processed'] && 100 === $b2['offset'], 'Batch 2 processes sites 51-100' );

	// Chunk 3: final 25 sites -> completed & cached in site_transient.
	$b3 = $runner->run_batch( 50 );
	$assert( 'completed' === $b3['status'] && 25 === $b3['processed'] && true === $b3['done'], 'Batch 3 finishes remaining 25 sites' );

	$warm = $standalone->get_network_summary();
	$assert( 125 === $warm['kpi']['total_sites'] && 121 === $warm['kpi']['active_sites'], 'Warm snapshot KPI counts match 125 total / 121 active' );
	$assert( 5 === $warm['kpi']['anomaly_sites'], 'Warm snapshot captures all 5 anomaly sites' );
	$assert( false === $warm['snapshot']['stale'], 'Completed snapshot is fresh' );

	// Verify anomaly-first sorting: critical (spam 110, deleted 120) -> warning (archived 5, 60) -> info (non-public 12).
	$anomalies = $standalone->get_anomaly_sites( 10 );
	$assert( 5 === count( $anomalies ), 'StandaloneProvider returns 5 anomaly sites' );
	$assert( 'critical' === $anomalies[0]['severity'] && 110 === $anomalies[0]['blog_id'], 'First anomaly is critical blog #110' );
	$assert( 'critical' === $anomalies[1]['severity'] && 120 === $anomalies[1]['blog_id'], 'Second anomaly is critical blog #120' );
	$assert( 'warning' === $anomalies[2]['severity'] && 5 === $anomalies[2]['blog_id'], 'Third anomaly is warning blog #5' );
	$assert( 'info' === $anomalies[4]['severity'] && 12 === $anomalies[4]['blog_id'], 'Last anomaly is info blog #12' );

	// Verify site lifecycle event invalidation (`wp_initialize_site`, `wp_delete_site`, `wp_update_site`).
	do_action( 'wp_initialize_site' );
	$stale_snap = $standalone->get_network_summary();
	$assert( true === $stale_snap['snapshot']['stale'], 'wp_initialize_site marks snapshot stale (stale-while-revalidate)' );

	// Verify site search pagination without switch_to_blog.
	$found = $standalone->search_sites( array( 'search' => 'site110', 'per_page' => 10 ) );
	$assert( 1 === $found['total'] && 110 === $found['sites'][0]['blog_id'], 'StandaloneProvider search_sites finds site110' );

	// Verify CoreBridgeProvider weak-coupling detection & real contract.
	$assert( false === CoreBridgeProvider::is_available(), 'CoreBridgeProvider detects WPMU_Core absent' );
	if ( ! class_exists( 'WPMU_Core', false ) ) {
		eval(
			'class WPMU_Core {
				private static $inst;
				private $inv;
				public function __construct() {
					$this->inv = new class() {
						public function register_admin_bar_switcher( $bar ) {}
						public function list_sites( array $args = array() ): array {
							return array(
								"sites" => array(
									array( "blog_id" => 1, "name" => "Main", "domain" => "main.example.com", "path" => "/", "url" => "https://main.example.com/", "status" => "active", "is_main" => true, "tags" => array( "prod" ) ),
									array( "blog_id" => 2, "name" => "Shop", "domain" => "shop.example.com", "path" => "/", "url" => "https://shop.example.com/", "status" => "archived", "is_main" => false, "tags" => array( "store" ) ),
								),
								"total" => 2, "page" => 1, "per_page" => 20, "total_pages" => 1,
							);
						}
						public function get_site_object( int $id ) { return (object) array( "blog_id" => $id, "domain" => "shop.example.com", "path" => "/", "blogname" => "Shop" ); }
					};
				}
				public static function instance() { if ( ! self::$inst ) { self::$inst = new self(); } return self::$inst; }
				public function inventory() { return $this->inv; }
				public function health() {
					return new class() {
						public function get_network_overview(): array {
							return array(
								"plugin_version" => "1.1.0", "wp_version" => "6.9", "php_version" => PHP_VERSION,
								"user_count" => 99, "sites" => array( "total" => 2, "active" => 1, "public" => 1, "archived" => 1, "spam" => 0, "deleted" => 0 ),
								"plugins" => array( "installed" => 12, "network_active" => 4 ), "networks" => array( "network_count" => 2 ),
							);
						}
						public function get_404_summary( ?int $bid = null ): array { return array( "total" => 18, "affected_sites" => 1 ); }
						public function get_error_log_summary( int $max = 50 ): array { return array( "fatal_count" => 1 ); }
					};
				}
				public function jobs() {
					return new class() {
						public function list_jobs( array $args = array() ): array {
							return array( array( "job_id" => "wpmu_1", "type" => "audit_drift", "status" => "completed", "summary" => array( "drift_by_blog" => array( 1 => 2 ) ) ) );
						}
					};
				}
			}'
		);
	}
	$assert( true === CoreBridgeProvider::is_available(), 'CoreBridgeProvider detects WPMU_Core when loaded' );
	WPMUD_Test_State::$site_options[ CoreBridgeProvider::CORE_404_OPTION ] = array( 2 => array( 'total' => 18 ) );
	$bridge     = new CoreBridgeProvider();
	$bridge_sum = $bridge->get_network_summary();
	$assert( 'core_bridge' === $bridge->get_source(), 'CoreBridgeProvider source is core_bridge' );
	$assert( 2 === $bridge_sum['kpi']['total_sites'] && 99 === $bridge_sum['kpi']['total_users'], 'CoreBridgeProvider reads WPMU_Health network overview' );
	$assert( 18 === $bridge_sum['kpi']['errors_404_total'], 'CoreBridgeProvider reads WPMU_Health 404 summary' );
	$core_anom = $bridge->get_anomaly_sites( 10 );
	$assert( 2 === count( $core_anom ) && 1 === $core_anom[0]['blog_id'] && 'critical' === $core_anom[0]['severity'], 'CoreBridgeProvider ranks policy_drift critical ahead of archived warning' );
}
