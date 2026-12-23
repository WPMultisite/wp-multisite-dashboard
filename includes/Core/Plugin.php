<?php
/**
 * Main backend service container for WP Multisite Dashboard v2.0.0.
 *
 * Phase 1A coordinates migration, dual-kernel ecosystem integration, snapshot runner,
 * data provider selection (CoreBridgeProvider vs StandaloneProvider), skin bypass guard,
 * WP 7.0 read-only Abilities, and CSRF-hardened settings export/import.
 *
 * @package WPMU_Dashboard\Core
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Core;

use WPMU_Dashboard\Abilities\DashboardAbilities;
use WPMU_Dashboard\Data\CoreBridgeProvider;
use WPMU_Dashboard\Data\DataProviderInterface;
use WPMU_Dashboard\Data\SnapshotRunner;
use WPMU_Dashboard\Data\StandaloneProvider;
use WPMU_Dashboard\Ecosystem\SuiteIntegration;
use WPMU_Dashboard\Security\SettingsExportImport;
use WPMU_Dashboard\Skin\BypassGuard;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Singleton backend coordinator for WP Multisite Dashboard.
 */
final class Plugin {

	/** Singleton instance. */
	private static ?self $instance = null;

	/** Whether hooks have already been booted. */
	private bool $booted = false;

	private SnapshotRunner $snapshot_runner;
	private SuiteIntegration $suite_integration;
	private BypassGuard $bypass_guard;
	private SettingsExportImport $export_import;
	private ?DataProviderInterface $provider = null;
	private ?DashboardAbilities $abilities   = null;

	/**
	 * Returns singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Resets singleton instance (used in offline tests).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$instance = null;
		Options::reset_store();
	}

	/**
	 * Private constructor wiring stateless backend components.
	 */
	private function __construct() {
		$this->snapshot_runner   = new SnapshotRunner();
		$this->suite_integration = new SuiteIntegration();
		$this->bypass_guard      = new BypassGuard();
		$this->export_import     = new SettingsExportImport();
	}

	/**
	 * Boots backend services on `plugins_loaded` priority 12 (after dual-kernel arbitration).
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		if ( function_exists( 'is_multisite' ) && ! is_multisite() ) {
			if ( function_exists( 'add_action' ) ) {
				add_action( 'admin_notices', array( $this, 'render_multisite_required_notice' ) );
			}
			return;
		}

		Migration::maybe_migrate();

		$this->suite_integration->register_hooks();
		$this->snapshot_runner->register_hooks();
		$this->bypass_guard->register_hooks();
		$this->export_import->register_hooks();
		$this->abilities()->register_hooks();

		if ( class_exists( 'WP_Multisite_Dashboard_Updater' ) && defined( 'WP_MSD_PLUGIN_FILE' ) && function_exists( 'plugin_basename' ) ) {
			new \WP_Multisite_Dashboard_Updater( plugin_basename( WP_MSD_PLUGIN_FILE ), WP_MSD_VERSION );
		}
	}

	/**
	 * Resolves the active read-only data provider (CoreBridge when available, else Standalone).
	 *
	 * @return DataProviderInterface
	 */
	public function provider(): DataProviderInterface {
		if ( null === $this->provider ) {
			$this->provider = CoreBridgeProvider::is_available()
				? new CoreBridgeProvider()
				: new StandaloneProvider( $this->snapshot_runner );
		}
		return $this->provider;
	}

	public function snapshot_runner(): SnapshotRunner {
		return $this->snapshot_runner;
	}

	public function suite(): SuiteIntegration {
		return $this->suite_integration;
	}

	public function bypass_guard(): BypassGuard {
		return $this->bypass_guard;
	}

	public function export_import(): SettingsExportImport {
		return $this->export_import;
	}

	public function abilities(): DashboardAbilities {
		if ( null === $this->abilities ) {
			$this->abilities = new DashboardAbilities( $this->provider(), $this->suite_integration );
		}
		return $this->abilities;
	}

	/**
	 * Renders a concise notice when activated on a single-site installation.
	 *
	 * @return void
	 */
	public function render_multisite_required_notice(): void {
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'WP Multisite Dashboard requires WordPress Multisite to be enabled.', 'wp-multisite-dashboard' );
		echo '</p></div>';
	}
}
