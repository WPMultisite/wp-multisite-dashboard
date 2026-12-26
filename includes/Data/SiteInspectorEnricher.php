<?php
/**
 * On-demand single-site inspector enricher for the 420px Quick Site Inspector drawer.
 *
 * Collects lightweight real local WordPress metadata for the inspected subsite (theme, locale,
 * content counts, search indexing flag, active plugins count) and merges optional cloud telemetry
 * (screenshot, uptime, SEO, GEO) contributed by Weixiaoduo Workspace / WPBee / Modiqi via
 * `wpmu_dashboard_site_inspector_data`. Never fabricates fake metrics when disconnected.
 *
 * @package WPMU_Dashboard\Data
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Data;

use WPMU_Dashboard\Ecosystem\AccountGate;
use WPMU_Dashboard\Ecosystem\EcosystemServices;
use WPMU_Dashboard\Widgets\ChartRenderer;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Builds the enriched REST payload for `GET /wpmud/v1/sites/{id}/inspect`.
 */
final class SiteInspectorEnricher {

	/**
	 * Enriches a base subsite summary with real local facts and workspace/SEO/GEO contract fields.
	 *
	 * @param array<string, mixed> $summary      Base summary from active DataProviderInterface.
	 * @param int                  $blog_id      Target subsite blog ID.
	 * @param AccountGate          $account_gate Weixiaoduo account & brand identity resolver.
	 * @return array<string, mixed>
	 */
	public static function enrich( array $summary, int $blog_id, AccountGate $account_gate ): array {
		$site_obj            = function_exists( 'get_site' ) ? get_site( $blog_id ) : null;
		$summary['name']     = (string) ( $summary['title'] ?? $summary['name'] ?? ( '#' . $blog_id ) );
		$summary['home_url'] = (string) ( $summary['site_url'] ?? $summary['home_url'] ?? '' );

		if ( is_object( $site_obj ) ) {
			$summary['domain']       = (string) ( $site_obj->domain ?? '' );
			$summary['path']         = (string) ( $site_obj->path ?? '/' );
			$summary['registered']   = substr( (string) ( $site_obj->registered ?? '' ), 0, 10 );
			$raw_updated             = (string) ( $site_obj->last_updated ?? '' );
			$summary['last_updated'] = ( '' !== $raw_updated && '0000-00-00 00:00:00' !== $raw_updated )
				? substr( $raw_updated, 0, 10 )
				: $summary['registered'];
		}

		$summary['status_label']     = ChartRenderer::status_label( (string) ( $summary['status'] ?? 'active' ) );
		$summary['motusnap_enabled'] = EcosystemServices::is_enabled( 'motusnap_visual' );
		$summary['edit_url']         = function_exists( 'network_admin_url' )
			? (string) network_admin_url( 'site-info.php?id=' . $blog_id )
			: '';
		$summary['users_url']        = function_exists( 'network_admin_url' )
			? (string) network_admin_url( 'site-users.php?id=' . $blog_id )
			: '';

		$local            = ( is_object( $site_obj ) || ! empty( $summary['found'] ) || ! function_exists( 'get_site' ) )
			? self::read_local_site_facts( $blog_id, $summary )
			: self::read_local_site_facts( 0, $summary );
		if ( function_exists( 'apply_filters' ) ) {
			$ext_local = apply_filters( 'wpmu_dashboard_site_inspector_local', $local, $blog_id, $summary );
			if ( is_array( $ext_local ) ) {
				$local = array_merge( $local, $ext_local );
			}
		}
		$summary['local'] = $local;

		$account   = $account_gate->get_wxd_account_status();
		$brand     = $account_gate->get_brand_identity();
		$connected = ! empty( $account['connected'] );
		$hide_wl   = ! empty( $brand['hide_vendor_links'] );
		$site_url  = '' !== $summary['home_url'] ? rtrim( $summary['home_url'], '/' ) : '';
		$ws_url    = self::build_site_workspace_url( $site_url );
		$logo_url  = ( ! $hide_wl && defined( 'WP_MSD_PLUGIN_URL' ) )
			? WP_MSD_PLUGIN_URL . 'assets/images/weixiaoduo-logo.svg'
			: '';

		$workspace = array(
			'connected'         => $connected,
			'hide_vendor_links' => $hide_wl,
			'placeholder_logo'  => $logo_url,
			'workspace_url'     => $ws_url,
			'connect_settings'  => \WPMU_Dashboard\Admin\SettingsPage::network_url( array( 'tab' => 'widgets' ) ),
			'screenshot_url'    => '',
			'screenshot_at'     => '',
			'uptime_pct'        => '',
			'seo_summary'       => '',
			'geo_summary'       => '',
			'patrol_summary'    => '',
		);

		if ( function_exists( 'apply_filters' ) ) {
			$ext = apply_filters( 'wpmu_dashboard_site_inspector_data', $workspace, $blog_id, $summary );
			if ( is_array( $ext ) ) {
				$workspace = array_merge( $workspace, $ext );
			}
		}

		$summary['workspace'] = $workspace;
		return $summary;
	}

