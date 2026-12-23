<?php
/**
 * Unit tests for BypassGuard, SuiteIntegration, SettingsExportImport, DashboardAbilities, uninstall, and static compliance.
 *
 * @package WPMU_Dashboard\Tests
 */

use WPMU_Dashboard\Abilities\DashboardAbilities;
use WPMU_Dashboard\Core\Migration;
use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Data\SnapshotRunner;
use WPMU_Dashboard\Data\StandaloneProvider;
use WPMU_Dashboard\Ecosystem\SuiteIntegration;
use WPMU_Dashboard\Security\SettingsExportImport;
use WPMU_Dashboard\Skin\BypassGuard;

function wpmud_test_bypass_guard( callable $assert ): void {
	WPMUD_Test_State::reset();
	Migration::run();
	$guard = new BypassGuard();

	$ok = $guard->explain_decision( array( 'pagenow' => 'index.php', 'screen_id' => 'dashboard-network', 'user_id' => 1 ) );
	$assert( true === $ok['apply_skin'] && false === $ok['bypass'], 'Standard network dashboard is eligible for modern skin' );
	$assert( false !== strpos( $guard->filter_admin_body_class( 'wp-admin', array( 'pagenow' => 'index.php' ) ), 'wpmud-skin-active' ), 'Eligible page gets wpmud-skin-active class' );

	$cases = array(
		'wenpai_app'               => array( 'page' => 'wpslug-settings' ),
		'wenpai_app_flag'          => array( 'is_wenpai_app' => true ),
		'woocommerce_page'         => array( 'page' => 'wc-settings' ),
		'woocommerce_order_cpt'    => array( 'post_type' => 'shop_order' ),
		'woocommerce_product_cpt'  => array( 'post_type' => 'product' ),
		'elementor_action'         => array( 'action' => 'elementor' ),
		'elementor_library'        => array( 'post_type' => 'elementor_library' ),
		'bisheng_editor'           => array( 'is_bisheng' => true ),
		'bisheng_page'             => array( 'page' => 'bisheng-studio' ),
		'block_editor'             => array( 'is_block_editor' => true ),
		'customizer'               => array( 'pagenow' => 'customize.php' ),
		'query_emergency_off'      => array( 'query_skin' => 'off' ),
	);
	foreach ( $cases as $label => $ctx ) {
		$assert( true === $guard->should_bypass( $ctx ), "BypassGuard skips {$label}" );
		$cls = $guard->filter_admin_body_class( 'wp-admin', $ctx );
		$assert( false === strpos( $cls, 'wpmud-skin-active' ) && false !== strpos( $cls, 'wpmud-skin-bypass' ), "BypassGuard emits wpmud-skin-bypass for {$label}" );
	}

	Options::set_skin_disabled_for_user( 5, true );
	$assert( 'user_preference_disabled' === $guard->explain_decision( array( 'user_id' => 5 ) )['reason'], 'BypassGuard honors per-user disable_skin meta' );

	add_filter( 'wpmud_bypass_skin', '__return_true' );
	$assert( 'filter_override' === $guard->explain_decision( array( 'user_id' => 1 ) )['reason'], 'BypassGuard honors wpmud_bypass_skin filter' );

	WPMUD_Test_State::reset();
	Options::update( array( 'skin_enabled' => false ) );
	$assert( 'setting_disabled' === $guard->explain_decision( array( 'user_id' => 1 ) )['reason'], 'BypassGuard skips when global skin_enabled is false' );
}

