<?php
/**
 * Safe multisite uninstaller for WP Multisite Dashboard v2.0.0.
 *
 * Always cleans transient caches, lock/progress options, and scheduled cron hooks.
 * Preserves user configuration (`wpmu_dashboard_settings`) by default unless the
 * network administrator explicitly enabled `delete_data_on_uninstall`.
 *
 * @package WPMU_Dashboard
 * @since   2.0.0
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// 1. Always unschedule current and legacy WP-Cron hooks.
$wpmud_cron_hooks = array(
	'wpmud_snapshot_batch_run',
	'msd_widget_detection_cron',
	'msd_cache_warmup_cron',
	'msd_cleanup_cron',
	'msd_performance_check_cron',
	'msd_async_load_data',
);
foreach ( $wpmud_cron_hooks as $wpmud_hook ) {
	if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
		wp_clear_scheduled_hook( $wpmud_hook );
	}
}

// 2. Always remove runtime caches and BatchLock ephemeral state.
$wpmud_transients = array(
	'wpmud_network_snapshot',
	'wpmud_network_snapshot_stale',
	'wpmud_core_bridge_summary',
	'msd_detected_widgets',
	'msd_activation_notice',
);
foreach ( $wpmud_transients as $wpmud_transient ) {
	if ( function_exists( 'delete_site_transient' ) ) {
		delete_site_transient( $wpmud_transient );
	}
}
if ( function_exists( 'delete_site_option' ) ) {
	delete_site_option( 'wenpai_core_lock_wpmud_snapshot' );
	delete_site_option( 'wenpai_core_prog_wpmud_snapshot' );
}

// 3. Respect opt-in data preservation policy.
$wpmud_settings    = function_exists( 'get_site_option' ) ? get_site_option( 'wpmu_dashboard_settings', array() ) : array();
$wpmud_delete_data = is_array( $wpmud_settings ) && ! empty( $wpmud_settings['delete_data_on_uninstall'] );

if ( ! $wpmud_delete_data ) {
	return;
}

// 4. Full cleanup when `delete_data_on_uninstall` is explicitly enabled.
$wpmud_site_options = array(
	'wpmu_dashboard_settings',
	'msd_enabled_widgets',
	'msd_disabled_system_widgets',
	'msd_quick_links',
	'msd_contact_info',
	'msd_news_sources',
	'msd_last_widget_detection',
	'msd_performance_metrics',
	'msd_todo_items',
	'weixiaoduo_account_binding',
	'wpmud_wxd_installation_id',
	'wpmud_eco_services',
);
foreach ( $wpmud_site_options as $wpmud_opt ) {
	if ( function_exists( 'delete_site_option' ) ) {
		delete_site_option( $wpmud_opt );
	}
}

// Clean per-user skin fallback preference using engine-agnostic $wpdb->delete().
global $wpdb;
if ( isset( $wpdb ) && is_object( $wpdb ) && ! empty( $wpdb->usermeta ) && method_exists( $wpdb, 'delete' ) ) {
	foreach ( array( 'wpmu_dashboard_disable_skin', 'wpmu_dashboard_starred_sites', 'wpmu_dashboard_recent_sites', 'wpmu_dashboard_dismiss_upgrade', 'wpmud_starred_sites', 'wpmud_recent_sites', 'wpmud_upgrade_banner_dismissed' ) as $wpmud_meta_key ) {
		$wpdb->delete(
			$wpdb->usermeta,
			array( 'meta_key' => $wpmud_meta_key ),
			array( '%s' )
		);
	}
}
