<?php
/**
 * Easy Digital Downloads integration functions.
 */

use EDD\Orders\Order;
use EDD\Orders\Order_Item;

defined( 'ABSPATH' ) || die();

/**
 * Add Easy Digital Downloads checkout page ID to the burst checkout page ID filter.
 *
 * @param int $page_id The current checkout page ID.
 * @return int The Easy Digital Downloads checkout page ID if EDD is active, otherwise the original page ID.
 */
function burst_add_easy_digital_download_checkout_page_id( int $page_id ): int {
	if ( function_exists( 'edd_get_option' ) ) {
		return intval( edd_get_option( 'purchase_page', $page_id ) );
	}

	return $page_id;
}
add_filter( 'burst_checkout_page_id', 'burst_add_easy_digital_download_checkout_page_id' );

/**
 * Add Easy Digital Downloads products page ID to the burst products page ID filter.
 *
 * @param int $page_id The current products page ID.
 * @return int The Easy Digital Downloads products page ID if EDD is active, otherwise the original page ID.
 */
function burst_add_easy_digital_downloads_products_page_id( int $page_id ): int {
	if ( function_exists( 'edd_get_option' ) ) {
		return intval( edd_get_option( 'products_page' ), $page_id );
	}

	return $page_id;
}
add_filter( 'burst_products_page_id', 'burst_add_easy_digital_downloads_products_page_id' );

/**
 * Store the Burst visitor attribution on the order at checkout, as WooCommerce does.
 *
 * A Stripe webhook can complete the order outside the visitor's request, so the
 * uid and the statistic row of the current hit are kept in order meta. The link
 * is temporary: it is removed once the order is recorded, cancelled, refunded
 * or goes stale,
 * see burst_easy_digital_downloads_delete_visitor_attribution().
 *
 * @param int $order_id EDD order ID.
 */
function burst_easy_digital_downloads_store_visitor_attribution( int $order_id ): void {
	// Without a listener nothing records the order, so no link is kept.
	if ( ! has_action( 'burst_order_created' ) ) {
		return;
	}

	// An order built on an admin page belongs to a customer, not to the admin's visit. Checkout
	// AJAX (Stripe, PayPal) runs through admin-ajax.php, where is_admin() is true as well.
	if ( is_admin() && ! wp_doing_ajax() ) {
		return;
	}

	$tracking = \Burst\burst_loader()->frontend->tracking;
	$uid      = $tracking->get_burst_uid();
	if ( '' === $uid ) {
		return;
	}

	$statistic = $tracking->get_last_user_statistic( $uid );
	// @phpstan-ignore-next-line -- No Easy Digital Downloads stubs are loaded.
	edd_update_order_meta( $order_id, '_burst_uid', $uid );
	// 0 while the visit is still in the high-traffic buffer; the order is then matched by uid when recorded.
	// @phpstan-ignore-next-line -- No Easy Digital Downloads stubs are loaded.
	edd_update_order_meta( $order_id, '_burst_statistic_id', (int) ( $statistic['ID'] ?? 0 ) );
}
add_action( 'edd_built_order', 'burst_easy_digital_downloads_store_visitor_attribution' );

/**
 * Remove the visitor attribution, so the order no longer links to the visit.
 *
 * @param int $order_id EDD order ID.
 */
function burst_easy_digital_downloads_delete_visitor_attribution( int $order_id ): void {
	// @phpstan-ignore-next-line -- No Easy Digital Downloads stubs are loaded.
	edd_delete_order_meta( $order_id, '_burst_uid' );
	// @phpstan-ignore-next-line -- No Easy Digital Downloads stubs are loaded.
	edd_delete_order_meta( $order_id, '_burst_statistic_id' );
}

/**
 * Remove the visitor attribution when the order can no longer be paid.
 *
 * Failed and abandoned orders can still be recovered and paid, so they keep it
 * until the daily purge, see burst_easy_digital_downloads_purge_stale_attribution().
 *
 * @param string $old_status Previous order status.
 * @param string $new_status New order status.
 * @param int    $order_id   EDD order ID.
 */
