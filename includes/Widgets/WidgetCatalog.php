<?php
/**
 * Built-in preset and widget metadata catalog for WidgetRegistry.
 *
 * Keeps WidgetRegistry focused on gating, filtering, and resolution while staying well
 * under the 400-line file budget.
 *
 * @package WPMU_Dashboard\Widgets
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Widgets;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Provides declarative built-in presets and composable widget definitions.
 */
final class WidgetCatalog {

	/**
	 * Returns built-in presets across WenPai open-source and Weixiaoduo commercial tiers.
	 *
	 * @param array<int, string>   $allowed_commercial Allowed commercial preset slugs.
	 * @param array<string, mixed> $account            Weixiaoduo account status map.
	 * @return array<string, array<string, mixed>>
	 */
	public static function built_in_presets( array $allowed_commercial, array $account ): array {
		$lock_msg = ! empty( $account['connected'] )
			? __( '当前账号未开放此预设', 'wp-multisite-dashboard' )
			: __( '需连接薇晓朵账号', 'wp-multisite-dashboard' );

		return array(
			'standard'   => array(
				'id'              => 'standard',
				'tier'            => 'wenpai',
				'name'            => __( '标准版', 'wp-multisite-dashboard' ),
				'group_label'     => __( '文派多站点', 'wp-multisite-dashboard' ),
				'description'     => __( '精简全网概览、活跃趋势、站点健康与快捷启动台，与多站点套件挂件自然协同。', 'wp-multisite-dashboard' ),
				'network_widgets' => array( 'kpi_strip', 'network_activity_chart', 'health_ring_anomalies', 'site_launchpad', 'wpmu_directory_overview' ),
				'subsite_widgets' => array( 'store_kpi_strip', 'quick_shortcuts', 'pending_queue', 'hq_notice_support' ),
				'unlocked'        => true,
				'lock_reason'     => '',
			),
			'ops'        => array(
				'id'              => 'ops',
				'tier'            => 'wenpai',
				'name'            => __( '运维增强版', 'wp-multisite-dashboard' ),
				'group_label'     => __( '文派多站点', 'wp-multisite-dashboard' ),
				'description'     => __( '强化异常站点告警、运行环境、运维待办与生态服务诊断，面向多站点运维团队。', 'wp-multisite-dashboard' ),
				'network_widgets' => array( 'kpi_strip', 'health_ring_anomalies', 'recent_jobs', 'network_todo', 'ecosystem_status', 'recent_network_activity', 'site_launchpad', 'wpmu_directory_overview' ),
				'subsite_widgets' => array( 'store_kpi_strip', 'pending_queue', 'quick_shortcuts', 'hq_notice_support' ),
				'unlocked'        => true,
				'lock_reason'     => '',
			),
			'enterprise' => array(
				'id'              => 'enterprise',
				'tier'            => 'weixiaoduo',
				'name'            => __( '企业站群版', 'wp-multisite-dashboard' ), // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
				'group_label'     => __( '薇晓朵站群', 'wp-multisite-dashboard' ), // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
				'description'     => __( '总部通知、品牌白标工作台与标准化客户快捷导航，面向集团与代理商交付。', 'wp-multisite-dashboard' ),
				'network_widgets' => array( 'kpi_strip', 'network_activity_chart', 'health_ring_anomalies', 'site_launchpad', 'wpmu_directory_overview', 'announcement_board', 'quick_links', 'ai_daily_brief' ),
				'subsite_widgets' => array( 'store_kpi_strip', 'quick_shortcuts', 'pending_queue', 'hq_notice_support' ),
				'unlocked'        => in_array( 'enterprise', $allowed_commercial, true ),
				'lock_reason'     => $lock_msg,
			),
			'commerce'   => array(
				'id'              => 'commerce',
				'tier'            => 'weixiaoduo',
				'name'            => __( '电商与零售版', 'wp-multisite-dashboard' ),
				'group_label'     => __( '薇晓朵站群', 'wp-multisite-dashboard' ), // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
				'description'     => __( '面向多店铺网络，强化子站营收曲线、待处理订单与商品快捷入口。', 'wp-multisite-dashboard' ),
				'network_widgets' => array( 'kpi_strip', 'network_activity_chart', 'health_ring_anomalies', 'site_launchpad', 'wpmu_directory_overview', 'quick_links', 'ai_daily_brief' ),
				'subsite_widgets' => array( 'store_kpi_strip', 'store_revenue_chart', 'quick_shortcuts', 'pending_queue', 'hq_notice_support' ),
				'unlocked'        => in_array( 'commerce', $allowed_commercial, true ),
				'lock_reason'     => $lock_msg,
			),
			'multicity'  => array(
				'id'              => 'multicity',
				'tier'            => 'weixiaoduo',
				'name'            => __( '多城市分站版', 'wp-multisite-dashboard' ),
				'group_label'     => __( '薇晓朵站群', 'wp-multisite-dashboard' ), // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
				'description'     => __( '面向区域与多城市分站网络，聚焦分站健康巡检、批量任务与总部公告分发。', 'wp-multisite-dashboard' ),
				'network_widgets' => array( 'kpi_strip', 'health_ring_anomalies', 'site_launchpad', 'wpmu_directory_overview', 'network_activity_chart', 'recent_jobs', 'announcement_board', 'ai_daily_brief' ),
				'subsite_widgets' => array( 'store_kpi_strip', 'quick_shortcuts', 'pending_queue', 'hq_notice_support' ),
				'unlocked'        => in_array( 'multicity', $allowed_commercial, true ),
				'lock_reason'     => $lock_msg,
			),
		);
	}

