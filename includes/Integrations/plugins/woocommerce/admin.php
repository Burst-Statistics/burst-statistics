<?php
/**
 * WooCommerce admin integration functions.
 */

use Automattic\WooCommerce\Utilities\OrderUtil;

defined( 'ABSPATH' ) || die();

/**
 * Remove the visitor attribution from orders that stalled.
 *
 * Recorded orders lose the attribution right away. Every other order (pending,
 * failed, on hold, cancelled, refunded before payment, trashed) keeps it until
 * this daily run picks it up a week after it was created, so the link between
 * an order and a visit never outlives that week. A cancelled order keeps it
 * because a late payment can still complete it. This also clears the
 * attribution that earlier versions kept on orders after recording them.
 */
function burst_woocommerce_purge_stale_attribution(): void {
	$query_args = [
		'type'         => 'shop_order',
		'status'       => array_merge( array_keys( wc_get_order_statuses() ), [ 'trash' ] ),
		'limit'        => 100,
		'return'       => 'ids',
		'date_created' => '<' . ( time() - WEEK_IN_SECONDS ),
	];

	if ( class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled() ) {
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Daily cron, limited to orders that still carry the attribution.
		$query_args['meta_query'] = [
			[
				'key'     => '_burst_uid',
				'compare' => 'EXISTS',
			],
		];
	} else {
		// The legacy order store passes meta_key to WP_Query as a key existence check.
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Daily cron, limited to orders that still carry the attribution.
		$query_args['meta_key'] = '_burst_uid';
	}

	// Time-boxed, so a large backlog never holds up the other daily tasks; the next run continues.
	$start = microtime( true );
	while ( microtime( true ) - $start < 20 ) {
		$order_ids = wc_get_orders( $query_args );

		if ( empty( $order_ids ) ) {
			return;
		}

		foreach ( $order_ids as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order instanceof WC_Order ) {
				burst_woocommerce_delete_visitor_attribution( $order );
			}
		}
	}
}
add_action( 'burst_daily', 'burst_woocommerce_purge_stale_attribution' );
