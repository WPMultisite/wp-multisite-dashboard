<?php
/**
 * DEMO-STD-2026-21 production guard and showcase payload unit tests.
 */

function wpmud_run_demo_cases( callable $assert ): void {
	// ---------------------------------------------------------------------------
	// DEMO-STD-2026-21: Production Guard & Declarative Showcase Payloads
	// ---------------------------------------------------------------------------
	$assert(
		\WPMU_Dashboard\Cli\DemoSuiteSeeder::is_safe_environment( 'localhost' ),
		'DEMO-STD: localhost is allowed for demo seeding'
	);
	$assert(
		\WPMU_Dashboard\Cli\DemoSuiteSeeder::is_safe_environment( '127.0.0.1' ),
		'DEMO-STD: 127.0.0.1 is allowed for demo seeding'
	);
	$assert(
		\WPMU_Dashboard\Cli\DemoSuiteSeeder::is_safe_environment( 'showcase.local' ),
		'DEMO-STD: *.local domain is allowed for demo seeding'
	);
	$assert(
		! \WPMU_Dashboard\Cli\DemoSuiteSeeder::is_safe_environment( 'www.weixiaoduo.com' ),
		'DEMO-STD: production domain is strictly blocked from demo seeding'
	);
	$blocked_res = \WPMU_Dashboard\Cli\DemoSuiteSeeder::seed( 'prod.wenpai.org' );
	$assert(
		false === ( $blocked_res['ok'] ?? true ) && 'production_guard_blocked' === ( $blocked_res['error'] ?? '' ),
		'DEMO-STD: seed() refuses production host with production_guard_blocked'
	);
	$payload_json = (string) json_encode(
		array(
			\WPMU_Dashboard\Cli\DemoSuitePayloads::subsites(),
			\WPMU_Dashboard\Cli\DemoSuitePayloads::domains( array( 'main' => 1, 'shop' => 3 ) ),
			\WPMU_Dashboard\Cli\DemoSuitePayloads::commerce_options( array( 'main' => 1, 'shop' => 3 ) ),
			\WPMU_Dashboard\Cli\DemoSuitePayloads::governance_provision_sync_options( array( 'main' => 1, 'shop' => 3 ) ),
		),
		JSON_UNESCAPED_UNICODE
	);
	$assert(
		false === stripos( $payload_json, '演示' ) && false === stripos( $payload_json, '测试' ) && false === stripos( $payload_json, 'example.com' ),
		'TUSHUO-BRAND-STD: showcase payloads contain zero 演示/测试/example.com strings'
	);

	$active_net = ( new \WPMU_Dashboard\Widgets\WidgetRegistry( new \WPMU_Dashboard\Ecosystem\AccountGate( new \WPMU_Dashboard\Ecosystem\SuiteIntegration() ) ) )->get_active_widgets( 'network' );
	$col_map    = array();
	foreach ( $active_net as $aw ) {
		$col_map[ $aw['id'] ] = (string) ( $aw['column'] ?? '' );
	}
	$assert( 'side' !== ( $col_map['network_activity_chart'] ?? 'side' ) && 'side' !== ( $col_map['site_launchpad'] ?? 'side' ), 'Layout balance: core left-column widgets never default to side column (balanced 2-col)' );
}
