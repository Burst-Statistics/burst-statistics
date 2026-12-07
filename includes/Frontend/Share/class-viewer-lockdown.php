<?php
namespace Burst\Frontend\Share;

defined( 'ABSPATH' ) || die( 'you do not have access to this page!' );

/**
 * Keeps the shared-statistics viewer account a session-only account.
 *
 * Share-link recipients are signed in as burst_statistics_viewer through
 * wp_set_auth_cookie() (see Share_UI::maybe_load_shared_dashboard()). That
 * session must never be convertible into a credential that outlives the share
 * token: WordPress core lets every logged-in user edit their own profile
 * (map_meta_cap 'edit_user' on self), so without these filters a token holder
 * could set a password or email on the account through POST /wp/v2/users/me and
 * keep logging in after the token is revoked. Statistics access itself always
 * requires a valid token, but the account must not stay logged in either. The
 * account can't post comments either, so it only ever shows statistics.
 *
 * Registered on every request (frontend, REST, wp-login.php, XML-RPC), because
 * every one of those paths can authenticate or edit a user.
 */
class Viewer_Lockdown {
	/**
	 * Login of the shared-statistics viewer account (see Share_Auth).
	 */
	public const VIEWER_LOGIN = 'burst_statistics_viewer';

	/**
	 * Register the lockdown filters.
	 */
	public function init(): void {
		add_filter( 'wp_is_application_passwords_available_for_user', [ $this, 'disable_app_passwords_for_viewer' ], 10, 2 );
		add_filter( 'map_meta_cap', [ $this, 'block_viewer_self_edit' ], 10, 4 );
		// Priority 30 runs after core's username/email password checks (20), so a
		// correct password for the viewer is still rejected.
		add_filter( 'authenticate', [ $this, 'block_viewer_password_login' ], 30 );
		add_filter( 'allow_password_reset', [ $this, 'block_viewer_password_reset' ], 10, 2 );
		add_filter( 'comments_open', [ $this, 'close_comments_for_viewer' ], 10, 1 );
	}

	/**
	 * Close comments for the viewer account.
	 *
	 * Core lets any logged-in user comment where comments are open, without a
	 * capability check, so a share-link recipient could post comments under the
	 * viewer account. The REST comments endpoint, wp-comments-post.php and
	 * XML-RPC wp.newComment all refuse a comment when comments_open() is false,
	 * and the comment form is hidden for the viewer as well.
	 *
	 * Mixed $open: another plugin's callback may return a non-bool.
	 *
	 * @param mixed $open Whether comments are open on the post.
	 * @return mixed False for the viewer, the unchanged value otherwise.
	 */
	public function close_comments_for_viewer( mixed $open ): mixed {
		// Cheapest check first: this filter runs for every post on the frontend.
		if ( ! $open || ! is_user_logged_in() ) {
			return $open;
		}

		if ( self::is_viewer( wp_get_current_user() ) ) {
			return false;
		}

		return $open;
	}

	/**
	 * Disable Application Passwords for the viewer account.
	 *
	 * Without this, a recipient could call POST /wp-json/wp/v2/users/me/application-passwords
	 * with the cookie + nonce from the shared dashboard page and create a credential
	 * that survives share-token revocation or expiry.
	 *
	 * Mixed params: an earlier callback from another plugin may return a non-bool
	 * (e.g. null from a void callback), and a strict type would fatal REST
	 * authentication and profile.php.
	 *
	 * @param mixed $available Whether Application Passwords are available for the user.
	 * @param mixed $user      The user being checked.
	 * @return mixed False for the viewer, the unchanged value otherwise.
	 */
	public function disable_app_passwords_for_viewer( mixed $available, mixed $user ): mixed {
		if ( $user instanceof \WP_User && self::is_viewer( $user ) ) {
			return false;
		}

		return $available;
	}

	/**
	 * Deny the viewer the core "users can edit themselves" rule.
	 *
	 * This closes POST /wp/v2/users/me, XML-RPC wp.editProfile and profile.php for
	 * the viewer (password, email and profile fields). Administrators editing the
	 * viewer account are unaffected, as the rule only applies to editing oneself.
	 *
	 * Untyped params: other plugins call current_user_can() with null or non-string
	 * caps (e.g. add_menu_page() with a null capability), and a strict signature
	 * would fatal every admin page for every user.
	 *
	 * @param mixed $caps    The primitive capabilities required.
	 * @param mixed $cap     The meta capability being checked.
	 * @param mixed $user_id The user the capability is checked for.
	 * @param mixed $args    Extra arguments; $args[0] is the user being edited.
	 * @return mixed ['do_not_allow'] for the viewer editing itself, $caps otherwise.
	 */
	public function block_viewer_self_edit( mixed $caps, mixed $cap, mixed $user_id = 0, mixed $args = [] ): mixed {
		// Cheapest checks first: this filter runs on every capability check.
		if ( 'edit_user' !== $cap ) {
			return $caps;
		}

		// Cast instead of bailing on a non-array, so a malformed call can't skip the block.
		$args = (array) $args;
		if ( ! isset( $args[0] ) || (int) $args[0] !== (int) $user_id ) {
			return $caps;
		}

		$user = get_userdata( (int) $user_id );
		if ( ! $user instanceof \WP_User || ! self::is_viewer( $user ) ) {
			return $caps;
		}

		return [ 'do_not_allow' ];
	}

	/**
	 * Reject username/password login for the viewer account.
	 *
	 * The account is only ever signed in through a share token, so a password
	 * login is never legitimate. This also neutralises a password that was set
	 * before the self-edit block existed.
	 *
	 * @param mixed $user The result of the earlier authenticate callbacks.
	 * @return mixed A WP_Error for the viewer, the unchanged value otherwise.
	 *
	 * Mixed $user: core passes WP_User|WP_Error|null, but other plugins' authenticate
	 * callbacks may return anything; a strict type would fatal the login request.
	 */
	public function block_viewer_password_login( mixed $user ): mixed {
		if ( ! $user instanceof \WP_User || ! self::is_viewer( $user ) ) {
			return $user;
		}

		return new \WP_Error(
			'burst_viewer_login_disabled',
			__( 'This account can only be used through a shared statistics link.', 'burst-statistics' )
		);
	}

	/**
	 * Disable the password reset flow for the viewer account.
	 *
	 * Mixed $allow: other plugins return a WP_Error here to block resets.
	 *
	 * @param mixed $allow   Whether a password reset is allowed (bool or WP_Error).
	 * @param mixed $user_id The user requesting the reset.
	 * @return mixed False for the viewer, the unchanged value otherwise.
	 */
	public function block_viewer_password_reset( mixed $allow, mixed $user_id ): mixed {
		$user = get_userdata( (int) $user_id );
		if ( $user instanceof \WP_User && self::is_viewer( $user ) ) {
			return false;
		}

		return $allow;
	}

	/**
	 * Whether a user is a shared-statistics viewer.
	 *
	 * Checks the login as well as the role: on multisite the viewer is one
	 * network user, but $user->roles only holds the roles on the current site.
	 * On a site where the viewer has no role (the main site, or the network
	 * profile at /wp-admin/user/), a role check alone let a share-link session
	 * set a password and keep logging in after the token expired.
	 * The login check also locks an account someone else registered under the
	 * viewer login; Share_Auth never signs share links in as that account.
	 *
	 * @param \WP_User $user The user to check.
	 * @return bool True for the viewer account or a user with the burst_viewer role.
	 */
	private static function is_viewer( \WP_User $user ): bool {
		return self::VIEWER_LOGIN === $user->user_login || in_array( 'burst_viewer', (array) $user->roles, true );
	}
}