function wpmud_test_suite_integration( callable $assert ): void {
	WPMUD_Test_State::reset();
	Migration::run();
	Options::update(
		array(
			'whitelabel'       => array( 'enabled' => true, 'brand_name' => 'Acme Cloud' ),
			'ai_brief_enabled' => true,
		)
	);
	$suite = new SuiteIntegration();

	// S2 gates locked when neither wp-china-yes nor wpmind/AI_Client is active.
	$wl_locked = $suite->get_whitelabel_gate();
	$ai_locked = $suite->get_ai_brief_gate();
	$assert( false === $wl_locked['unlocked'] && false === $wl_locked['effective_enabled'], 'WPCY S2 whitelabel gate locked without wp-china-yes' );
	$assert( false === $ai_locked['unlocked'] && false === $ai_locked['effective_enabled'], 'WPMind S2 AI brief gate locked without wpmind or AI_Client' );

	// Unlock via wp-china-yes & wpmind active plugins.
	WPMUD_Test_State::$site_options['active_sitewide_plugins'] = array(
		'wp-china-yes/wp-china-yes.php' => time(),
		'wpmind/wpmind.php'             => time(),
	);
	$wl_open = $suite->get_whitelabel_gate();
	$ai_open = $suite->get_ai_brief_gate();
	$assert( true === $wl_open['unlocked'] && true === $wl_open['effective_enabled'], 'WPCY S2 whitelabel gate unlocks when wp-china-yes active' );
	$assert( true === $ai_open['unlocked'] && 'wpmind' === $ai_open['provider'] && true === $ai_open['effective_enabled'], 'WPMind S2 AI brief gate unlocks via wpmind' );

	// Unlock AI brief via WP 7.0 AI_Client fallback filter when wpmind absent.
	WPMUD_Test_State::$site_options['active_sitewide_plugins'] = array();
	add_filter( 'wpmud_is_wp_ai_client_available', '__return_true' );
	$ai_wp7 = $suite->get_ai_brief_gate();
	$assert( true === $ai_wp7['unlocked'] && 'wp_ai_client' === $ai_wp7['provider'], 'AI brief gate unlocks via WP 7.0 AI_Client' );

	// Takeover & Yield protocol against WPMU_Core inventory admin bar hook (priority 100).
	$core = \WPMU_Core::instance();
	add_action( 'admin_bar_menu', array( $core->inventory(), 'register_admin_bar_switcher' ), 100 );
	$suite->register_hooks();
	$assert( true === apply_filters( 'wpmu_dashboard_switcher_active', false ), 'SuiteIntegration advertises wpmu_dashboard_switcher_active' );
	$assert( true === $suite->yield_core_admin_bar_switcher(), 'SuiteIntegration yields WPMU_Inventory admin_bar_menu@100 switcher' );
	$assert( 'M1' === $suite->get_multisite_profile()['profile'], 'MULTISITE-STD-2026-20 profile is M1' );
}

