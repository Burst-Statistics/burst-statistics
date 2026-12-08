<?php
/**
 * Easy Digital Downloads admin integration functions.
 */

defined( 'ABSPATH' ) || die();

/**
 * Remove the visitor attribution from orders that stalled.
 *
 * Recorded, cancelled, revoked and refunded orders lose the attribution right
 * away. An order left pending, processing, failed or abandoned for over a week
 * keeps it until this daily run, so the link between an order and a visit
 * never outlives that week.
 */
function burst_easy_digital_downloads_purge_stale_attribution(): void {
	$before = gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS );
	// Time-boxed, so a large backlog never holds up the other daily tasks; the next run continues.
	$start = microtime( true );
	while ( microtime( true ) - $start < 20 ) {
		// @phpstan-ignore-next-line -- No Easy Digital Downloads stubs are loaded.
		$order_ids = edd_get_orders(
			[
				'fields'             => 'ids',
				'number'             => 100,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Daily cron, limited to orders that still carry the attribution.
				'meta_query'         => [
					[
						'key'     => '_burst_uid',
						'compare' => 'EXISTS',
					],
				],
				'date_created_query' => [
					'before'    => $before,
					'inclusive' => false,
				],
			]
		);

		if ( empty( $order_ids ) ) {
			return;
		}

		foreach ( $order_ids as $order_id ) {
			burst_easy_digital_downloads_delete_visitor_attribution( (int) $order_id );
		}
	}
}
add_action( 'burst_daily', 'burst_easy_digital_downloads_purge_stale_attribution' );
