<?php

namespace Burst\Admin\Share\Services;

use Burst\Admin\Capability\Capability;
use Burst\Traits\Admin_Helper;
use Burst\Traits\Save;
use Burst\Traits\Sanitize;
use Burst\Admin\Share\Share;
use Burst\Frontend\Share\Viewer_Lockdown;

class Share_Auth {
	use Admin_Helper;
	use Save;
	use Sanitize;

	public Share $share;

	/**
	 * Constructor.
	 *
	 * @param Share $share The main Share class instance.
	 */
	public function __construct( Share $share ) {
		$this->share = $share;
	}

	/**
	 * Validate and fix the viewer account.
	 *
	 * Strips every role and capability an administrator added to Burst's own
	 * viewer account, so it keeps only the burst_viewer role and the
	 * view_burst_statistics capability. An account someone else registered
	 * under the viewer login is never Burst's viewer (see get_viewer_account()),
	 * so it is left alone: converting it would hand the burst_viewer role to an
	 * account whose email address belongs to an outsider.
	 *
	 * Side effects: may remove roles and capabilities from the viewer account.
	 */
	public function lock_viewer_user_capabilities(): void {
		if ( ! self::is_shareable_link_viewer() ) {
			return;
		}

		$user = $this->get_viewer_account();
		if ( null === $user ) {
			return;
		}

		$needs_fix = false;

		// Only one role allowed: burst_viewer.
		if ( count( $user->roles ) !== 1 || ! in_array( 'burst_viewer', $user->roles, true ) ) {
			$needs_fix = true;
		}

		// Check 2: check allowed capabilities.
		$user_caps    = array_keys( array_filter( $user->allcaps ) );
		$allowed_caps = [
			'view_burst_statistics',
			'burst_viewer',
		];

		// Remove all other capabilities.
		$extra_caps = array_diff( $user_caps, $allowed_caps );
		if ( ! empty( $extra_caps ) ) {
			$needs_fix = true;
		}

		if ( $needs_fix ) {
			foreach ( $user->roles as $role ) {
				$user->remove_role( $role );
			}

			foreach ( $extra_caps as $cap ) {
				$user->remove_cap( $cap );
			}

			Capability::add_viewer_role();
			$user->add_role( 'burst_viewer' );
		}
	}

	/**
	 * Make sure Burst's viewer account exists and can view this site's statistics.
	 *
	 * An existing account is only used when it is Burst's own viewer (see
	 * get_viewer_account()). Where visitors can register, anyone can claim the
	 * public login burst_statistics_viewer before Burst creates its account;
	 * that account is never adopted.
	 *
	 * On multisite the account is one network user, but roles are per site:
	 * a site that creates its first share link after another site did needs
	 * the existing account added with the burst_viewer role, or the share
	 * link signs the visitor in without access.
	 *
	 * Side effects: creates the burst_viewer role on this site, and creates the
	 * viewer user or adds it to this site.
	 *
	 * @return bool True when share links have a viewer account to sign in as.
	 */
	public function create_viewer_user(): bool {
		if ( ! $this->user_can_manage() ) {
			return false;
		}

		Capability::add_viewer_role();

		if ( get_user_by( 'login', Viewer_Lockdown::VIEWER_LOGIN ) ) {
			$viewer = $this->get_viewer_account();
			if ( null === $viewer ) {
				return false;
			}

			self::add_viewer_to_current_site( $viewer );
			return true;
		}

		$profile = $this->get_viewer_profile_fields();
		$user_id = wp_insert_user(
			[
				'user_login'           => Viewer_Lockdown::VIEWER_LOGIN,
				'user_pass'            => wp_generate_password( 64, true, true ),
				'user_email'           => 'noreply@' . wp_parse_url( home_url(), PHP_URL_HOST ),
				'user_url'             => $profile['user_url'],
				'description'          => $profile['description'],
				'role'                 => 'burst_viewer',
				'show_admin_bar_front' => 'false',
			]
		);

		return ! is_wp_error( $user_id );
	}

	/**
	 * Make Burst's viewer account a viewer of the current site.
	 *
	 * On a network the account joins this site when it is not a member yet.
	 * When it already is one with another role, or none (a site admin changed
	 * it), it gets the burst_viewer role back: lock_viewer_user_capabilities()
	 * only corrects users that still have that role.
	 * Only pass the account get_viewer_account() returns: an account someone
	 * else registered under the viewer login must never get the role.
	 * Side effect: adds the user to this site or resets its role on this site.
	 *
	 * @param \WP_User $user The viewer account.
	 */
	public static function add_viewer_to_current_site( \WP_User $user ): void {
		if ( is_multisite() && ! is_user_member_of_blog( $user->ID ) ) {
			add_user_to_blog( get_current_blog_id(), $user->ID, 'burst_viewer' );
			return;
		}

		// Roles of this site: on a network the object may hold another site's.
		$site_user = new \WP_User( $user->ID, '', get_current_blog_id() );
		if ( [ 'burst_viewer' ] !== array_values( $site_user->roles ) ) {
			$site_user->set_role( 'burst_viewer' );
		}
	}

	/**
	 * Get Burst's own viewer account.
	 *
	 * The login burst_statistics_viewer is public, so the login alone does not
	 * identify the account: where visitors can register, anyone can claim it
	 * before Burst creates its own. The account only counts as the viewer when
	 * it holds the burst_viewer role on at least one site, which only Burst or
	 * an administrator can give it. On multisite the viewer is one network user
	 * that holds the role on the site that created it, so the roles of every
	 * site count, not only those of the current site.
	 *
	 * @return \WP_User|null The viewer account, or null when there is none Burst can use.
	 */
	public function get_viewer_account(): ?\WP_User {
		$user = get_user_by( 'login', Viewer_Lockdown::VIEWER_LOGIN );
		if ( ! $user instanceof \WP_User ) {
			return null;
		}

		return $this->holds_viewer_role_on_any_site( $user ) ? $user : null;
	}

