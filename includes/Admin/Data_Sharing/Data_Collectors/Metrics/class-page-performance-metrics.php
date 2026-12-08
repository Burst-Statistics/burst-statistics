<?php

namespace Burst\Admin\Data_Sharing\Data_Collectors\Metrics;

use Burst\Admin\Database\Query_Executor;
use Burst\Admin\Engagement\Page_Weight;
use Burst\Admin\Statistics\Co2_Config;
use Burst\Admin\Statistics\Page_Weight_Store;
use Burst\Traits\Database_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Page_Performance_Metrics
 *
 * Collects site-wide aggregated page performance metrics: average load time,
 * average TTFB, measured pages count, total samples and CO2 grams per GB.
 */
class Page_Performance_Metrics {
	use Database_Helper;

	private int $capture_data_from;

	private int $capture_data_to;

	/**
	 * Constructor.
	 *
	 * @param int $capture_data_from Start of aggregation period (unix timestamp).
	 * @param int $capture_data_to   End of aggregation period (unix timestamp).
	 */
	public function __construct( int $capture_data_from = 0, int $capture_data_to = 0 ) {
		$this->capture_data_from = $capture_data_from;
		$this->capture_data_to   = $capture_data_to;
	}

	/**
	 * Collect page performance metrics weighted by period pageviews.
	 *
	 * An average is left out when fewer than Page_Weight::MIN_MEASURED_RATIO of
	 * the period's pageviews are on pages with that timing, so a handful of
	 * pages never stands in for the whole site.
	 *
	 * @return array{
	 *     average_load_time?: int,
	 *     average_ttfb?: int,
	 *     measured_pages: int,
	 *     total_samples: int,
	 *     grams_per_gb: float
	 * }|null Null when the columns are missing or the query failed, so "not collected" stays distinct from zero.
	 */
	public function collect(): ?array {
		if ( ! $this->tracking_schema_at_least( Page_Weight_Store::TIMING_SCHEMA_VERSION ) ) {
			return null;
		}

		$metrics = [
			'measured_pages' => 0,
			'total_samples'  => 0,
			'grams_per_gb'   => Co2_Config::get_grams_per_gb(),
		];

		// Bail before touching burst_statistics when no page has reached MIN_SAMPLES (e.g. essentials mode or fresh installs).
		$has_measured_pages = $this->has_measured_pages();
		if ( null === $has_measured_pages ) {
			return null;
		}
		if ( ! $has_measured_pages ) {
			return $metrics;
		}

		$row = $this->query_period();
		if ( null === $row ) {
			return null;
		}

		$metrics['measured_pages'] = (int) $row['measured_pages'];
		$metrics['total_samples']  = (int) $row['total_samples'];

		$minimum_views = Page_Weight::MIN_MEASURED_RATIO * (int) $row['pageviews'];
		if ( (int) $row['load_time_views'] > 0 && (int) $row['load_time_views'] >= $minimum_views ) {
			$metrics['average_load_time'] = (int) round( (float) $row['load_time_sum'] / (int) $row['load_time_views'] );
		}
		if ( (int) $row['ttfb_views'] > 0 && (int) $row['ttfb_views'] >= $minimum_views ) {
			$metrics['average_ttfb'] = (int) round( (float) $row['ttfb_sum'] / (int) $row['ttfb_views'] );
		}

		return $metrics;
	}

	/**
	 * Whether any page has enough samples to be reported.
	 *
	 * @return bool|null True once a page reached MIN_SAMPLES, null when the query failed.
	 */
	private function has_measured_pages(): ?bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->prefix}burst_page_weights WHERE samples >= %d LIMIT 1",
				Page_Weight_Store::MIN_SAMPLES
			)
		);

		return '' === $wpdb->last_error ? (bool) $found : null;
	}

	/**
	 * Sum the period's pageviews and the timing of the pages they were on.
	 *
	 * Groups the period by page before joining: the time index then bounds the
	 * rows read, where joining on page_id first reads a page's whole history.
	 *
	 * @return array<string, string|null>|null The sums, or null when the query failed.
	 */
	private function query_period(): ?array {
		global $wpdb;

		$min_samples = Page_Weight_Store::MIN_SAMPLES;
		$timeout_ms  = $this->resolve_query_timeout_ms( 'burst_query_timeout_ms', 'burst_query_timeout_ms_background' );
		$has_period  = $this->capture_data_from > 0 && $this->capture_data_to >= $this->capture_data_from;
		$time_filter = $has_period
			? $wpdb->prepare( ' AND time BETWEEN %d AND %d', $this->capture_data_from, $this->capture_data_to )
			: '';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $time_filter is built via $wpdb->prepare() above.
		$sql = $wpdb->prepare(
			"SELECT
				COALESCE(SUM(views.total), 0) AS pageviews,
				COUNT(w.page_id) AS measured_pages,
				COALESCE(SUM(w.samples), 0) AS total_samples,
				COALESCE(SUM(CASE WHEN w.timing_samples >= %d THEN views.total ELSE 0 END), 0) AS load_time_views,
				COALESCE(SUM(CASE WHEN w.timing_samples >= %d THEN views.total * w.load_time ELSE 0 END), 0) AS load_time_sum,
				COALESCE(SUM(CASE WHEN w.ttfb_samples >= %d THEN views.total ELSE 0 END), 0) AS ttfb_views,
				COALESCE(SUM(CASE WHEN w.ttfb_samples >= %d THEN views.total * w.ttfb ELSE 0 END), 0) AS ttfb_sum
			FROM (
				SELECT page_id, COUNT(*) AS total
				FROM {$wpdb->prefix}burst_statistics
				WHERE page_type != '404'{$time_filter}
				GROUP BY page_id
			) views
			LEFT JOIN {$wpdb->prefix}burst_page_weights w
				ON w.page_id = views.page_id AND w.page_id != 0 AND w.samples >= %d",
			$min_samples,
			$min_samples,
			$min_samples,
			$min_samples,
			$min_samples
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$row = Query_Executor::create()
			->fingerprint( 'data_sharing_page_performance' )
			->cache_ttl( 0 )
			->timeout_ms( $timeout_ms )
			->run( $this->add_query_timeout_hint( $sql, $timeout_ms ), 'get_row', 'ARRAY_A' );

		return is_array( $row ) && isset( $row['pageviews'] ) ? $row : null;
	}
}