function wpmud_test_export_import_security( callable $assert ): void {
	WPMUD_Test_State::reset();
	Migration::run();
	$sec = new SettingsExportImport();

	// Missing/bad CSRF nonce blocked.
	$no_nonce = $sec->verify_export_request( array() );
	$assert( is_wp_error( $no_nonce ) && 'wpmud_csrf_failed' === $no_nonce->get_error_code(), 'Export without nonce fails closed with wpmud_csrf_failed' );
	$bad_nonce = $sec->verify_import_request( array( '_wpnonce' => 'forged' ) );
	$assert( is_wp_error( $bad_nonce ) && 'wpmud_csrf_failed' === $bad_nonce->get_error_code(), 'Import with invalid nonce fails closed' );

	// Non-super-admin blocked even with valid nonce.
	WPMUD_Test_State::$valid_nonces[ SettingsExportImport::EXPORT_NONCE_ACTION ] = 'good_exp';
	WPMUD_Test_State::$valid_nonces[ SettingsExportImport::IMPORT_NONCE_ACTION ] = 'good_imp';
	WPMUD_Test_State::$super_admin = false;
	$non_sa = $sec->verify_export_request( array( '_wpnonce' => 'good_exp' ) );
	$assert( is_wp_error( $non_sa ) && 'wpmud_forbidden' === $non_sa->get_error_code(), 'Non-super-admin blocked on export' );

	// Valid super admin export & round-trip import.
	WPMUD_Test_State::$super_admin = true;
	$assert( true === $sec->verify_export_request( array( '_wpnonce' => 'good_exp' ) ), 'Super admin with valid nonce passes export check' );
	$exported = $sec->build_export_payload();
	$assert( SettingsExportImport::SCHEMA_ID === $exported['schema'], 'Export includes canonical v2 schema ID' );
	$exported['settings']['quick_links'] = array(
		array( 'title' => 'WPMultisite', 'url' => 'https://wpmultisite.com/', 'icon' => 'link', 'new_tab' => true ),
		array( 'title' => 'Sites', 'url' => '/wp-admin/network/sites.php', 'icon' => 'list', 'new_tab' => false ),
	);
	$applied = $sec->apply_import( (string) json_encode( $exported ), array( '_wpnonce' => 'good_imp' ) );
	$assert( is_array( $applied ) && 2 === count( $applied['quick_links'] ), 'Valid round-trip JSON import succeeds' );

	// Unknown schema key rejected.
	$bad_schema = $sec->validate_and_sanitize_payload( (string) json_encode( array( 'schema' => SettingsExportImport::SCHEMA_ID, 'settings' => array( 'evil_key' => 1 ) ) ) );
	$assert( is_wp_error( $bad_schema ) && 'wpmud_invalid_schema' === $bad_schema->get_error_code(), 'Unknown setting keys rejected by schema whitelist' );

	// SSRF URLs blocked across quick_links, contact_info, and whitelabel.
	$ssrf_urls = array(
		'http://127.0.0.1/admin',
		'http://169.254.169.254/latest/meta-data/',
		'http://localhost:8080/internal',
		'http://10.0.0.5/secret',
		'javascript:alert(1)',
		'file:///etc/passwd',
	);
	foreach ( $ssrf_urls as $bad_url ) {
		$payload = array(
			'schema'   => SettingsExportImport::SCHEMA_ID,
			'settings' => array(
				'quick_links' => array( array( 'title' => 'Probe', 'url' => $bad_url ) ),
			),
		);
		$res = $sec->validate_and_sanitize_payload( (string) json_encode( $payload ) );
		$assert( is_wp_error( $res ) && 'wpmud_ssrf_blocked' === $res->get_error_code(), "SSRF URL blocked: {$bad_url}" );
	}
}

