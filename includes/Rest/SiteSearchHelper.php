<?php
/**
 * Scoped server-side site search helper for `/wpmud/v1/sites/search`.
 *
 * Supports `scope=all|starred|recent` directly on the server so large (>20-site)
 * multisite networks never drop starred or recently visited sites.
 *
 * @package WPMU_Dashboard\Rest
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Rest;

use WPMU_Dashboard\Core\UserPreferences;
use WPMU_Dashboard\Data\DataProviderInterface;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Executes permission-bounded, scope-aware multisite search queries.
 */
final class SiteSearchHelper {

	/**
	 * Executes `/wpmud/v1/sites/search` with `scope=all|starred|recent`.
	 *
	 * @param DataProviderInterface $provider Active data provider.
	 * @param array<string, mixed>  $params   Normalized query parameters (`search`, `status`, `scope`, `page`, `per_page`).
	 * @return array<string, mixed>
	 */
	public static function search( DataProviderInterface $provider, array $params ): array {
		$search   = trim( (string) ( $params['search'] ?? '' ) );
		$status   = trim( (string) ( $params['status'] ?? 'all' ) );
		$raw_sc   = strtolower( trim( (string) ( $params['scope'] ?? 'all' ) ) );
		$scope    = in_array( $raw_sc, array( 'all', 'starred', 'recent' ), true ) ? $raw_sc : 'all';
		$page     = max( 1, (int) ( $params['page'] ?? 1 ) );
		$per_page = max( 1, min( 50, (int) ( $params['per_page'] ?? 12 ) ) );
		$starred  = UserPreferences::get_starred_sites();
		$recent   = UserPreferences::get_recent_sites();

		$is_super = function_exists( 'is_super_admin' )
			&& is_super_admin()
			&& function_exists( 'current_user_can' )
			&& current_user_can( 'manage_network' );

		if ( $is_super ) {
			return self::search_super_admin( $provider, $search, $status, $scope, $page, $per_page, $starred, $recent );
		}

		return self::search_member_blogs( $search, $scope, $page, $per_page, $starred, $recent );
	}

	/**
	 * Searches network sites for a super admin, querying exact `site__in` for `starred` / `recent`.
	 *
	 * @param DataProviderInterface $provider Active provider.
	 * @param string                $search   Search keyword.
	 * @param string                $status   Site status filter.
	 * @param string                $scope    `all`, `starred`, or `recent`.
	 * @param int                   $page     1-based page.
	 * @param int                   $per_page Page size.
	 * @param array<int, int>       $starred  Starred blog IDs in user preference order.
	 * @param array<int, int>       $recent   Recent blog IDs in most-recent-first order.
	 * @return array<string, mixed>
	 */
	private static function search_super_admin(
		DataProviderInterface $provider,
		string $search,
		string $status,
		string $scope,
		int $page,
		int $per_page,
		array $starred,
		array $recent
	): array {
		if ( 'starred' === $scope || 'recent' === $scope ) {
			$target_ids = 'starred' === $scope ? $starred : $recent;
			if ( array() === $target_ids ) {
				return array(
					'sites'       => array(),
					'total'       => 0,
					'page'        => $page,
					'per_page'    => $per_page,
					'total_pages' => 1,
					'scope'       => $scope,
				);
			}
			$fetched = $provider->search_sites(
				array(
					'search'   => $search,
					'status'   => $status,
					'site__in' => $target_ids,
					'page'     => 1,
					'per_page' => count( $target_ids ),
				)
			);
			$sites   = isset( $fetched['sites'] ) && is_array( $fetched['sites'] ) ? $fetched['sites'] : array();
			$order   = array_flip( $target_ids );
			usort(
				$sites,
				static function ( array $a, array $b ) use ( $order ): int {
					$pa = $order[ (int) ( $a['blog_id'] ?? 0 ) ] ?? PHP_INT_MAX;
					$pb = $order[ (int) ( $b['blog_id'] ?? 0 ) ] ?? PHP_INT_MAX;
					return $pa <=> $pb;
				}
			);
			foreach ( $sites as &$site ) {
				$bid             = (int) ( $site['blog_id'] ?? 0 );
				$site['starred'] = in_array( $bid, $starred, true );
				$site['recent']  = in_array( $bid, $recent, true );
			}
			unset( $site );
			$total = count( $sites );
			return array(
				'sites'       => array_slice( $sites, ( $page - 1 ) * $per_page, $per_page ),
				'total'       => $total,
				'page'        => $page,
				'per_page'    => $per_page,
				'total_pages' => max( 1, (int) ceil( $total / $per_page ) ),
				'scope'       => $scope,
			);
		}

		$result = $provider->search_sites(
			array(
				'search'   => $search,
				'status'   => $status,
				'page'     => $page,
				'per_page' => $per_page,
			)
		);
		foreach ( $result['sites'] as &$site ) {
			$bid             = (int) ( $site['blog_id'] ?? 0 );
			$site['starred'] = in_array( $bid, $starred, true );
			$site['recent']  = in_array( $bid, $recent, true );
		}
		unset( $site );
		$result['scope'] = 'all';
		return $result;
	}

