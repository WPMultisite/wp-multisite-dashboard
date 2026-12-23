<?php
/**
 * Static classmap and PSR-4 autoloader for WP Multisite Dashboard v2.0.0.
 *
 * @package WPMU_Dashboard
 * @since   2.0.0
 */

namespace WPMU_Dashboard;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Loads WPMU_Dashboard namespaced classes without Composer runtime overhead.
 */
final class Autoloader {

	/**
	 * Whether the autoloader has already been registered.
	 *
	 * @var bool
	 */
	private static bool $registered = false;

	/**
	 * Static classmap for deterministic O(1) resolution.
	 *
	 * @var array<string, string>
	 */
	private const CLASSMAP = array(
		'WPMU_Dashboard\\Core\\Options'                  => 'Core/Options.php',
		'WPMU_Dashboard\\Core\\Migration'                => 'Core/Migration.php',
		'WPMU_Dashboard\\Core\\Plugin'                   => 'Core/Plugin.php',
		'WPMU_Dashboard\\Data\\DataProviderInterface'    => 'Data/DataProviderInterface.php',
		'WPMU_Dashboard\\Data\\CoreBridgeProvider'       => 'Data/CoreBridgeProvider.php',
		'WPMU_Dashboard\\Data\\StandaloneProvider'       => 'Data/StandaloneProvider.php',
		'WPMU_Dashboard\\Data\\SnapshotRunner'           => 'Data/SnapshotRunner.php',
		'WPMU_Dashboard\\Ecosystem\\SuiteIntegration'    => 'Ecosystem/SuiteIntegration.php',
		'WPMU_Dashboard\\Skin\\BypassGuard'              => 'Skin/BypassGuard.php',
		'WPMU_Dashboard\\Abilities\\DashboardAbilities'  => 'Abilities/DashboardAbilities.php',
		'WPMU_Dashboard\\Security\\SettingsExportImport' => 'Security/SettingsExportImport.php',
	);

	/**
	 * Registers the SPL autoloader idempotently.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;
		spl_autoload_register( array( __CLASS__, 'autoload' ) );
	}

	/**
	 * Resolves a class name under the WPMU_Dashboard namespace.
	 *
	 * @param string $class Fully-qualified class name.
	 * @return void
	 */
	public static function autoload( string $class ): void {
		if ( 0 !== strpos( $class, 'WPMU_Dashboard\\' ) ) {
			return;
		}

		if ( isset( self::CLASSMAP[ $class ] ) ) {
			$path = __DIR__ . '/' . self::CLASSMAP[ $class ];
			if ( is_readable( $path ) ) {
				require_once $path;
			}
			return;
		}

		$relative = substr( $class, strlen( 'WPMU_Dashboard\\' ) );
		$path     = __DIR__ . '/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
}
