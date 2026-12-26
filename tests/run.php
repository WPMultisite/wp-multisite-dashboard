<?php
/**
 * Offline unit test runner for WP Multisite Dashboard v2.0.0.
 *
 * Usage: php tests/run.php
 *
 * @package WPMU_Dashboard\Tests
 */

declare(strict_types=1);

require_once __DIR__ . '/stubs.php';

// Boot real WenPai Plugin Core v0.3.0 classes (BatchLock, UrlValidator, MultisiteOptionStore, SuiteRegistrar).
require_once dirname( __DIR__ ) . '/lib/wenpai-admin-ui/core/load.php';
if ( function_exists( 'wenpai_plugin_core_boot' ) ) {
	wenpai_plugin_core_boot();
}

require_once dirname( __DIR__ ) . '/includes/Autoloader.php';
\WPMU_Dashboard\Autoloader::register();

require_once __DIR__ . '/cases-core.php';
require_once __DIR__ . '/cases-security-and-static.php';
require_once __DIR__ . '/cases-phase2.php';
require_once __DIR__ . '/cases-demo.php';
require_once __DIR__ . '/cases-audit-20261227.php';
require_once __DIR__ . '/cases-sprint1-remediation.php';

$passed = 0;
$failed = 0;

$assert = static function ( bool $condition, string $label ) use ( &$passed, &$failed ): void {
	if ( $condition ) {
		++$passed;
		return;
	}
	++$failed;
	fwrite( STDERR, "[FAIL] {$label}\n" );
};

wpmud_test_migration_and_options( $assert );
wpmud_test_snapshot_runner_and_providers( $assert );
wpmud_test_bypass_guard( $assert );
wpmud_test_suite_integration( $assert );
wpmud_test_export_import_security( $assert );
wpmud_test_abilities_and_uninstall( $assert );
wpmud_test_phase2_presets_and_account_gate( $assert );
wpmud_test_phase2_widget_registry_and_zero_load( $assert );
wpmud_test_phase2_rest_auth_and_idor( $assert );
wpmud_test_phase2_whitelabel_charts_and_surfaces( $assert );
wpmud_test_audit_20261227_regressions( $assert );
wpmud_test_sprint1_remediation( $assert );
wpmud_test_static_compliance( $assert );

$total = $passed + $failed;
echo "WPMU Dashboard v2.0.0 unit tests: {$passed}/{$total} assertions passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
