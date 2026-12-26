<?php
/**
 * Thin plugin adapter bootstrapping the shared `WenPai\PluginCore\Ecosystem\InstallTab`.
 *
 * Supplies static SVG icon URLs bundled in `assets/images/catalog/*.svg` (never `data:` URIs)
 * and handles the in-place `admin_post_wpmud_install_companion` action for dashboard/settings rows.
 *
 * @package WPMU_Dashboard\Ecosystem
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Ecosystem;

use WenPai\PluginCore\Ecosystem\InstallTab;
use WPMU_Dashboard\Admin\SettingsPage;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Registers the shared persistent native `文派` tab and handles in-place companion installs.
 */
final class WenPaiInstallTab {

	public const TAB_SLUG = InstallTab::TAB_SLUG;

	/**
	 * Shared InstallTab instance when owned by this plugin.
	 *
	 * @var InstallTab|null
	 */
	private ?InstallTab $core_tab = null;

	public function __construct( ?AccountGate $gate = null ) {
		unset( $gate );
	}

	/**
	 * Boots the shared native `文派` tab with global single-owner deduplication.
	 */
	public function register_hooks(): void {
		if ( ! class_exists( '\\WenPai\\PluginCore\\Ecosystem\\InstallTab' ) ) {
			return;
		}
		$this->core_tab = InstallTab::boot(
			SuiteIntegration::SLUG,
			array( __CLASS__, 'full_catalog' ),
			array( __CLASS__, 'static_icon_url' )
		);
	}

	/**
	 * Delegates tab registration to the shared `InstallTab` instance.
	 *
	 * @param array<string, string> $tabs Existing WordPress install tabs.
	 * @return array<string, string>
	 */
	public function register_tab( array $tabs ): array {
		return $this->ensure_core_tab()->register_tab( $tabs );
	}

	/**
	 * Delegates `plugins_api` lookup to the shared `InstallTab` instance.
	 *
	 * @param false|object|array<string, mixed> $result Existing result.
	 * @param string                            $action API action.
	 * @param object                            $args   Request arguments.
	 * @return false|object|array<string, mixed>
	 */
	public function filter_plugins_api( $result, string $action, $args ) {
		return $this->ensure_core_tab()->filter_plugins_api( $result, $action, $args );
	}

	/**
	 * Returns or constructs the underlying shared `InstallTab` instance.
	 */
	private function ensure_core_tab(): InstallTab {
		if ( null === $this->core_tab ) {
			$this->core_tab = new InstallTab(
				SuiteIntegration::SLUG,
				array( __CLASS__, 'full_catalog' ),
				array( __CLASS__, 'static_icon_url' )
			);
		}
		return $this->core_tab;
	}

	/**
	 * Builds the native WordPress `plugin-install.php?tab=wenpai` URL.
	 *
	 * @param string $focus_slug Optional slug to focus.
	 * @param bool   $network    Whether to target Network Admin install screen.
	 * @return string
	 */
	public static function tab_url( string $focus_slug = '', bool $network = true ): string {
		if ( class_exists( '\\WenPai\\PluginCore\\Ecosystem\\InstallTab' ) ) {
			return InstallTab::tab_url( $focus_slug, $network );
		}
		return 'plugin-install.php?tab=wenpai';
	}

	/**
	 * Backward-compatible alias for `tab_url()`.
	 *
	 * @param string $focus_slug Optional slug to focus.
	 * @param bool   $network    Whether to target Network Admin install screen.
	 * @return string
	 */
	public static function install_tab_url( string $focus_slug = '', bool $network = true ): string {
		return self::tab_url( $focus_slug, $network );
	}

	/**
	 * Verifies that a remote ZIP URL uses HTTPS and an allowlisted WenPai/WordPress host.
	 *
	 * @param string $url Candidate URL.
	 * @return bool
	 */
	public static function is_allowed_package_url( string $url ): bool {
		return WenPaiPackageInstaller::is_allowed_package_url( $url );
	}

	/**
	 * Resolves a real HTTP(S) static SVG icon URL from bundled `assets/images/catalog/`.
	 *
	 * @param string $slug Plugin slug.
	 * @return string
	 */
	public static function static_icon_url( string $slug ): string {
		$clean = sanitize_key( $slug );
		if ( '' === $clean || ! defined( 'WP_MSD_PLUGIN_DIR' ) || ! defined( 'WP_MSD_PLUGIN_URL' ) ) {
			return '';
		}
		$file = WP_MSD_PLUGIN_DIR . 'assets/images/catalog/' . $clean . '.svg';
		if ( file_exists( $file ) ) {
			return WP_MSD_PLUGIN_URL . 'assets/images/catalog/' . $clean . '.svg';
		}
		return '';
	}