function burst_easy_digital_downloads_order_status_changed( string $old_status, string $new_status, int $order_id ): void {
	if ( ! in_array( $new_status, [ 'cancelled', 'revoked', 'refunded' ], true ) ) {
		return;
	}

	// Most orders never had an attribution (Free, manual orders, untracked visitors): nothing to delete.
	// @phpstan-ignore-next-line -- No Easy Digital Downloads stubs are loaded.
	if ( '' === (string) edd_get_order_meta( $order_id, '_burst_uid', true ) ) {
		return;
	}

	burst_easy_digital_downloads_delete_visitor_attribution( $order_id );
}
add_action( 'edd_transition_order_status', 'burst_easy_digital_downloads_order_status_changed', 10, 3 );

/**
 * Handle actions when an Easy Digital Downloads order is created.
 *
 * @param int                     $order_id Payment ID.
 * @param \EDD_Payment|false|null $payment  Object containing all payment data. EDD passes
 *                                          edd_get_payment()'s result unchecked, which is false
 *                                          when the payment cannot be read.
 * @phpstan-ignore-next-line
 */
function burst_easy_digital_downloads_order_created( int $order_id, \EDD_Payment|false|null $payment ): void {
	/* @phpstan-ignore-next-line  */
	if ( ! $payment instanceof \EDD_Payment ) {
		return;
	}

	// Stripe orders also fire edds_order_complete; capture_order() records each order once.
	/* @phpstan-ignore-next-line  */
	$order_items = edd_get_order_items( [ 'order_id' => $order_id ] );

	burst_easy_digital_downloads_capture_order( $order_id, $order_items, $payment );
}
add_action( 'edd_complete_purchase', 'burst_easy_digital_downloads_order_created', 10, 2 );

/**
 * Handle actions when an Easy Digital Downloads order is completed.
 *
 * @param \EDD\Orders\Order|false|null $order The EDD Order object. EDD Stripe re-reads the order with
 *                                            edd_get_order() and passes it unchecked, which is false
 *                                            when the order cannot be read.
 * @phpstan-ignore-next-line
 */
function burst_easy_digital_downloads_order_completed( Order|false|null $order ): void {
	/* @phpstan-ignore-next-line  */
	if ( ! $order instanceof Order ) {
		return;
	}

	/* @phpstan-ignore-next-line  */
	$order_id = $order->id;
	/* @phpstan-ignore-next-line  */
	$order_items = $order->get_items();
	/* @phpstan-ignore-next-line  */
	$payment_key = $order->payment_key;
	/* @phpstan-ignore-next-line  */
	$payment = edd_get_payment_by( 'key', $payment_key );

	if ( empty( $payment ) ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Log error if payment not found.
		error_log( sprintf( 'Burst EDD Integration: Payment not found for order ID %d and payment key %s', $order_id, $payment_key ) );
		return;
	}

	burst_easy_digital_downloads_capture_order( $order_id, $order_items, $payment );
}
add_action( 'edds_order_complete', 'burst_easy_digital_downloads_order_completed', 21 );

/**
 * Capture Easy Digital Downloads order data for Burst.
 *
 * @param int          $order_id     Payment ID.
 * @param Order_Item[] $order_items  Array of order items.
 * @param \EDD_Payment $payment      object containing all payment data.
 * @phpstan-ignore-next-line
 */
