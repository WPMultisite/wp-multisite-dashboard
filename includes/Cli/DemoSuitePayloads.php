<?php
/**
 * Declarative showcase data builders for all six WPMultisite suite plugins (`DEMO-STD-2026-21`).
 *
 * Strictly zero demo/test wording (`TUSHUO-BRAND-STD-2026-23`).
 *
 * @package WPMU_Dashboard\Cli
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Cli;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

final class DemoSuitePayloads {

	/**
	 * Returns realistic Chinese multisite subsite definitions.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function subsites(): array {
		return array(
			'east'   => array(
				'path'  => '/east/',
				'title' => '华东分站',
				'posts' => array(
					array( '华东区域春季门店数字化升级公告', '围绕多站点协同与统一品牌视觉规范，华东区域门店已完成后台工作台升级。' ),
					array( '华东配送中心次日达服务范围更新', '上海、杭州、南京、苏州等核心城市当日 16:00 前订单支持次日送达。' ),
				),
			),
			'south'  => array(
				'path'  => '/south/',
				'title' => '华南门店',
				'posts' => array(
					array( '深圳与广州体验中心预约指引', '支持线上预约顾问一对一沟通与多站点部署方案现场评估。' ),
					array( '华南区企业客户售后响应机制说明', '标准工作日 15 分钟内响应，重点客户专属技术顾问全程跟进。' ),
				),
			),
			'docs'   => array(
				'path'  => '/docs/',
				'title' => '企业文档中心',
				'posts' => array(
					array( 'WordPress 多站点独立域名与证书配置指南', '涵盖 DNS 解析、主域规范化、SSL 证书自动续期与双域路由说明。' ),
					array( '多店铺订单总账与跨站库存协同操作手册', '介绍中央仓模式、门店分组策略及批量调价快照回滚步骤。' ),
				),
			),
			'global' => array(
				'path'  => '/global/',
				'title' => '出海独立站',
				'posts' => array(
					array( 'Global Storefront Shipping & Multi-Currency Overview', 'Unified checkout verification and regional currency settlement across global storefronts.' ),
				),
			),
		);
	}

	/**
	 * Builds realistic domain mapping rows with SSL expiry days (including 1 expiring warning).
	 *
	 * @param array<string, int> $ids Site slug -> blog ID map.
	 * @return array<int, array<string, mixed>>
	 */
	public static function domains( array $ids ): array {
		return array(
			array( 'blog_id' => $ids['shop'], 'domain' => 'shop.wenpai.org', 'active' => 1, 'days' => 142 ),
			array( 'blog_id' => $ids['east'] ?? $ids['main'], 'domain' => 'east.wenpai.org', 'active' => 1, 'days' => 86 ),
			array( 'blog_id' => $ids['docs'] ?? $ids['main'], 'domain' => 'docs.wenpai.org', 'active' => 1, 'days' => 118 ),
			array( 'blog_id' => $ids['global'] ?? $ids['main'], 'domain' => 'global.wenpai.org', 'active' => 1, 'days' => 9 ),
		);
	}

	/**
	 * Builds realistic multi-currency commerce ledger order rows.
	 *
	 * @param array<string, int> $ids Site slug -> blog ID map.
	 * @return array<int, array<int, mixed>>
	 */
	public static function commerce_orders( array $ids ): array {
		$shop = $ids['shop'];
		$east = $ids['east'] ?? $shop;
		$sth  = $ids['south'] ?? $shop;
		$glb  = $ids['global'] ?? $shop;

		return array(
			array( $shop, 900101, 'completed', 'CNY', 1280000, 0, 1 ),
			array( $shop, 900102, 'completed', 'CNY', 960000, 0, 2 ),
			array( $shop, 900103, 'completed', 'CNY', 1150000, 0, 3 ),
			array( $shop, 900104, 'processing', 'CNY', 842000, 0, 4 ),
			array( $shop, 900105, 'completed', 'CNY', 1420000, 0, 6 ),
			array( $shop, 900106, 'refunded', 'CNY', 560000, 120000, 8 ),
			array( $shop, 900107, 'completed', 'CNY', 750000, 0, 10 ),
			array( $east, 900108, 'completed', 'CNY', 880000, 0, 1 ),
			array( $east, 900109, 'completed', 'CNY', 1040000, 0, 3 ),
			array( $east, 900110, 'processing', 'CNY', 768000, 0, 5 ),
			array( $east, 900111, 'completed', 'CNY', 620000, 0, 9 ),
			array( $east, 900112, 'completed', 'CNY', 620000, 0, 12 ),
			array( $sth, 900113, 'completed', 'CNY', 795000, 0, 2 ),
			array( $sth, 900114, 'processing', 'CNY', 690000, 0, 5 ),
			array( $sth, 900115, 'completed', 'CNY', 680000, 0, 11 ),
			array( $glb, 900116, 'completed', 'USD', 268000, 0, 2 ),
			array( $glb, 900117, 'completed', 'USD', 218000, 0, 7 ),
		);
	}

	/**
	 * Builds commerce site options (settings, price snapshots, promos, checkout probe, risk audit).
	 *
	 * @param array<string, int> $ids Site slug -> blog ID map.
	 * @return array<string, array<string, mixed>>
	 */
	public static function commerce_options( array $ids ): array {
		$now_gmt = gmdate( 'Y-m-d H:i:s' );
		$shop    = $ids['shop'];
		$east    = $ids['east'] ?? $shop;
		$sth     = $ids['south'] ?? $shop;
		$glb     = $ids['global'] ?? $shop;

		return array(
			'wpmu_commerce_settings'          => array(
				'central_warehouse_enabled' => true,
				'store_groups'              => array(
					'国内直营'  => array( $shop, $east, $sth ),
					'跨境独立站' => array( $glb ),
				),
			),
			'wpmu_commerce_price_snapshots'   => array(
				'ps_20261224_a1' => array(
					'snapshot_id' => 'ps_20261224_a1',
					'price_field' => 'sale_price',
					'status'      => 'completed',
					'created_gmt' => gmdate( 'Y-m-d H:i:s', time() - 86400 ),
					'items'       => array( array( 'sku' => 'WP-PRO-01' ), array( 'sku' => 'WP-ENT-02' ), array( 'sku' => 'WP-CLD-03' ) ),
				),
			),
			'wpmu_commerce_scheduled_promos'  => array(
				'pr_202612_winter' => array(
					'promo_id'           => 'pr_202612_winter',
					'campaign_name'      => '年终企业会员专享价',
					'status'             => 'active',
					'target_blog_ids'    => array( $shop, $east, $sth ),
					'affected_sku_count' => 14,
					'start_at_gmt'       => gmdate( 'Y-m-d H:i:s', time() - 172800 ),
					'end_at_gmt'         => gmdate( 'Y-m-d H:i:s', time() + 604800 ),
				),
			),
			'wpmu_commerce_last_probe_cache'  => array(
				'checked_at'          => $now_gmt,
				'audited_store_count' => 4,
				'counts'              => array( 'green' => 3, 'yellow' => 1, 'red' => 0 ),
				'stores'              => array(
					array( 'blog_id' => $shop, 'level' => 'green', 'level_label_zh' => '绿灯就绪', 'checks' => array( 'active_gateway_count' => 3, 'active_shipping_zone_count' => 4, 'purchasable_product_count' => 36 ), 'summary_zh' => '支付宝、微信与对公转账均已就绪' ),
					array( 'blog_id' => $east, 'level' => 'green', 'level_label_zh' => '绿灯就绪', 'checks' => array( 'active_gateway_count' => 2, 'active_shipping_zone_count' => 3, 'purchasable_product_count' => 24 ), 'summary_zh' => '结账链路与运费区校验正常' ),
					array( 'blog_id' => $sth, 'level' => 'yellow', 'level_label_zh' => '黄灯提醒', 'checks' => array( 'active_gateway_count' => 2, 'active_shipping_zone_count' => 1, 'purchasable_product_count' => 18 ), 'summary_zh' => '建议补充华南跨省包邮运费区' ),
					array( 'blog_id' => $glb, 'level' => 'green', 'level_label_zh' => '绿灯就绪', 'checks' => array( 'active_gateway_count' => 2, 'active_shipping_zone_count' => 2, 'purchasable_product_count' => 12 ), 'summary_zh' => '美元收款与国际物流配置正常' ),
				),
			),
			'wpmu_commerce_last_risk_cache'   => array(
				'checked_at' => $now_gmt,
				'summary_zh' => '已扫描 4 家分店，发现 1 项待付款超时提醒。',
				'stores'     => array(
					array( 'blog_id' => $shop, 'orders_scanned' => 7, 'risk_flags' => array(), 'summary_zh' => '订单交易状态正常' ),
					array( 'blog_id' => $east, 'orders_scanned' => 5, 'risk_flags' => array(), 'summary_zh' => '订单交易状态正常' ),
					array( 'blog_id' => $sth, 'orders_scanned' => 3, 'risk_flags' => array( 'pending_timeout' ), 'summary_zh' => '存在 1 笔待付款超 60 分钟订单' ),
					array( 'blog_id' => $glb, 'orders_scanned' => 2, 'risk_flags' => array(), 'summary_zh' => '订单交易状态正常' ),
				),
			),
		);
	}

	/**
	 * Builds core, provision, and sync option payloads.
	 *
	 * @param array<string, int> $ids Site slug -> blog ID map.
	 * @return array<string, array<mixed>>
	 */
	public static function governance_provision_sync_options( array $ids ): array {
		$now  = time();
		$main = $ids['main'];
		$shop = $ids['shop'];
		$east = $ids['east'] ?? $shop;
		$sth  = $ids['south'] ?? $shop;
		$docs = $ids['docs'] ?? $main;

		return array(
			'wpbee_connect_protected_blogs' => array_values( array_unique( array( $main, $shop ) ) ),
			'wpmu_core_plugin_rules'        => array(
				'auto_activate' => array( 'wp-china-yes/wp-china-yes.php', 'wpavatar/wpavatar.php' ),
				'allowed'       => array( 'wpmind/wpmind.php' ),
				'forbidden'     => array( 'hello.php' ),
			),
			'wpmu_core_policy'              => array(
				'required_plugins'  => array( 'wp-china-yes/wp-china-yes.php' ),
				'forbidden_plugins' => array( 'hello.php' ),
			),
			'wpmu_core_jobs'                => array(
				'wpmu_20261225_audit01' => array(
					'job_id'     => 'wpmu_20261225_audit01',
					'type'       => 'policy_drift_audit',
					'status'     => 'completed',
					'progress'   => array( 'completed' => 6, 'total' => 6, 'percent' => 100 ),
					'meta'       => array( 'scope' => 'all_sites' ),
					'summary'    => array( 'clean' => 6, 'drifted' => 0 ),
					'errors'     => array(),
					'created_by' => 1,
					'created_at' => $now - 7200,
					'updated_at' => $now - 7140,
				),
				'wpmu_20261224_plug02'  => array(
					'job_id'     => 'wpmu_20261224_plug02',
					'type'       => 'plugin_batch_activate',
					'status'     => 'completed',
					'progress'   => array( 'completed' => 4, 'total' => 4, 'percent' => 100 ),
					'meta'       => array( 'plugin' => 'wpavatar/wpavatar.php' ),
					'summary'    => array( 'activated' => 4 ),
					'errors'     => array(),
					'created_by' => 1,
					'created_at' => $now - 54000,
					'updated_at' => $now - 53820,
				),
			),
			'wpmu_core_audit_log'           => array(
				array( 'event' => 'protected_blogs_updated', 'actor' => 1, 'time' => $now - 3600, 'details' => array( 'blogs' => array( $main, $shop ) ) ),
				array( 'event' => 'policy_drift_audit_completed', 'actor' => 1, 'time' => $now - 7140, 'details' => array( 'sites' => 6 ) ),
			),
			'wpmu_provision_blueprints'     => array(
				'east-retail-hub' => array(
					'id'               => 'east-retail-hub',
					'name'             => 'Regional Retail Store',
					'name_zh'          => '区域零售门店',
					'template_blog_id' => $shop,
					'theme_strategy'   => 'fixed',
					'default_theme'    => 'twentytwentyfive',
					'plugins_activate' => array( 'wp-china-yes/wp-china-yes.php' ),
					'leaf_pack'        => 'L1',
					'description_zh'   => '预置门店首页结构、导航与商城基础配置。',
					'builtin'          => false,
				),
				'enterprise-docs' => array(
					'id'               => 'enterprise-docs',
					'name'             => 'Enterprise Docs Hub',
					'name_zh'          => '企业知识文档站',
					'template_blog_id' => $docs,
					'theme_strategy'   => 'fixed',
					'default_theme'    => 'twentytwentyfive',
					'plugins_activate' => array(),
					'leaf_pack'        => 'L0',
					'description_zh'   => '适用于产品手册、帮助中心与技术文档目录。',
					'builtin'          => false,
				),
			),
			'wpmu_provision_jobs'           => array(
				'prov_20261225_b1' => array(
					'job_id'     => 'prov_20261225_b1',
					'type'       => 'batch_create',
					'status'     => 'completed',
					'progress'   => array( 'completed' => 2, 'total' => 2, 'percent' => 100 ),
					'meta'       => array( 'title' => '华东与华南区域新站开通', 'blueprint' => 'east-retail-hub' ),
					'summary'    => array( 'created' => 2 ),
					'errors'     => array(),
					'created_at' => $now - 14400,
					'updated_at' => $now - 14200,
				),
				'prov_20261225_c2' => array(
					'job_id'     => 'prov_20261225_c2',
					'type'       => 'clone_site',
					'status'     => 'running',
					'progress'   => array( 'completed' => 3, 'total' => 4, 'percent' => 75 ),
					'meta'       => array( 'title' => '出海独立站多语模板同步', 'blueprint' => 'global-multilingual' ),
					'summary'    => array(),
					'errors'     => array(),
					'created_at' => $now - 900,
					'updated_at' => $now - 120,
				),
			),
			'wpmu_sync_modules'             => array(
				'design'    => true,
				'settings'  => true,
				'media'     => true,
				'users'     => true,
				'broadcast' => false,
			),
			'wpmu_sync_jobs'                => array(
				'sync_20261225_d1' => array(
					'job_id'          => 'sync_20261225_d1',
					'module'          => 'design',
					'status'          => 'completed',
					'mode'            => 'wp_cron',
					'source_blog_id'  => $main,
					'target_blog_ids' => array( $shop, $east, $sth, $docs ),
					'total_sites'     => 4,
					'processed_sites' => 4,
					'failed_sites'    => 0,
					'created_at'      => gmdate( 'c', $now - 10800 ),
					'updated_at'      => gmdate( 'c', $now - 10680 ),
				),
				'sync_20261224_s2' => array(
					'job_id'          => 'sync_20261224_s2',
					'module'          => 'settings',
					'status'          => 'completed',
					'mode'            => 'wp_cron',
					'source_blog_id'  => $main,
					'target_blog_ids' => array( $east, $sth ),
					'total_sites'     => 2,
					'processed_sites' => 2,
					'failed_sites'    => 0,
					'created_at'      => gmdate( 'c', $now - 46800 ),
					'updated_at'      => gmdate( 'c', $now - 46740 ),
				),
			),
			'wpmu_sync_snapshots'           => array(
				'snap_20261225_east'  => array(
					'snapshot_id' => 'snap_20261225_east',
					'job_id'      => 'sync_20261225_d1',
					'module'      => 'design',
					'blog_id'     => $east,
					'created_ts'  => $now - 10700,
					'expires_ts'  => $now + 2581300,
					'created_at'  => gmdate( 'c', $now - 10700 ),
					'expires_at'  => gmdate( 'c', $now + 2581300 ),
					'restored_at' => null,
					'state'       => array( 'options' => array( 'blogname' => '华东分站' ) ),
				),
				'snap_20261225_south' => array(
					'snapshot_id' => 'snap_20261225_south',
					'job_id'      => 'sync_20261224_s2',
					'module'      => 'settings',
					'blog_id'     => $sth,
					'created_ts'  => $now - 46750,
					'expires_ts'  => $now + 2545250,
					'created_at'  => gmdate( 'c', $now - 46750 ),
					'expires_at'  => gmdate( 'c', $now + 2545250 ),
					'restored_at' => null,
					'state'       => array( 'options' => array( 'timezone_string' => 'Asia/Shanghai' ) ),
				),
				'snap_20261224_docs'  => array(
					'snapshot_id' => 'snap_20261224_docs',
					'job_id'      => 'sync_20261225_d1',
					'module'      => 'design',
					'blog_id'     => $docs,
					'created_ts'  => $now - 86400,
					'expires_ts'  => $now + 2505600,
					'created_at'  => gmdate( 'c', $now - 86400 ),
					'expires_at'  => gmdate( 'c', $now + 2505600 ),
					'restored_at' => gmdate( 'c', $now - 43200 ),
					'state'       => array( 'options' => array( 'blogname' => '企业文档中心' ) ),
				),
			),
		);
	}
}
