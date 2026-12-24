<?php
/**
 * Thin plugin adapter delegating package resolution & in-place installation to `wenpai-plugin-core`.
 *
 * @package WPMU_Dashboard\Ecosystem
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Ecosystem;

use WenPai\PluginCore\Ecosystem\PackageInstaller;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Delegates allowlisted package downloads and in-place installs to shared `PackageInstaller`.
 */
final class WenPaiPackageInstaller {

	public const BRIDGE_API_PREFIX = PackageInstaller::BRIDGE_API_PREFIX;
	public const CATALOG_TRANSIENT = PackageInstaller::CATALOG_TRANSIENT;

	/**
	 * Verifies that a remote ZIP URL uses HTTPS and an allowlisted WenPai/WordPress host.
	 *
	 * @param string $url Candidate URL.
	 * @return bool
	 */
	public static function is_allowed_package_url( string $url ): bool {
		return PackageInstaller::is_allowed_package_url( $url );
	}

	/**
	 * Queries `updates.wenpai.net/api/v1/plugins/{slug}` with transient caching.
	 *
	 * @param string $slug Plugin slug.
	 * @return array<string, mixed>
	 */
	public static function fetch_bridge_metadata( string $slug ): array {
		return PackageInstaller::fetch_bridge_metadata( $slug );
	}

	/**
	 * Fetches compact release metadata for all catalog slugs in parallel.
	 *
	 * @param array<int, string> $slugs Catalog slugs.
	 * @return array<string, array<string, mixed>>
	 */
	public static function fetch_catalog_metadata( array $slugs ): array {
		return PackageInstaller::fetch_catalog_metadata( $slugs );
	}

	/**
	 * Safely installs an allowlisted WenPai plugin package via WordPress Plugin_Upgrader.
	 *
	 * @param string $slug         Plugin directory slug.
	 * @param bool   $activate     Whether to activate immediately after installation.
	 * @param bool   $network_wide Whether to activate network-wide on multisite.
	 * @return array<string, mixed>
	 */
	public static function install_plugin( string $slug, bool $activate = false, bool $network_wide = false ): array {
		return PackageInstaller::install_plugin( $slug, $activate, $network_wide );
	}
}
