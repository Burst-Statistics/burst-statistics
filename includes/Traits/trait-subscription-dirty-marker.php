<?php
namespace Burst\Traits;

use Burst\Integrations\Subscription_Dirty_Limit;

defined( 'ABSPATH' ) || die();

/**
 * Flags changed subscriptions for re-measurement.
 *
 * Shared by the subscription event listeners. The using class declares a
 * PLUGIN_SOURCE constant, which identifies its rows in the dirty table.
 */
trait Subscription_Dirty_Marker {
	use Database_Helper;

	/**
	 * Resolve a subscription ID from an object (public `$id`) or a scalar.
	 *
	 * @param object|int|mixed $subscription Subscription object or ID.
	 */
	private function resolve_id( mixed $subscription ): int {
		if ( is_object( $subscription ) && isset( $subscription->id ) ) {
			return (int) $subscription->id;
		}

		return (int) $subscription;
	}

	/**
	 * Add a subscription ID to the dirty set (atomic; capped).
	 *
	 * @param int $sub_id Subscription ID.
	 */
	private function mark_dirty( int $sub_id ): void {
		if ( $sub_id <= 0 || ! $this->is_pro() || ! $this->table_exists( 'burst_subscription_dirty' ) ) {
			return;
		}

		global $wpdb;

		// Atomic dedup insert via the PK — no get/update_option read-modify-write,
		// so concurrent events cannot lose each other's IDs.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->prefix}burst_subscription_dirty (plugin_source, sub_id) VALUES (%s, %d)", self::PLUGIN_SOURCE, $sub_id ) );

		// Overflow: too many pending changes to refresh incrementally. Flag a full
		// rebuild (consumed on cron) instead of silently dropping the ID.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}burst_subscription_dirty WHERE plugin_source = %s", self::PLUGIN_SOURCE ) );
		if ( $count > Subscription_Dirty_Limit::MAX ) {
			update_option( 'burst_subscription_needs_rebuild_' . self::PLUGIN_SOURCE, 1, false );
		}
	}
}
