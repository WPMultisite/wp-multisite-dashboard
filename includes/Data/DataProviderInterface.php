<?php
/**
 * Read-only multisite data provider contract with split-track KPI schema.
 *
 * Implemented by CoreBridgeProvider (when wpmultisite-core is active) and
 * StandaloneProvider (zero hard dependency fallback backed by SnapshotRunner).
 *
 * @package WPMU_Dashboard\Data
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Data;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Contract for read-only network & subsite dashboard metrics and search.
 */
interface DataProviderInterface {

	/**
	 * Returns provider identifier (`core_bridge` or `standalone`).
	 *
	 * @return string
	 */
	public function get_source(): string;

	/**
	 * Returns strict split-track network summary.
	 *
	 * Structure:
	 * - `kpi`: pure numeric counters ONLY (tabular-nums safe; null for unavailable floats).
	 * - `environment`: non-numeric environment metadata strings/booleans.
	 * - `snapshot`: freshness and source metadata (`generated_at`, `stale`, `in_progress`, `source`).
	 *
	 * @return array<string, mixed>
	 */
	public function get_network_summary(): array;

	/**
	 * Returns anomaly-first prioritized subsites sorted by severity desc.
	 *
	 * @param int $limit Maximum anomaly sites to return (bounded 1..100).
	 * @return array<int, array<string, mixed>>
	 */
	public function get_anomaly_sites( int $limit = 20 ): array;

	/**
	 * Searches and paginates network sites without synchronous switch_to_blog() loops.
	 *
	 * @param array<string, mixed> $args Supported keys: `search`, `status`, `tag`, `page`, `per_page`, `network_id`.
	 * @return array{
	 *     sites: array<int, array<string, mixed>>,
	 *     total: int,
	 *     page: int,
	 *     per_page: int,
	 *     total_pages: int
	 * }
	 */
	public function search_sites( array $args = array() ): array;

	/**
	 * Returns recent asynchronous job summaries.
	 *
	 * @param int $limit Maximum job records (bounded 1..50).
	 * @return array<int, array<string, mixed>>
	 */
	public function get_recent_jobs( int $limit = 10 ): array;

	/**
	 * Returns lightweight read-only summary for a single subsite.
	 *
	 * @param int $blog_id Target subsite blog ID.
	 * @return array<string, mixed>
	 */
	public function get_subsite_summary( int $blog_id ): array;
}
