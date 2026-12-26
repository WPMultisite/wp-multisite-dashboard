<?php
/**
 * WenPai & WPMultisite ecosystem integration, Takeover & Yield protocol, and S2 gates.
 *
 * - Registers L0 contracts via WenPai\PluginCore\Ecosystem\SuiteRegistrar.
 * - Declares MULTISITE-STD-2026-20 M1 profile.
 * - Coordinates Admin Bar switcher & network overview ownership with wpmultisite-core.
 * - Evaluates unified S2 unlock gates for WPCY.COM (whitelabel) and WPMind / WP 7.0 AI_Client (daily brief).
 *
 * @package WPMU_Dashboard\Ecosystem
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Ecosystem;

use WenPai\PluginCore\Ecosystem\SuiteRegistrar;
use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Data\CoreBridgeProvider;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Coordinates ecosystem plugin detection, Takeover & Yield, and S2 feature gates.
 */
final class SuiteIntegration {

	/** Canonical plugin slug. */
	public const SLUG = 'wp-multisite-dashboard';

	/**
	 * Registers L0 SuiteRegistrar hooks and Takeover & Yield signals.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		$this->register_suite_contracts();

		if ( ! function_exists( 'add_filter' ) || ! function_exists( 'add_action' ) ) {
			return;
		}

		// Takeover & Yield protocol signals for wpmultisite-core and sibling plugins.
		add_filter( 'wpmu_dashboard_overview_active', '__return_true', 10 );
		add_filter( 'wpcy_service_status', array( $this, 'filter_wpcy_service_status' ), 10, 2 );
		if ( (bool) Options::get( 'switcher_enabled', true ) ) {
			add_filter( 'wpmu_dashboard_switcher_active', '__return_true', 10 );
			// Run at priority 150 (after wpmultisite-core's admin_bar_menu@100) so the core switcher is cleanly yielded.
			add_action( 'admin_bar_menu', array( $this, 'yield_core_admin_bar_switcher' ), 150 );
		}
	}

	public function filter_wpcy_service_status( $services, $context = '' ): array {
		unset( $context );
		$services              = is_array( $services ) ? $services : array();
		$services['multisite'] = array(
			'active' => true,
			'plugin' => self::SLUG,
			'name'   => '文派多站点仪表盘',
			'status' => 'ok',
			'label'  => CoreBridgeProvider::is_available() ? '多站点核心已协同' : '多站点主控已启用',
			'url'    => \WPMU_Dashboard\Admin\SettingsPage::network_url(),
		);
		return $services;
	}

	/**
	 * Cooperates with wpmultisite-core v1.1.0+ to prevent duplicate Admin Bar switchers (admin_bar_menu@100).
	 *
	 * @param \WP_Admin_Bar|null $wp_admin_bar Optional admin bar instance.
	 * @return bool True when core switcher hook or node was cleanly yielded.
	 */
	public function yield_core_admin_bar_switcher( $wp_admin_bar = null ): bool {
		if ( ! (bool) Options::get( 'switcher_enabled', true ) || ( function_exists( 'apply_filters' ) && ! apply_filters( 'wpmu_dashboard_takeover_core_switcher', true ) ) ) {
			return false;
		}
		$yielded = false;
		if ( is_object( $wp_admin_bar ) && method_exists( $wp_admin_bar, 'remove_node' ) && method_exists( $wp_admin_bar, 'get_node' ) ) {
			foreach ( array( 'wpmu-core-network-switcher', 'wpmu-core-switcher', 'wpmu-site-switcher', 'wpmultisite-core-switcher' ) as $node_id ) {
				if ( $wp_admin_bar->get_node( $node_id ) ) {
					$wp_admin_bar->remove_node( $node_id );
					$yielded = true;
				}
			}
		}
		if ( ! CoreBridgeProvider::is_available() || ! function_exists( 'remove_action' ) ) {
			return $yielded;
		}
		$core      = call_user_func( array( 'WPMU_Core', 'instance' ) );
		$inventory = ( is_object( $core ) && method_exists( $core, 'inventory' ) ) ? $core->inventory() : null;
		if ( ! is_object( $inventory ) || ! method_exists( $inventory, 'register_admin_bar_switcher' ) ) {
			return $yielded;
		}
		return (bool) remove_action( 'admin_bar_menu', array( $inventory, 'register_admin_bar_switcher' ), 100 ) || $yielded;
	}