	/**
	 * Reads lightweight real local metadata for one subsite via a single switch_to_blog.
	 *
	 * @param int                  $blog_id Target blog ID.
	 * @param array<string, mixed> $summary Base summary array.
	 * @return array<string, mixed>
	 */
	private static function read_local_site_facts( int $blog_id, array $summary = array() ): array {
		$host        = trim( (string) ( $summary['domain'] ?? '' ) . ( ( '/' !== (string) ( $summary['path'] ?? '/' ) ) ? (string) ( $summary['path'] ?? '' ) : '' ) );
		$home_url    = (string) ( $summary['home_url'] ?? $summary['site_url'] ?? '' );
		$ssl_active  = 0 === stripos( $home_url, 'https://' );
		$is_mapped   = false;
		$primary_dom = $host;
		$ssl_label   = $ssl_active ? __( 'HTTPS 已启用', 'wp-multisite-dashboard' ) : __( 'HTTP 访问', 'wp-multisite-dashboard' );

		if ( $blog_id > 0 && function_exists( 'dm_get_domains_by_blog_id' ) ) {
			$dm_rows = dm_get_domains_by_blog_id( $blog_id );
			if ( is_array( $dm_rows ) && ! empty( $dm_rows ) ) {
				$chosen = $dm_rows[0];
				foreach ( $dm_rows as $r ) {
					if ( 1 === (int) ( $r->active ?? 0 ) && ! empty( $r->domain ) ) {
						$chosen = $r;
						break;
					}
				}
				if ( is_object( $chosen ) && ! empty( $chosen->domain ) ) {
					$primary_dom = (string) $chosen->domain;
					$is_mapped   = true;
					if ( isset( $chosen->scheme ) && is_string( $chosen->scheme ) ) {
						$ssl_active = 'https' === strtolower( trim( $chosen->scheme ) );
						$ssl_label  = $ssl_active ? __( 'HTTPS 已启用', 'wp-multisite-dashboard' ) : __( 'HTTP 访问', 'wp-multisite-dashboard' );
					}
				}
			}
		}

		$main_id      = function_exists( 'get_main_site_id' ) ? (int) get_main_site_id() : 1;
		$managed_tags = array();
		if ( $blog_id > 0 && $blog_id === $main_id ) {
			$managed_tags[] = __( '网络主站', 'wp-multisite-dashboard' );
		}
		if ( $is_mapped ) {
			$managed_tags[] = __( '独立域名', 'wp-multisite-dashboard' );
		}

		$facts = array(
			'site_icon_url'    => '',
			'theme_name'       => '-',
			'locale'           => '-',
			'locale_label'     => '-',
			'posts_count'      => 0,
			'pages_count'      => 0,
			'users_count'      => 0,
			'active_plugins'   => 0,
			'search_visible'   => true,
			'primary_domain'   => $primary_dom,
			'is_mapped_domain' => $is_mapped,
			'ssl_active'       => $ssl_active,
			'ssl_label'        => $ssl_label,
			'sync_status'      => $blog_id === $main_id ? __( '网络主站', 'wp-multisite-dashboard' ) : __( '独立维护', 'wp-multisite-dashboard' ),
			'managed_tags'     => $managed_tags,
		);
		if ( $blog_id <= 0 || ! function_exists( 'switch_to_blog' ) || ! function_exists( 'restore_current_blog' ) ) {
			return $facts;
		}
		switch_to_blog( $blog_id );
		try {
			if ( function_exists( 'get_site_icon_url' ) ) {
				$facts['site_icon_url'] = (string) get_site_icon_url( 64 );
			}
			if ( function_exists( 'wp_get_theme' ) ) {
				$theme = wp_get_theme();
				if ( is_object( $theme ) && method_exists( $theme, 'get' ) ) {
					$name = (string) $theme->get( 'Name' );
					if ( '' !== $name ) {
						$facts['theme_name'] = $name;
					}
				}
			}
			if ( function_exists( 'get_option' ) ) {
				$loc                     = (string) get_option( 'WPLANG', '' );
				$loc                     = '' !== $loc ? $loc : 'en_US';
				$facts['locale']         = $loc;
				$facts['locale_label']   = self::humanize_locale( $loc );
				$facts['search_visible'] = '0' !== (string) get_option( 'blog_public', '1' );
				$plugs                   = get_option( 'active_plugins', array() );
				$facts['active_plugins'] = is_array( $plugs ) ? count( $plugs ) : 0;
				$sync_master             = get_option( '_bisheng_managed_master', '' );
				$sync_ts                 = get_option( 'wpmu_sync_last_sync', '' );
				if ( ! empty( $sync_master ) || ! empty( $sync_ts ) ) {
					$facts['sync_status']    = __( '母版托管同步', 'wp-multisite-dashboard' );
					$facts['managed_tags'][] = __( '已同步托管', 'wp-multisite-dashboard' );
				}
			}
			if ( function_exists( 'wp_count_posts' ) ) {
				$p                    = wp_count_posts( 'post' );
				$pg                   = wp_count_posts( 'page' );
				$facts['posts_count'] = is_object( $p ) ? (int) ( $p->publish ?? 0 ) : 0;
				$facts['pages_count'] = is_object( $pg ) ? (int) ( $pg->publish ?? 0 ) : 0;
			}
			if ( function_exists( 'count_users' ) ) {
				$uc                   = count_users();
				$facts['users_count'] = is_array( $uc ) ? (int) ( $uc['total_users'] ?? 0 ) : 0;
			}
		} finally {
			restore_current_blog();
		}
		return $facts;
	}