	/**
	 * Returns the unified official WenPai catalog (multisite suite first on multisite + public ecosystem).
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function full_catalog(): array {
		$items = array();
		if ( function_exists( 'is_multisite' ) && is_multisite() ) {
			foreach ( EcosystemServices::multisite_suite_plugins() as $slug => $m ) {
				$entry = array(
					'name'     => (string) $m['name'],
					'desc'     => (string) $m['tip'],
					'homepage' => (string) $m['url'],
				);
				if ( ! empty( $m['version'] ) ) {
					$entry['version'] = (string) $m['version'];
				}
				$items[ $slug ] = $entry;
			}
		}
		if ( class_exists( '\\Wenpai_Admin_UI', false ) && method_exists( '\\Wenpai_Admin_UI', 'affiliated_plugins_catalog' ) ) {
			foreach ( \Wenpai_Admin_UI::affiliated_plugins_catalog() as $slug => $meta ) {
				$clean = sanitize_key( (string) $slug );
				if ( '' === $clean || isset( $items[ $clean ] ) || 0 === strpos( $clean, 'wenpai-' ) ) {
					continue;
				}
				if ( isset( $meta['public_catalog'] ) && false === $meta['public_catalog'] ) {
					continue;
				}
				$items[ $clean ] = array(
					'name'     => InstallTab::strip_english_parens( (string) ( $meta['label'] ?? $clean ) ),
					'desc'     => (string) ( $meta['default_desc'] ?? '' ),
					'homepage' => (string) ( $meta['url'] ?? 'https://wpcy.com' ),
				);
			}
		}
		return $items;
	}

	/**
	 * Handles `admin_post_wpmud_install_companion` in-place installation from dashboard or settings rows.
	 */
	public static function handle_post_install(): void {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'install_plugins' ) || ( function_exists( 'is_super_admin' ) && ! is_super_admin() ) ) {
			if ( function_exists( 'wp_die' ) ) {
				wp_die( esc_html__( '当前账号无权安装插件。', 'wp-multisite-dashboard' ), '', array( 'response' => 403 ) );
			}
			return;
		}
		if ( function_exists( 'check_admin_referer' ) ) {
			check_admin_referer( SettingsPage::INSTALL_NONCE );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified above.
		$slug = isset( $_POST['companion_slug'] ) ? sanitize_key( (string) wp_unslash( $_POST['companion_slug'] ) ) : '';
		$ret  = isset( $_POST['return_tab'] ) ? sanitize_key( (string) wp_unslash( $_POST['return_tab'] ) ) : 'plugins';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$ret  = in_array( $ret, array( 'dashboard', 'overview', 'services', 'plugins' ), true ) ? $ret : 'plugins';

		$catalog = self::full_catalog();
		if ( '' === $slug || ! isset( $catalog[ $slug ] ) ) {
			self::redirect_after_install( $ret, array( 'install_err' => '1' ) );
			return;
		}

		$result = WenPaiPackageInstaller::install_plugin( $slug, false, true );
		if ( ! empty( $result['ok'] ) ) {
			self::redirect_after_install( $ret, array( 'installed' => $slug ) );
			return;
		}
		if ( ! empty( $result['needs_manual'] ) && function_exists( 'wp_safe_redirect' ) ) {
			wp_safe_redirect( self::tab_url( $slug, true ) );
			exit;
		}
		self::redirect_after_install( $ret, array( 'install_err' => '1' ) );
	}

	/**
	 * Redirects back to dashboard or settings tab after an in-place install attempt.
	 *
	 * @param string               $ret  Target tab or `dashboard`.
	 * @param array<string, mixed> $args Query flags.
	 */
	private static function redirect_after_install( string $ret, array $args ): void {
		if ( ! function_exists( 'wp_safe_redirect' ) ) {
			return;
		}
		if ( 'dashboard' === $ret && function_exists( 'network_admin_url' ) && function_exists( 'add_query_arg' ) ) {
			$dash_args = array();
			foreach ( $args as $k => $v ) {
				$dash_args[ 'wpmud_' . ltrim( (string) $k, '_' ) ] = $v;
			}
			wp_safe_redirect( add_query_arg( $dash_args, network_admin_url( 'index.php' ) ) );
			exit;
		}
		wp_safe_redirect( SettingsPage::network_url( array_merge( array( 'tab' => $ret ), $args ) ) );
		exit;
	}
}
