<?php
/**
 * Phase 2 unit tests: AccountGate (Scheme 1), WidgetRegistry, RestController IDOR/auth,
 * ChartRenderer, NetworkWidgets/SubsiteWidgets white-label zero-leak, SiteSwitcher S6, RoleIsolation.
 *
 * @package WPMU_Dashboard\Tests
 */

use WPMU_Dashboard\Admin\RoleIsolation;
use WPMU_Dashboard\Admin\SettingsPage;
use WPMU_Dashboard\Admin\SettingsToolsTabs;
use WPMU_Dashboard\Admin\SiteSwitcher;
use WPMU_Dashboard\Core\Migration;
use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Core\Plugin;
use WPMU_Dashboard\Core\UserPreferences;
use WPMU_Dashboard\Data\SnapshotRunner;
use WPMU_Dashboard\Data\StandaloneProvider;
use WPMU_Dashboard\Ecosystem\AccountGate;
use WPMU_Dashboard\Ecosystem\SuiteIntegration;
use WPMU_Dashboard\Rest\RestController;
use WPMU_Dashboard\Widgets\ChartRenderer;
use WPMU_Dashboard\Widgets\NetworkWidgets;
use WPMU_Dashboard\Widgets\SubsiteWidgets;
use WPMU_Dashboard\Widgets\WidgetRegistry;

function wpmud_test_phase2_presets_and_account_gate( callable $assert ): void {
	WPMUD_Test_State::reset();
	Migration::run();

	$suite    = new SuiteIntegration();
	$gate     = new AccountGate( $suite );
	$registry = new WidgetRegistry( $gate );

	// 1. Default installation: disconnected from weixiaoduo.com -> pure WenPai open-source presets only.
	$status = $gate->get_wxd_account_status();
	$assert( false === $status['connected'], 'AccountGate defaults to disconnected weixiaoduo.com account' );
	$assert( array() === $gate->get_allowed_commercial_editions(), 'No commercial editions allowed when disconnected' );

	$presets = $registry->get_presets();
	$assert( true === $presets['standard']['unlocked'] && true === $presets['ops']['unlocked'], 'WenPai open-source presets (standard, ops) are unlocked by default' );
	$assert( false === $presets['enterprise']['unlocked'] && false === $presets['commerce']['unlocked'] && false === $presets['multicity']['unlocked'], 'Weixiaoduo commercial presets are locked when disconnected' );

	// Server-side Scheme 1 enforcement rejects commercial presets when disconnected.
	$blocked = $registry->apply_preset( 'commerce' );
	$assert( is_wp_error( $blocked ) && 'wpmud_account_required' === $blocked->get_error_code(), 'Server rejects commercial preset when weixiaoduo.com disconnected' );

	// Open-source preset `ops` succeeds and updates widget_layout.
	$ok_ops = $registry->apply_preset( 'ops' );
	$assert( is_array( $ok_ops ) && 'ops' === $ok_ops['active_preset'], 'Open-source ops preset applies cleanly' );

	// 2. Connect weixiaoduo.com account -> all 3 commercial presets unlock under Scheme 1.
	WPMUD_Test_State::$site_options['weixiaoduo_account_binding'] = array(
		'connected' => true,
		'email'     => 'ops@example.com',
	);
	$connected = $gate->get_wxd_account_status();
	$assert( true === $connected['connected'] && 'ops@example.com' === $connected['account_label'], 'AccountGate detects connected weixiaoduo_account_binding' );
	$assert( 3 === count( $gate->get_allowed_commercial_editions() ), 'Scheme 1 unlocks all 3 commercial presets once connected' );

	$ok_comm = $registry->apply_preset( 'commerce' );
	$assert( is_array( $ok_comm ) && 'commerce' === $ok_comm['active_preset'], 'Commercial commerce preset applies cleanly when connected' );
	$assert( in_array( 'store_revenue_chart', $ok_comm['widget_layout']['subsite'], true ), 'Commerce preset enables store_revenue_chart on subsites' );

	// 3. Future strict edition gating via `wpmu_dashboard_allowed_editions` filter.
	add_filter(
		'wpmu_dashboard_allowed_editions',
		static function (): array {
			return array( 'enterprise' );
		}
	);
	$restricted = $registry->apply_preset( 'multicity' );
	$assert( is_wp_error( $restricted ) && 'wpmud_edition_not_allowed' === $restricted->get_error_code(), 'wpmu_dashboard_allowed_editions restricts disallowed commercial preset' );
	$ok_ent = $registry->apply_preset( 'enterprise' );
	$assert( is_array( $ok_ent ) && 'enterprise' === $ok_ent['active_preset'], 'Allowed commercial preset still succeeds under edition filter' );

	// 4. Disconnecting later safely falls back active preset to `standard`.
	WPMUD_Test_State::$site_options['weixiaoduo_account_binding'] = array( 'connected' => false );
	$assert( 'standard' === $registry->get_active_preset_id(), 'Active commercial preset falls back to standard if account disconnects' );
}