	/**
	 * Formats common WordPress locale codes into concise readable names.
	 *
	 * @param string $locale Locale code.
	 * @return string
	 */
	private static function humanize_locale( string $locale ): string {
		$map = array(
			'zh_CN' => __( '简体中文', 'wp-multisite-dashboard' ),
			'zh_TW' => __( '繁體中文（台湾）', 'wp-multisite-dashboard' ),
			'zh_HK' => __( '繁體中文（香港）', 'wp-multisite-dashboard' ),
			'en_US' => 'English',
			'en_GB' => 'English (UK)',
			'ja'    => '日本語',
		);
		return $map[ $locale ] ?? $locale;
	}

	/**
	 * Builds the Weixiaoduo Workspace handoff URL targeting the inspected subsite.
	 *
	 * @param string $site_url Inspected subsite home URL.
	 * @return string
	 */
	private static function build_site_workspace_url( string $site_url ): string {
		$args = array( 'source' => 'wpmud' );
		if ( '' !== $site_url && ( 0 === stripos( $site_url, 'https://' ) || 0 === stripos( $site_url, 'http://' ) ) ) {
			$args['site_url'] = $site_url;
		}
		$url = AccountGate::WORKSPACE_URL . '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
		if ( function_exists( 'apply_filters' ) ) {
			$url = (string) apply_filters( 'wpmu_dashboard_workspace_url', $url );
		}
		return $url;
	}
}
