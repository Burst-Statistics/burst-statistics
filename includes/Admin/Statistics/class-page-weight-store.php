<?php
/**
 * Page weight storage for CO2 reporting.
 *
 * @package Burst\Admin\Statistics
 */
namespace Burst\Admin\Statistics;

use Burst\Traits\Database_Helper;

defined( 'ABSPATH' ) || die();

/**
 * Stores the data a pageview actually transferred, as a rolling average per page.
 *
 * Samples come from every visitor, new or returning, so the average already
 * reflects how much of the page browsers had cached: the CO2 metric charges it
 * to every pageview as it is, with no caching model on top.
 */
class Page_Weight_Store {
	use Database_Helper;

	public const TIMING_SCHEMA_VERSION  = '3.7.7';
	public const MIN_BYTES              = 1024;
	public const MAX_BYTES              = 10485760;
	public const DEFAULT_SAMPLE_RATE    = 0.1;
	public const DEFAULT_REMEASURE_DAYS = 1;

	/**
	 * Samples a page needs before its weight is reported. A single sample can
	 * come from a warm-cache visit and sit far from the page's real weight, so
	 * a page below this counts as unmeasured everywhere: average, coverage,
	 * CO2 and the top pages. At one sample per remeasure interval a page needs
	 * at least MIN_SAMPLES intervals before it counts.
	 */
	public const MIN_SAMPLES = 3;

	/**
	 * Ceiling on the sample count used to weight the stored average. Past this
	 * many samples, a new sample always contributes 1/(MAX_ROLLING_SAMPLES+1)
	 * of the average (an exponential decay), so old measurements lose influence
	 * instead of accumulating forever — without this cap the formula below is an
	 * all-time equal-weight mean that a redesign can take roughly a year to
	 * reflect even halfway, at the default remeasure interval.
	 */
	private const MAX_ROLLING_SAMPLES = 12;

	/**
	 * Return the client-side sample rate.
	 *
	 * Filterable rather than stored: there is no setting for it, and the only
	 * caller that needs another value is the page weight e2e test, which forces
	 * 1 so every run measures.
	 */
	public static function get_sample_rate(): float {
		$rate = (float) apply_filters( 'burst_page_weight_sample_rate', self::DEFAULT_SAMPLE_RATE );
		return min( 1, max( 0, $rate ) );
	}

	/**
	 * Maybe process a validated update-hit page weight sample.
	 *
	 * @param array<string, mixed> $data         Sanitized tracking data.
	 * @param string               $hit_type     Tracking operation type.
	 * @param array<string, mixed> $previous_hit Existing statistic matched by the update.
	 */
	public static function maybe_store_sample( array $data, string $hit_type, array $previous_hit ): void {
		if ( $hit_type !== 'update' || empty( $previous_hit['ID'] ) || empty( $previous_hit['session_id'] ) ) {
			return;
		}

		$bytes = (int) ( $data['page_weight_bytes'] ?? 0 );
		if ( $bytes < self::MIN_BYTES || $bytes > self::MAX_BYTES ) {
			return;
		}

		$page_url = (string) ( $data['page_url'] ?? '' );
		if ( $page_url === '' || strlen( $page_url ) > 191 ) {
			return;
		}

		if ( ! hash_equals( (string) ( $previous_hit['page_url'] ?? '' ), $page_url ) ) {
			return;
		}

		$parameters = (string) ( $data['parameters'] ?? '' );
		if ( ! hash_equals( (string) ( $previous_hit['parameters'] ?? '' ), $parameters ) ) {
			return;
		}

		// Weights are keyed on page_id, because that is the grain the statistics
		// aggregation groups at: one url can carry several page_ids (an old
		// slug, a reused path), and keying on the url would hand one page's
		// measurement to every other page sharing it. page_id 0 is the tracker's
		// marker for a hit it could not resolve — 404s above all — and every
		// such hit would collide on the same key, so those are not sampled.
		$page_id = (int) ( $previous_hit['page_id'] ?? 0 );
		if ( 0 === $page_id ) {
			return;
		}

		$load_time = (int) ( $data['page_load_ms'] ?? 0 );
		$ttfb      = (int) ( $data['page_ttfb_ms'] ?? 0 );

		if ( $load_time < 1 || $load_time > 60000 ) {
			$load_time = 0;
			$ttfb      = 0;
		} elseif ( $ttfb < 1 || $ttfb > $load_time ) {
			$ttfb = 0;
		}

		self::store_sample( $page_id, $bytes, $load_time, $ttfb );
	}

