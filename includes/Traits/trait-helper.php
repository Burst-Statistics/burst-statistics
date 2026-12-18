<?php
namespace Burst\Traits;

use function burst_get_option;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Trait admin helper
 *
 * @since   3.0
 */
trait Helper {


	/**
	 * Check if this is Pro
	 */
	protected function is_pro(): bool {
		return defined( 'BURST_PRO' );
	}

	/**
	 * Check if essentials mode is enabled.
	 *
	 * @return bool True if essentials mode is enabled, false otherwise.
	 */
	public function is_essentials_mode(): bool {
		return $this->get_option_bool( 'essentials_mode', false );
	}

	/**
	 * List of non-essential features that are disabled when essentials mode is enabled.
	 *
	 * Not filterable on purpose: each slug matches a module that gulpfile.js
	 * leaves out of the prebuilt essentials scripts (goals.js, scroll.js,
	 * page-weight.js), and a filter could not change those scripts. Keep the
	 * two in sync when adding a feature.
	 *
	 * @return array<int, string> List of non-essential feature slugs.
	 */
	public static function get_non_essential_features(): array {
		return [
			'goals',
			'scroll_depth',
			'co2',
		];
	}

	/**
	 * Basename of the prebuilt tracking script for the current settings.
	 *
	 * Shared by the enqueued script and the combined uploads file, so both pick
	 * the same essentials or full, cookie or cookieless build.
	 *
	 * @return string The file name in assets/js/build.
	 */
	public function get_tracking_script_basename(): string {
		$prefix = $this->is_essentials_mode() ? 'burst-essentials' : 'burst';
		$suffix = 'fingerprint' === $this->get_option( 'privacy_level', 'cookie' ) ? '-cookieless' : '';

		return $prefix . $suffix . '.min.js';
	}

	/**
	 * Check by slug if a feature is in the non-essentials list.
	 *
	 * @param string $slug Feature slug to check.
	 * @return bool True if the feature is non-essential, false otherwise.
	 */
	public static function is_non_essential( string $slug ): bool {
		return in_array( $slug, self::get_non_essential_features(), true );
	}

