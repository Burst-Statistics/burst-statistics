<?php

namespace Burst\Integrations\Plugins\Subscriben;

use Burst\Traits\Subscription_Dirty_Marker;

/**
 * Class Event_Listener
 */
class Event_Listener {

	use Subscription_Dirty_Marker;

	/**
	 * Plugin source key; identifies this integration's rows in the dirty table.
	 */
	private const PLUGIN_SOURCE = 'subscriben';

	/**
	 * Initialize the frontend integration.
	 */
	public function init(): void {
		// Subscriben lifecycle events. Each flags the changed subscription dirty;
		// the debounced today-update re-measures it and re-sweeps.
		add_action( 'subscriben_subscription_save_meta', [ $this, 'on_subscription' ], 10, 1 );
		add_action( 'subscriben_status_changed', [ $this, 'on_subscription' ], 10, 1 );
		add_action( 'subscriben_created_renewal_order', [ $this, 'on_subscription' ], 10, 1 );
		add_action( 'subscriben_payment_applied', [ $this, 'on_payment_applied' ], 10, 1 );
		add_action( 'subscriben_automatic_payment_failed', [ $this, 'on_payment_failed' ], 10, 2 );
		add_action( 'subscriben_multisubscription_save_meta', [ $this, 'on_multi_subscription' ], 10, 4 );
	}

	/**
	 * Handlers whose first argument is the Subscription object.
	 *
	 * @param object|int $subscription Subscription object or ID.
	 */
	public function on_subscription( object|int $subscription ): void {
		$this->mark_dirty( $this->resolve_id( $subscription ) );

		do_action( 'burst_subscription_update_today', 'subscriben' );
	}

	/**
	 * `subscriben_payment_applied` passes the subscription ID directly.
	 *
	 * @param int $subscription_id Subscription ID.
	 */
	public function on_payment_applied( int $subscription_id ): void {
		$this->mark_dirty( $subscription_id );

		do_action( 'burst_subscription_update_today', 'subscriben' );
	}

	/**
	 * `subscriben_automatic_payment_failed` passes ( $order, $subscription, ... ).
	 *
	 * @param mixed           $order        Order (unused).
	 * @param object|int|null $subscription Subscription object or ID.
	 */
	public function on_payment_failed( mixed $order, object|int|null $subscription = null ): void {
		$this->mark_dirty( $this->resolve_id( $subscription ) );

		do_action( 'burst_subscription_update_today', 'subscriben' );
	}

	/**
	 * `subscriben_multisubscription_save_meta` passes ( $sub, $order, $deprecated, $all_subs ).
	 *
	 * @param object|int $subscription Primary subscription.
	 * @param mixed      $order        Order (unused).
	 * @param mixed      $deprecated   Deprecated (unused).
	 * @param array      $all_subs     All subscriptions in the multi-save.
	 */
	public function on_multi_subscription( object|int $subscription, mixed $order = null, mixed $deprecated = null, array $all_subs = [] ): void {
		$this->mark_dirty( $this->resolve_id( $subscription ) );

		foreach ( $all_subs as $sub ) {
			$this->mark_dirty( $this->resolve_id( $sub ) );
		}

		do_action( 'burst_subscription_update_today', 'subscriben' );
	}
}