function wpmud_test_phase2_widget_registry_and_zero_load( callable $assert ): void {
	WPMUD_Test_State::reset();
	Migration::run();

	$suite    = new SuiteIntegration();
	$gate     = new AccountGate( $suite );
	$registry = new WidgetRegistry( $gate );

	// Custom widget registration hook.
	add_filter(
		'wpmu_dashboard_widgets',
		static function ( array $widgets ): array {
			$widgets['custom_erp'] = array(
				'scope'       => 'network',
				'title'       => 'ERP Sync',
				'description' => 'Custom ERP widget',
				'span'        => 'half',
				'callback'    => static function (): void {
					echo '<p>ERP_WIDGET_OK</p>';
				},
			);
			return $widgets;
		}
	);
	$all = $registry->get_widgets( 'network' );
	$assert( isset( $all['custom_erp'] ), 'wpmu_dashboard_widgets filter registers custom composable widget' );

	// Disabled widgets execute zero queries/rendering.
	Options::update(
		array(
			'widget_layout' => array(
				'network' => array( 'kpi_strip', 'custom_erp' ),
				'subsite' => array( 'store_kpi_strip' ),
			),
		)
	);
	$active_net = $registry->get_active_widgets( 'network' );
	$assert( 2 === count( $active_net ) && 'kpi_strip' === $active_net[0]['id'] && 'custom_erp' === $active_net[1]['id'], 'WidgetRegistry respects explicit custom widget layout and order' );

	$runner   = new SnapshotRunner();
	$provider = new StandaloneProvider( $runner );
	$net_ui   = new NetworkWidgets( $provider, $registry, $suite, $gate );
	$html     = $net_ui->render_workspace_html();
	$assert( false !== strpos( $html, 'data-wpmud-widget="kpi_strip"' ), 'Enabled kpi_strip renders in network dashboard' );
	$assert( false !== strpos( $html, 'ERP_WIDGET_OK' ), 'Enabled custom widget callback renders cleanly' );
	$assert( false === strpos( $html, 'data-wpmud-widget="recent_jobs"' ), 'Disabled recent_jobs widget renders zero DOM' );
	$assert( false === strpos( $html, 'data-wpmud-widget="site_launchpad"' ), 'Disabled site_launchpad widget renders zero DOM' );
}