	/**
	 * Searches strictly within the calling non-super-admin's own member blogs.
	 *
	 * @param string          $search   Search keyword.
	 * @param string          $scope    `all`, `starred`, or `recent`.
	 * @param int             $page     1-based page.
	 * @param int             $per_page Page size.
	 * @param array<int, int> $starred  Starred blog IDs.
	 * @param array<int, int> $recent   Recent blog IDs.
	 * @return array<string, mixed>
	 */
	private static function search_member_blogs(
		string $search,
		string $scope,
		int $page,
		int $per_page,
		array $starred,
		array $recent
	): array {
		$uid   = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$blogs = ( $uid > 0 && function_exists( 'get_blogs_of_user' ) ) ? (array) get_blogs_of_user( $uid ) : array();
		$items = array();
		foreach ( $blogs as $blog ) {
			if ( ! is_object( $blog ) ) {
				continue;
			}
			$bid    = (int) ( $blog->userblog_id ?? 0 );
			$is_st  = in_array( $bid, $starred, true );
			$is_rec = in_array( $bid, $recent, true );
			if ( 'starred' === $scope && ! $is_st ) {
				continue;
			}
			if ( 'recent' === $scope && ! $is_rec ) {
				continue;
			}
			$name   = (string) ( $blog->blogname ?? '' );
			$domain = (string) ( $blog->domain ?? '' );
			$path   = (string) ( $blog->path ?? '/' );
			$hay    = strtolower( $name . ' ' . $domain . $path );
			if ( '' !== $search && false === strpos( $hay, strtolower( $search ) ) ) {
				continue;
			}
			$site_url = (string) ( $blog->siteurl ?? '' );
			$title    = '' !== $name ? $name : ( $domain . $path );
			$items[]  = array(
				'blog_id'   => $bid,
				'title'     => $title,
				'name'      => $title,
				'domain'    => $domain,
				'path'      => $path,
				'status'    => 'public',
				'site_url'  => $site_url,
				'home_url'  => $site_url,
				'admin_url' => '' !== $site_url ? rtrim( $site_url, '/' ) . '/wp-admin/' : '',
				'starred'   => $is_st,
				'recent'    => $is_rec,
			);
		}
		if ( 'starred' === $scope || 'recent' === $scope ) {
			$order = array_flip( 'starred' === $scope ? $starred : $recent );
			usort(
				$items,
				static function ( array $a, array $b ) use ( $order ): int {
					$pa = $order[ (int) ( $a['blog_id'] ?? 0 ) ] ?? PHP_INT_MAX;
					$pb = $order[ (int) ( $b['blog_id'] ?? 0 ) ] ?? PHP_INT_MAX;
					return $pa <=> $pb;
				}
			);
		}
		$total = count( $items );
		return array(
			'sites'       => array_slice( $items, ( $page - 1 ) * $per_page, $per_page ),
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => max( 1, (int) ceil( $total / $per_page ) ),
			'scope'       => $scope,
		);
	}
}