	/**
	 * Check whether a feature is enabled under the current essentials mode configuration.
	 *
	 * When essentials mode is active, all features in the non-essentials list are disabled.
	 * When essentials mode is off, all features are enabled (subject to their own settings).
	 *
	 * @param string $slug Feature slug to check.
	 * @return bool True if enabled, false if disabled by essentials mode.
	 */
	public function is_feature_enabled( string $slug ): bool {
		if ( $this->is_essentials_mode() && self::is_non_essential( $slug ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Check whether a post exists that visitors cannot view.
	 *
	 * Core decides which statuses are viewable. A status another plugin
	 * registers is unknown on a Burst REST request, where the optimizer skips
	 * other plugins, and counts as not viewable there.
	 *
	 * A trashed post counts by the status it had before: the path of a post
	 * that was published is already public, and a new page can take it over
	 * while the old one sits in the trash.
	 *
	 * @param int $post_id Post ID, 0 for a goal that is not bound to a post.
	 * @return bool False for a publicly viewable post and for a post that does not exist.
	 */
	protected function is_non_public_post( int $post_id ): bool {
		// get_post_status( 0 ) would read the global post instead.
		if ( $post_id <= 0 ) {
			return false;
		}

		// An attachment's 'inherit' resolves to the status of its parent here.
		$status = get_post_status( $post_id );
		if ( false === $status ) {
			return false;
		}

		if ( 'trash' === $status ) {
			$status = (string) get_post_meta( $post_id, '_wp_trash_meta_status', true );
		}

		return ! is_post_status_viewable( $status );
	}

	/**
	 * Schedule a single combined js file rebuild for the current site, unless one is pending.
	 *
	 * The rebuild runs from cron, so it also works for a user who cannot manage
	 * Burst, for whom Admin::create_js_file() returns early.
	 */
	protected function schedule_js_file_refresh(): void {
		if ( ! wp_next_scheduled( 'burst_create_js_file' ) ) {
			wp_schedule_single_event( time() + 10, 'burst_create_js_file' );
		}
	}

	/**
	 * Check whether a dashboard data endpoint may return data under essentials mode.
	 *
	 * The endpoint-to-feature map lives here, next to the non-essentials list, so
	 * essentials mode is managed in one place. Page weight has two entries:
	 * `page-weight` is the datatable id, `page_weight` the block's own data type.
	 *
	 * @param string $type Data type or datatable id, without the `datatable-` prefix.
	 * @return bool False when the endpoint reports on a feature essentials mode turned off.
	 */
	public function is_data_type_enabled( string $type ): bool {
		$feature_map = [
			'page-weight'      => 'co2',
			'page_weight'      => 'co2',
			'scroll-analytics' => 'scroll_depth',
			'goals'            => 'goals',
			'live-goals'       => 'goals',
			'goals_overview'   => 'goals',
		];

		if ( ! isset( $feature_map[ $type ] ) ) {
			return true;
		}

		return $this->is_feature_enabled( $feature_map[ $type ] );
	}

	// phpcs:disable
	/**
	 * Get an option from the burst settings
	 */
	protected function get_option( string $option, $default = null ) {
        if ( !function_exists( 'burst_get_option' ) ) {
            require_once BURST_PATH . 'includes/functions.php';
        }
		return burst_get_option( $option, $default );
	}
	// phpcs:enable

	/**
	 * Get the frontend JS filename, with optional name obfuscation.
	 *
	 * @param bool|null $obfuscate Whether to use the obfuscated (ghost mode) filename. Pass the
	 *                             caller's already resolved decision to keep filename and
	 *                             directory in sync; null resolves it from the option.
	 */
	protected function get_frontend_js_filename( ?bool $obfuscate = null ): string {
		if ( $obfuscate === null ) {
			$obfuscate = apply_filters( 'burst_obfuscate_filename', $this->get_option_bool( 'ghost_mode' ) );
		}
		$filename = 'burst';
		if ( $obfuscate ) {
			$filename = substr( hash( 'sha256', 'burst-' . get_site_url() ), 0, 8 );
		}
		return $filename . '.min.js';
	}

	/**
	 * Tracking-path scripts that ghost mode copies into its obfuscated uploads
	 * directory, keyed by bundled path (relative to the plugin root) with the
	 * copy's file name as value. The combined tracking script itself is written
	 * separately, see Admin::create_js_file().
	 *
	 * @return array<string, string>
	 */
	protected function get_ghost_mode_scripts(): array {
		return [
			'assets/js/build/burst-events.min.js' => 'events.min.js',
			'assets/js/build/burst-events-early-bootstrap.min.js' => 'events-early-bootstrap.min.js',
		];
	}

	/**
	 * Build the inline script that merges tracking options into window.burst.
	 *
	 * @param array $options Tracking options to expose to the frontend script.
	 */
	protected function get_burst_bootstrap_script( array $options ): string {
		return 'window.burst = window.burst || {}; Object.assign( window.burst, ' . wp_json_encode( $options ) . ' );';
	}

	/**
	 * Get an option from the burst settings and cast it to a boolean
	 */
	protected function get_option_bool( string $option, ?bool $default_value = null ): bool {
		$val = $this->get_option( $option, $default_value );
		if ( function_exists( 'rest_sanitize_boolean' ) ) {
			return rest_sanitize_boolean( $val );
		}

		return filter_var( $val, FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Get an option from the burst settings and cast it to an int
	 */
	protected function get_option_int( string $option ): int {
		return (int) $this->get_option( $option );
	}

	/**
	 * Get the path of an upload dir, without creating it.
	 *
	 * For reads and deletes that should not leave an empty directory behind.
	 * upload_dir() builds on it, so both always point at the same place.
	 *
	 * @param string $path Sub path below the uploads dir.
	 * @param bool   $root Use the uploads root instead of uploads/burst/.
	 * @return string The directory path, with a trailing slash.
	 */
	protected function upload_path( string $path = '', bool $root = false ): string {
		$basedir = apply_filters( 'burst_upload_dir', wp_upload_dir()['basedir'] );

		return trailingslashit( trailingslashit( $basedir ) . ( $root ? '' : 'burst/' ) . $path );
	}

	/**
	 * Get the upload dir, creating it when it does not exist yet.
	 *
	 * Every directory level is created here, one at a time, and hardened against
	 * direct HTTP access: uploads/burst/ and each directory between it and the
	 * target get an index.php, so a server that lists directories cannot reveal
	 * the random token of a directory below it (such as buffer/<token>). Only the
	 * target itself also gets a "Deny from all" .htaccess, because a Deny on a
	 * parent would block a public directory below it. A public target ($is_public)
	 * gets neither: the generated tracking scripts must stay reachable by the
	 * browser, so a Deny there would break tracking on Apache.
	 *
	 * A directory that cannot be created or written to (e.g. a root-owned
	 * uploads/burst/ created by WP-CLI) is at most logged, never a PHP warning;
	 * callers check is_dir() on the returned path.
	 *
	 * Side effect: creates directories and writes index.php and .htaccess files.
	 *
	 * @param string $path      Sub path below the uploads dir.
	 * @param bool   $root      Use the uploads root instead of uploads/burst/.
	 * @param bool   $is_public Skip the hardening files for a directory that is served to visitors.
	 * @return string The directory path, with a trailing slash.
	 */
	protected function upload_dir( string $path = '', bool $root = false, bool $is_public = false ): string {
		$upload_dir = $this->upload_path( $path, $root );

		// With $root the levels above the target belong to WordPress, not to Burst,
		// and the uploads root itself is never hardened.
		$trimmed_path = trim( $path, '/' );
		$levels       = [ '' ];
		$segments     = explode( '/', $trimmed_path );
		if ( $root ) {
			$levels   = '' === $trimmed_path ? [] : [ $trimmed_path ];
			$segments = [];
		}
		$relative = '';
		foreach ( $segments as $segment ) {
			if ( '' === $segment ) {
				continue;
			}
			$relative .= $segment . '/';
			$levels[]  = $relative;
		}

		$last = count( $levels ) - 1;
		foreach ( $levels as $index => $level ) {
			$dir = $this->upload_path( $level, $root );
			if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
				self::log_upload_dir_failure( 'Could not create upload directory ' . $dir );
				break;
			}

			$is_target = $index === $last;
			if ( $is_target && $is_public ) {
				continue;
			}
			$this->write_protection_file( $dir . 'index.php', "<?php\n// Silence is golden.\n" );
			// uploads/burst/ itself holds the public js/ directory, so it is never denied.
			if ( $is_target && '' !== $level ) {
				$this->write_protection_file( $dir . '.htaccess', "Deny from all\n" );
			}
		}

		return $upload_dir;
	}

	/**
	 * Write a file that protects an upload directory, unless it already exists.
	 *
	 * A directory that is not writable must not break the request, so a failed
	 * write is logged instead of raising a PHP warning.
	 *
	 * Side effect: creates the file.
	 *
	 * @param string $file     Absolute path of the file.
	 * @param string $contents Contents of the file.
	 */
	private function write_protection_file( string $file, string $contents ): void {
		if ( file_exists( $file ) ) {
			return;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === @file_put_contents( $file, $contents ) ) {
			self::log_upload_dir_failure( 'Could not write ' . $file );
		}
	}

	/**
	 * Log that an upload directory could not be created or hardened.
	 *
	 * The upload_dir() function also runs on page views and tracking hits, where
	 * an unwritable directory would add log lines on every request. So only
	 * admin, cron, WP-CLI and logged-in Burst REST requests log, at most once
	 * per request. The flag is a constant, not a static variable: every class
	 * that uses this trait gets its own copy of a static.
	 *
	 * Side effect: writes to the PHP error log (only with WP_DEBUG) and defines
	 * BURST_UPLOAD_DIR_FAILURE_LOGGED.
	 *
	 * @param string $message The message to log.
	 */
	private static function log_upload_dir_failure( string $message ): void {
		if ( defined( 'BURST_UPLOAD_DIR_FAILURE_LOGGED' ) ) {
			return;
		}
		$is_admin_rest = function_exists( 'burst_is_logged_in_rest' ) && burst_is_logged_in_rest();
		if ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) && ! $is_admin_rest ) {
			return;
		}

		define( 'BURST_UPLOAD_DIR_FAILURE_LOGGED', true );
		self::error_log( $message );
	}

	/**
	 * Get an upload directory identified by an option containing a 32-character random token.
	 *
	 * Narrows the race condition when minting the token via add_option semantics,
	 * creating and hardening the directory with index.php and .htaccess.
	 *
	 * @param string $option The wp_options key storing the directory token.
	 * @param string $prefix Optional sub-path inside uploads/burst/ before the random token (e.g. 'exports').
	 * @return string Absolute directory path with trailing slash.
	 */
	public function random_upload_dir( string $option, string $prefix = '' ): string {
		$folder = (string) get_option( $option, '' );
		if ( '' === $folder ) {
			$folder = $this->random_token();
			if ( ! add_option( $option, $folder, '', false ) ) {
				$folder = (string) get_option( $option, '' );
			}
		} elseif ( 1 !== preg_match( '/^[a-f0-9]{32}$/', $folder ) ) {
			$folder = $this->random_token();
			update_option( $option, $folder, false );
		}

		$relative_path = '' !== $prefix ? trailingslashit( $prefix ) . $folder : $folder;
		return $this->upload_dir( $relative_path );
	}

	/**
	 * Recursively delete a directory and all of its contents including dotfiles and subdirectories.
	 *
	 * Symlinks inside it are removed as links, never followed, so a link cannot reach outside the directory.
	 *
	 * @param string $dir Absolute directory path.
	 */
	public function delete_directory( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$entries = @scandir( $dir );
		if ( ! is_array( $entries ) ) {
			return;
		}

		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}
			$path = $dir . DIRECTORY_SEPARATOR . $entry;
			if ( is_dir( $path ) && ! is_link( $path ) ) {
				$this->delete_directory( $path );
			} else {
				wp_delete_file( $path );
			}
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged
		@rmdir( $dir );
	}

	/**
	 * Generate a 32-character cryptographically secure random hex token.
	 *
	 * Suitable for sandboxed upload IDs, export directory hashes, and
	 * any other context that requires an unguessable identifier.
	 *
	 * @return string 32-character lowercase hexadecimal string.
	 */
	protected function random_token(): string {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Check if open_basedir restriction is enabled
	 */
	protected function has_open_basedir_restriction( string $path ): bool {
		// Default error handler is required.
		// phpcs:ignore
		set_error_handler( null );
		// Clean last error info.

		error_clear_last();
		// Testing...
		// phpcs:disable
		// @phpstan-ignore-next-line.
		@file_exists( $path );
		// phpcs:enable
		// Restore previous error handler.
		restore_error_handler();
		// Return `true` if error has occurred.
		$error = error_get_last();

		if ( is_array( $error ) ) {
			return str_contains( $error['message'], 'open_basedir restriction in effect' );
		}
		return false;
	}

	/**
	 * Get the upload url
	 */
	protected function upload_url( string $path = '', bool $root = false ): string {
		$uploads    = wp_upload_dir();
		$upload_url = $uploads['baseurl'];
		$upload_url = trailingslashit( apply_filters( 'burst_upload_url', $upload_url ) );

		$scheme     = ( str_starts_with( site_url(), 'https://' ) ) ? 'https' : 'http';
		$upload_url = set_url_scheme( $upload_url, $scheme );

		$dir = $root ? '' : 'burst/';
		return trailingslashit( $upload_url . $dir . $path );
	}

	/**
	 * Get beacon path
	 */
	protected static function get_beacon_url(): string {
		$endpoint_file = ( ! is_multisite() && \Burst\Frontend\Tracking\High_Traffic_Buffer::is_buffer_enabled() ) ? 'buffer-endpoint.php' : 'endpoint.php';

		if ( is_multisite() && (bool) get_site_option( 'burst_track_network_wide' ) && self::is_networkwide_active() ) {
			if ( is_main_site() ) {
				return BURST_URL . $endpoint_file;
			} else {
				// replace the subsite url with the main site url in BURST_URL.
				// get main site_url.
				$main_site_url = get_site_url( get_main_site_id() );
				// During cron, site_url() may return http:// while BURST_URL is already forced to https://.
				// Normalize site_url() to the same scheme as BURST_URL before replacing, so the replace always matches.
				$burst_scheme     = wp_parse_url( BURST_URL, PHP_URL_SCHEME );
				$current_site_url = set_url_scheme( site_url(), $burst_scheme );
				return str_replace( $current_site_url, $main_site_url, BURST_URL ) . $endpoint_file;
			}
		}
		return BURST_URL . $endpoint_file;
	}

	/**
	 * Check if Burst is networkwide active
	 */
	protected static function is_networkwide_active(): bool {
		if ( ! is_multisite() ) {
			return false;
		}
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . '/wp-admin/includes/plugin.php';
		}

		if ( is_plugin_active_for_network( BURST_PLUGIN ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Check if we are currently in preview mode from one of the known page builders
	 */
	protected function is_pagebuilder_preview(): bool {
		$preview = false;
		global $wp_customize;
		// these are all only exists checks, no data is processed.
		// phpcs:disable
		if ( isset( $wp_customize ) || isset( $_GET['fb-edit'] )
			|| isset( $_GET['et_pb_preview'] )
			|| isset( $_GET['et_fb'] )
			|| isset( $_GET['elementor-preview'] )
			|| isset( $_GET['vc_action'] )
			|| isset( $_GET['vcv-action'] )
			|| isset( $_GET['fl_builder'] )
			|| isset( $_GET['tve'] )
			|| isset( $_GET['ct_builder'] )
		) {
			$preview = true;
		}
		// phpcs:enable

		return apply_filters( 'burst_is_preview', $preview );
	}

	/**
	 * Check if we are in preview mode for Burst
	 */
	protected function is_plugin_preview(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checking if parameter exists, not processing data.
		return isset( $_GET['burst_preview'] );
	}

	/**
	 * Check if we are running in a test environment
	 */
	protected static function is_test(): bool {
		// Only Burst's own flag: a generic CI variable can survive into production
		// images, and test mode switches off GeoIP downloads and telemetry.
		return ( defined( 'BURST_CI_ACTIVE' ) && BURST_CI_ACTIVE )
			|| getenv( 'BURST_CI_ACTIVE' ) !== false;
	}

	// phpcs:disable
	/**
	 * Log a message only when in test mode
	 *
	 * @param $message
	 * @return void
	 */
	protected static function error_log_test( $message ): void {
		if ( self::is_test() ) {
			self::error_log( $message );
		}
	}
	// phpcs:enable

	/**
	 * Check if the database upgrade has been completed.
	 */
	protected static function database_upgrade_completed(): bool {
		return get_option( 'burst-current-version' ) === BURST_VERSION;
	}
	// phpcs:disable
	/**
	 * Log error to error_log
	 */
	protected static function error_log( $message, bool $print_stack_trace = false ): void {
		// @phpstan-ignore-next-line.
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}

		$logging_enabled = (bool) apply_filters( 'burst_enable_logging', true );
		if ( $logging_enabled ) {
			if ( defined( 'BURST_VERSION' ) ) {
				$version_nr = BURST_VERSION;
			} else {
				$version_nr = 'Endpoint request';
			}

			$burst_pro    = defined( 'BURST_PRO' );
			$before_text  = $burst_pro ? 'Burst Pro' : 'Burst Statistics';
			$before_text .= ' ' . $version_nr . ': ';
			if ( is_array( $message ) || is_object( $message ) ) {
				error_log( $before_text . print_r( $message, true ) );
			} else {
				error_log( $before_text . $message );
			}

			if ( $print_stack_trace ) {
				ob_start();
				debug_print_backtrace();
				$backtrace = ob_get_clean();
				error_log( $backtrace );
			}
		}
	}

	/**
	 * Format number to a short version (e.g., 1.2M, 3.4B)
	 *
	 * @param int $n The number to format.
	 * @return string The formatted number.
	 */
	protected function format_number_short( int $n ): string {
		if ( $n >= 1_000_000_000 ) {
			return round( $n / 1_000_000_000, 1 ) . 'B';
		}
		if ( $n >= 1_000_000 ) {
			return round( $n / 1_000_000, 1 ) . 'M';
		}
		if ( $n >= 1_000 ) {
			return round( $n / 1_000, 1 ) . 'k';
		}
		return (string) $n;
	}

	/**
	 * Get the checkout page ID, with caching
	 *
	 * @return int The checkout page ID.
	 */
	protected function burst_checkout_page_id(): int {
		$cache_key = 'burst_checkout_page_id';
		$page_id   = get_transient( $cache_key );

		if ( false === $page_id ) {
			// Default to -1, allow plugins to filter this
			$page_id = apply_filters( 'burst_checkout_page_id', -1 );

			// Cache for 24 hours
			set_transient( $cache_key, $page_id, DAY_IN_SECONDS );
		}

		return (int) $page_id;
	}

	/**
	 * Get every page ID that counts as a checkout page, with caching.
	 *
	 * The primary checkout page comes from burst_checkout_page_id(); funnel
	 * builders (CartFlows) add their checkout steps through the
	 * burst_checkout_page_ids filter. Only positive IDs are kept.
	 *
	 * @return int[] The checkout page IDs, empty when no checkout page is known.
	 */
	protected function burst_checkout_page_ids(): array {
		$cache_key = 'burst_checkout_page_ids';
		$page_ids  = get_transient( $cache_key );

		if ( ! is_array( $page_ids ) ) {
			$primary  = $this->burst_checkout_page_id();
			$page_ids = $primary > 0 ? [ $primary ] : [];
			$page_ids = apply_filters( 'burst_checkout_page_ids', $page_ids );
			$page_ids = is_array( $page_ids ) ? array_map( 'intval', $page_ids ) : [];
			$page_ids = array_values(
				array_unique(
					array_filter(
						$page_ids,
						static function ( int $page_id ): bool {
							return $page_id > 0;
						}
					)
				)
			);

			// Cache for 24 hours, like the single-page transient.
			set_transient( $cache_key, $page_ids, DAY_IN_SECONDS );
		}

		return $page_ids;
	}

	/**
	 * Get the products page ID, with caching
	 *
	 * @return int The checkout page ID.
	 */
	protected function burst_products_page_id(): int {
		$cache_key = 'burst_products_page_id';
		$page_id   = get_transient( $cache_key );

		if ( false === $page_id ) {
			// Default to -1, allow plugins to filter this
			$page_id = apply_filters( 'burst_products_page_id', -1 );

			// Cache for 24 hours
			set_transient( $cache_key, $page_id, DAY_IN_SECONDS );
		}

		return (int) $page_id;
	}

	/**
	 * Get the WP Consent API category that tracking depends on.
	 *
	 * Statistics by default. Whether a cookieless setup may count on
	 * statistics-anonymous instead is a legal call for the site owner, so it is
	 * a filter and not a setting. A value that is not a WP Consent API category
	 * falls back to statistics, so a typo in a snippet cannot stop tracking for
	 * every visitor.
	 *
	 * @return string The consent category.
	 */
	public function get_consent_category(): string {
		/**
		 * Filters the WP Consent API category Burst asks consent for.
		 *
		 * @param string $category      The category, statistics by default.
		 * @param string $privacy_level The privacy level setting: cookie, fingerprint or private_mode.
		 */
		$category = apply_filters( 'burst_consent_category', 'statistics', $this->get_option( 'privacy_level', 'cookie' ) );

		return is_string( $category ) && in_array( $category, $this->get_consent_api_categories(), true ) ? $category : 'statistics';
	}

	/**
	 * Get the categories the WP Consent API knows.
	 *
	 * The plugin's own list when it is loaded, so a category a site adds through
	 * its wp_consent_categories filter is accepted. Not its
	 * wp_validate_consent_category(): that one falls back to functional, which
	 * would turn a typo into consent on the server.
	 *
	 * @return string[] The consent categories.
	 */
	private function get_consent_api_categories(): array {
		if ( class_exists( 'WP_Consent_API' ) && isset( \WP_Consent_API::$config ) && is_callable( [ \WP_Consent_API::$config, 'consent_categories' ] ) ) {
			return (array) \WP_Consent_API::$config->consent_categories();
		}

		return [ 'functional', 'preferences', 'statistics', 'statistics-anonymous', 'marketing' ];
	}

	/**
	 * Get the burst uid from cookie or session, or in private mode from the
	 * request itself.
	 *
	 * @return string The burst uid.
	 */
	public function get_burst_uid(): string {
		$consent_api_decides = function_exists( 'wp_get_consent_type' ) && (bool) wp_get_consent_type();
		if ( $consent_api_decides && function_exists( 'wp_has_consent' ) && ! wp_has_consent( $this->get_consent_category() ) ) {
			return '';
		}

		if ( ! $consent_api_decides && isset( $_COOKIE['burst_consent'] ) && 'no' === sanitize_text_field( wp_unslash( $_COOKIE['burst_consent'] ) ) ) {
			return '';
		}

		// Private mode sets no cookie and no session, so the uid is derived
		// from the request the way the tracker derives it.
		if ( 'private_mode' === $this->get_option( 'privacy_level', 'cookie' ) ) {
			return \Burst\burst_loader()->frontend->tracking->get_tracked_private_uid();
		}

		$burst_uid = isset( $_COOKIE['burst_uid'] ) ? \Burst\burst_loader()->frontend->tracking->sanitize_uid( $_COOKIE['burst_uid'] ) : false;
		if ( ! $burst_uid ) {
			// try fingerprint from session.
			$burst_uid = \Burst\burst_loader()->frontend->tracking->get_fingerprint_from_session();
		}

		return $burst_uid ?: '';
	}

	/**
	 * Get base currency.
	 *
	 * @return string The base currency.
	 */
	protected function get_base_currency(): string {
		$cache_key     = 'burst_base_currency';
		$base_currency = get_transient( $cache_key );

		if ( false === $base_currency ) {
			$base_currency = apply_filters( 'burst_base_currency', 'USD' );

			// Cache for 24 hours
			set_transient( $cache_key, $base_currency, DAY_IN_SECONDS );
		}

		return (string) $base_currency;
	}


	/**
	 * Get ecommerce cutoff time.
	 *
	 * @return int The ecommerce cutoff time in seconds.
	 */
	protected function get_ecommerce_activation_time(): int {
		$cutoff_time = (int) get_option( 'burst_ecommerce_activated_time' );

		if ( empty( $cutoff_time ) ) {
			return (int) get_option( 'burst_activation_time_pro' );
		}

		return $cutoff_time;
	}

	/**
	 * Calculate percentage change between two values
	 *
	 * @param float $previous The previous value.
	 * @param float $current  The current value.
	 * @return float|null The percentage change, or null if previous value is zero.
	 */
	protected static function calculate_percentage_change( float $previous, float $current ): ?float {
		if ( $previous === 0.0 ) {
			return null;
		}
		return round( ( ( $current - $previous ) / $previous ) * 100, 2 );
	}
    // phpcs:enable


	/**
	 * Get the offset in seconds from the selected timezone in WP.
	 *
	 * @throws \Exception //exception.
	 */
	protected static function get_wp_timezone_offset(): int {
		$timezone = wp_timezone();
		$datetime = new \DateTime( 'now', $timezone );
		return $timezone->getOffset( $datetime );
	}

	/**
	 * Convert date string to unix timestamp (UTC) by correcting it with WordPress timezone offset
	 *
	 * @param string $time_string date string in format Y-m-d H:i:s.
	 * @throws \Exception //exception.
	 */
	protected static function convert_date_to_unix(
		string $time_string
	): int {
		$time = \DateTime::createFromFormat( 'Y-m-d H:i:s', $time_string, wp_timezone() );

		return $time ? $time->getTimestamp() : strtotime( $time_string );
	}

	/**
	 * Convert unix timestamp to date string by gmt offset.
	 */
	protected static function convert_unix_to_date( int $unix_timestamp ): string {
		$adjusted_timestamp = $unix_timestamp + self::get_wp_timezone_offset();

		// Convert the adjusted timestamp to a DateTime object.
		$time = new \DateTime();
		$time->setTimestamp( $adjusted_timestamp );

		// Format the DateTime object to 'Y-m-d' format.
		return $time->format( 'Y-m-d' );
	}

	/**
	 * Ensure input is an array if applicable
	 *
	 * @param mixed $input The input value.
	 * @return mixed The input as an array if applicable, otherwise the original input.
	 *
	 * Mixed in/out: accepts any option/request value (array|string|int|bool|null) and returns it either coerced to an array or unchanged, so the type passes through.
	 */
	public function ensure_array_if_applicable( mixed $input ): mixed {
		if ( is_array( $input ) ) {
			return $input;
		}

		if ( is_string( $input ) ) {
			// Try JSON decode first - if it's valid JSON array, transform it.
			$decoded = json_decode( $input, true );
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
			// Only transform to comma-separated if it contains commas (indicating multiple values).
			if ( strpos( $input, ',' ) !== false ) {
				return array_map( 'trim', explode( ',', $input ) );
			}

			// Single string value - return as-is.
			return $input;
		}

		// Return other types (int, etc.) as-is.
		return $input;
	}

	/**
	 * The post statuses whose posts anyone can view, plus 'inherit': an
	 * attachment takes its status from its parent. Core decides the list, so
	 * a status registered as public by a plugin counts when that plugin is
	 * loaded; on a Burst REST request the optimizer skips other plugins and
	 * such a status is not in the list.
	 *
	 * @return string[] Post status names.
	 */
	protected function get_publicly_viewable_post_statuses(): array {
		return array_merge( array_values( array_filter( get_post_stati(), 'is_post_status_viewable' ) ), [ 'inherit' ] );
	}
}
