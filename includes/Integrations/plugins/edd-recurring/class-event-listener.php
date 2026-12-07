<?php

namespace Burst\Integrations\Plugins\EDD_Recurring;

use Burst\Traits\Subscription_Dirty_Marker;

/**
 * Class Event_Listener
 */
class Event_Listener {

	use Subscription_Dirty_Marker;

	/**
	 * Plugin source key; identifies this integration's rows in the dirty table.
	 */
	private const PLUGIN_SOURCE = 'edd_recurring';

	/**
	 * Initialize the frontend integration.
	 */
	public function init(): void {
		// EDD Recurring lifecycle hooks pass the subscription ID first — flag it
		// dirty so the debounced today-update re-measures just that subscription.
		add_action( 'edd_subscription_post_create', [ $this, 'handle_subscription_event' ] );
		add_action( 'edd_subscription_post_renew', [ $this, 'handle_subscription_event' ] );
		add_action( 'edd_subscription_cancelled', [ $this, 'handle_subscription_event' ] );
		add_action( 'edd_subscription_expired', [ $this, 'handle_subscription_event' ] );
		add_action( 'edd_subscription_completed', [ $this, 'handle_subscription_event' ] );
		add_action( 'edd_recurring_update_subscription', [ $this, 'handle_subscription_event' ] );

		// `set_status()` fires this on every transition with the subscription as the
		// 3rd arg — flag it dirty so transitions the hooks above miss (trial→active,
		// failing, reactivate) still re-measure the subscription.
		add_action( 'edd_subscription_status_change', [ $this, 'handle_status_change' ], 10, 3 );

		// Passes a payment/order ID first (not a subscription), so it only triggers
		// the debounced re-sweep.
		add_action( 'edd_recurring_record_payment', [ $this, 'handle_event_only' ] );
	}

	/**
	 * Lifecycle hook handler: flag the changed subscription dirty, then trigger
	 * the debounced today-update.
	 *
	 * @param object|int|mixed $subscription EDD_Subscription object or ID.
	 */
	public function handle_subscription_event( mixed $subscription = null ): void {
		$id = $this->resolve_id( $subscription );

		if ( $id > 0 ) {
			$this->mark_dirty( $id );
		}

		do_action( 'burst_subscription_update_today', 'edd_recurring' );
	}

	/**
	 * Status-change handler. `edd_subscription_status_change` passes the
	 * EDD_Subscription as its 3rd argument; flag it dirty so every transition
	 * (incl. activate / failing / reactivate) re-measures the subscription.
	 *
	 * @param string           $old_status   Previous status (unused).
	 * @param string           $new_status   New status (unused).
	 * @param object|int|mixed $subscription EDD_Subscription object.
	 */
	public function handle_status_change( string $old_status, string $new_status, mixed $subscription = null ): void {
		if ( $old_status === $new_status ) {
			return;
		}

		$id = $this->resolve_id( $subscription );

		if ( $id > 0 ) {
			$this->mark_dirty( $id );
		}

		do_action( 'burst_subscription_update_today', 'edd_recurring' );
	}

	/**
	 * Trigger the debounced today-update without flagging a specific subscription.
	 */
	public function handle_event_only(): void {
		do_action( 'burst_subscription_update_today', 'edd_recurring' );
	}
}
