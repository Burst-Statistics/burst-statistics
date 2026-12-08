<?php
namespace Burst\Admin\Capability;

use Burst\Traits\Admin_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Capability {
	use Admin_Helper;

	/**
	 * Constructor
	 */
	public function init(): void {
		add_action( 'wp_initialize_site', [ $this, 'add_role_to_subsite' ], 10, 1 );
	}

	/**
	 * Get possible capability types.
	 *
	 * @return array List of possible capability types.
	 */
	private function get_possible_capabilities(): array {
		return apply_filters( 'burst_possible_capability_types', [ 'view', 'manage' ] );
	}

	/**
	 * Full capability names Burst can grant (view_burst_statistics, manage_burst_statistics
	 * and any type Pro adds), for diagnostics and access checks.
	 *
	 * @return array<int, string>
	 */
	public static function get_capability_names(): array {
		return array_map(
			static fn( string $type ): string => "{$type}_burst_statistics",
			( new self() )->get_possible_capabilities()
		);
	}

	/**
	 * Add a Burst capability to roles, on multisite on every site when the
	 * request may act on the whole network.
	 *
	 * Side effects: writes the roles option of the current site, and of every
	 * site of the network when may_write_network_roles() allows it.
	 *
	 * @param string   $type            Capability type: view, manage or a type Pro adds.
	 * @param string[] $roles           Role names that get the capability.
	 * @param bool     $handle_subsites Whether to add it on every site of the network as well.
	 */
	public static function add_capability( string $type = 'view', array $roles = [ 'administrator' ], bool $handle_subsites = true ): void {
		$possible_capabilities = ( new self() )->get_possible_capabilities();
		if ( ! in_array( $type, $possible_capabilities, true ) ) {
			return;
		}

		$capability = "{$type}_burst_statistics";
		$roles      = apply_filters( "burst_add_{$type}_capability", $roles );
		foreach ( $roles as $role ) {
			$role = get_role( $role );
			if ( $role !== null && ! $role->has_cap( $capability ) ) {
				$role->add_cap( $capability );
			}
		}

		// we need to add this role across subsites as well.
		if ( $handle_subsites && is_multisite() && ( new self() )->may_write_network_roles() ) {
			$sites = get_sites();
			if ( count( $sites ) > 0 ) {
				foreach ( $sites as $site ) {
					switch_to_blog( (int) $site->blog_id );
					self::add_capability( $type, $roles, false );
					restore_current_blog();
				}
			}
		}
	}

	/**
	 * Whether this request may write role capabilities on every site of the
	 * network.
	 *
	 * The roles of a site belong to that site's administrator. A site
	 * administrator who activates Burst on their own site (possible when the
	 * network enables the Plugins menu) would otherwise grant capabilities on
	 * sites they hold no role on, and put back capabilities another site's
	 * administrator removed. Allowed for a network admin and WP-CLI (see
	 * user_can_manage_network()), and when Burst is network activated: its
	 * deferred activation and its upgrades, in cron as well, run on the next
	 * request of whoever visits, and the grants are fixed defaults that take
	 * nothing from the request. Cron alone is not enough: for a Burst that is
	 * active on one site only, anyone can request that site's wp-cron.php,
	 * and its upgrade must not write the roles of other sites.
	 *
	 * @return bool True when the network-wide write may run.
	 */
	private function may_write_network_roles(): bool {
		return $this->user_can_manage_network() || self::is_networkwide_active();
	}

	/**
	 * Make sure the current site has the role of the shared-statistics viewer.
	 *
	 * Roles are stored per site, while the viewer account is one network user
	 * on multisite, so every site that shares statistics needs the role.
	 * Side effect: creates the burst_viewer role and grants it
	 * view_burst_statistics on the current site.
	 */
	public static function add_viewer_role(): void {
		if ( get_role( 'burst_viewer' ) === null ) {
			add_role(
				'burst_viewer',
				__( 'Burst Statistics Viewer', 'burst-statistics' ),
				// No capabilities needed for frontend-only.
				[]
			);
		}

		self::add_capability( 'view', [ 'burst_viewer' ], false );
	}

	/**
	 * When a new site is added, add our capabilities and the viewer role on
	 * that site only.
	 *
	 * Side effects: writes the roles option of the new site and creates the
	 * burst_viewer role there.
	 *
	 * @param \WP_Site $site The site that was created.
	 */
	public function add_role_to_subsite( \WP_Site $site ): void {
		switch_to_blog( (int) $site->blog_id );
		self::add_capability( 'manage', [ 'administrator' ], false );
		self::add_capability( 'view', [ 'administrator', 'editor' ], false );
		self::add_viewer_role();
		restore_current_blog();
	}
}
