<?php
/**
 * Audit 2026-12-27 regression tests: 7th suite plugin (wpmultisite-directory v1.0.0)
 * integration and engineering/security/JS/UI bug fixes.
 *
 * @package WPMU_Dashboard\Tests
 */

use WPMU_Dashboard\Admin\SettingsToolsTabs;
use WPMU_Dashboard\Admin\SuiteMenuCollector;
use WPMU_Dashboard\Core\Migration;
use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Ecosystem\AccountGate;
use WPMU_Dashboard\Ecosystem\BrandTerminology;
use WPMU_Dashboard\Ecosystem\EcosystemServices;
use WPMU_Dashboard\Ecosystem\SuiteIntegration;
use WPMU_Dashboard\Ecosystem\WeixiaoduoConnectClient;
use WPMU_Dashboard\Ecosystem\WenPaiInstallTab;
use WPMU_Dashboard\Rest\EcosystemRestController;
use WPMU_Dashboard\Skin\BypassGuard;
use WPMU_Dashboard\Widgets\NetworkExtraWidgets;
use WPMU_Dashboard\Widgets\WidgetCatalog;
use WPMU_Dashboard\Widgets\WidgetRegistry;

function wpmud_test_audit_20261227_regressions( callable $assert ): void {
	WPMUD_Test_State::reset();
	Migration::run();

	$suite    = new SuiteIntegration();
	$gate     = new AccountGate( $suite );
	$registry = new WidgetRegistry( $gate );

	// 1. 7th suite plugin: wpmultisite-directory in catalog, install tab, SVG icon, and wenpai-plugin.json.
	$suite_plugs = EcosystemServices::multisite_suite_plugins();
	$assert(
		isset( $suite_plugs['wpmultisite-directory'] )
		&& '文派多站点目录' === $suite_plugs['wpmultisite-directory']['name']
		&& '1.0.0' === ( $suite_plugs['wpmultisite-directory']['version'] ?? '' )
		&& 'https://wpmultisite.com/plugins/wpmultisite-directory' === $suite_plugs['wpmultisite-directory']['url'],
		'Audit20261227: EcosystemServices registers wpmultisite-directory v1.0.0'
	);
	$catalog = WenPaiInstallTab::full_catalog();
	$assert(
		isset( $catalog['wpmultisite-directory'] ) && '1.0.0' === ( $catalog['wpmultisite-directory']['version'] ?? '' ),
		'Audit20261227: WenPaiInstallTab full_catalog exposes wpmultisite-directory v1.0.0'
	);
	$assert(
		is_file( dirname( __DIR__ ) . '/assets/images/catalog/wpmultisite-directory.svg' ),
		'Audit20261227: static catalog SVG icon exists for wpmultisite-directory'
	);

	// 2. Ecosystem detection, BrandTerminology dual-edition, AccountGate, and SuiteMenuCollector.
	WPMUD_Test_State::$site_options['active_sitewide_plugins'] = array(
		'wpmultisite-directory/wpmultisite-directory.php' => time(),
	);
	$eco = $suite->detect_ecosystem();
	$assert( ! empty( $eco['wpmultisite-directory'] ), 'Audit20261227: SuiteIntegration detects active wpmultisite-directory' );

	$ed = $gate->detect_suite_edition();
	$assert( in_array( 'wpmultisite-directory', $ed['suite_active'], true ), 'Audit20261227: AccountGate tracks wpmultisite-directory in suite_active' );
	$rec = $gate->recommend_preset();
	$assert( 'ops' === $rec['preset_id'], 'Audit20261227: AccountGate recommends ops preset when wpmultisite-directory is active' );

	$term   = new BrandTerminology( $gate );
	$os_ctx = $term->get_context();
	$assert( '文派多站点目录' === ( $os_ctx['plugin_names']['wpmultisite-directory'] ?? '' ) && '目录' === ( $os_ctx['menu_labels']['wpmultisite-directory'] ?? '' ), 'Audit20261227: BrandTerminology open-source maps wpmultisite-directory' );
	WPMUD_Test_State::$site_options[ WeixiaoduoConnectClient::OPTION_KEY ] = array( 'connected' => true, 'email' => 'vip@weixiaoduo.com' );
	$cm_ctx = $term->get_context();
	$assert( '薇晓朵站群目录' === ( $cm_ctx['plugin_names']['wpmultisite-directory'] ?? '' ) && '目录' === ( $cm_ctx['menu_labels']['wpmultisite-directory'] ?? '' ), 'Audit20261227: BrandTerminology commercial maps wpmultisite-directory' );
	$assert( '薇晓朵站群目录' === BrandTerminology::adapt_copy( '文派多站点目录', true ), 'Audit20261227: BrandTerminology::adapt_copy converts wpmultisite-directory name' );
	unset( WPMUD_Test_State::$site_options[ WeixiaoduoConnectClient::OPTION_KEY ] );

	$assert( SuiteMenuCollector::matches_suite_slug( 'wpmultisite-directory' ), 'Audit20261227: SuiteMenuCollector matches wpmultisite-directory' );
	$assert( '目录' === SuiteMenuCollector::canonical_submenu_label( 'wpmultisite-directory', '文派多站点目录' ), 'Audit20261227: SuiteMenuCollector resolves 主控 -> 目录 submenu label' );
	$GLOBALS['menu']    = array();
	$GLOBALS['submenu'] = array(
		'wpmud-settings' => array(
			array( '仪表盘设置', 'manage_network_options', 'wpmud-settings', '文派多站点' ),
			array( '文派多站点目录', 'manage_network_options', 'wpmultisite-directory', '文派多站点目录' ),
			array( '文派多站点电商', 'manage_network_options', 'wpmultisite-commerce', '文派多站点电商' ),
		),
	);
	SuiteMenuCollector::collect_suite_submenus();
	$ordered_slugs = array_column( $GLOBALS['submenu']['wpmud-settings'], 2 );
	$assert( array_search( 'wpmultisite-commerce', $ordered_slugs, true ) < array_search( 'wpmultisite-directory', $ordered_slugs, true ), 'Audit20261227: SuiteMenuCollector orders 目录 right after 电商' );

	// 3. Golden 6-card presets: multicity curates wpmu_directory_overview while standard does not force it on by default.
	$presets = WidgetCatalog::built_in_presets( array( 'enterprise', 'commerce', 'multicity' ), array( 'connected' => true ) );
	$assert( ! in_array( 'wpmu_directory_overview', $presets['standard']['network_widgets'], true ), 'Audit20261227: standard preset does not force wpmu_directory_overview on first screen' );
	$assert( in_array( 'wpmu_directory_overview', $presets['multicity']['network_widgets'], true ), 'Audit20261227: multicity preset curates wpmu_directory_overview' );
	foreach ( array( 'standard', 'ops', 'enterprise', 'commerce', 'multicity' ) as $pid ) {
		$assert( count( $presets[ $pid ]['network_widgets'] ) <= WidgetRegistry::GOLDEN_DEFAULT_MAX_CARDS, "Audit20261227: preset {$pid} obeys Golden 6-card budget" );
	}
	WidgetRegistry::reset_external_widgets();
	WPMUD_Test_State::$site_options[ WeixiaoduoConnectClient::OPTION_KEY ] = array( 'connected' => true, 'email' => 'vip@weixiaoduo.com' );
	$registry->apply_preset( 'multicity' );
	$active_without_dir = array_column( $registry->get_active_widgets( 'network' ), 'id' );
	$assert( ! in_array( 'wpmu_directory_overview', $active_without_dir, true ), 'Audit20261227: wpmu_directory_overview omitted cleanly when plugin not registered' );
	WidgetRegistry::register_external_widget(
		array(
			'id'              => 'wpmu_directory_overview',
			'scope'           => 'network',
			'title'           => '站点目录概览',
			'plugin'          => 'wpmultisite-directory',
			'column'          => 'side',
			'default_enabled' => true,
			'callback'        => static function (): void {
				echo '<p>DIR_OK</p>';
			},
		)
	);
	$active_with_dir = array_column( $registry->get_active_widgets( 'network' ), 'id' );
	$assert( in_array( 'wpmu_directory_overview', $active_with_dir, true ), 'Audit20261227: wpmu_directory_overview surfaces cleanly when registered and selected by preset' );
	WidgetRegistry::reset_external_widgets();
	unset( WPMUD_Test_State::$site_options[ WeixiaoduoConnectClient::OPTION_KEY ] );
	$registry->apply_preset( 'standard' );

	// 4. Bug fix: Workspace save does not wipe client_hidden_menus.
	$ws_patch = SettingsToolsTabs::extract_tab_patch( 'workspace', array( 'role_isolation_enabled' => '1', 'isolated_roles' => array( 'editor' ) ) );
	$assert( ! array_key_exists( 'client_hidden_menus', $ws_patch ), 'Audit20261227: workspace patch preserves client_hidden_menus when omitted from form' );
	Options::update( $ws_patch, true );
	$assert( in_array( 'plugins.php', Options::get( 'client_hidden_menus', array() ), true ), 'Audit20261227: Options::update retains default client_hidden_menus after workspace save' );

	// 5. Bug fix: EcosystemRestController routes through EcoServiceGuard & protects Tier-0 locks.
	$eco_rest = new EcosystemRestController();
	$eco_rest->handle_save_services( array( 'services' => array( 'wpbridge_updates' => false, 'wpmind_ai_gateway' => false ) ) );
	$assert( true === EcosystemServices::is_enabled( 'wpbridge_updates' ), 'Audit20261227: Tier-0 wpbridge_updates cannot be disabled via REST' );
	$assert( false === EcosystemServices::is_enabled( 'wpmind_ai_gateway' ), 'Audit20261227: Tier-2 wpmind_ai_gateway persists via EcoServiceGuard REST route' );
	$unk = EcosystemServices::set_service_enabled( 'nonexistent_service', true );
	$assert( is_wp_error( $unk ) && 'wpmud_unknown_service' === $unk->get_error_code(), 'Audit20261227: EcosystemServices rejects unknown service IDs' );

	// 6. Bug fix: UTF-8 safe Chinese truncation in Options::sanitize().
	$long_zh = str_repeat( '文', 100 );
	$san     = Options::sanitize( array( 'whitelabel' => array( 'enabled' => true, 'brand_name' => $long_zh ) ) );
	$assert( preg_match( '//u', $san['whitelabel']['brand_name'] ) === 1 && 80 === mb_strlen( $san['whitelabel']['brand_name'], 'UTF-8' ), 'Audit20261227: Options::sanitize truncates UTF-8 Chinese cleanly without corruption' );

	// 7. Bug fix: BypassGuard skips all sibling multisite & companion .wenpai-app consoles.
	$guard = new BypassGuard();
	foreach ( array( 'wpmultisite-directory', 'wpmultisite-core', 'domain-mapping', 'wpcaptcha-network', 'feimail-smtp-network' ) as $pg ) {
		$assert( $guard->should_bypass( array( 'page' => $pg ) ), "Audit20261227: BypassGuard skips {$pg} .wenpai-app console" );
	}

	// 8. Bug fix: NetworkExtraWidgets renders real job schema (type, meta.title, progress.completed/total).
	$real_jobs_html = NetworkExtraWidgets::render_recent_jobs_body(
		array(
			array( 'job_id' => 'wpmud_snapshot_1', 'type' => 'network_snapshot', 'status' => 'running', 'progress' => array( 'completed' => 25, 'total' => 50 ) ),
			array( 'job_id' => 'prov_1', 'type' => 'batch_create', 'status' => 'completed', 'meta' => array( 'title' => '华东新站开通' ), 'progress' => array( 'completed' => 2, 'total' => 2 ) ),
		)
	);
	$assert(
		false !== strpos( $real_jobs_html, '网络快照同步' )
		&& false !== strpos( $real_jobs_html, '25/50' )
		&& false !== strpos( $real_jobs_html, '华东新站开通' )
		&& false !== strpos( $real_jobs_html, '2/2' ),
		'Audit20261227: recent jobs widget renders real job labels and progress ratios'
	);

	// 9. Static assertions for JS fixes, uninstall meta keys, and DemoSuiteSeeder fixes.
	$settings_js = (string) file_get_contents( dirname( __DIR__ ) . '/assets/js/settings.js' );
	$assert( false !== strpos( $settings_js, 'p.network_widgets' ) && false !== strpos( $settings_js, 'p.subsite_widgets' ), 'Audit20261227: settings.js reads network_widgets/subsite_widgets on preset change' );
	$switcher_js = (string) file_get_contents( dirname( __DIR__ ) . '/assets/js/switcher.js' );
	$assert( false !== strpos( $switcher_js, 'block-editor-page' ) && false !== strpos( $switcher_js, 'isContentEditable' ), 'Audit20261227: switcher.js avoids hijacking Cmd+K in block editor or inputs' );
	$dash_js = (string) file_get_contents( dirname( __DIR__ ) . '/assets/js/dashboard.js' );
	$assert( false !== strpos( $dash_js, 'prevLabel' ) && false !== strpos( $dash_js, 'chk.checked = !chk.checked' ), 'Audit20261227: dashboard.js rolls back preset label and todo checkbox on REST failure' );
	$uninst = (string) file_get_contents( dirname( __DIR__ ) . '/uninstall.php' );
	$assert( false !== strpos( $uninst, 'wpmu_dashboard_starred_sites' ) && false !== strpos( $uninst, 'wpmud_eco_services' ), 'Audit20261227: uninstall.php cleans actual UserPreferences usermeta and EcoServiceGuard option' );
	$seeder = (string) file_get_contents( dirname( __DIR__ ) . '/includes/Cli/DemoSuiteSeeder.php' );
	$assert( false !== strpos( $seeder, "'title' => '多站点使用文档'" ) && false !== strpos( $seeder, 'SnapshotRunner::SNAPSHOT_TRANSIENT' ), 'Audit20261227: DemoSuiteSeeder uses title key for quick_links and flushes real snapshot transient' );

	// 11. AdminSkin chrome body class exposes wenpai-native so out-of-shell #wpadminbar & widgets resolve --wenpai-* tokens.
	$skin_obj = new \WPMU_Dashboard\Admin\AdminSkin( new \WPMU_Dashboard\Skin\BypassGuard(), new \WPMU_Dashboard\Ecosystem\AccountGate( new \WPMU_Dashboard\Ecosystem\SuiteIntegration() ) );
	$chrome_cls = $skin_obj->filter_chrome_body_class( 'wp-admin' );
	$assert( false !== strpos( $chrome_cls, 'wenpai-native' ) && false !== strpos( $chrome_cls, 'wpmud-chrome-active' ), 'Audit20261227: AdminSkin chrome body class includes wenpai-native for global --wenpai-* token inheritance' );
	$skin_src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/Admin/AdminSkin.php' );
	$assert( false !== strpos( $skin_src, 'enqueue_kit_tokens' ) && false !== strpos( $skin_src, 'wenpai-tokens.css' ), 'Audit20261227: AdminSkin enqueues wenpai-tokens.css on native wp-admin chrome screens' );
}
