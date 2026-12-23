<?php
/**
 * Idempotent v1.5.x to v2.0.0 migration manager.
 *
 * Implements owner-approved transition rules:
 * - Fresh install: `skin_enabled => true`, `upgrade_skin_banner => false`.
 * - Upgrade from v1.5.x: `skin_enabled => false`, `upgrade_skin_banner => true`,
 *   lossless migration of `msd_quick_links`, `msd_contact_info`, and
 *   `msd_disabled_system_widgets`, plus safe cleanup of obsolete options and crons.
 *
 * @package WPMU_Dashboard\Core
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Core;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Handles fresh-install initialization and v1.5.x -> v2.0.0 data migration.
 */
final class Migration {

	/** Legacy v1.5.x site options indicating an existing installation. */
	public const LEGACY_SIGNAL_OPTIONS = array(
		'msd_enabled_widgets',
		'msd_disabled_system_widgets',
		'msd_quick_links',
		'msd_contact_info',
		'msd_news_sources',
		'msd_last_widget_detection',
	);

	/** Obsolete v1.5.x site options safely removed after v2 settings are persisted. */
	public const OBSOLETE_SITE_OPTIONS = array(
		'msd_enabled_widgets',
		'msd_news_sources',
		'msd_last_widget_detection',
		'msd_performance_metrics',
		'msd_todo_items',
	);

	/** Obsolete v1.5.x site transients safely removed during migration. */
	public const OBSOLETE_TRANSIENTS = array(
		'msd_detected_widgets',
		'msd_activation_notice',
	);

	/** Obsolete v1.5.x WP-Cron hooks unscheduled during migration. */
	public const LEGACY_CRON_HOOKS = array(
		'msd_widget_detection_cron',
		'msd_cache_warmup_cron',
		'msd_cleanup_cron',
		'msd_performance_check_cron',
		'msd_async_load_data',
	);

	/**
	 * Runs migration only when v2 settings have not reached current schema version.
	 *
	 * @return array<string, mixed>
	 */
	public static function maybe_migrate(): array {
		$current = Options::get_raw();
		if (
			is_array( $current )
			&& isset( $current['schema_version'] )
			&& version_compare( (string) $current['schema_version'], Options::SCHEMA_VERSION, '>=' )
		) {
			return array(
				'status' => 'noop',
				'mode'   => 'already_migrated',
			);
		}
		return self::run( false );
	}

	/**
	 * Detects whether legacy v1.5.x options or transients exist in the network.
	 *
	 * @return bool
	 */
	public static function has_legacy_v1_state(): bool {
		if ( function_exists( 'get_site_option' ) ) {
			foreach ( self::LEGACY_SIGNAL_OPTIONS as $key ) {
				if ( false !== get_site_option( $key, false ) ) {
					return true;
				}
			}
		}
		if ( function_exists( 'get_site_transient' ) ) {
			foreach ( self::OBSOLETE_TRANSIENTS as $tkey ) {
				if ( false !== get_site_transient( $tkey ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Executes fresh initialization or lossless v1.5.x -> v2.0.0 migration.
	 *
	 * @param bool $force Force re-run even when schema_version is already current.
	 * @return array<string, mixed>
	 */
	public static function run( bool $force = false ): array {
		$existing = Options::get_raw();
		if (
			! $force
			&& is_array( $existing )
			&& isset( $existing['schema_version'] )
			&& version_compare( (string) $existing['schema_version'], Options::SCHEMA_VERSION, '>=' )
		) {
			return array(
				'status' => 'noop',
				'mode'   => 'already_migrated',
			);
		}

		$is_upgrade = self::has_legacy_v1_state();
		$payload    = Options::defaults();

		if ( ! $is_upgrade ) {
			$payload['skin_enabled']        = true;
			$payload['upgrade_skin_banner'] = false;
			$saved                          = Options::update( $payload, false );
			return array(
				'status'         => 'migrated',
				'mode'           => 'fresh_install',
				'schema_version' => $saved['schema_version'],
				'skin_enabled'   => (bool) $saved['skin_enabled'],
			);
		}

		// Upgrade from v1.5.x: keep native WP look until admin opts in via banner.
		$payload['skin_enabled']        = false;
		$payload['upgrade_skin_banner'] = true;

		$legacy_links = function_exists( 'get_site_option' ) ? get_site_option( 'msd_quick_links', array() ) : array();
		if ( is_array( $legacy_links ) && ! empty( $legacy_links ) ) {
			$payload['quick_links'] = Options::sanitize_quick_links( $legacy_links );
		}

		$legacy_contact = function_exists( 'get_site_option' ) ? get_site_option( 'msd_contact_info', array() ) : array();
		if ( is_array( $legacy_contact ) && ! empty( $legacy_contact ) ) {
			$payload['contact_info'] = Options::sanitize_contact_info( $legacy_contact );
		}

		$legacy_disabled = function_exists( 'get_site_option' ) ? get_site_option( 'msd_disabled_system_widgets', array() ) : array();
		if ( is_array( $legacy_disabled ) && ! empty( $legacy_disabled ) ) {
			$payload['hidden_system_widgets'] = $legacy_disabled;
		}

		$saved = Options::update( $payload, false );

		$cleaned_options = self::cleanup_obsolete_options();
		$cleared_crons   = self::clear_legacy_crons();

		$non_empty_contact = 0;
		foreach ( $saved['contact_info'] as $val ) {
			if ( '' !== (string) $val ) {
				++$non_empty_contact;
			}
		}

		return array(
			'status'                  => 'migrated',
			'mode'                    => 'upgrade_v1',
			'schema_version'          => $saved['schema_version'],
			'skin_enabled'            => (bool) $saved['skin_enabled'],
			'upgrade_skin_banner'     => (bool) $saved['upgrade_skin_banner'],
			'migrated_quick_links'    => count( $saved['quick_links'] ),
			'migrated_contact_fields' => $non_empty_contact,
			'cleaned_options'         => $cleaned_options,
			'cleared_crons'           => $cleared_crons,
		);
	}

	/**
	 * Removes obsolete v1.5.x site options and transients safely.
	 *
	 * @return string[] List of removed option/transient keys.
	 */
	public static function cleanup_obsolete_options(): array {
		$removed = array();
		if ( function_exists( 'delete_site_option' ) && function_exists( 'get_site_option' ) ) {
			foreach ( self::OBSOLETE_SITE_OPTIONS as $key ) {
				if ( false !== get_site_option( $key, false ) && delete_site_option( $key ) ) {
					$removed[] = $key;
				}
			}
		}
		if ( function_exists( 'delete_site_transient' ) && function_exists( 'get_site_transient' ) ) {
			foreach ( self::OBSOLETE_TRANSIENTS as $tkey ) {
				if ( false !== get_site_transient( $tkey ) && delete_site_transient( $tkey ) ) {
					$removed[] = $tkey;
				}
			}
		}
		return $removed;
	}

	/**
	 * Clears legacy v1.5.x WP-Cron schedules.
	 *
	 * @return string[] List of unscheduled hook names.
	 */
	public static function clear_legacy_crons(): array {
		$cleared = array();
		foreach ( self::LEGACY_CRON_HOOKS as $hook ) {
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				$count = wp_clear_scheduled_hook( $hook );
				if ( false !== $count && (int) $count > 0 ) {
					$cleared[] = $hook;
				}
			} elseif ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_unschedule_event' ) ) {
				$ts = wp_next_scheduled( $hook );
				if ( $ts ) {
					wp_unschedule_event( $ts, $hook );
					$cleared[] = $hook;
				}
			}
		}
		return $cleared;
	}
}
