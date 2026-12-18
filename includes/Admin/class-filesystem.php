<?php
namespace Burst\Admin;

defined( 'ABSPATH' ) || die( 'you do not have access to this page!' );

/**
 * Connects the WordPress filesystem API.
 */
final class Filesystem {

	/**
	 * Connect the WordPress filesystem and return it, or null when it cannot connect.
	 *
	 * WP_Filesystem() returns false when it cannot connect, e.g. FS_METHOD ftpext
	 * without credentials, and still leaves an unconnected object in
	 * $wp_filesystem whose first call is a fatal error. Callers use the returned
	 * object only, never the global after a failed connect.
	 *
	 * Side effect: sets the global $wp_filesystem, like WP_Filesystem().
	 *
	 * @return \WP_Filesystem_Base|null The connected filesystem, or null on failure.
	 */
	public static function connect(): ?\WP_Filesystem_Base {
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! WP_Filesystem() || ! $wp_filesystem instanceof \WP_Filesystem_Base ) {
			return null;
		}

		return $wp_filesystem;
	}

	/**
	 * The message callers show when connect() returns null.
	 */
	public static function unavailable_message(): string {
		return __( 'WordPress cannot write files on this server without FTP credentials.', 'burst-statistics' );
	}
}
