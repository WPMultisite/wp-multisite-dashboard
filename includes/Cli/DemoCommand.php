<?php
/**
 * WP-CLI `wp wpmud demo <seed|reset|status>` command (`DEMO-STD-2026-21`).
 *
 * @package WPMU_Dashboard\Cli
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Cli;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

final class DemoCommand {

	/**
	 * Registers WP-CLI subcommands when running under WP-CLI.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\\WP_CLI' ) ) {
			\WP_CLI::add_command( 'wpmud demo', __CLASS__ );
		}
	}

	/**
	 * Seeds realistic showcase data across all six WPMultisite suite plugins.
	 *
	 * @param array<int, string>   $args       Positional args.
	 * @param array<string, mixed> $assoc_args Named flags.
	 * @return void
	 */
	public function seed( array $args = array(), array $assoc_args = array() ): void {
		unset( $args, $assoc_args );
		$res = DemoSuiteSeeder::seed();
		if ( empty( $res['ok'] ) ) {
			\WP_CLI::error( '安全门禁拦截：当前站点不是本地或展示环境，拒绝写入演示数据（如需强制请在本地配置 WPMUD_ALLOW_DEMO_SEED）。' );
			return;
		}
		$st = (array) ( $res['status'] ?? array() );
		\WP_CLI::success(
			sprintf(
				'已写入六插件完整展示数据：新增子站 %d 个，独立域名 %d 个，电商订单 %d 笔（seeded_at=%s）。',
				(int) ( $st['created_sites'] ?? 0 ),
				(int) ( $st['seeded_domains'] ?? 0 ),
				(int) ( $st['seeded_orders'] ?? 0 ),
				(string) ( $st['seeded_at'] ?? '' )
			)
		);
	}

	/**
	 * Resets all seeded showcase sub-sites, database rows, and site options back to pre-seed state.
	 *
	 * @param array<int, string>   $args       Positional args.
	 * @param array<string, mixed> $assoc_args Named flags.
	 * @return void
	 */
	public function reset( array $args = array(), array $assoc_args = array() ): void {
		unset( $args, $assoc_args );
		$res = DemoSuiteSeeder::reset();
		if ( empty( $res['ok'] ) ) {
			\WP_CLI::error( '安全门禁拦截：当前站点不是本地或展示环境，拒绝执行重置。' );
			return;
		}
		$st = (array) ( $res['status'] ?? array() );
		\WP_CLI::success(
			sprintf(
				'已清理全部展示数据并恢复前置配置（residue=%d）。',
				(int) ( $st['residue'] ?? 0 )
			)
		);
	}

	/**
	 * Prints current demo seed status and residue check.
	 *
	 * @param array<int, string>   $args       Positional args.
	 * @param array<string, mixed> $assoc_args Named flags.
	 * @return void
	 */
	public function status( array $args = array(), array $assoc_args = array() ): void {
		unset( $args, $assoc_args );
		$st = DemoSuiteSeeder::status();
		\WP_CLI::line(
			sprintf(
				'seeded=%s created_sites=%d domains=%d orders=%d showcase_sites=%d residue=%d',
				! empty( $st['seeded'] ) ? 'yes' : 'no',
				(int) ( $st['created_sites'] ?? 0 ),
				(int) ( $st['seeded_domains'] ?? 0 ),
				(int) ( $st['seeded_orders'] ?? 0 ),
				(int) ( $st['showcase_sites'] ?? 0 ),
				(int) ( $st['residue'] ?? 0 )
			)
		);
	}
}