function wpmud_test_phase2_rest_auth_and_idor( callable $assert ): void {
	WPMUD_Test_State::reset();
	Migration::run();

	WPMUD_Test_State::$sites = array(
		1 => (object) array( 'blog_id' => 1, 'domain' => 'main.test', 'path' => '/', 'public' => 1, 'archived' => 0, 'spam' => 0, 'deleted' => 0, 'registered' => '2026-12-20 10:00:00', 'blogname' => 'Main' ),
		2 => (object) array( 'blog_id' => 2, 'domain' => 'shop.test', 'path' => '/', 'public' => 1, 'archived' => 0, 'spam' => 0, 'deleted' => 0, 'registered' => '2026-12-21 10:00:00', 'blogname' => 'Shop' ),
		3 => (object) array( 'blog_id' => 3, 'domain' => 'secret.test', 'path' => '/', 'public' => 1, 'archived' => 0, 'spam' => 0, 'deleted' => 0, 'registered' => '2026-12-22 10:00:00', 'blogname' => 'Secret' ),
	);
	WPMUD_Test_State::$user_blogs[7] = array(
		2 => (object) array( 'userblog_id' => 2, 'blogname' => 'Shop', 'domain' => 'shop.test', 'path' => '/', 'siteurl' => 'https://shop.test' ),
	);

	$suite    = new SuiteIntegration();
	$gate     = new AccountGate( $suite );
	$registry = new WidgetRegistry( $gate );
	$runner   = new SnapshotRunner();
	$provider = new StandaloneProvider( $runner );
	$rest     = new RestController( $provider, $runner, $registry, $gate );

	// 1. Unauthenticated caller fails closed with 401.
	WPMUD_Test_State::$logged_in = false;
	$unauth = $rest->can_search_sites();
	$assert( is_wp_error( $unauth ) && 'wpmud_unauthorized' === $unauth->get_error_code(), 'REST search blocks unauthenticated callers' );
	$unauth_net = $rest->can_manage_network_options();
	$assert( is_wp_error( $unauth_net ) && 'wpmud_unauthorized' === $unauth_net->get_error_code(), 'REST settings blocks unauthenticated callers' );

	// 2. Non-super-admin (user 7, member of blog 2 only) cannot inspect/star blog 3 (IDOR blocked) or apply presets.
	WPMUD_Test_State::$logged_in       = true;
	WPMUD_Test_State::$super_admin     = false;
	WPMUD_Test_State::$current_user_id = 7;
	WPMUD_Test_State::$caps            = array( 'read' => true, 'manage_options' => true );

	$idor_inspect = $rest->can_inspect_site( array( 'id' => 3 ) );
	$assert( is_wp_error( $idor_inspect ) && 'wpmud_forbidden' === $idor_inspect->get_error_code(), 'REST inspect blocks cross-site IDOR on blog 3' );
	$own_inspect = $rest->can_inspect_site( array( 'id' => 2 ) );
	$assert( true === $own_inspect, 'REST inspect allows member admin on own blog 2' );

	$idor_star = $rest->can_star_site( array( 'id' => 3 ) );
	$assert( is_wp_error( $idor_star ) && 'wpmud_forbidden' === $idor_star->get_error_code(), 'REST star blocks non-member blog 3' );

	$scoped_search = $rest->handle_sites_search( array( 'search' => '' ) );
	$assert( 1 === $scoped_search['total'] && 2 === $scoped_search['sites'][0]['blog_id'], 'REST search strictly scopes non-super-admin to own blogs' );

	$non_sa_preset = $rest->can_manage_network_options();
	$assert( is_wp_error( $non_sa_preset ) && 'wpmud_forbidden' === $non_sa_preset->get_error_code(), 'Non-super-admin blocked from changing presets' );

	// 3. Super admin can inspect, star, refresh, and save widgets; commercial preset still gated when disconnected.
	WPMUD_Test_State::$super_admin     = true;
	WPMUD_Test_State::$current_user_id = 1;
	WPMUD_Test_State::$caps            = array( 'manage_network' => true, 'manage_network_options' => true, 'read' => true );

	$star_on = $rest->handle_site_star( array( 'id' => 2 ) );
	$assert( true === $star_on['starred'] && in_array( 2, UserPreferences::get_starred_sites( 1 ), true ), 'Star toggle persists to UserPreferences' );
	$star_off = $rest->handle_site_star( array( 'id' => 2 ) );
	$assert( false === $star_off['starred'], 'Second star toggle removes site from starred list' );

	$denied_preset = $rest->handle_apply_preset( array( 'preset_id' => 'enterprise' ) );
	$assert( is_wp_error( $denied_preset ) && 'wpmud_account_required' === $denied_preset->get_error_code(), 'REST apply_preset enforces Scheme 1 account gate' );

	$saved_w = $rest->handle_save_widgets( array( 'scope' => 'network', 'widgets' => array( 'kpi_strip', 'site_launchpad', 'nonexistent' ) ) );
	$assert( true === $saved_w['ok'] && array( 'kpi_strip', 'site_launchpad' ) === $saved_w['widget_layout']['network'], 'REST save_widgets filters invalid widget IDs' );
}