function burst_easy_digital_downloads_capture_order( int $order_id, array $order_items, EDD_Payment $payment ): void {
	// Without a listener nothing records the order, and no attribution was stored at checkout.
	if ( ! has_action( 'burst_order_created' ) ) {
		return;
	}

	// No attribution stored at checkout (manual or imported order, untracked visitor): skip the lock.
	// @phpstan-ignore-next-line -- No Easy Digital Downloads stubs are loaded.
	if ( '' === (string) edd_get_order_meta( $order_id, '_burst_uid', true ) ) {
		return;
	}

	global $wpdb;
	// GET_LOCK names are capped at 64 characters: 16 for the prefix, 32 for the hash.
	$lock = 'burst_edd_order_' . substr( hash( 'sha256', $wpdb->dbname . ':' . $wpdb->prefix . ':' . $order_id ), 0, 32 );
	if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
		return;
	}

	try {
		// Another completion request may have recorded this order, and removed its attribution, while we waited.
		wp_cache_delete( $order_id, 'edd_order_meta' );
		if ( burst_easy_digital_downloads_record_order( $order_id, $order_items, $payment ) ) {
			burst_easy_digital_downloads_delete_visitor_attribution( $order_id );
		}
	} finally {
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}
}

/**
 * Build and dispatch an EDD order while holding its completion lock.
 *
 * @param int          $order_id EDD order ID.
 * @param Order_Item[] $order_items Order items.
 * @param EDD_Payment  $payment Payment data.
 * @return bool True when the order was dispatched, false when it has no attribution (left untouched).
 * @phpstan-ignore-next-line
 */
function burst_easy_digital_downloads_record_order( int $order_id, array $order_items, EDD_Payment $payment ): bool {
	// @phpstan-ignore-next-line -- No Easy Digital Downloads stubs are loaded.
	$uid = (string) edd_get_order_meta( $order_id, '_burst_uid', true );
	// No attribution stored at checkout (manual or imported order, untracked visitor). The current
	// request's uid would belong to whoever triggered the completion, such as an admin.
	if ( '' === $uid ) {
		return false;
	}

	// @phpstan-ignore-next-line -- No Easy Digital Downloads stubs are loaded.
	$order = edd_get_order( $order_id );

	$products = [];

	foreach ( $order_items as $item ) {
		$products[] = [
			/* @phpstan-ignore-next-line */
			'product_id' => $item->product_id,
			/* @phpstan-ignore-next-line */
			'amount'     => $item->quantity,
			/* @phpstan-ignore-next-line */
			'price'      => $item->amount,
		];
	}

	$data = apply_filters(
		'burst_edd_order_data',
		[
			// @phpstan-ignore-next-line
			'currency'     => $payment->currency,
			// @phpstan-ignore-next-line
			'tax'          => $payment->tax,
			// Total amount paid (excluding tax).
			// @phpstan-ignore-next-line.
			'total'        => $payment->subtotal,
			'platform'     => 'EDD',
			'products'     => $products,
			'uid'          => $uid,
			// @phpstan-ignore-next-line -- No Easy Digital Downloads stubs are loaded.
			'statistic_id' => (int) edd_get_order_meta( $order_id, '_burst_statistic_id', true ),
			// Checkout time, to find the visit when the order was stored before it was ingested.
			'order_time'   => $order ? (int) strtotime( $order->date_created . ' UTC' ) : 0,
		],
		$order_id,
		$payment
	);

	/**
	 * Action hook fired when order is created.
	 * burst_order_created
	 *
	 * @param array $data     An array of order data including:
	 *                        - 'currency' (string): The currency code of the order.
	 *                        - 'total' (float): The total amount of the order before tax.
	 *                        - 'tax' (float): The total tax applied to the order.
	 *                        - 'products' (array): An array of products in the order, each containing:
	 *                           - 'product_id' (int): The ID of the product.
	 *                           - 'platform' (string): The platform identifier, e.g., 'EDD' for Easy Digital Downloads.
	 *                           - 'amount' (int): The quantity of the product.
	 *                           - 'price' (float): The price of the product.
	 */
	do_action( 'burst_order_created', $data );

	/**
	 * Action hook fired when an Easy Digital Downloads order is created.
	 * burst_edd_order_created
	 *
	 * @param array $data An array of order data including:
	 *                    - 'currency' (string): The currency code of the order.
	 *                    - 'total' (float): The total amount of the order before tax.
	 *                    - 'tax' (float): The total tax applied to the order.
	 *                    - 'products' (array): An array of products in the order, each containing:
	 *                      - 'product_id' (int): The ID of the product.
	 *                      - 'platform' (string): The platform identifier, e.g., 'EDD' for Easy Digital Downloads.
	 *                      - 'amount' (int): The quantity of the product.
	 *                      - 'price' (float): The price of the product.
	 */
	do_action( 'burst_edd_order_created', $data );

	return true;
}

