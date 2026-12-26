<?php
/**
 * Sprint 1 P0/P1 remediation unit tests covering Golden 6-card governance, Site Inspector local
 * assets, honest daily patrol summary, quick_links editor, Command Palette REST scope & commands,
 * RoleIsolation subsite administrator + hidden menus UI, WooCommerce HPOS links, white-label logo,
 * BypassGuard prefixes/body classes, clean copy, and sites.php inspector link.
 *
 * @package WPMU_Dashboard\Tests
 */

use WPMU_Dashboard\Admin\RoleIsolation;
use WPMU_Dashboard\Admin\SettingsPage;
use WPMU_Dashboard\Admin\SettingsTabs;
use WPMU_Dashboard\Admin\SettingsToolsTabs;
use WPMU_Dashboard\Admin\SiteSwitcher;
use WPMU_Dashboard\Core\Migration;
use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Core\UserPreferences;
use WPMU_Dashboard\Data\SiteInspectorEnricher;
use WPMU_Dashboard\Data\SnapshotRunner;
use WPMU_Dashboard\Data\StandaloneProvider;
use WPMU_Dashboard\Ecosystem\AccountGate;
use WPMU_Dashboard\Ecosystem\SuiteIntegration;
use WPMU_Dashboard\Ecosystem\WeixiaoduoConnectClient;
use WPMU_Dashboard\Rest\RestController;
use WPMU_Dashboard\Security\SettingsExportImport;
use WPMU_Dashboard\Skin\BypassGuard;
use WPMU_Dashboard\Widgets\NetworkExtraWidgets;
use WPMU_Dashboard\Widgets\SubsiteWidgets;
use WPMU_Dashboard\Widgets\WidgetCatalog;
use WPMU_Dashboard\Widgets\WidgetRegistry;

