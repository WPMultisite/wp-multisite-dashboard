<?php
/**
 * Main service container for WP Multisite Dashboard v2.0.0.
 *
 * Coordinates backend services, composable widgets, WenPai Ecosystem Services governance,
 * native-inherited admin skin, site switcher, role isolation, REST API, and settings console.
 *
 * @package WPMU_Dashboard\Core
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Core;

use WPMU_Dashboard\Abilities\DashboardAbilities;
use WPMU_Dashboard\Admin\AdminSkin;
use WPMU_Dashboard\Cli\DemoCommand;
use WPMU_Dashboard\Admin\RoleIsolation;
use WPMU_Dashboard\Admin\SettingsPage;
use WPMU_Dashboard\Admin\SiteSwitcher;
use WPMU_Dashboard\Data\CoreBridgeProvider;
use WPMU_Dashboard\Data\DataProviderInterface;
use WPMU_Dashboard\Data\SnapshotRunner;
use WPMU_Dashboard\Data\StandaloneProvider;
use WPMU_Dashboard\Ecosystem\AccountGate;
use WPMU_Dashboard\Ecosystem\BrandTerminology;
use WPMU_Dashboard\Ecosystem\SuiteIntegration;
use WPMU_Dashboard\Ecosystem\WenPaiInstallTab;
use WPMU_Dashboard\Rest\EcosystemRestController;
use WPMU_Dashboard\Rest\RestController;
use WPMU_Dashboard\Security\SettingsExportImport;
use WPMU_Dashboard\Skin\BypassGuard;
use WPMU_Dashboard\Widgets\NetworkWidgets;
use WPMU_Dashboard\Widgets\SubsiteWidgets;
use WPMU_Dashboard\Widgets\WidgetRegistry;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Singleton coordinator for WP Multisite Dashboard.
 */
final class Plugin {

	private static ?self $instance = null;
	private bool $booted           = false;

	private SnapshotRunner $snapshot_runner;
	private SuiteIntegration $suite_integration;
	private AccountGate $account_gate;
	private WidgetRegistry $widget_registry;
	private BypassGuard $bypass_guard;
	private SettingsExportImport $export_import;
	private ?DataProviderInterface $provider        = null;
	private ?DashboardAbilities $abilities          = null;
	private ?RestController $rest                   = null;
	private ?EcosystemRestController $eco_rest      = null;
	private ?AdminSkin $admin_skin                  = null;
	private ?SiteSwitcher $site_switcher            = null;
	private ?RoleIsolation $role_isolation          = null;
	private ?NetworkWidgets $network_widgets        = null;
	private ?SubsiteWidgets $subsite_widgets        = null;
	private ?SettingsPage $settings_page            = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public static function reset(): void {
		self::$instance = null;
		Options::reset_store();
	}

	private function __construct() {
		$this->snapshot_runner   = new SnapshotRunner();
		$this->suite_integration = new SuiteIntegration();
		$this->account_gate      = new AccountGate( $this->suite_integration );
		$this->widget_registry   = new WidgetRegistry( $this->account_gate );
		$this->bypass_guard      = new BypassGuard();
		$this->export_import     = new SettingsExportImport();
	}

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
		( new BrandTerminology( $this->account_gate ) )->register_hooks();
		( new WenPaiInstallTab( $this->account_gate ) )->register_hooks();
		$this->snapshot_runner->register_hooks();
		$this->bypass_guard->register_hooks();
		$this->export_import->register_hooks();
		$this->abilities()->register_hooks();
		$this->rest()->register_hooks();
		$this->ecosystem_rest()->register_hooks();
		$this->admin_skin()->register_hooks();
		$this->site_switcher()->register_hooks();
		$this->role_isolation()->register_hooks();
		$this->network_widgets()->register_hooks();
		$this->subsite_widgets()->register_hooks();
		$this->settings_page()->register_hooks();
		DemoCommand::register();

		if ( class_exists( 'WP_Multisite_Dashboard_Updater' ) && defined( 'WP_MSD_PLUGIN_FILE' ) && function_exists( 'plugin_basename' ) ) {
			new \WP_Multisite_Dashboard_Updater( plugin_basename( WP_MSD_PLUGIN_FILE ), WP_MSD_VERSION );
		}
	}

	public function provider(): DataProviderInterface {
		if ( null === $this->provider ) {
			$this->provider = CoreBridgeProvider::is_available()
				? new CoreBridgeProvider()
				: new StandaloneProvider( $this->snapshot_runner );
		}
		return $this->provider;
	}

	public function snapshot_runner(): SnapshotRunner { return $this->snapshot_runner; }
	public function suite(): SuiteIntegration { return $this->suite_integration; }
	public function account_gate(): AccountGate { return $this->account_gate; }
	public function widget_registry(): WidgetRegistry { return $this->widget_registry; }
	public function bypass_guard(): BypassGuard { return $this->bypass_guard; }
	public function export_import(): SettingsExportImport { return $this->export_import; }

	public function abilities(): DashboardAbilities {
		if ( null === $this->abilities ) {
			$this->abilities = new DashboardAbilities( $this->provider(), $this->suite_integration );
		}
		return $this->abilities;
	}

	public function rest(): RestController {
		if ( null === $this->rest ) {
			$this->rest = new RestController( $this->provider(), $this->snapshot_runner, $this->widget_registry, $this->account_gate );
		}
		return $this->rest;
	}

	public function ecosystem_rest(): EcosystemRestController {
		if ( null === $this->eco_rest ) {
			$this->eco_rest = new EcosystemRestController();
		}
		return $this->eco_rest;
	}

	public function admin_skin(): AdminSkin {
		if ( null === $this->admin_skin ) {
			$this->admin_skin = new AdminSkin( $this->bypass_guard, $this->account_gate );
		}
		return $this->admin_skin;
	}

	public function site_switcher(): SiteSwitcher {
		if ( null === $this->site_switcher ) {
			$this->site_switcher = new SiteSwitcher( $this->account_gate );
		}
		return $this->site_switcher;
	}

	public function role_isolation(): RoleIsolation {
		if ( null === $this->role_isolation ) {
			$this->role_isolation = new RoleIsolation();
		}
		return $this->role_isolation;
	}

	public function network_widgets(): NetworkWidgets {
		if ( null === $this->network_widgets ) {
			$this->network_widgets = new NetworkWidgets( $this->provider(), $this->widget_registry, $this->suite_integration, $this->account_gate );
		}
		return $this->network_widgets;
	}

	public function subsite_widgets(): SubsiteWidgets {
		if ( null === $this->subsite_widgets ) {
			$this->subsite_widgets = new SubsiteWidgets( $this->widget_registry, $this->account_gate );
		}
		return $this->subsite_widgets;
	}

	public function settings_page(): SettingsPage {
		if ( null === $this->settings_page ) {
			$this->settings_page = new SettingsPage(
				$this->suite_integration,
				$this->account_gate,
				$this->widget_registry,
				$this->provider(),
				$this->snapshot_runner,
				$this->bypass_guard,
				$this->export_import
			);
		}
		return $this->settings_page;
	}

	public function render_multisite_required_notice(): void {
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( '文派多站点仪表盘需要在 WordPress 多站点模式下运行。', 'wp-multisite-dashboard' );
		echo '</p></div>';
	}
}