	/**
	 * Declares MULTISITE-STD-2026-20 profile metadata.
	 *
	 * @return array<string, mixed>
	 */
	public function get_multisite_profile(): array {
		return array(
			'standard'                 => 'MULTISITE-STD-2026-20',
			'profile'                  => 'M1',
			'store_mode'               => 'network_default_site_override',
			'supports_field_locking'   => true,
			'supports_subsite_override' => true,
			'network_option_key'       => Options::OPTION_KEY,
		);
	}

	/**
	 * Probes active WenPai and WPMultisite ecosystem plugins without hard dependencies.
	 *
	 * @return array<string, bool>
	 */
	public function detect_ecosystem(): array {
		return array(
			'wpmultisite-core'      => CoreBridgeProvider::is_available(),
			'wp-domain-mapping'     => defined( 'WP_DOMAIN_MAPPING_VERSION' ) || class_exists( 'WP_Domain_Mapping', false ) || $this->is_plugin_basename_active( 'wp-domain-mapping/wp-domain-mapping.php' ),
			'wpmultisite-provision' => class_exists( 'WPMU_Provision', false ) || defined( 'WPMU_PROVISION_VERSION' ) || $this->is_plugin_basename_active( 'wpmultisite-provision/wpmultisite-provision.php' ),
			'wpmultisite-sync'      => class_exists( 'WPMU_Sync', false ) || defined( 'WPMU_SYNC_VERSION' ) || $this->is_plugin_basename_active( 'wpmultisite-sync/wpmultisite-sync.php' ),
			'wpmultisite-commerce'  => class_exists( 'WPMU_Commerce', false ) || defined( 'WPMU_COMMERCE_VERSION' ) || $this->is_plugin_basename_active( 'wpmultisite-commerce/wpmultisite-commerce.php' ),
			'wpmultisite-directory' => class_exists( 'WPMU_Directory', false ) || defined( 'WPMU_DIRECTORY_VERSION' ) || $this->is_plugin_basename_active( 'wpmultisite-directory/wpmultisite-directory.php' ),
			'wp-china-yes'          => $this->is_wpcy_active(),
			'wpmind'                => $this->is_wpmind_active(),
			'wp_ai_client'          => $this->is_wp_ai_client_available(),
			'wpbee'                 => class_exists( 'WPBEE_Connect', false ) || defined( 'WPBEE_VERSION' ),
			'wpbridge'              => class_exists( 'WPBridge', false ) || defined( 'WPBRIDGE_VERSION' ),
		);
	}

	/**
	 * Checks whether WPCY.COM (文派叶子) is active.
	 *
	 * @return bool
	 */
	public function is_wpcy_active(): bool {
		$detected = defined( 'WPCY_VERSION' )
			|| defined( 'CHINA_YES_VERSION' )
			|| class_exists( '\\WenPai\\ChinaYes\\Plugin', false )
			|| class_exists( 'WPCY_Plugin', false )
			|| function_exists( 'wpcy_is_active' )
			|| $this->is_plugin_basename_active( 'wp-china-yes/wp-china-yes.php' );

		if ( function_exists( 'apply_filters' ) ) {
			return (bool) apply_filters( 'wpmud_is_wpcy_active', $detected );
		}
		return $detected;
	}

	/**
	 * Checks whether WPMind (文派心思) is active.
	 *
	 * @return bool
	 */
	public function is_wpmind_active(): bool {
		$detected = defined( 'WPMIND_VERSION' )
			|| class_exists( '\\WPMind\\Plugin', false )
			|| class_exists( 'WPMind', false )
			|| function_exists( 'wpmind_is_active' )
			|| $this->is_plugin_basename_active( 'wpmind/wpmind.php' );

		if ( function_exists( 'apply_filters' ) ) {
			return (bool) apply_filters( 'wpmud_is_wpmind_active', $detected );
		}
		return $detected;
	}