/**
 * Handle actions when the Easy Digital Downloads cart is updated.
 *
 * @param array $cart The current cart contents.
 */
function burst_easy_digital_downloads_cart_updated( array $cart ): void {
	$items_data = [];

	if ( ! empty( $cart ) ) {
		foreach ( $cart as $item ) {
			$items_data[] = [
				'product_id' => $item['id'],
				'quantity'   => $item['quantity'],
				/* @phpstan-ignore-next-line  */
				'price'      => edd_get_cart_item_price( $item['id'], $item['options'] ?? [] ),
				'added_at'   => current_time( 'mysql' ),
			];
		}
	}

	$data = [ 'items' => $items_data ];

	/**
	 * Action hook fired when the cart is updated.
	 * burst_cart_updated
	 *
	 * @param array $data An array of cart data including:
	 *                    - 'items' (array): An array of items in the cart, each containing:
	 *                       - 'product_id' (int): The ID of the product/download.
	 *                       - 'quantity' (int): The quantity of the product in the cart.
	 *                       - 'price' (float): The price of the product (excluding tax).
	 *                       - 'added_at' (string): Timestamp of when the item was added to the cart.
	 * @since 3.0.0
	 */
	do_action( 'burst_cart_updated', $data );
}

/**
 * Handle actions when an item is added to the Easy Digital Downloads cart.
 */
function burst_easy_digital_downloads_add_to_cart(): void {
	/* @phpstan-ignore-next-line  */
	$cart = edd_get_cart_contents();
	burst_easy_digital_downloads_cart_updated( $cart );
}
add_action( 'edd_post_add_to_cart', 'burst_easy_digital_downloads_add_to_cart' );

/**
 * Handle actions when an item is removed from the Easy Digital Downloads cart.
 */
function burst_easy_digital_downloads_remove_from_cart(): void {
	/* @phpstan-ignore-next-line  */
	$cart = edd_get_cart_contents();
	burst_easy_digital_downloads_cart_updated( $cart );
}
add_action( 'edd_post_remove_from_cart', 'burst_easy_digital_downloads_remove_from_cart' );

/**
 * Get Easy Digital Downloads base currency for Burst.
 *
 * @return string The Easy Digital Downloads base currency code.
 */
function burst_easy_digital_downloads_base_currency(): string {
	if ( function_exists( 'edd_get_currency' ) ) {
		return edd_get_currency();
	}
	return 'USD';
}
add_filter( 'burst_base_currency', 'burst_easy_digital_downloads_base_currency' );

/**
 * Invalidate base currency cache when Easy Digital Downloads currency option is updated.
 *
 * @param string $option    Name of the option to update.
 * @param mixed  $old_value The old option value.
 * @param mixed  $value     The new option value.
 */
function burst_edd_invalidate_base_currency_cache( string $option, mixed $old_value, mixed $value ): void {
	if ( 'edd_settings' !== $option ) {
		return;
	}

	$settings     = is_array( $value ) ? $value : [];
	$old_settings = is_array( $old_value ) ? $old_value : [];

	if ( isset( $settings['currency'] ) && $settings['currency'] !== ( $old_settings['currency'] ?? '' ) ) {
		delete_transient( 'burst_base_currency' );
	}
}
add_action( 'update_option', 'burst_edd_invalidate_base_currency_cache', 10, 3 );