function wpmud_test_abilities_and_uninstall( callable $assert ): void {
	WPMUD_Test_State::reset();
	Migration::run();
	WPMUD_Test_State::$sites = array(
		(object) array( 'blog_id' => 1, 'domain' => 'main.example.com', 'path' => '/', 'blogname' => 'Main', 'public' => 1, 'archived' => 0, 'spam' => 0, 'deleted' => 0 ),
		(object) array( 'blog_id' => 2, 'domain' => 'blog2.example.com', 'path' => '/', 'blogname' => 'Blog Two', 'public' => 1, 'archived' => 0, 'spam' => 0, 'deleted' => 0 ),
	);
	WPMUD_Test_State::$user_blogs[9] = array(
		2 => (object) array( 'userblog_id' => 2, 'blogname' => 'Blog Two', 'domain' => 'blog2.example.com', 'path' => '/', 'siteurl' => 'https://blog2.example.com' ),
	);

	$abilities = new DashboardAbilities( new StandaloneProvider( new SnapshotRunner() ), new SuiteIntegration() );

	// Graceful no-op on WP < 7.0 (wp_register_ability not defined yet).
	$assert( 0 === $abilities->register_abilities(), 'Abilities gracefully no-op when wp_register_ability is absent' );

	// Define WP 7.0 ability registration stubs and verify 3 read-only abilities register.
	if ( ! function_exists( 'wp_register_ability' ) ) {
		function wp_register_ability( string $name, array $args ): void { WPMUD_Test_State::$abilities[ $name ] = $args; }
		function wp_register_ability_category( string $name, array $args ): void { WPMUD_Test_State::$ability_categories[ $name ] = $args; }
	}
	$assert( true === $abilities->register_category(), 'Ability category registers on WP 7.0+' );
	$assert( 3 === $abilities->register_abilities(), 'Registers exactly 3 read-only abilities' );
	foreach ( array( 'wpmu-dashboard/summary', 'wpmu-dashboard/view-config', 'wpmu-dashboard/site-quick-jump' ) as $aname ) {
		$assert( isset( WPMUD_Test_State::$abilities[ $aname ] ), "Ability {$aname} registered" );
		$assert( true === WPMUD_Test_State::$abilities[ $aname ]['meta']['annotations']['readonly'], "Ability {$aname} marked readonly" );
		$assert( false === WPMUD_Test_State::$abilities[ $aname ]['meta']['annotations']['destructive'], "Ability {$aname} marked non-destructive" );
	}

	// Unauthenticated user denied on all 3 abilities.
	WPMUD_Test_State::$logged_in = false;
	$assert( false === $abilities->can_read_summary( array( 'scope' => 'network' ) ), 'Unauthenticated denied on summary' );
	$assert( false === $abilities->can_read_network_config(), 'Unauthenticated denied on view-config' );
	$assert( false === $abilities->can_read_quick_jump(), 'Unauthenticated denied on site-quick-jump' );

	// Subscriber (`read` only): denied on view-config & network summary; site-quick-jump scoped to own blog #2 only.
	WPMUD_Test_State::$logged_in       = true;
	WPMUD_Test_State::$current_user_id = 9;
	WPMUD_Test_State::$caps            = array( 'manage_network' => false, 'read' => true );
	$assert( false === $abilities->can_read_network_config(), 'Subscriber denied on view-config' );
	$assert( false === $abilities->can_read_summary( array( 'scope' => 'network' ) ), 'Subscriber denied on network summary' );
	$assert( true === $abilities->can_read_summary( array( 'scope' => 'subsite', 'blog_id' => 2 ) ), 'Subscriber allowed on own subsite summary' );
	$assert( false === $abilities->can_read_summary( array( 'scope' => 'subsite', 'blog_id' => 1 ) ), 'Subscriber denied on foreign subsite summary' );
	$jump_sub = $abilities->execute_site_quick_jump( array() );
	$assert( 'user_blogs' === $jump_sub['scope'] && 1 === $jump_sub['total'] && 2 === $jump_sub['sites'][0]['blog_id'], 'Subscriber site-quick-jump restricted strictly to own blogs' );

	// Super admin allowed on all 3 abilities with payload <= 16 KB.
	WPMUD_Test_State::$current_user_id = 1;
	WPMUD_Test_State::$caps            = array( 'manage_network' => true, 'read' => true );
	$sum = $abilities->execute_summary( array( 'scope' => 'network' ) );
	$cfg = $abilities->execute_view_config();
	$jmp = $abilities->execute_site_quick_jump( array( 'search' => 'blog2' ) );
	$assert( is_array( $sum ) && strlen( (string) json_encode( $sum ) ) <= DashboardAbilities::MAX_PAYLOAD_BYTES, 'Super admin summary succeeds within 16 KB budget' );
	$assert( is_array( $cfg ) && 'M1' === $cfg['multisite_profile']['profile'], 'Super admin view-config returns M1 profile and gates' );
	$assert( is_array( $jmp ) && 1 === $jmp['total'] && 2 === $jmp['sites'][0]['blog_id'], 'Super admin site-quick-jump searches full network' );

	// Uninstall preserves settings by default, deletes when delete_data_on_uninstall=true.
	if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
		define( 'WP_UNINSTALL_PLUGIN', true );
	}
	WPMUD_Test_State::$scheduled_crons[ SnapshotRunner::CRON_HOOK ] = time() + 30;
	WPMUD_Test_State::$site_transients[ SnapshotRunner::SNAPSHOT_TRANSIENT ] = array( 'kpi' => array() );
	include dirname( __DIR__ ) . '/uninstall.php';
	$assert( is_array( Options::get_raw() ), 'Uninstall preserves wpmu_dashboard_settings by default' );
	$assert( ! isset( WPMUD_Test_State::$scheduled_crons[ SnapshotRunner::CRON_HOOK ] ), 'Uninstall always clears scheduled cron hooks' );
	$assert( false === get_site_transient( SnapshotRunner::SNAPSHOT_TRANSIENT ), 'Uninstall always clears snapshot transient' );

	Options::update( array( 'delete_data_on_uninstall' => true ) );
	include dirname( __DIR__ ) . '/uninstall.php';
	$assert( null === Options::get_raw(), 'Uninstall removes settings when delete_data_on_uninstall is true' );
	$assert( ! empty( WPMUD_Test_State::$wpdb_deletes ), 'Uninstall cleans per-user skin preference via $wpdb->delete()' );
}

