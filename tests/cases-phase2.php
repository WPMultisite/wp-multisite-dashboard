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

	// Plugin singleton wires all Phase 2 services cleanly.
	Plugin::reset();
	$p = Plugin::instance();
	$assert( $p->widget_registry() instanceof WidgetRegistry && $p->settings_page() instanceof SettingsPage, 'Plugin wires Phase 2 services cleanly' );
}
