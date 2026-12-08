<?php
namespace Burst\Integrations;

defined( 'ABSPATH' ) || die();

/**
 * Holds the cap on subscriptions waiting to be measured again.
 *
 * A class of its own, because the trait that marks subscriptions can't declare
 * constants before PHP 8.2 and shared code can't read the Pro aggregator.
 */
final class Subscription_Dirty_Limit {
	/**
	 * Above this number of waiting subscriptions, a full rebuild replaces the incremental refresh.
	 */
	public const MAX = 5000;
}