	/**
	 * Returns all built-in composable widget definitions across network and subsite scopes.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function built_in_widgets(): array {
		return array(
			'kpi_strip'              => array(
				'id'          => 'kpi_strip',
				'scope'       => 'network',
				'title'       => __( '全网关键指标带', 'wp-multisite-dashboard' ),
				'description' => __( '总站点数、异常关注、活跃用户与网络插件概览。', 'wp-multisite-dashboard' ),
				'category'    => 'overview',
				'span'        => 'full',
			),
			'network_activity_chart' => array(
				'id'          => 'network_activity_chart',
				'scope'       => 'network',
				'title'       => __( '全网活跃趋势', 'wp-multisite-dashboard' ),
				'description' => __( '平滑曲线图与 24 站点实时健康脉搏刻度。', 'wp-multisite-dashboard' ),
				'category'    => 'insights',
				'span'        => 'wide',
			),
			'health_ring_anomalies'  => array(
				'id'          => 'health_ring_anomalies',
				'scope'       => 'network',
				'title'       => __( '站点健康', 'wp-multisite-dashboard' ),
				'description' => __( '分段健康环图与优先待处理异常站点列表。', 'wp-multisite-dashboard' ),
				'category'    => 'insights',
				'span'        => 'narrow',
			),
			'site_launchpad'         => array(
				'id'          => 'site_launchpad',
				'scope'       => 'network',
				'title'       => __( '站点快捷启动台', 'wp-multisite-dashboard' ),
				'description' => __( '星标与高频站点矩阵，支持快速进入后台或侧栏速览。', 'wp-multisite-dashboard' ),
				'category'    => 'operations',
				'span'        => 'wide',
			),
			'ai_daily_brief'         => array(
				'id'          => 'ai_daily_brief',
				'scope'       => 'network',
				'title'       => __( '每日巡检简报', 'wp-multisite-dashboard' ),
				'description' => __( '连接文派心思或 WordPress AI 连接器，自动汇总全网异常与建议。', 'wp-multisite-dashboard' ),
				'category'    => 'intelligence',
				'span'        => 'narrow',
			),
			'recent_jobs'            => array(
				'id'          => 'recent_jobs',
				'scope'       => 'network',
				'title'       => __( '后台任务', 'wp-multisite-dashboard' ),
				'description' => __( '快照刷新与多站点批处理作业执行记录。', 'wp-multisite-dashboard' ),
				'category'    => 'operations',
				'span'        => 'full',
			),
			'announcement_board'     => array(
				'id'          => 'announcement_board',
				'scope'       => 'network',
				'title'       => __( '全网公告看板', 'wp-multisite-dashboard' ),
				'description' => __( '向全部子站管理员同步发布的维护通知与运营提醒。', 'wp-multisite-dashboard' ),
				'category'    => 'workspace',
				'span'        => 'half',
			),
			'quick_links'            => array(
				'id'          => 'quick_links',
				'scope'       => 'network',
				'title'       => __( '自定义快捷入口', 'wp-multisite-dashboard' ),
				'description' => __( '统一配置的文档、工单与常用业务直达链接。', 'wp-multisite-dashboard' ),
				'category'    => 'workspace',
				'span'        => 'half',
			),
			'ecosystem_status'       => array(
				'id'          => 'ecosystem_status',
				'scope'       => 'network',
				'title'       => __( '组件联动状态', 'wp-multisite-dashboard' ),
				'description' => __( '多站点核心、白标与智能简报组件的连接与运行状态。', 'wp-multisite-dashboard' ),
				'category'    => 'operations',
				'span'        => 'full',
			),
			'server_environment'     => array(
				'id'          => 'server_environment',
				'scope'       => 'network',
				'title'       => __( '运行环境与版本', 'wp-multisite-dashboard' ),
				'description' => __( 'WordPress、PHP、数据库引擎、内存上限与对象缓存状态一览。', 'wp-multisite-dashboard' ),
				'category'    => 'operations',
				'span'        => 'half',
			),
			'network_todo'           => array(
				'id'          => 'network_todo',
				'scope'       => 'network',
				'title'       => __( '运维备忘', 'wp-multisite-dashboard' ),
				'description' => __( '轻量网络级巡检备忘清单，支持回车新增与勾选完成。', 'wp-multisite-dashboard' ),
				'category'    => 'workspace',
				'span'        => 'half',
			),
			'recent_network_activity' => array(
				'id'          => 'recent_network_activity',
				'scope'       => 'network',
				'title'       => __( '近期跨站更新', 'wp-multisite-dashboard' ),
				'description' => __( '按最近活跃时间汇总全网子站更新动态（零跨站循环查询）。', 'wp-multisite-dashboard' ),
				'category'    => 'insights',
				'span'        => 'half',
			),
			'storage_quota_overview' => array(
				'id'          => 'storage_quota_overview',
				'scope'       => 'network',
				'title'       => __( '存储空间与上传策略', 'wp-multisite-dashboard' ),
				'description' => __( '查看网络单站上传限额与单文件大小策略，避免实时扫盘超时。', 'wp-multisite-dashboard' ),
				'category'    => 'operations',
				'span'        => 'half',
			),
			'store_kpi_strip'        => array(
				'id'          => 'store_kpi_strip',
				'scope'       => 'subsite',
				'title'       => __( '子站关键指标带', 'wp-multisite-dashboard' ),
				'description' => __( '自适应展示店铺经营数据或内容发布概览。', 'wp-multisite-dashboard' ),
				'category'    => 'overview',
				'span'        => 'full',
			),
			'store_revenue_chart'    => array(
				'id'          => 'store_revenue_chart',
				'scope'       => 'subsite',
				'title'       => __( '近 7 日活跃与营收趋势', 'wp-multisite-dashboard' ),
				'description' => __( '平滑曲线图，自动适配 WooCommerce 订单或内容更新频次。', 'wp-multisite-dashboard' ),
				'category'    => 'insights',
				'span'        => 'wide',
			),
			'quick_shortcuts'        => array(
				'id'          => 'quick_shortcuts',
				'scope'       => 'subsite',
				'title'       => __( '常用工作快捷入口', 'wp-multisite-dashboard' ),
				'description' => __( '针对日常高频操作的平齐直达网格。', 'wp-multisite-dashboard' ),
				'category'    => 'workspace',
				'span'        => 'narrow',
			),
			'pending_queue'          => array(
				'id'          => 'pending_queue',
				'scope'       => 'subsite',
				'title'       => __( '待办事项列表', 'wp-multisite-dashboard' ),
				'description' => __( '待处理订单、待审评论或最新草稿一览。', 'wp-multisite-dashboard' ),
				'category'    => 'operations',
				'span'        => 'wide',
			),
			'hq_notice_support'      => array(
				'id'          => 'hq_notice_support',
				'scope'       => 'subsite',
				'title'       => __( '总部公告', 'wp-multisite-dashboard' ),
				'description' => __( '展示总部通知、专属联系方式与策略透明度说明。', 'wp-multisite-dashboard' ),
				'category'    => 'workspace',
				'span'        => 'narrow',
			),
		);
	}
}