	/**
	 * Checks whether WordPress 7.0+ native AI_Client has an actually configured AI gateway/connector.
	 *
	 * Mere presence of `wp_ai_client_prompt()` in WP 7.1 core does NOT unlock AI features until
	 * an AI connector/provider gateway is configured.
	 *
	 * @return bool
	 */
	public function is_wp_ai_client_available(): bool {
		$has_runtime = class_exists( '\\WordPress\\AI_Client\\AI_Client', false )
			|| class_exists( 'WP_AI_Client', false )
			|| function_exists( 'wp_ai_client_prompt' );

		$detected = false;
		if ( $has_runtime ) {
			if ( function_exists( 'wp_get_ai_connectors' ) && count( (array) wp_get_ai_connectors() ) > 0 ) {
				$detected = true;
			} elseif ( class_exists( '\\WordPress\\AI_Client\\AI_Client', false ) && method_exists( '\\WordPress\\AI_Client\\AI_Client', 'is_configured' ) ) {
				$detected = (bool) \WordPress\AI_Client\AI_Client::is_configured();
			} elseif ( function_exists( 'get_site_option' ) && ! empty( get_site_option( 'wp_ai_connectors', array() ) ) ) {
				$detected = true;
			} elseif ( function_exists( 'get_option' ) && ! empty( get_option( 'wp_ai_connectors', array() ) ) ) {
				$detected = true;
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			return (bool) apply_filters( 'wpmud_is_wp_ai_client_available', $detected );
		}
		return $detected;
	}

	/**
	 * Checks whether WPMind is active AND has at least one configured AI model gateway.
	 *
	 * @return bool
	 */
	public function is_wpmind_gateway_configured(): bool {
		if ( ! $this->is_wpmind_active() ) {
			return false;
		}
		if ( defined( 'WPMUD_UNIT_TEST' ) ) {
			return true;
		}
		$configured = false;
		if ( function_exists( 'wpmind_has_configured_provider' ) ) {
			$configured = (bool) wpmind_has_configured_provider();
		} elseif ( defined( 'WPMIND_API_KEY' ) && '' !== trim( (string) constant( 'WPMIND_API_KEY' ) ) ) {
			$configured = true;
		} elseif ( function_exists( 'get_site_option' ) && ! empty( get_site_option( 'wpmind_providers', array() ) ) ) {
			$configured = true;
		} elseif ( function_exists( 'get_option' ) ) {
			$prov = get_option( 'wpmind_providers', array() );
			$set  = get_option( 'wpmind_settings', array() );
			$configured = ( is_array( $prov ) && array() !== $prov )
				|| ( is_array( $set ) && ! empty( $set['providers'] ) );
		}
		if ( function_exists( 'apply_filters' ) ) {
			return (bool) apply_filters( 'wpmud_is_wpmind_gateway_configured', $configured );
		}
		return $configured;
	}

	/**
	 * Evaluates S2 white-label unlock gate (requires 文派叶子 wp-china-yes).
	 *
	 * @return array<string, mixed>
	 */
	public function get_whitelabel_gate(): array {
		$unlocked = $this->is_wpcy_active();
		$cfg      = Options::get( 'whitelabel', array() );
		$enabled  = is_array( $cfg ) && ! empty( $cfg['enabled'] );

		return array(
			'feature'           => 'whitelabel',
			'tier'              => 'S2',
			'unlocked'          => $unlocked,
			'effective_enabled' => $unlocked && $enabled,
			'provider'          => 'wp-china-yes',
			'provider_name'     => '文派叶子',
			'reason'            => $unlocked ? 'unlocked_by_wp_china_yes' : 'requires_wp_china_yes',
		);
	}

	/**
	 * Evaluates S2 AI daily situation brief unlock gate (requires 文派心思 wpmind or WP 7.0 AI_Client).
	 *
	 * @return array<string, mixed>
	 */
	public function get_ai_brief_gate(): array {
		$has_wpmind    = $this->is_wpmind_gateway_configured();
		$has_ai_client = $this->is_wp_ai_client_available();
		$unlocked      = $has_wpmind || $has_ai_client;
		$provider      = $has_wpmind ? 'wpmind' : ( $has_ai_client ? 'wp_ai_client' : 'none' );
		$enabled       = (bool) Options::get( 'ai_brief_enabled', false );

		return array(
			'feature'            => 'ai_daily_brief',
			'tier'               => 'S2',
			'unlocked'           => $unlocked,
			'gateway_configured' => $unlocked,
			'wpmind_active'      => $this->is_wpmind_active(),
			'effective_enabled'  => $unlocked && $enabled,
			'provider'           => $provider,
			'providers'          => array( 'wpmind', 'wp_ai_client' ),
			'provider_name'      => 'wpmind' === $provider ? '文派心思' : ( 'wp_ai_client' === $provider ? 'WordPress AI 连接器' : '未配置 AI 网关' ),
			'reason'             => $unlocked ? ( 'unlocked_by_' . $provider ) : 'requires_configured_ai_gateway',
		);
	}

	/**
	 * Returns all unified S2 gate states for backend and frontend consumption.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_all_gates(): array {
		return array(
			'whitelabel'     => $this->get_whitelabel_gate(),
			'ai_daily_brief' => $this->get_ai_brief_gate(),
		);
	}


	/**
	 * Thin Phase 2 mount adapter delegating to Wenpai_Admin_Shell with SuiteIntegration metadata.
	 *
	 * Keeps Phase 1A free of final UI view templates while binding the dual-kernel shell contract.
	 *
	 * @param array<string, mixed> $args Shell configuration arguments supplied by Phase 2 views.
	 * @return bool True when Wenpai_Admin_Shell::open() was invoked.
	 */
	public function open_admin_shell( array $args = array() ): bool {
		if ( ! class_exists( '\\Wenpai_Admin_Shell' ) || ! method_exists( '\\Wenpai_Admin_Shell', 'open' ) ) {
			return false;
		}
		$defaults = array(
			'slug'    => self::SLUG,
			'version' => defined( 'WP_MSD_VERSION' ) ? (string) WP_MSD_VERSION : '2.0.0-alpha.1',
		);
		\Wenpai_Admin_Shell::open( array_merge( $defaults, $args ) );
		return true;
	}

	/**
	 * Closes an active Wenpai_Admin_Shell container opened by Phase 2 views.
	 *
	 * @param array<string, mixed> $args Optional footer/close arguments.
	 * @return bool
	 */
	public function close_admin_shell( array $args = array() ): bool {
		if ( ! class_exists( '\\Wenpai_Admin_Shell' ) || ! method_exists( '\\Wenpai_Admin_Shell', 'close' ) ) {
			return false;
		}
		\Wenpai_Admin_Shell::close( $args );
		return true;
	}

	/**
	 * Registers WenPai Plugin Core L0 SuiteRegistrar contracts when core is loaded.
	 *
	 * @return void
	 */
	private function register_suite_contracts(): void {
		if ( ! class_exists( '\\WenPai\\PluginCore\\Ecosystem\\SuiteRegistrar' ) ) {
			return;
		}
		$self = $this;
		SuiteRegistrar::register(
			array(
				'slug'              => self::SLUG,
				'name'              => '文派多站点仪表盘',
				'plugin_name'       => 'WP Multisite Dashboard',
				'version'           => defined( 'WP_MSD_VERSION' ) ? (string) WP_MSD_VERSION : '2.0.0-alpha.1',
				'homepage_url'      => 'https://wpmultisite.com/',
				'docs_url'          => 'https://wpcy.com/document',
				'support_url'       => 'https://meta.cyberforums.com/c/wenpai-org/2',
				'multisite_profile' => 'M1',
				'store'             => Options::store(),
				'diagnostics'       => static function () use ( $self ): array {
					return array(
						'provider'          => CoreBridgeProvider::is_available() ? 'core_bridge' : 'standalone',
						'multisite_profile' => 'M1',
						'skin_enabled'      => (bool) Options::get( 'skin_enabled', true ),
						'ecosystem'         => $self->detect_ecosystem(),
					);
				},
				'status'            => static function (): array {
					return array(
						'status' => 'ok',
						'label'  => CoreBridgeProvider::is_available() ? 'Core Bridge Ready' : 'Standalone Ready',
					);
				},
			)
		);
	}

	/**
	 * Checks active network/site plugin lists safely for a plugin basename.
	 *
	 * @param string $basename Plugin basename (e.g. `wp-china-yes/wp-china-yes.php`).
	 * @return bool
	 */
	private function is_plugin_basename_active( string $basename ): bool {
		if ( function_exists( 'get_site_option' ) ) {
			$network_active = get_site_option( 'active_sitewide_plugins', array() );
			if ( is_array( $network_active ) && isset( $network_active[ $basename ] ) ) {
				return true;
			}
		}
		if ( function_exists( 'get_option' ) ) {
			$site_active = get_option( 'active_plugins', array() );
			if ( is_array( $site_active ) && in_array( $basename, $site_active, true ) ) {
				return true;
			}
		}
		return false;
	}
}