function wpmud_test_sprint1_remediation( callable $assert ): void {
	WPMUD_Test_State::reset();
	Migration::run();

	$suite    = new SuiteIntegration();
	$gate     = new AccountGate( $suite );
	$registry = new WidgetRegistry( $gate );
	$runner   = new SnapshotRunner();
	$provider = new StandaloneProvider( $runner );

	// 1. [P1-01] Golden 6-Card Governance & Preset Alignment (even with all 6 sibling widgets default_enabled=true).
	WidgetRegistry::reset_external_widgets();
	$siblings = array(
		'wpmu_core_governance'         => '核心治理',
		'wpmu_domain_mapping_overview' => '域名管理',
		'wpmu_provision_blueprints'    => '蓝图开站',
		'wpmu_sync_overview'           => '跨站同步',
		'wpmu_commerce_overview'       => '多店铺营收',
		'wpmu_directory_overview'      => '站点目录',
	);
	foreach ( $siblings as $sid => $stitle ) {
		WidgetRegistry::register_external_widget(
			array(
				'id'              => $sid,
				'scope'           => 'network',
				'title'           => $stitle,
				'default_enabled' => true,
				'callback'        => static function (): void {
					echo '<p>SIB</p>';
				},
			)
		);
	}
	$std_ids = array_column( $registry->get_active_widgets( 'network' ), 'id' );
	$assert( count( $std_ids ) <= 6, 'Sprint1 P1-01: Standard preset caps active network cards to <= 6 with all 6 sibling plugins active' );
	$assert( ! in_array( 'wpmu_directory_overview', $std_ids, true ) && ! in_array( 'wpmu_sync_overview', $std_ids, true ), 'Sprint1 P1-01: Standard preset does not dump wpmu_directory_overview or uncurated sibling widgets' );

	$all_net_widgets = $registry->get_widgets( 'network' );
	foreach ( array_keys( $siblings ) as $sid ) {
		$assert( isset( $all_net_widgets[ $sid ] ), "Sprint1 P1-01: Sibling widget {$sid} remains toggleable in configurator" );
	}

	WPMUD_Test_State::$site_options[ WeixiaoduoConnectClient::OPTION_KEY ] = array( 'connected' => true, 'email' => 'ops@weixiaoduo.com' );
	$presets = WidgetCatalog::built_in_presets( array( 'enterprise', 'commerce', 'multicity' ), array( 'connected' => true ) );
	foreach ( $presets as $pid => $pdef ) {
		$assert( count( $pdef['network_widgets'] ) <= 6 && count( $pdef['subsite_widgets'] ) <= 6, "Sprint1 P1-01: Preset {$pid} stays <= 6 cards in both scopes" );
	}
	$registry->apply_preset( 'commerce' );
	$comm_ids = array_column( $registry->get_active_widgets( 'network' ), 'id' );
	$assert( count( $comm_ids ) <= 6, 'Sprint1 P1-01: Commerce preset caps active cards to <= 6' );
	$assert( 'wpmu_commerce_overview' === ( $comm_ids[1] ?? '' ) && 'wpmu_domain_mapping_overview' === ( $comm_ids[2] ?? '' ), 'Sprint1 P1-01: Commerce preset places wpmu_commerce_overview + wpmu_domain_mapping_overview in core prominent slots' );
	WidgetRegistry::reset_external_widgets();
	unset( WPMUD_Test_State::$site_options[ WeixiaoduoConnectClient::OPTION_KEY ] );
	$registry->apply_preset( 'standard' );

	// 2. [P1-02] Site Inspector 100% real local assets & zero dashed placeholder skeleton.
	$insp = SiteInspectorEnricher::enrich(
		array( 'blog_id' => 2, 'title' => '华东门店', 'domain' => 'east.shop.test', 'path' => '/', 'site_url' => 'https://east.shop.test/' ),
		2,
		$gate
	);
	$assert( ! empty( $insp['users_url'] ) && false !== strpos( $insp['users_url'], 'site-users.php?id=2' ), 'Sprint1 P1-02: SiteInspectorEnricher provides subsite users_url' );
	$assert( isset( $insp['local']['users_count'], $insp['local']['primary_domain'], $insp['local']['ssl_label'], $insp['local']['sync_status'] ), 'Sprint1 P1-02: SiteInspectorEnricher provides real local domain, SSL, users, and sync status' );
	$dash_js  = (string) file_get_contents( dirname( __DIR__ ) . '/assets/js/dashboard.js' );
	$emb_css  = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/dashboard-embed.css' );
	$assert( false === strpos( $dash_js, 'wpmud-ins-skel' ) && false === strpos( $dash_js, '暂未接入实景快照' ) && false === strpos( $dash_js, '连接后同步可用性' ), 'Sprint1 P1-02: dashboard.js removes 4-box disconnected placeholder skeleton completely' );
	$assert( false !== strpos( $dash_js, 'wpmud-ins-profile' ) && false !== strpos( $dash_js, 'site.users_url' ) && false !== strpos( $dash_js, 'wpmud-ins-cloud-hint' ), 'Sprint1 P1-02: dashboard.js renders local profile card, 4 quick actions, and subtle cloud hint' );
	$assert( false === strpos( $emb_css, '1px dashed' ), 'Sprint1 P1-02: dashboard-embed.css contains zero dashed placeholder boxes' );

	// 3. [P0-05] Honest Daily Patrol Summary + Real quick_links Editor.
	WPMUD_Test_State::$site_options['active_sitewide_plugins'] = array( 'wpmind/wpmind.php' => time() );
	Options::update( array( 'ai_brief_enabled' => true ) );
	$brief_html = NetworkExtraWidgets::render_ai_daily_brief_body(
		$suite,
		array( 'total_sites' => 12, 'network_active_plugins' => 5 ),
		array( array( 'blog_id' => 4, 'title' => '归档测试站' ) ),
		'https://main.example.com/wp-admin/network/admin.php?page=wpmud-settings',
		array( 'hide_vendor_links' => false )
	);
	$assert( false === strpos( $brief_html, '引擎状态' ) && false === strpos( $brief_html, '文派心思' ), 'Sprint1 P0-05: Daily patrol never shows fake AI engine status when no real AI summary was fetched' );
	$assert( false !== strpos( $brief_html, '每日规则巡检摘要' ) && false !== strpos( $brief_html, '本地规则' ) && false !== strpos( $brief_html, 'data-wpmud-inspect="4"' ), 'Sprint1 P0-05: Rule-based patrol summary renders honest title and clickable anomaly inspector action' );

	add_filter(
		'wpmu_dashboard_ai_brief_cached',
		static function (): array {
			return array( 'summary' => '真实异步模型巡检结果：2 站需续期证书。', 'provider' => '文派心思', 'generated_at' => 1766700000 );
		}
	);
	$real_ai_html = NetworkExtraWidgets::render_ai_daily_brief_body( $suite, array( 'total_sites' => 12 ), array(), '#', array( 'hide_vendor_links' => false ) );
	$assert( false !== strpos( $real_ai_html, '真实异步模型巡检结果' ) && false !== strpos( $real_ai_html, '文派心思' ), 'Sprint1 P0-05: Real cached AI summary renders provider and content honestly' );
	WPMUD_Test_State::$hooks = array();

	$ql_patch = SettingsToolsTabs::extract_tab_patch(
		'workspace',
		array(
			'wpmud_quick_links_present' => '1',
			'quick_links'               => array(
				array( 'title' => '运维手册', 'url' => 'https://wpcy.com/document', 'icon' => 'pages', 'group' => '文档', 'new_tab' => '1' ),
				array( 'title' => '站点列表', 'url' => '/wp-admin/network/sites.php', 'icon' => 'globe', 'group' => '管理' ),
				array( 'title' => '恶意脚本', 'url' => 'javascript:alert(1)', 'icon' => 'link' ),
			),
		)
	);
	$assert( isset( $ql_patch['quick_links'] ) && 2 === count( $ql_patch['quick_links'] ) && '文档' === $ql_patch['quick_links'][0]['group'], 'Sprint1 P0-05: Workspace POST extractor saves sanitized quick_links with icon/group and blocks XSS' );
	Options::update( $ql_patch, true );
	$ql_widget = NetworkExtraWidgets::render_quick_links_body( 'https://main.example.com/wp-admin/network/admin.php?page=wpmud-settings' );
	$assert( false !== strpos( $ql_widget, 'tab=workspace#wpmud-quick-links-card' ) && false !== strpos( $ql_widget, '运维手册' ), 'Sprint1 P0-05: Quick links widget links directly to working #wpmud-quick-links-card editor' );

	$tabs_ui = new SettingsTabs( $suite, $gate, $registry, $provider, new BypassGuard(), new SettingsExportImport() );
	ob_start();
	$tabs_ui->render_tab( 'workspace', '#' );
	$ws_html = (string) ob_get_clean();
	$assert( false !== strpos( $ws_html, 'wpmud-ql-row-tpl' ) && false !== strpos( $ws_html, 'data-wpmud-ql-add' ) && false !== strpos( $ws_html, '运维手册' ), 'Sprint1 P0-05: Workspace tab renders real quick_links editor UI' );

	// 4. [P0-06] Command Palette: server-side scope=starred|recent (>20 sites) + dynamic commands + keyboard nav.
	WPMUD_Test_State::$sites = array();
	for ( $i = 1; $i <= 30; $i++ ) {
		WPMUD_Test_State::$sites[] = (object) array( 'blog_id' => $i, 'domain' => "s{$i}.example.test", 'path' => '/', 'blogname' => "站点 {$i}", 'public' => 1, 'archived' => 0, 'spam' => 0, 'deleted' => 0 );
	}
	WPMUD_Test_State::$super_admin     = true;
	WPMUD_Test_State::$current_user_id = 1;
	WPMUD_Test_State::$caps            = array( 'manage_network' => true, 'manage_network_options' => true, 'read' => true );
	UserPreferences::toggle_starred_site( 28, 1 );
	UserPreferences::record_recent_site( 27, 1 );
	$rest = new RestController( $provider, $runner, $registry, $gate );

	$starred_res = $rest->handle_sites_search( array( 'scope' => 'starred', 'per_page' => 20 ) );
	$assert( 'starred' === ( $starred_res['scope'] ?? '' ) && 1 === $starred_res['total'] && 28 === ( $starred_res['sites'][0]['blog_id'] ?? 0 ), 'Sprint1 P0-06: REST /sites/search?scope=starred returns blog #28 beyond first 20 sites' );
	$recent_res = $rest->handle_sites_search( array( 'scope' => 'recent', 'per_page' => 20 ) );
	$assert( 'recent' === ( $recent_res['scope'] ?? '' ) && 1 === $recent_res['total'] && 27 === ( $recent_res['sites'][0]['blog_id'] ?? 0 ), 'Sprint1 P0-06: REST /sites/search?scope=recent returns blog #27 beyond first 20 sites' );

	WPMUD_Test_State::$site_options['active_sitewide_plugins'] = array(
		'wpmultisite-provision/wpmultisite-provision.php' => time(),
		'wpmultisite-sync/wpmultisite-sync.php'           => time(),
		'wp-domain-mapping/wp-domain-mapping.php'         => time(),
	);
	$switcher = new SiteSwitcher( $gate );
	$cmd_ids  = array_column( $switcher->get_available_commands(), 'id' );
	$assert( in_array( 'new-site', $cmd_ids, true ) && in_array( 'blueprint-provision', $cmd_ids, true ) && in_array( 'cross-site-sync', $cmd_ids, true ) && in_array( 'domain-mapping', $cmd_ids, true ), 'Sprint1 P0-06: SiteSwitcher exposes core and active suite action commands dynamically' );
	$sw_js = (string) file_get_contents( dirname( __DIR__ ) . '/assets/js/switcher.js' );
	$assert( false !== strpos( $sw_js, '&scope=' ) && false !== strpos( $sw_js, 'ArrowDown' ) && false !== strpos( $sw_js, 'ArrowUp' ) && false !== strpos( $sw_js, 'aria-activedescendant' ) && false !== strpos( $sw_js, 'scrollIntoView' ), 'Sprint1 P0-06: switcher.js sends scope and implements full keyboard command palette navigation' );

	// 5. [P0-03] RoleIsolation subsite administrator + super admin immunity + client_hidden_menus UI.
	$sel_roles = RoleIsolation::selectable_roles();
	$assert( isset( $sel_roles['administrator'] ) && false !== strpos( $sel_roles['administrator'], '永不影响网络超级管理员' ), 'Sprint1 P0-03: RoleIsolation exposes subsite administrator option with super admin immunity label' );
	$assert( false !== strpos( $ws_html, 'value="administrator"' ) && false !== strpos( $ws_html, 'name="client_hidden_menus[]"' ) && false !== strpos( $ws_html, 'value="plugins.php"' ), 'Sprint1 P0-03: Workspace tab renders administrator role and client_hidden_menus checkboxes' );
	Options::update( array( 'role_isolation_enabled' => true, 'isolated_roles' => array( 'administrator' ) ) );
	$iso = new RoleIsolation();
	WPMUD_Test_State::$super_admin = true;
	$assert( false === $iso->should_isolate_current_user( array( 'administrator' ) ), 'Sprint1 P0-03: Network super admin is ALWAYS immune even when administrator role is isolated' );
	WPMUD_Test_State::$super_admin = false;
	$assert( true === $iso->should_isolate_current_user( array( 'administrator' ) ), 'Sprint1 P0-03: Subsite administrator is isolated when selected' );
	WPMUD_Test_State::$super_admin = true;

	$clear_menus_patch = SettingsToolsTabs::extract_tab_patch( 'workspace', array( 'wpmud_hidden_menus_present' => '1' ) );
	$assert( isset( $clear_menus_patch['client_hidden_menus'] ) && array() === $clear_menus_patch['client_hidden_menus'], 'Sprint1 P0-03: Unchecking all client_hidden_menus in form clears list cleanly' );

	// 6. [P0-04] WooCommerce HPOS-aware subsite links + subsite policy filter.
	$assert( false !== strpos( SubsiteWidgets::wc_orders_list_url(), 'edit.php?post_type=shop_order' ), 'Sprint1 P0-04: Legacy orders URL returned when HPOS disabled' );
	$fake_order = new class() {
		public function get_edit_order_url(): string { return 'https://shop.test/wp-admin/admin.php?page=wc-orders&action=edit&id=99'; }
	};
	$assert( 'https://shop.test/wp-admin/admin.php?page=wc-orders&action=edit&id=99' === SubsiteWidgets::wc_order_edit_url( $fake_order, 99 ), 'Sprint1 P0-04: Order edit URL prefers $order->get_edit_order_url()' );
	if ( ! class_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil', false ) ) {
		eval( 'namespace Automattic\\WooCommerce\\Utilities; class OrderUtil { public static function custom_orders_table_usage_is_enabled(): bool { return true; } }' );
	}
	$assert( false !== strpos( SubsiteWidgets::wc_orders_list_url(), 'admin.php?page=wc-orders' ), 'Sprint1 P0-04: HPOS-enabled orders list routes to admin.php?page=wc-orders' );
	$assert( false !== strpos( SubsiteWidgets::wc_order_edit_url( null, 77 ), 'admin.php?page=wc-orders&action=edit&id=77' ), 'Sprint1 P0-04: HPOS-enabled order fallback routes to wc-orders edit URL' );

	add_filter(
		'wpmu_dashboard_subsite_policies',
		static function ( array $policies ): array {
			$policies[] = array( 'label' => '必选安全插件已锁定', 'detail' => '由多站点核心统一强制启用', 'source' => 'wpmultisite-core' );
			return $policies;
		}
	);
	$sub_html = ( new SubsiteWidgets( $registry, $gate ) )->render_workspace_html();
	$assert( false !== strpos( $sub_html, '必选安全插件已锁定' ), 'Sprint1 P0-04: Sibling plugins feed network policies into Subsite 策略说明 drawer via filter' );
	WPMUD_Test_State::$hooks = array();

	// 7. [P0-02, P1-03, P1-04, P1-08, P2-05] White-label logo_url, CSS tokens, BypassGuard, todo in-place, clean copy, sites.php inspect.
	$wl_img = SettingsPage::resolve_shell_mark_html( array( 'whitelabel_active' => true, 'brand_name' => '星云平台', 'logo_url' => 'https://cdn.example.test/logo.png' ) );
	$assert( false !== strpos( $wl_img, '<img' ) && false !== strpos( $wl_img, 'https://cdn.example.test/logo.png' ) && false === strpos( $wl_img, '<svg' ), 'Sprint1 P0-02: White-label renders <img> logo_url and never WenPai SVG' );
	$wl_mono = SettingsPage::resolve_shell_mark_html( array( 'whitelabel_active' => true, 'brand_name' => '星云平台', 'logo_url' => '' ) );
	$assert( false !== strpos( $wl_mono, 'wpmud-wl-monogram' ) && false !== strpos( $wl_mono, '星' ) && false === strpos( $wl_mono, '<svg' ), 'Sprint1 P0-02: White-label without logo_url renders neutral monogram mark and never WenPai SVG' );
	$wl_bad = SettingsPage::resolve_shell_mark_html( array( 'whitelabel_active' => true, 'brand_name' => 'Acme', 'logo_url' => 'javascript:alert(1)' ) );
	$assert( false === strpos( $wl_bad, '<img' ) && false !== strpos( $wl_bad, 'wpmud-wl-monogram' ), 'Sprint1 P0-02: Unsafe logo_url falls back safely to neutral monogram' );

	$skin_css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/admin-skin.css' );
	$assert( false !== strpos( $skin_css, '--wpmud-card-shadow-hover:' ) && false !== strpos( $skin_css, '--wpmud-line-soft:' ), 'Sprint1 P1-08: admin-skin.css defines --wpmud-card-shadow-hover and --wpmud-line-soft' );

	$guard = new BypassGuard();
	$assert( false !== strpos( $guard->filter_admin_body_class( 'wp-admin wenpai-ui-page' ), 'wpmud-skin-bypass' ), 'Sprint1 P1-08: BypassGuard detects wenpai-ui-page kit body class' );
	$assert( false !== strpos( $guard->filter_admin_body_class( 'wp-admin wenpai-ui-4' ), 'wpmud-skin-bypass' ), 'Sprint1 P1-08: BypassGuard detects wenpai-ui-4 kit body class' );
	foreach ( array( 'wpdocs', 'wpfonts', 'wpmaps', 'wpphoto', 'wpdate', 'wp-chinese-converter', 'cyberforums-connect', 'wei-alipay', 'domains', 'dm_domains_admin' ) as $pg ) {
		$assert( $guard->should_bypass( array( 'page' => $pg ) ), "Sprint1 P1-08: BypassGuard skips sibling plugin prefix {$pg}" );
	}

	$assert( false !== strpos( $dash_js, 'renderTodoList' ) && false !== strpos( $dash_js, 'i18n.starError' ), 'Sprint1 P1-08: dashboard.js uses in-place todo DOM update and star error feedback' );
	$cat_src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/Widgets/WidgetCatalog.php' );
	$assert( false === strpos( $cat_src, '矩阵' ), 'Sprint1 P1-03: WidgetCatalog.php contains zero banned word 矩阵' );

	$eco_comm = NetworkExtraWidgets::render_ecosystem_status_body( $suite, '#', array( 'hide_vendor_links' => false, 'commercial' => true ) );
	$assert( false !== strpos( $eco_comm, '薇晓朵站群仪表盘' ) && false !== strpos( $eco_comm, '薇晓朵站群核心' ) && false !== strpos( $eco_comm, '薇晓朵站群域名' ) && false !== strpos( $eco_comm, '薇晓朵站群蓝图' ) && false !== strpos( $eco_comm, '薇晓朵站群同步' ) && false !== strpos( $eco_comm, '薇晓朵店群' ) && false !== strpos( $eco_comm, '薇晓朵站群目录' ), 'Sprint1 P1-04: Ecosystem status lists all 7 suite members with commercial terminology adaptation' );

	$row_actions = $iso->add_quick_inspect_action( array( 'edit' => '<a href="#">Edit</a>' ), '5' );
	$assert( isset( $row_actions['wpmud_inspect'] ) && false !== strpos( $row_actions['wpmud_inspect'], 'data-wpmud-inspect="5"' ) && false !== strpos( $row_actions['wpmud_inspect'], '>速览<' ), 'Sprint1 P2-05: sites.php row actions include 速览 Site Inspector trigger' );
}
