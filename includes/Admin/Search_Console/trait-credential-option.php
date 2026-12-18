<?php
namespace Burst\Admin\Search_Console;

defined( 'ABSPATH' ) || die();

/**
 * Deletes a Search Console credential option and reports whether it is gone.
 */
trait Credential_Option {

	/**
	 * Delete a credential option.
	 *
	 * WordPress adds the option to `notoptions` before it checks the result of
	 * $wpdb->delete(), so a failed delete would read as deleted for the rest of
	 * the request. This undoes that cache entry so get_option() stays accurate.
	 *
	 * @param string $option Option name.
	 * @return bool True if the option was deleted or already absent; false on DB failure.
	 */
	private function delete_credential_option( string $option ): bool {
		if ( false === get_option( $option ) ) {
			return true;
		}

		$deleted = delete_option( $option );
		if ( ! $deleted ) {
			$notoptions = wp_cache_get( 'notoptions', 'options' );
			if ( is_array( $notoptions ) && isset( $notoptions[ $option ] ) ) {
				unset( $notoptions[ $option ] );
				wp_cache_set( 'notoptions', $notoptions, 'options' );
			}
			wp_cache_delete( $option, 'options' );
		}
		return $deleted;
	}
}
