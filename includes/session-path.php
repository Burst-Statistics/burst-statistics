<?php
/**
 * Shared helpers for the PHP session that holds a cookieless visitor's fingerprint.
 *
 * Used by Tracking and by buffer-endpoint.php, which runs without WordPress,
 * so both store the same value in the same session storage.
 *
 * @package Burst
 */

if ( ! function_exists( 'burst_sanitize_fingerprint' ) ) {
	/**
	 * Sanitize a fingerprint to the f- prefixed form stored as a visitor uid.
	 *
	 * @param mixed $fingerprint Fingerprint as sent by the tracker.
	 * @return string The prefixed fingerprint, or '' when it is not valid.
	 *
	 * mixed: request data, where a visitor can send an array.
	 */
	function burst_sanitize_fingerprint( mixed $fingerprint ): string {
		if ( ! is_string( $fingerprint ) && ! is_int( $fingerprint ) ) {
			return '';
		}

		$fingerprint = (string) $fingerprint;
		if ( '' === $fingerprint || ! preg_match( '/^[a-z0-9-]+$/', $fingerprint ) ) {
			return '';
		}

		$formatted = str_starts_with( $fingerprint, 'f-' ) ? $fingerprint : 'f-' . $fingerprint;
		if ( strlen( $formatted ) > 64 ) {
			return '';
		}

		return $formatted;
	}
}

if ( ! function_exists( 'burst_session_save_path_is_usable' ) ) {
	/**
	 * Check whether PHP can store sessions with the configured save handler and path.
	 *
	 * Non-file handlers (redis, memcached, database, custom) and URL-style save
	 * paths such as "redis://" or "tcp://host:port" don't use a directory, so
	 * they are left untouched. An empty save path uses PHP's temporary
	 * directory, as PHP itself and Easy Digital Downloads do.
	 *
	 * @param string $save_handler Save handler session_start() will use; '' for the current setting.
	 * @return bool True if the configured session storage can be used as is.
	 */
	function burst_session_save_path_is_usable( string $save_handler = '' ): bool {
		$save_handler = '' !== $save_handler ? $save_handler : (string) ini_get( 'session.save_handler' );
		$save_path    = session_save_path() ?: sys_get_temp_dir();
		if ( 'files' !== $save_handler || preg_match( '~^[a-z][a-z0-9+.-]*://~i', $save_path ) ) {
			return true;
		}

		// The files handler accepts "N;/path" and "N;MODE;/path"; the directory is the last part.
		$parts     = explode( ';', $save_path );
		$directory = end( $parts );

		// Silenced: outside open_basedir these return false, which correctly selects the fallback.
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
		return @is_dir( $directory ) && @is_writable( $directory );
	}
}

if ( ! function_exists( 'burst_use_session_fallback_path' ) ) {
	/**
	 * Store file sessions in the fallback directory, created if missing.
	 *
	 * The directory sits in the public uploads folder, so it gets an index.php
	 * and a deny-all .htaccess: session files must never be listed or served.
	 *
	 * @param string $fallback_path Absolute directory path, e.g. uploads/burst-sessions.
	 */
	function burst_use_session_fallback_path( string $fallback_path ): void {
		if ( ! is_dir( $fallback_path ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
			@mkdir( $fallback_path, 0755, true );
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
		if ( ! @is_dir( $fallback_path ) || ! @is_writable( $fallback_path ) ) {
			return;
		}

		$fallback_path = rtrim( $fallback_path, '/' ) . '/';
		$guards        = [
			'index.php' => "<?php\n// Silence is golden.\n",
			'.htaccess' => "Deny from all\n",
		];
		foreach ( $guards as $file => $content ) {
			if ( ! file_exists( $fallback_path . $file ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged
				@file_put_contents( $fallback_path . $file, $content );
			}
		}

		session_save_path( $fallback_path );
	}
}
