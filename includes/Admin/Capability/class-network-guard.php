<?php
namespace Burst\Admin\Capability;

use Burst\Admin\Upgrade;
use Burst\Traits\Admin_Helper;

defined( 'ABSPATH' ) || die();

/**
 * Guarded writes of network state on multisite.
 *
 * On a network every site administrator holds manage_burst_statistics for
 * their own site, so a user_can_manage() check does not stop them from
 * changing every other site. Network options and loops over all sites go
 * through this class from code a user request can reach: it only runs the
 * write when the request may act on the whole network (see
 * may_write_network()), and otherwise does nothing and returns false.
 *
 * System contexts that already run for anyone by design (the upgrade,
 * uninstall, activation, cron) may call the core functions directly. Every
 * direct call is listed with its reason in
 * tests/phpunit/NetworkSinkAllowlist.php, and NetworkSinkAllowlistTest fails
 * on a call that is not.
 */
final class Network_Guard {
	use Admin_Helper;

	/**
	 * Whether this request may write network state or act on every site.
	 *
	 * Allowed on a single site (there is no network), for WP-CLI, and for a
	 * network-activated Burst in cron, while an upgrade runs
	 * (Upgrade::is_running()) or in its deferred activation. The upgrade and
	 * the activation run for whoever makes the next request, and cron for any
	 * visitor, so a write made in those contexts must take nothing from the
	 * request or from settings a site administrator can change. A Burst that is
	 * active on one site only belongs to that site's administrator: its cron,
	 * upgrade and activation run for that site, and anyone can request that
	 * site's wp-cron.php, so they never act on the network, as in
	 * Capability::may_write_network_roles(). Otherwise the user needs
	 * user_can_manage_network().
	 *
	 * @return bool True when a network write may run in this request.
	 */
	public static function may_write_network(): bool {
		if ( ! is_multisite() ) {
			return true;
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return true;
		}

		$is_system_context = wp_doing_cron() || Upgrade::is_running() || doing_action( 'burst_activation' );
		if ( $is_system_context && self::is_networkwide_active() ) {
			return true;
		}

		return ( new self() )->user_can_manage_network();
	}

	/**
	 * Update a network option when the request may write network state.
	 *
	 * Side effects: writes the sitemeta row of the option (the options row on a
	 * single site).
	 *
	 * @param string $option The option name.
	 * @param mixed  $value  The new value. Typed mixed because a network option stores any serializable value, as in update_site_option().
	 * @return bool False when the request may not write network state or the value did not change.
	 */
	public static function update_site_option( string $option, mixed $value ): bool {
		if ( ! self::may_write_network() ) {
			return false;
		}

		return update_site_option( $option, $value );
	}

	/**
	 * Delete a network option when the request may write network state.
	 *
	 * Side effects: deletes the sitemeta row of the option (the options row on
	 * a single site).
	 *
	 * @param string $option The option name.
	 * @return bool False when the request may not write network state or the option did not exist.
	 */
	public static function delete_site_option( string $option ): bool {
		if ( ! self::may_write_network() ) {
			return false;
		}

		return delete_site_option( $option );
	}

	/**
	 * Run a callback in the context of every site of the network.
	 *
	 * On a single site the callback runs once, for the current site. On a
	 * network it runs inside switch_to_blog() for each site that get_sites()
	 * returns with $args, and the original site is restored after each call,
	 * also when the callback throws.
	 *
	 * Side effects: whatever the callback does, on every site.
	 *
	 * @param callable(int): void  $callback Receives the blog id of the site it runs for.
	 * @param array<string, mixed> $args     Arguments for get_sites(); 'fields' is always 'ids'.
	 * @return bool False when the request may not act on every site; nothing ran then.
	 */
	public static function for_each_site( callable $callback, array $args = [] ): bool {
		if ( ! self::may_write_network() ) {
			return false;
		}

		if ( ! is_multisite() ) {
			$callback( get_current_blog_id() );
			return true;
		}

		$args['fields'] = 'ids';
		foreach ( get_sites( $args ) as $site_id ) {
			switch_to_blog( (int) $site_id );
			try {
				$callback( (int) $site_id );
			} finally {
				restore_current_blog();
			}
		}

		return true;
	}
}