function wpmud_test_phase2_whitelabel_charts_and_surfaces( callable $assert ): void {
	WPMUD_Test_State::reset();
	Migration::run();

	// Enable WPCY + white-label -> zero WenPai/WPMultisite/Weixiaoduo brand leak in workspace HTML.
	WPMUD_Test_State::$site_options['active_sitewide_plugins'] = array(
		'wp-china-yes/wp-china-yes.php' => time(),
	);
	Options::update(
		array(
			'whitelabel' => array(
				'enabled'      => true,
				'brand_name'   => '星云云控台',
				'accent_color' => '#0f766e',
				'footer_text'  => '星云数字化中心',
			),
		)
	);

	$suite    = new SuiteIntegration();
	$gate     = new AccountGate( $suite );
	$registry = new WidgetRegistry( $gate );
	$runner   = new SnapshotRunner();
	$provider = new StandaloneProvider( $runner );

	$brand = $gate->get_brand_identity();
	$assert( true === $brand['whitelabel_active'] && '星云云控台' === $brand['brand_name'] && true === $brand['hide_vendor_links'], 'White-label resolves custom brand identity when WPCY active' );

	$net_html = ( new NetworkWidgets( $provider, $registry, $suite, $gate ) )->render_workspace_html();
	$assert( false !== strpos( $net_html, '星云云控台' ), 'Network dashboard displays custom white-label brand' );
	$assert( false === strpos( $net_html, '文派' ) && false === strpos( $net_html, '薇晓朵' ), 'White-label network dashboard has zero vendor brand leak' );

	$sub_html = ( new SubsiteWidgets( $registry, $gate ) )->render_workspace_html();
	$assert( false === strpos( $sub_html, '文派' ) && false === strpos( $sub_html, '薇晓朵' ), 'White-label subsite dashboard has zero vendor brand leak' );

	// ChartRenderer SVG tests.
	$spline = ChartRenderer::render_smooth_spline( array( 4, 6, 9, 12 ), array( '12/20', '12/21', '12/22', '12/23' ), array( 1, 2, 3, 3 ), '个', 't1' );
	$assert( false !== strpos( $spline, '<svg' ) && false !== strpos( $spline, 'linearGradient' ) && false !== strpos( $spline, 'wpmud-end-dot' ), 'ChartRenderer outputs smooth SVG spline with gradient and endpoint' );

	$ring = ChartRenderer::render_segmented_ring( array( array( 'label' => '正常', 'count' => 10, 'tone' => 'ok' ) ), 10, '站点数' );
	$assert( false !== strpos( $ring, 'wpmud-ring-seg' ) && false !== strpos( $ring, '100%' ), 'ChartRenderer outputs segmented ring and legend' );

	// SiteSwitcher registers strictly 1 top-level Admin Bar node (S6).
	$bar_nodes = array();
	$fake_bar  = new class( $bar_nodes ) {
		public array $nodes;
		public function __construct( array &$nodes ) { $this->nodes = &$nodes; }
		public function add_node( array $args ): void { $this->nodes[] = $args; }
	};
	( new SiteSwitcher( $gate ) )->register_admin_bar_node( $fake_bar );
	$assert( 1 === count( $bar_nodes ) && 'wpmud-site-switcher' === $bar_nodes[0]['id'] && ! isset( $bar_nodes[0]['parent'] ), 'SiteSwitcher registers exactly 1 top-level Admin Bar node' );

	// RoleIsolation never restricts super admins, restricts configured client role.
	Options::update( array( 'role_isolation_enabled' => true, 'isolated_roles' => array( 'editor', 'shop_manager' ) ) );
	$iso = new RoleIsolation();
	WPMUD_Test_State::$super_admin = true;
	$assert( false === $iso->should_isolate_current_user( array( 'editor' ) ), 'RoleIsolation never isolates super admins' );
	WPMUD_Test_State::$super_admin = false;
	$assert( true === $iso->should_isolate_current_user( array( 'shop_manager' ) ), 'RoleIsolation isolates configured shop_manager role' );
	$assert( false === $iso->should_isolate_current_user( array( 'administrator' ) ), 'RoleIsolation does not isolate unconfigured roles' );

	// SettingsToolsTabs patch extraction.
	$patch = SettingsToolsTabs::extract_tab_patch( 'widgets', array( 'active_preset' => 'ops', 'network_widgets' => array( 'kpi_strip' ) ) );
	$assert( 'ops' === $patch['active_preset'] && array( 'kpi_strip' ) === $patch['widget_layout']['network'], 'SettingsToolsTabs extracts widgets tab patch accurately' );

	// SuiteMenuCollector: top-level hub slug matching & submenu absorption.
	$assert( \WPMU_Dashboard\Admin\SuiteMenuCollector::matches_suite_slug( 'wpmultisite-core' ), 'SuiteMenuCollector matches wpmultisite-core' );
	$assert( \WPMU_Dashboard\Admin\SuiteMenuCollector::matches_suite_slug( 'wp-domain-mapping' ), 'SuiteMenuCollector matches wp-domain-mapping' );
	$assert( \WPMU_Dashboard\Admin\SuiteMenuCollector::matches_suite_slug( 'multisite-batch-create' ), 'SuiteMenuCollector matches multisite-* prefix' );
	$assert( ! \WPMU_Dashboard\Admin\SuiteMenuCollector::matches_suite_slug( 'wpmud-settings' ), 'SuiteMenuCollector never absorbs hub itself' );
	$assert( ! \WPMU_Dashboard\Admin\SuiteMenuCollector::matches_suite_slug( 'wp-china-yes' ), 'SuiteMenuCollector does not absorb non-multisite ecosystem plugins' );
	$GLOBALS['menu']          = array( 60 => array( '批量建站', 'manage_network', 'multisite-batch-create', '批量建站' ) );
	$GLOBALS['submenu']       = array(
		'wpmud-settings' => array( array( '仪表盘设置', 'manage_network_options', 'wpmud-settings', '文派多站点' ) ),
		'settings.php'   => array( array( '多站点核心', 'manage_network_options', 'wpmultisite-core', '多站点核心' ) ),
		'sites.php'      => array( array( '多站点蓝图', 'manage_network_options', 'wpmultisite-provision', '多站点蓝图' ) ),
	);
	$GLOBALS['_parent_pages'] = array();
	\WPMU_Dashboard\Admin\SuiteMenuCollector::collect_suite_submenus();
	$absorbed_slugs = array_column( $GLOBALS['submenu']['wpmud-settings'], 2 );
	$assert( in_array( 'wpmultisite-core', $absorbed_slugs, true ) && in_array( 'wpmultisite-provision', $absorbed_slugs, true ) && in_array( 'multisite-batch-create', $absorbed_slugs, true ), 'SuiteMenuCollector absorbs active suite plugins into wpmud-settings submenus' );
	$assert( empty( $GLOBALS['menu'] ) && empty( $GLOBALS['submenu']['settings.php'] ) && empty( $GLOBALS['submenu']['sites.php'] ), 'SuiteMenuCollector removes absorbed items from old menus' );
	$assert( 'wpmud-settings' === ( $GLOBALS['_parent_pages']['wpmultisite-core'] ?? '' ), 'SuiteMenuCollector rebinds _parent_pages to hub slug' );

	// Wave 1 regressions: CoreBridgeProvider jobs/blogname mapping, mb_substr initials, child submenu preservation & export keys.
	$GLOBALS['menu']    = array( 62 => array( '蓝图建站', 'manage_network', 'wpmultisite-demo', '蓝图建站' ) );
	$GLOBALS['submenu'] = array(
		'wpmud-settings'   => array( array( '仪表盘设置', 'manage_network_options', 'wpmud-settings', '文派多站点' ) ),
		'wpmultisite-demo' => array(
			array( '蓝图建站', 'manage_network', 'wpmultisite-demo', '蓝图建站' ),
			array( '模板市场', 'manage_network', 'wpmultisite-demo-tpl', '模板市场' ),
		),
	);
	\WPMU_Dashboard\Admin\SuiteMenuCollector::collect_suite_submenus();
	$demo_slugs = array_column( $GLOBALS['submenu']['wpmud-settings'], 2 );
	$assert( in_array( 'wpmultisite-demo-tpl', $demo_slugs, true ), 'SuiteMenuCollector preserves distinct child submenus on top-level absorption' );
	$assert( ! \WPMU_Dashboard\Admin\SuiteMenuCollector::matches_suite_slug( 'wpmu-dev-dashboard' ), 'SuiteMenuCollector does not hijack unrelated wpmu-* third-party plugins' );
	$assert( is_file( dirname( __DIR__ ) . '/assets/css/switcher.css' ), 'Lightweight switcher.css extracted for global wp-admin enqueue' );
	$imp_clean = ( new \WPMU_Dashboard\Security\SettingsExportImport() )->validate_and_sanitize_payload( (string) json_encode( array( 'schema' => \WPMU_Dashboard\Security\SettingsExportImport::SCHEMA_ID, 'settings' => array( 'active_preset' => 'ops', 'widget_layout' => array( 'network' => array( 'kpi_strip' ) ) ) ) ) );
	$assert( is_array( $imp_clean ) && 'ops' === ( $imp_clean['active_preset'] ?? '' ), 'SettingsExportImport preserves active_preset and widget_layout' );

	// Dual-brand terminology: open_source (文派多站点) vs weixiaoduo_commercial (薇晓朵站群/站群/店群).
	$term_gate = new \WPMU_Dashboard\Ecosystem\AccountGate( $suite );
	$term      = new \WPMU_Dashboard\Ecosystem\BrandTerminology( $term_gate );
	$os_ctx    = $term->get_context();
	$assert( 'open_source' === $os_ctx['edition'] && '文派多站点' === $os_ctx['brand_name'] && '多站点' === $os_ctx['suite_term'], 'BrandTerminology defaults to open-source 文派多站点' );
	WPMUD_Test_State::$site_options[ \WPMU_Dashboard\Ecosystem\WeixiaoduoConnectClient::OPTION_KEY ] = array( 'connected' => true, 'email' => 'vip@weixiaoduo.com' );
	$cm_ctx = $term->get_context();
	$assert( 'weixiaoduo_commercial' === $cm_ctx['edition'] && '薇晓朵站群' === $cm_ctx['brand_name'] && '站群' === $cm_ctx['suite_term'] && '店群' === $cm_ctx['commerce_term'], 'BrandTerminology switches to 薇晓朵站群/站群/店群 when connected to Weixiaoduo.com' );
	$cm_disp = $term->filter_plugin_display( array( 'name' => '文派多站点电商' ), 'wpmultisite-commerce' );
	$assert( '薇晓朵店群' === ( $cm_disp['name'] ?? '' ), 'BrandTerminology maps wpmultisite-commerce to 薇晓朵店群 in commercial edition' );
	$wl_disp = $term->filter_plugin_display( array( 'name' => '自有企业品牌', 'whitelabel' => true ), 'wpmultisite-commerce' );
	$assert( '自有企业品牌' === ( $wl_disp['name'] ?? '' ), 'Custom enterprise white-label takes precedence over commercial edition' );
	$assert( '薇晓朵站群与店群管理' === \WPMU_Dashboard\Ecosystem\BrandTerminology::adapt_copy( '文派多站点与多店铺管理', true ), 'BrandTerminology::adapt_copy converts 文派多站点/多店铺 to 薇晓朵站群/店群' );
	unset( WPMUD_Test_State::$site_options[ \WPMU_Dashboard\Ecosystem\WeixiaoduoConnectClient::OPTION_KEY ] );

	// Ecosystem status widget lists all 5 essential components (including wpbee & domain mapping).
	$eco_html = \WPMU_Dashboard\Widgets\NetworkExtraWidgets::render_ecosystem_status_body( $suite, '#', array( 'hide_vendor_links' => false ) );
	$assert(
		false !== strpos( $eco_html, '文派多站点核心' )
		&& false !== strpos( $eco_html, '文派多站点域名绑定' )
		&& false !== strpos( $eco_html, '文派小蜜蜂' )
		&& false !== strpos( $eco_html, '文派叶子白标能力' )
		&& false !== strpos( $eco_html, '文派心思 / 站内 AI 连接器' ),
		'Ecosystem status card displays all 5 required components including wpbee and domain mapping'
	);
	$eco_wl = \WPMU_Dashboard\Widgets\NetworkExtraWidgets::render_ecosystem_status_body( $suite, '#', array( 'hide_vendor_links' => true ) );
	$assert(
		false !== strpos( $eco_wl, '核心治理联动' )
		&& false !== strpos( $eco_wl, '多站点域名绑定' )
		&& false !== strpos( $eco_wl, '多站点远程运维连接器' )
		&& false === strpos( $eco_wl, '文派' ),
		'Ecosystem status card neutralizes all 5 labels under white-label mode'
	);

	// Ecosystem-contributed widget registration contract (e.g. wp-domain-mapping subsite widget).
	WidgetRegistry::reset_external_widgets();
	$reg_ok = WidgetRegistry::register_external_widget(
		array(
			'id'              => 'domain_mapping_status',
			'scope'           => 'subsite',
			'title'           => '独立域名绑定状态',
			'icon'            => 'link',
			'column'          => 'side',
			'plugin'          => 'wp-domain-mapping',
			'default_enabled' => true,
			'callback'        => static function (): void {
				echo '<p>ok</p>';
			},
		)
	);
	$sub_active_ids = array_column( $registry->get_active_widgets( 'subsite' ), 'id' );
	$assert( $reg_ok && in_array( 'domain_mapping_status', $sub_active_ids, true ), 'External ecosystem plugin widget auto-surfaces on target dashboard scope' );
	WidgetRegistry::reset_external_widgets();

	// Integrated runtime & storage telemetry bar docked under KPI strip.
	$net_html = ( new NetworkWidgets( new \WPMU_Dashboard\Data\StandaloneProvider( new \WPMU_Dashboard\Data\SnapshotRunner() ), $registry, $suite, $gate ) )->render_workspace_html();
	$assert( false !== strpos( $net_html, 'wpmud-kpi-envbar' ) && false !== strpos( $net_html, '空间策略' ) && false !== strpos( $net_html, '上传上限' ), 'Network hero KPI card includes integrated runtime and storage telemetry bar' );

	// SiteInspectorEnricher returns real local telemetry + honest workspace/SEO/GEO contract.
	$insp = \WPMU_Dashboard\Data\SiteInspectorEnricher::enrich( array( 'blog_id' => 1, 'title' => '测试站', 'site_url' => 'https://example.com' ), 1, $gate );
	$assert( isset( $insp['local']['theme_name'], $insp['workspace']['workspace_url'], $insp['workspace']['seo_summary'], $insp['workspace']['geo_summary'] ), 'SiteInspectorEnricher provides local telemetry and workspace SEO/GEO contract' );

	// WenPaiInstallTab registers native `文派插件` tab, allowlists HTTPS hosts, and returns full catalog.
	$inst_tab = new \WPMU_Dashboard\Ecosystem\WenPaiInstallTab( $gate );
	$tabs_out = $inst_tab->register_tab( array( 'featured' => '特色', 'popular' => '热门' ) );
	$assert( isset( $tabs_out['wenpai'] ) && '文派' === $tabs_out['wenpai'], 'WenPaiInstallTab inserts native 文派 tab into WordPress plugin-install screen' );
	$api_res = $inst_tab->filter_plugins_api( false, 'query_plugins', (object) array( 'browse' => 'wenpai' ) );
	$assert( is_object( $api_res ) && ! empty( $api_res->plugins ) && count( $api_res->plugins ) >= 5, 'WenPaiInstallTab supplies native plugins_api card catalog' );
	$assert( \WPMU_Dashboard\Ecosystem\WenPaiInstallTab::is_allowed_package_url( 'https://downloads.feicode.com/WenPai-org/wpmind/releases/download/v0.11.5/wpmind-0.11.5.zip' ), 'WenPaiInstallTab allows verified downloads.feicode.com HTTPS package' );
	$assert( ! \WPMU_Dashboard\Ecosystem\WenPaiInstallTab::is_allowed_package_url( 'http://evil.example/pkg.zip' ), 'WenPaiInstallTab rejects non-HTTPS or untrusted package hosts' );

	// Plugin singleton wires all Phase 2 services cleanly.
	Plugin::reset();
	$p = Plugin::instance();
	$assert( $p->widget_registry() instanceof WidgetRegistry && $p->settings_page() instanceof SettingsPage, 'Plugin wires Phase 2 services cleanly' );

	// UI/UX, copy, white-label, and CSS polish regressions.
	$sw_css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/switcher.css' );
	$assert( false === strpos( $sw_css, '--wenpai-surface)' ) && false === strpos( $sw_css, '--wenpai-border' ) && false !== strpos( $sw_css, '--wenpai-card' ) && false !== strpos( $sw_css, '.wpmud-drawer-close' ) && false !== strpos( $sw_css, 'overscroll-behavior: contain' ), 'switcher.css uses valid wenpai tokens, standalone drawer classes, and scroll containment' );
	$jobs_html = \WPMU_Dashboard\Widgets\NetworkExtraWidgets::render_recent_jobs_body( array( array( 'label' => '测试任务', 'status' => 'completed', 'processed' => 3 ), array( 'label' => '失败任务', 'status' => 'failed', 'processed' => 1 ) ) );
	$assert( false !== strpos( $jobs_html, '已完成' ) && false !== strpos( $jobs_html, '失败' ) && false !== strpos( $jobs_html, 'is-ok' ) && false !== strpos( $jobs_html, 'is-bad' ), 'Recent jobs widget renders localized Chinese statuses and matching state pills' );
	ob_start();
	\WPMU_Dashboard\Admin\WeixiaoduoAuthSection::render_row_and_cards( array(), 'ops', array( 'connected' => false ), array(), true );
	$assert( '' === trim( (string) ob_get_clean() ), 'WeixiaoduoAuthSection renders nothing under enterprise white-label mode' );
	$ops_preset = \WPMU_Dashboard\Widgets\WidgetCatalog::built_in_presets( array(), array() )['ops']['network_widgets'] ?? array();
	$assert( ! in_array( 'server_environment', $ops_preset, true ) && ! in_array( 'storage_quota_overview', $ops_preset, true ), 'Default ops preset omits server_environment and storage_quota_overview already in KPI envbar' );
	$assert( '' !== \WPMU_Dashboard\Icons\GutenbergIcons::svg( 'shield', 16 ), 'GutenbergIcons provides shield outline icon for wpmultisite-core widget' );
	$st_css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/settings-page.css' );
	$assert( false !== strpos( $st_css, '.wpmud-row-input' ) && false !== strpos( $st_css, '.wpmud-gate-switch' ) && false !== strpos( $st_css, '.wpmud-tool-file-row' ), 'R3Audit: settings-page.css defines right-aligned row inputs, file row, and capsule gate switch' );
	$tabs_src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/Admin/SettingsTabs.php' );
	$tools_src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/Admin/SettingsToolsTabs.php' );
	$assert( false !== strpos( $tabs_src, 'wenpai-measure-wide' ) && false !== strpos( $tabs_src, 'wpmud-row-input' ) && false !== strpos( $tools_src, 'wenpai-measure-wide' ) && false !== strpos( $tools_src, 'affiliated_plugins' ) && false !== strpos( $tools_src, 'wpmud-gate-switch' ), 'R3Audit: dashboard tabs adopt wenpai-measure-wide, right-aligned inputs, capsule gates, and v0.18.3 affiliated_plugins' );
	$assert( '核心' === \WPMU_Dashboard\Admin\SuiteMenuCollector::canonical_submenu_label( 'wpmultisite-core', '多站点核心' ) && '蓝图' === \WPMU_Dashboard\Admin\SuiteMenuCollector::canonical_submenu_label( 'wpmultisite-provision', '多站点蓝图' ) && '备份' === \WPMU_Dashboard\Admin\SuiteMenuCollector::canonical_submenu_label( 'wpmultisite-backup', '文派多站点备份' ), 'R4Standards: SuiteMenuCollector enforces short 2-4 char submenu names and strips prefixes' );
	$emb_css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/dashboard-embed.css' );
	$assert( false !== strpos( $emb_css, 'repeat(4, minmax(0, 1fr))' ) && false !== strpos( $emb_css, 'dd.is-zero' ) && false !== strpos( $emb_css, 'font-weight: 400;' ), 'R4Standards: dashboard-embed.css enforces 4-col hairline metric strip, muted zeros, and 400 weight' );
}
