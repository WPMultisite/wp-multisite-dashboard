<?php
/**
 * Offline unit test runner for WP Multisite Dashboard v2.0.0 Phase 1A.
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
wpmud_test_static_compliance( $assert );

$total = $passed + $failed;
echo "WPMU Dashboard v2.0.0 Phase 1A unit tests: {$passed}/{$total} assertions passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