function wpmud_test_static_compliance( callable $assert ): void {
	$root = dirname( __DIR__ );
	$assert( ! file_exists( $root . '/assets/dashboard.css' ), 'Dead 4,334-line assets/dashboard.css is deleted' );
	$assert( ! file_exists( $root . '/includes/class-performance-manager.php' ), 'P0 class-performance-manager.php is deleted' );

	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $file ) {
		/** @var SplFileInfo $file */
		$path = str_replace( '\\', '/', $file->getPathname() );
		$rel  = ltrim( substr( $path, strlen( str_replace( '\\', '/', $root ) ) ), '/' );
		if ( 0 === strpos( $rel, '.git/' ) || 0 === strpos( $rel, 'lib/wenpai-admin-ui/' ) ) {
			continue;
		}
		$assert( '.bak' !== substr( $rel, -4 ), "No .bak backup file left in repo: {$rel}" );
		if ( 'php' !== strtolower( $file->getExtension() ) || 0 === strpos( $rel, 'languages/' ) ) {
			continue;
		}
		$content = (string) file_get_contents( $path );
		$lines   = substr_count( $content, "\n" ) + 1;
		$assert( $lines <= 400, "File line budget <= 400 lines: {$rel} ({$lines}L)" );
		if ( 0 === strpos( $rel, 'tests/' ) ) {
			continue;
		}
		$assert( false === strpos( $content, 'str_starts_with(' ), "PHP 7.4 compat (no str_starts_with): {$rel}" );
		$assert( false === strpos( $content, 'str_ends_with(' ), "PHP 7.4 compat (no str_ends_with): {$rel}" );
		$assert( false === strpos( $content, 'str_contains(' ), "PHP 7.4 compat (no str_contains): {$rel}" );
		$assert( false === strpos( $content, 'ob_end_clean(' ), "No global ob_end_clean() P0 bomb: {$rel}" );
		$assert( false === strpos( $content, 'pre_get_sites' ), "No pre_get_sites hijack: {$rel}" );
		$assert( false === strpos( $content, 'pre_get_users' ), "No pre_get_users hijack: {$rel}" );
		$assert( false === stripos( $content, 'OPTIMIZE TABLE' ), "SQLite compat (no OPTIMIZE TABLE): {$rel}" );
		$assert( false === stripos( $content, 'TRUNCATE TABLE' ), "SQLite compat (no TRUNCATE TABLE): {$rel}" );
		$assert( false === stripos( $content, 'UNIX_TIMESTAMP(' ), "SQLite compat (no UNIX_TIMESTAMP): {$rel}" );
		$assert( false === stripos( $content, 'information_schema' ), "SQLite compat (no information_schema): {$rel}" );
		$assert( false === strpos( $content, 'wenpai_plugin_core_boot(' ), "No early wenpai_plugin_core_boot() call: {$rel}" );
	}

	$main = (string) file_get_contents( $root . '/wp-multisite-dashboard.php' );
	$assert( false !== strpos( $main, "add_action( 'init', 'wp_msd_load_textdomain', 1 )" ), 'Textdomain loads strictly on init@1' );
	$assert( false !== strpos( $main, 'Requires PHP: 7.4' ), 'Header declares Requires PHP: 7.4' );
	$assert( false !== strpos( $main, 'Network: true' ), 'Header declares Network: true' );
	$assert( false !== strpos( $main, 'Update URI: https://updates.wenpai.net' ), 'Header preserves Update URI' );
}