	/**
	 * Fold a sample into the page's rolling average and record the result.
	 *
	 * Written on the hit itself. A page measured within the remeasure interval
	 * keeps its stored weight: every column is only replaced when the stored
	 * row is stale, so the upsert leaves a fresh row untouched and reports no
	 * change.
	 *
	 * @param int $page_id   The page the sample belongs to.
	 * @param int $bytes     The bytes the pageview transferred.
	 * @param int $load_time The measured load time in ms, or 0.
	 * @param int $ttfb      The measured TTFB in ms, or 0.
	 */
	private static function store_sample( int $page_id, int $bytes, int $load_time = 0, int $ttfb = 0 ): void {
		global $wpdb;

		$now       = time();
		$stale_cut = $now - ( self::DEFAULT_REMEASURE_DAYS * DAY_IN_SECONDS );

		// Inside ON DUPLICATE KEY UPDATE a bare column is the stored row and
		// VALUES() is the new sample. Every column is only replaced when the
		// stored row is older than the remeasure cutoff. The weighting term is capped
		// at MAX_ROLLING_SAMPLES so a new sample always contributes at least
		// 1/(MAX_ROLLING_SAMPLES+1) of the average once a page has enough
		// history, instead of shrinking forever. MySQL applies the assignments
		// left to right, so timing_samples and ttfb_samples come after load_time/ttfb and
		// measured_at is set last: every IF() before it must still read the
		// stored values.
		$has_timing_columns = ( new self() )->tracking_schema_at_least( self::TIMING_SCHEMA_VERSION );

		if ( $has_timing_columns ) {
			$initial_timing_samples = $load_time > 0 ? 1 : 0;
			$initial_ttfb_samples   = $ttfb > 0 ? 1 : 0;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$stored = $wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$wpdb->prefix}burst_page_weights (page_id, page_weight, load_time, ttfb, samples, timing_samples, ttfb_samples, measured_at)
					VALUES (%d, %d, %d, %d, 1, %d, %d, %d)
					ON DUPLICATE KEY UPDATE
						page_weight = IF(
							measured_at < %d,
							ROUND( ( page_weight * LEAST( samples, %d ) + VALUES(page_weight) ) / ( LEAST( samples, %d ) + 1 ) ),
							page_weight
						),
						load_time = IF(
							measured_at < %d AND VALUES(load_time) > 0,
							IF(
								load_time > 0,
								ROUND( ( load_time * LEAST( timing_samples, %d ) + VALUES(load_time) ) / ( LEAST( timing_samples, %d ) + 1 ) ),
								VALUES(load_time)
							),
							load_time
						),
						ttfb = IF(
							measured_at < %d AND VALUES(ttfb) > 0,
							IF(
								ttfb > 0,
								ROUND( ( ttfb * LEAST( ttfb_samples, %d ) + VALUES(ttfb) ) / ( LEAST( ttfb_samples, %d ) + 1 ) ),
								VALUES(ttfb)
							),
							ttfb
						),
						timing_samples = IF( measured_at < %d AND VALUES(load_time) > 0, timing_samples + 1, timing_samples ),
						ttfb_samples = IF( measured_at < %d AND VALUES(ttfb) > 0, ttfb_samples + 1, ttfb_samples ),
						samples = IF( measured_at < %d, samples + 1, samples ),
						measured_at = IF( measured_at < %d, VALUES(measured_at), measured_at )",
					$page_id,
					$bytes,
					$load_time,
					$ttfb,
					$initial_timing_samples,
					$initial_ttfb_samples,
					$now,
					$stale_cut,
					self::MAX_ROLLING_SAMPLES,
					self::MAX_ROLLING_SAMPLES,
					$stale_cut,
					self::MAX_ROLLING_SAMPLES,
					self::MAX_ROLLING_SAMPLES,
					$stale_cut,
					self::MAX_ROLLING_SAMPLES,
					self::MAX_ROLLING_SAMPLES,
					$stale_cut,
					$stale_cut,
					$stale_cut,
					$stale_cut
				)
			);
		} else {
			// Legacy write set while an admin/cron upgrade has not yet added the timing columns.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$stored = $wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$wpdb->prefix}burst_page_weights (page_id, page_weight, samples, measured_at)
					VALUES (%d, %d, 1, %d)
					ON DUPLICATE KEY UPDATE
						page_weight = IF(
							measured_at < %d,
							ROUND( ( page_weight * LEAST( samples, %d ) + VALUES(page_weight) ) / ( LEAST( samples, %d ) + 1 ) ),
							page_weight
						),
						samples = IF( measured_at < %d, samples + 1, samples ),
						measured_at = IF( measured_at < %d, VALUES(measured_at), measured_at )",
					$page_id,
					$bytes,
					$now,
					$stale_cut,
					self::MAX_ROLLING_SAMPLES,
					self::MAX_ROLLING_SAMPLES,
					$stale_cut,
					$stale_cut
				)
			);
		}

		// Nothing changed: the page was measured recently enough.
		if ( empty( $stored ) ) {
			return;
		}

		// burst_page_weights only ever holds the current average per page, so the
		// value just written is the only record that this was the weight at this
		// moment. Copy it into the history table, which is what lets a comparison
		// against an earlier period use the weight that was known back then
		// instead of today's. Keyed on (page_id, measured_at), so a second
		// write within the same second updates rather than duplicates.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->prefix}burst_page_weight_history (page_id, page_weight, measured_at)
				SELECT page_id, page_weight, measured_at
				FROM {$wpdb->prefix}burst_page_weights
				WHERE page_id = %d
				ON DUPLICATE KEY UPDATE page_weight = VALUES(page_weight)",
				$page_id
			)
		);
	}
}
