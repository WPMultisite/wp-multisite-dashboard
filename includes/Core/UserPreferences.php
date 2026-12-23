<?php
/**
 * Per-user multisite dashboard preferences (starred sites, recent sites, banner state).
 *
 * Stored in WordPress usermeta without cross-site writes or switch_to_blog() loops.
 *
 * @package WPMU_Dashboard\Core
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Core;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Manages lightweight per-user UI preferences.
 */
final class UserPreferences {

	public const META_STARRED_SITES   = 'wpmu_dashboard_starred_sites';
	public const META_RECENT_SITES    = 'wpmu_dashboard_recent_sites';
	public const META_DISMISS_UPGRADE = 'wpmu_dashboard_dismiss_upgrade';

	/**
	 * Returns current or target user ID safely.
	 *
	 * @param int $user_id Explicit user ID or 0 for current user.
	 * @return int
	 */
	private static function resolve_user_id( int $user_id ): int {
		if ( $user_id > 0 ) {
			return $user_id;
		}
		return function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
	}

	/**
	 * Returns ordered list of starred blog IDs for a user.
	 *
	 * @param int $user_id Target user ID (0 = current).
	 * @return array<int, int>
	 */
	public static function get_starred_sites( int $user_id = 0 ): array {
		$uid = self::resolve_user_id( $user_id );
		if ( $uid <= 0 || ! function_exists( 'get_user_meta' ) ) {
			return array();
		}
		$raw = get_user_meta( $uid, self::META_STARRED_SITES, true );
		return self::sanitize_id_list( is_array( $raw ) ? $raw : array(), 30 );
	}

	/**
	 * Toggles a blog ID in a user starred list.
	 *
	 * @param int $blog_id Target blog ID.
	 * @param int $user_id Target user ID (0 = current).
	 * @return array{starred: bool, sites: array<int, int>}
	 */
	public static function toggle_starred_site( int $blog_id, int $user_id = 0 ): array {
		$uid = self::resolve_user_id( $user_id );
		if ( $uid <= 0 || $blog_id <= 0 ) {
			return array( 'starred' => false, 'sites' => array() );
		}
		$sites = self::get_starred_sites( $uid );
		$idx   = array_search( $blog_id, $sites, true );
		if ( false !== $idx ) {
			array_splice( $sites, (int) $idx, 1 );
			$starred = false;
		} else {
			array_unshift( $sites, $blog_id );
			$sites   = self::sanitize_id_list( $sites, 30 );
			$starred = true;
		}
		if ( function_exists( 'update_user_meta' ) ) {
			update_user_meta( $uid, self::META_STARRED_SITES, $sites );
		}
		return array( 'starred' => $starred, 'sites' => $sites );
	}

	/**
	 * Returns up to 8 recently visited blog IDs for a user.
	 *
	 * @param int $user_id Target user ID (0 = current).
	 * @return array<int, int>
	 */
	public static function get_recent_sites( int $user_id = 0 ): array {
		$uid = self::resolve_user_id( $user_id );
		if ( $uid <= 0 || ! function_exists( 'get_user_meta' ) ) {
			return array();
		}
		$raw = get_user_meta( $uid, self::META_RECENT_SITES, true );
		return self::sanitize_id_list( is_array( $raw ) ? $raw : array(), 8 );
	}

	/**
	 * Records a visited blog ID at the front of the user recent list.
	 *
	 * @param int $blog_id Visited blog ID.
	 * @param int $user_id Target user ID (0 = current).
	 * @return void
	 */
	public static function record_recent_site( int $blog_id, int $user_id = 0 ): void {
		$uid = self::resolve_user_id( $user_id );
		if ( $uid <= 0 || $blog_id <= 0 || ! function_exists( 'update_user_meta' ) ) {
			return;
		}
		$recent = self::get_recent_sites( $uid );
		if ( isset( $recent[0] ) && (int) $recent[0] === $blog_id ) {
			return;
		}
		$recent = array_values( array_diff( $recent, array( $blog_id ) ) );
		array_unshift( $recent, $blog_id );
		update_user_meta( $uid, self::META_RECENT_SITES, self::sanitize_id_list( $recent, 8 ) );
	}

	/**
	 * Checks whether the current user dismissed the v2 upgrade notice.
	 *
	 * @param int $user_id Target user ID (0 = current).
	 * @return bool
	 */
	public static function is_upgrade_banner_dismissed( int $user_id = 0 ): bool {
		$uid = self::resolve_user_id( $user_id );
		if ( $uid <= 0 || ! function_exists( 'get_user_meta' ) ) {
			return false;
		}
		return ! empty( get_user_meta( $uid, self::META_DISMISS_UPGRADE, true ) );
	}

	/**
	 * Marks the v2 upgrade notice as dismissed for a user.
	 *
	 * @param int $user_id Target user ID (0 = current).
	 * @return bool
	 */
	public static function dismiss_upgrade_banner( int $user_id = 0 ): bool {
		$uid = self::resolve_user_id( $user_id );
		if ( $uid <= 0 || ! function_exists( 'update_user_meta' ) ) {
			return false;
		}
		return false !== update_user_meta( $uid, self::META_DISMISS_UPGRADE, '1' );
	}

	/**
	 * Sanitizes a list of positive integer blog IDs.
	 *
	 * @param array<int, mixed> $ids   Candidate IDs.
	 * @param int               $limit Maximum items to keep.
	 * @return array<int, int>
	 */
	private static function sanitize_id_list( array $ids, int $limit ): array {
		$out = array();
		foreach ( $ids as $raw ) {
			$id = (int) $raw;
			if ( $id > 0 && ! in_array( $id, $out, true ) ) {
				$out[] = $id;
				if ( count( $out ) >= $limit ) {
					break;
				}
			}
		}
		return $out;
	}
}