	/**
	 * Whether a user holds the burst_viewer role on any site.
	 *
	 * On multisite the roles of each site are stored in the user meta key
	 * {base_prefix}{blog_id}_capabilities ({base_prefix}capabilities for the
	 * main site), so the user meta is read instead of switching to every site.
	 *
	 * @param \WP_User $user The user to check.
	 * @return bool True when the user has the burst_viewer role on at least one site.
	 */
	private function holds_viewer_role_on_any_site( \WP_User $user ): bool {
		if ( in_array( 'burst_viewer', (array) $user->roles, true ) ) {
			return true;
		}

		if ( ! is_multisite() ) {
			return false;
		}

		global $wpdb;
		$pattern = '/^' . preg_quote( $wpdb->base_prefix, '/' ) . '(\d+_)?capabilities$/';
		foreach ( get_user_meta( $user->ID ) as $key => $values ) {
			if ( 1 !== preg_match( $pattern, (string) $key ) ) {
				continue;
			}

			$caps = maybe_unserialize( $values[0] ?? '' );
			if ( is_array( $caps ) && ! empty( $caps['burst_viewer'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Descriptive profile fields for the viewer user.
	 *
	 * The bio explains why the account exists so admins are not confused by an
	 * unexpected user, and the website links to the explanatory article. Kept in
	 * one place so both creation and the upgrade backfill stay in sync.
	 *
	 * @return array<string,string>
	 */
	public function get_viewer_profile_fields(): array {
		return [
			'user_url'    => 'https://burst-statistics.com/definition/what-is-the-burst-statistics-viewer-user/',
			'description' => __( 'This account is created automatically by Burst Statistics to power shared statistics links. Recipients of a share link are temporarily signed in as this user so they can view statistics without their own account. It has no administrative capabilities and can only view statistics. You can safely leave it in place.', 'burst-statistics' ),
		];
	}

	/**
	 * Backfill the descriptive bio and website on an existing viewer user.
	 *
	 * Only fills empty fields so a manually edited profile is left untouched.
	 */
	public function backfill_viewer_profile(): void {
		$user = $this->get_viewer_account();
		if ( null === $user ) {
			return;
		}

		$fields  = $this->get_viewer_profile_fields();
		$updates = [ 'ID' => $user->ID ];
		if ( empty( $user->description ) ) {
			$updates['description'] = $fields['description'];
		}
		if ( empty( $user->user_url ) ) {
			$updates['user_url'] = $fields['user_url'];
		}

		if ( count( $updates ) > 1 ) {
			wp_update_user( $updates );
		}
	}

	/**
	 * Get the ID of Burst's viewer account.
	 *
	 * @return int The user ID of the viewer account, 0 when there is none Burst can use.
	 */
	public function get_viewer_user(): int {
		$user = $this->get_viewer_account();

		return null === $user ? 0 : $user->ID;
	}

	/**
	 * Restore the viewer account to its generated state.
	 *
	 * Before Viewer_Lockdown, a share-link recipient could edit the viewer's own
	 * profile through POST /wp/v2/users/me. This resets every field that endpoint
	 * could change (password, email, names, bio, website, locale) and ends all
	 * sessions. The change notification emails are suppressed: they would go to
	 * an address a recipient may have set.
	 *
	 * Side effects: updates the viewer user and destroys its sessions.
	 */
	public function reset_viewer_account(): void {
		$user = $this->get_viewer_account();
		if ( null === $user ) {
			return;
		}

		$profile = $this->get_viewer_profile_fields();
		add_filter( 'send_password_change_email', '__return_false' );
		add_filter( 'send_email_change_email', '__return_false' );
		wp_update_user(
			[
				'ID'           => $user->ID,
				'user_pass'    => wp_generate_password( 64, true, true ),
				'user_email'   => 'noreply@' . wp_parse_url( home_url(), PHP_URL_HOST ),
				'display_name' => $user->user_login,
				'nickname'     => $user->user_login,
				'first_name'   => '',
				'last_name'    => '',
				'user_url'     => $profile['user_url'],
				'description'  => $profile['description'],
				'locale'       => '',
			]
		);
		remove_filter( 'send_password_change_email', '__return_false' );
		remove_filter( 'send_email_change_email', '__return_false' );

		$this->cleanup_viewer_sessions();
	}

	/**
	 * Delete all sessions for the burst_statistics_viewer user and give it a
	 * new random password.
	 *
	 * Runs daily via burst_daily cron to ensure viewer sessions never exceed 24 hours.
	 * The password reset covers sites where Burst does not run: on multisite
	 * the viewer is one network user and its session cookie also works there
	 * (e.g. the network profile at /wp-admin/user/profile.php), where
	 * Viewer_Lockdown is not loaded to stop it setting a password. Such a
	 * password then lasts a day at most. Share links sign in with
	 * wp_set_auth_cookie(), so they never need the password.
	 */
	public function cleanup_viewer_sessions(): void {
		$user = $this->get_viewer_account();
		if ( null === $user ) {
			return;
		}

		wp_set_password( wp_generate_password( 64, true, true ), $user->ID );
		$manager = \WP_Session_Tokens::get_instance( $user->ID );
		$manager->destroy_all();
	}
}
