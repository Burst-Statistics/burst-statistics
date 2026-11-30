<?php
/**
 * Page URL metric handler.
 *
 * @package Burst\Admin\Statistics\Metrics
 */
namespace Burst\Admin\Statistics\Metrics;

use Burst\Admin\Statistics\Statistics_Query;
use Burst\Traits\Database_Helper;

defined( 'ABSPATH' ) || die();

/**
 * Class Page_Url_Metric - Handles SQL generation for the 'page_url' metric.
 *
 * Page grouping uses the query's whole-range read decision. Verified ranges
 * resolve the current post through the dictionary; incomplete ranges retain
 * legacy grouping. Both paths hydrate display URLs over grouped rows.
 */
class Page_Url_Metric implements Metric_Handler_Interface {
	use Database_Helper;

	/**
	 * Returns the metric key.
	 */
	public function key(): string {
		return 'page_url';
	}

	/**
	 * Accumulates SELECT expression onto the Statistics_Query object.
	 *
	 * @param Statistics_Query $qd The query data accumulator.
	 */
	public function apply( Statistics_Query $qd ): void {
		$is_url_grain = ! in_array( 'page_url', $qd->get_group_by(), true ) || ! $this->page_dictionary_ready() || $qd->status_filter_allows_404();

		// Both branches below expose urls, so the visibility rule applies to both.
		$qd->exclude_non_public_pages( $is_url_grain );
		if ( $is_url_grain && $qd->status_filter_allows_404() ) {
			$qd->request_page_url_visibility_filter();
		}

		if ( $is_url_grain ) {
			$qd->add_select( 'statistics.page_url AS page_url' );
			return;
		}

		// Keep one numeric identity per page, then hydrate only the grouped rows.
		$identity = $qd->page_identity_sql();
		$qd->add_select( $identity . ' AS page_url' );
		$qd->set_group_by_aliases( [ 'page_url' => $identity ] );
		$qd->request_page_url_hydration();
	}
}
