<?php
/**
 * Plugin Name: 文派多站点仪表盘
 * Plugin URI: https://wpmultisite.com/plugins/wp-multisite-dashboard
 * Description: 文派多站点仪表盘（WP Multisite Dashboard）：现代 WordPress 多站点仪表盘、顶栏站点切换器、客户工作台隔离与多站点套件主控中心。
 * Version: 2.0.0-alpha.1
 * Author: 文派开源
 * Author URI: https://wpcy.com
 * License: GPLv2+
 * Text Domain: wp-multisite-dashboard
 * Domain Path: /languages
 * Network: true
 * Requires at least: 6.2
 * Tested up to: 7.2
 * Requires PHP: 7.4
 * Update URI: https://updates.wenpai.net
 *
 * @package WPMU_Dashboard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_MSD_VERSION' ) ) {
	define( 'WP_MSD_VERSION', '2.0.0-alpha.1' );
}
if ( ! defined( 'WP_MSD_MIN_PHP' ) ) {
	define( 'WP_MSD_MIN_PHP', '7.4' );
}
if ( ! defined( 'WP_MSD_PLUGIN_FILE' ) ) {
	define( 'WP_MSD_PLUGIN_FILE', __FILE__ );
}
if ( ! defined( 'WP_MSD_PLUGIN_DIR' ) ) {
	define( 'WP_MSD_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'WP_MSD_PLUGIN_URL' ) ) {
	define( 'WP_MSD_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}

if ( version_compare( PHP_VERSION, WP_MSD_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			echo '<div class="notice notice-error"><p>';
			echo esc_html(
				sprintf(
					/* translators: %s: minimum PHP version */
					__( 'WP Multisite Dashboard requires PHP %s or higher.', 'wp-multisite-dashboard' ),
					WP_MSD_MIN_PHP
				)
			);
			echo '</p></div>';
		}
	);
	return;
}

// Top-level dual-kernel candidate registration ONLY (kit + bundled core).
// Never boot plugin core early here so plugins_loaded@0/1 arbitrates cleanly.
$wpmud_kit_loader = WP_MSD_PLUGIN_DIR . 'lib/wenpai-admin-ui/php/load.php';
if ( is_readable( $wpmud_kit_loader ) ) {
	require_once $wpmud_kit_loader;
}
unset( $wpmud_kit_loader );

require_once WP_MSD_PLUGIN_DIR . 'includes/Autoloader.php';
\WPMU_Dashboard\Autoloader::register();

/**
 * Loads plugin textdomain strictly on init@1 (zero WP 6.7+ JIT translation notices).
 *
 * @return void
 */
function wp_msd_load_textdomain(): void {
	load_plugin_textdomain(
		'wp-multisite-dashboard',
		false,
		dirname( plugin_basename( WP_MSD_PLUGIN_FILE ) ) . '/languages'
	);
}
add_action( 'init', 'wp_msd_load_textdomain', 1 );

/**
 * Activation handler enforcing multisite mode and running v2 migration.
 *
 * @return void
 */
function wp_msd_activate(): void {
	if ( ! is_multisite() ) {
		if ( function_exists( 'deactivate_plugins' ) ) {
			deactivate_plugins( plugin_basename( WP_MSD_PLUGIN_FILE ) );
		}
		wp_die(
			esc_html__( 'WP Multisite Dashboard requires WordPress Multisite to be enabled.', 'wp-multisite-dashboard' )
		);
	}

	\WPMU_Dashboard\Core\Migration::run( false );
	\WPMU_Dashboard\Core\Plugin::instance()->snapshot_runner()->schedule_refresh();
}
register_activation_hook( __FILE__, 'wp_msd_activate' );

/**
 * Boots plugin backend services on plugins_loaded@12 (strictly after dual-kernel arbitration).
 *
 * @return void
 */
function wp_msd_boot(): void {
	if ( class_exists( '\\WenPai\\PluginCore\\Updater\\UpdaterClient' ) ) {
		( new \WenPai\PluginCore\Updater\UpdaterClient(
			plugin_basename( WP_MSD_PLUGIN_FILE ),
			WP_MSD_VERSION,
			array(
				'slug'     => 'wp-multisite-dashboard',
				'home_url' => 'https://wpmultisite.com/',
			)
		) )->register();
	} elseif ( is_readable( WP_MSD_PLUGIN_DIR . 'includes/class-wenpai-updater.php' ) ) {
		require_once WP_MSD_PLUGIN_DIR . 'includes/class-wenpai-updater.php';
	}
	\WPMU_Dashboard\Core\Plugin::instance()->boot();
}
add_action( 'plugins_loaded', 'wp_msd_boot', 12 );
