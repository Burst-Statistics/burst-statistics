<?php

namespace Burst\Integrations\Plugins\WooCommerce_Subscriptions;

use Burst\Traits\Subscription_Dirty_Marker;

/**
 * Class Event_Listener
 */
class Event_Listener {

	use Subscription_Dirty_Marker {
		resolve_id as private resolve_generic_id;
	}

	/**
	 * Plugin source key; identifies this integration's rows in the dirty table.
	 */
	private const PLUGIN_SOURCE = 'woocommerce_subscriptions';

	/**
	 * Initialize the frontend integration.
	 */
	public function init(): void {
		// WooCommerce Subscriptions. Each hook passes the WC_Subscription first;
		// the changed subscription is flagged dirty and the debounced today-update
		// re-measures it and re-sweeps.
		add_action( 'wcs_create_subscription', [ $this, 'handle_woocommerce_event' ] );
		add_action( 'woocommerce_new_subscription', [ $this, 'handle_woocommerce_event' ] );
		add_action( 'woocommerce_subscription_status_updated', [ $this, 'handle_woocommerce_event' ] );
		add_action( 'woocommerce_subscription_status_changed', [ $this, 'handle_woocommerce_event' ] );
		add_action( 'woocommerce_subscription_payment_complete', [ $this, 'handle_woocommerce_event' ] );
		add_action( 'woocommerce_subscription_renewal_payment_complete', [ $this, 'handle_woocommerce_event' ] );
		add_action( 'woocommerce_subscription_payment_failed', [ $this, 'handle_woocommerce_event' ] );
		add_action( 'woocommerce_subscription_renewal_payment_failed', [ $this, 'handle_woocommerce_event' ] );
		add_action( 'woocommerce_subscription_date_updated', [ $this, 'handle_woocommerce_event' ] );
		add_action( 'woocommerce_subscription_date_deleted', [ $this, 'handle_woocommerce_event' ] );

		// Switch (upgrade/downgrade) changes the recurring amount without a status
		// change. Passes ( $order, $subscription, … ) — flag the subscription (2nd arg).
		add_action( 'woocommerce_subscription_item_switched', [ $this, 'handle_item_switched' ], 10, 2 );

		// Refunding a renewal/parent order changes revenue with no subscription-level
		// event; resolve the order's subscriptions from the order and flag them.
		add_action( 'woocommerce_order_refunded', [ $this, 'handle_order_refunded' ] );

		// Trash/delete removes a subscription without a status transition; flag it so
		// the re-collection drops its contribution rows from the counts.
		add_action( 'woocommerce_subscription_trashed', [ $this, 'handle_woocommerce_event' ] );
		add_action( 'woocommerce_subscription_deleted', [ $this, 'handle_woocommerce_event' ] );
	}

	/**
	 * Generic WooCommerce Subscriptions hook handler. Best-effort flags the
	 * changed subscription dirty, then triggers the debounced today-update.
	 *
	 * @param object|int|mixed $subscription WC_Subscription object or ID.
	 */
	public function handle_woocommerce_event( mixed $subscription = null ): void {
		$id = $this->resolve_id( $subscription );

		if ( $id > 0 ) {
			$this->mark_dirty( $id );
		}

		do_action( 'burst_subscription_update_today', 'woocommerce_subscriptions' );
	}

	/**
	 * Switch handler. `woocommerce_subscription_item_switched` passes
	 * ( $order, $subscription, … ); flag the switched subscription (2nd arg) so its
	 * changed recurring amount re-measures.
	 *
	 * @param mixed            $order        Switch order (unused).
	 * @param object|int|mixed $subscription WC_Subscription object.
	 */
	public function handle_item_switched( mixed $order, mixed $subscription = null ): void {
		$id = $this->resolve_id( $subscription );

		if ( $id > 0 ) {
			$this->mark_dirty( $id );
		}

		do_action( 'burst_subscription_update_today', 'woocommerce_subscriptions' );
	}

	/**
	 * Order-refund handler. `woocommerce_order_refunded` passes the refunded order
	 * ID; a renewal/parent refund carries no subscription event, so resolve the
	 * order's subscriptions and flag each dirty.
	 *
	 * @param int|mixed $order_id Refunded order ID.
	 */
	public function handle_order_refunded( mixed $order_id = 0 ): void {
		if ( ! function_exists( 'wcs_get_subscriptions_for_order' ) ) {
			return;
		}

		$subscriptions = wcs_get_subscriptions_for_order( (int) $order_id, [ 'order_type' => [ 'any' ] ] );

		foreach ( (array) $subscriptions as $subscription ) {
			$id = $this->resolve_id( $subscription );

			if ( $id > 0 ) {
				$this->mark_dirty( $id );
			}
		}

		do_action( 'burst_subscription_update_today', 'woocommerce_subscriptions' );
	}

	/**
	 * Resolve a subscription ID from a WC_Subscription object or a scalar.
	 *
	 * @param object|int|mixed $subscription Subscription object or ID.
	 */
	private function resolve_id( mixed $subscription ): int {
		if ( is_object( $subscription ) && method_exists( $subscription, 'get_id' ) ) {
			return (int) $subscription->get_id();
		}

		return $this->resolve_generic_id( $subscription );
	}
}
