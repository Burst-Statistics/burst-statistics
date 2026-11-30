<?php

namespace Burst\Admin\Data_Sharing\Data_Collectors;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Burst\Admin\Data_Sharing\Data_Collectors\Metrics\Traffic_Metrics;
use Burst\Admin\Data_Sharing\Data_Collectors\Metrics\Ecommerce_Metrics;
use Burst\Admin\Data_Sharing\Data_Collectors\Metrics\Database_Metrics;
use Burst\Admin\Data_Sharing\Data_Collectors\Metrics\Query_Stats_Metrics;

/**
 * Class Metrics_Data
 * Collects aggregated, non-personal metrics data
 */
class Metrics_Data extends Data_Collector {
	private int $capture_data_from;

	private int $capture_data_to;

	/**
	 * Constructor
	 */
	public function __construct( int $capture_data_from, int $capture_data_to ) {
		$this->capture_data_from = $capture_data_from;
		$this->capture_data_to   = $capture_data_to;
	}


	/**
	 * Collect all aggregated metrics
	 */
	public function collect_data(): array {
		$collected_data = [];

		$collected_data['aggregation_period'] = $this->get_aggregation_period();
		$collected_data['traffic']            = $this->collect_traffic_metrics();
		$collected_data['ecommerce']          = $this->collect_ecommerce_metrics();
		$collected_data['database']           = $this->collect_database_metrics();
		$collected_data['query_stats']        = $this->collect_query_stats_metrics();
		$collected_data['ai_crawler']         = $this->collect_ai_crawler_metrics();

		return $collected_data;
	}

	/**
	 * Aggregation period (last fully completed calendar month)
	 */
	private function get_aggregation_period(): array {
		return [
			'start_date' => gmdate( 'Y-m-d', $this->capture_data_from ),
			'end_date'   => gmdate( 'Y-m-d', $this->capture_data_to ),
		];
	}

	/**
	 * Traffic metrics (aggregated)
	 */
	private function collect_traffic_metrics(): array {
		$collector = new Traffic_Metrics( $this->capture_data_from, $this->capture_data_to );

		return $collector->collect();
	}

	/**
	 * Ecommerce metrics (conditional)
	 */
	private function collect_ecommerce_metrics(): ?array {
		$collector = new Ecommerce_Metrics( $this->capture_data_from, $this->capture_data_to );

		return apply_filters( 'burst_data_sharing_ecommerce_metrics', null, $collector );
	}

	/**
	 * Database metrics
	 */
	private function collect_database_metrics(): array {
		$collector = new Database_Metrics();

		return $collector->collect();
	}

	/**
	 * Query performance metrics
	 */
	private function collect_query_stats_metrics(): array {
		$collector = new Query_Stats_Metrics();

		return $collector->collect();
	}

	/**
	 * AI crawler metrics (aggregated). AI crawler detection is a Pro feature,
	 * so free reports it as unavailable and Pro fills in the totals.
	 *
	 * @return array{active_source: string, training: int, indexing: int, live_fetch: int}
	 */
	private function collect_ai_crawler_metrics(): array {
		$default_metrics = [
			'active_source' => 'none',
			'training'      => 0,
			'indexing'      => 0,
			'live_fetch'    => 0,
		];

		$metrics = apply_filters( 'burst_data_sharing_ai_crawler_metrics', $default_metrics, $this->capture_data_from, $this->capture_data_to );

		return is_array( $metrics ) ? $metrics : $default_metrics;
	}
}
