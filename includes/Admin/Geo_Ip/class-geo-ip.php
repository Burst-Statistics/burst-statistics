<?php
namespace Burst\Admin\Geo_Ip;

use Burst\Admin\Filesystem;
use Burst\Traits\Admin_Helper;
use Burst\Traits\Helper;

defined( 'ABSPATH' ) || die();

/**
 * Core Geo_Ip.
 *
 * Downloads and maintains the MaxMind GeoLite2 Country database. Shared with the
 * free plugin so country tracking works without Pro. The country database is
 * refreshed once per month and that cadence is deliberately not filterable. Pro
 * extends this class (Geo_Ip_Pro) to use the City database at a higher frequency.
 *
 * http://geolite.maxmind.com/download/geoip/database/GeoLite2-Country.tar.gz
 */
class Geo_Ip {
	use Helper;
	use Admin_Helper;

	protected string $download_url = 'https://downloads.burst-statistics.com/maxmind/';
	protected string $db_name      = 'GeoLite2-Country.tar.gz';
	protected string $db_url;

	/**
	 * Id of the dashboard task that reports a failed import.
	 */
	private const IMPORT_ERROR_TASK_ID = 'burst_geo_ip_import_error';

	/**
	 * Hook into WordPress.
	 */
	public function init(): void {
		$this->db_url = $this->download_url . $this->db_name;
		add_action( 'admin_init', [ $this, 'initialize' ] );
		add_filter( 'burst_daily_jobs', [ $this, 'register_daily_jobs' ] );
		add_filter( 'burst_tasks', [ $this, 'add_burst_geo_ip_import_error' ], 10, 1 );
		add_action( 'burst_retry_task', [ $this, 'retry_download' ], 10, 1 );
	}

	/**
	 * Register Geo IP daily jobs.
	 *
	 * @param array<string, array{callback: callable, weight?: string, order?: int}> $jobs Registered daily jobs.
	 * @return array<string, array{callback: callable, weight?: string, order?: int}>
	 */
	public function register_daily_jobs( array $jobs ): array {
		$jobs['geo_ip_check'] = [
			'callback' => [ $this, 'cron_check_geo_ip_db' ],
			'weight'   => 'light',
			'order'    => 110,
		];
		return $jobs;
	}

	/**
	 * How often the database is refreshed, in seconds. Country = monthly.
	 *
	 * Intentionally a method, not a filter: the free refresh cadence cannot be
	 * altered through hooks. Pro overrides this for the City database.
	 */
	protected function refresh_interval(): int {
		return MONTH_IN_SECONDS;
	}

	/**
	 * Whether the on-disk database must be re-downloaded because it does not match
	 * the expected variant. Country (core) never needs to swap; Pro overrides this
	 * to force a City download when only the Country database is present.
	 *
	 * @param string $file_name The current database file path.
	 */
	protected function should_force_redownload( string $file_name ): bool {
		unset( $file_name );
		return false;
	}

	/**
	 * Whether database downloads are switched off for this site.
	 */
	private function is_update_disabled(): bool {
		return defined( 'BURST_DO_NOT_UPDATE_GEO_IP' ) && BURST_DO_NOT_UPDATE_GEO_IP;
	}

	/**
	 * Check if the geo ip database should be updated.
	 *
	 * @hooked burst_daily
	 */
	public function cron_check_geo_ip_db(): void {
		if ( ! apply_filters( 'burst_geo_ip_enabled', true ) ) {
			return;
		}

		$this->maybe_migrate_database_directory();

		$last_update = (int) get_option( 'burst_last_update_geo_ip', 0 );
		$time_passed = time() - $last_update;
		$file_name   = (string) get_option( 'burst_geo_ip_file', '' );
		$force       = (bool) get_option( 'burst_import_geo_ip_on_activation' )
			|| '' === $file_name
			|| ! file_exists( $file_name )
			|| $this->should_force_redownload( $file_name );

		// If the file was never downloaded, or older than the refresh interval, redownload.
		if ( $force || 0 === $last_update || $time_passed > $this->refresh_interval() ) {
			if ( $this->get_geo_ip_database_file( true ) ) {
				update_option( 'burst_import_geo_ip_on_activation', false, false );
			}
		}
	}

	/**
	 * Retrieve the SHA-256 hash published beside the database archive.
	 *
	 * @return string|null The normalized hash, or null when unavailable or malformed.
	 */
	private function get_remote_database_hash(): ?string {
		$response = wp_remote_get( $this->db_url . '.sha256', [ 'timeout' => 25 ] );
		if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) < 200 || wp_remote_retrieve_response_code( $response ) >= 300 ) {
			return null;
		}

		$body = trim( wp_remote_retrieve_body( $response ) );
		if ( 1 !== preg_match( '/^([a-f0-9]{64})/i', $body, $matches ) ) {
			return null;
		}

		return strtolower( $matches[1] );
	}

	/**
	 * Get the url of the archive whose name carries its SHA-256 hash.
	 *
	 * The fixed-name archive and its checksum are cached separately by the CDN, so
	 * for up to an hour after an update one can be stale while the other is fresh.
	 * The hashed archive is never overwritten, so it always matches the hash that
	 * points to it, stale or not.
	 *
	 * @param string $hash The normalized SHA-256 hash of the archive.
	 * @return string The archive url, e.g. …/GeoLite2-City-<hash>.tar.gz.
	 */
	private function get_hashed_database_url( string $hash ): string {
		return $this->download_url . str_replace( '.tar.gz', '-' . $hash . '.tar.gz', $this->db_name );
	}

	/**
	 * Download the database archive to a temporary file.
	 *
	 * Prefers the archive named after the published hash, and falls back to the
	 * fixed-name archive when there is no hash or the hashed archive is missing,
	 * e.g. for an archive published before hashed names existed.
	 *
	 * @param string|null $expected_hash The published SHA-256 hash, or null when unavailable.
	 * @return string|\WP_Error The temporary file path, or the download error.
	 */
	private function download_database_archive( ?string $expected_hash ): string|\WP_Error {
		if ( null !== $expected_hash ) {
			$tmpfile = download_url( $this->get_hashed_database_url( $expected_hash ), 25 );
			if ( ! is_wp_error( $tmpfile ) ) {
				return $tmpfile;
			}
		}

		return download_url( $this->db_url, 25 );
	}

	/**
	 * Get the delay before another failed import may be retried.
	 *
	 * @param int $failed_attempts Number of consecutive failed attempts.
	 */
	private function get_import_retry_delay( int $failed_attempts ): int {
		$delays = [
			5 * MINUTE_IN_SECONDS,
			HOUR_IN_SECONDS,
			6 * HOUR_IN_SECONDS,
			DAY_IN_SECONDS,
			3 * DAY_IN_SECONDS,
			7 * DAY_IN_SECONDS,
		];
		$index  = min( max( 0, $failed_attempts - 1 ), count( $delays ) - 1 );

		return $delays[ $index ];
	}

	/**
	 * Record a failed GeoIP import for retry backoff.
	 */
	private function record_import_failure(): void {
		$failed_attempts = (int) get_option( 'burst_geo_ip_failed_attempts', 0 );
		if ( 0 === $failed_attempts ) {
			update_option( 'burst_geo_ip_first_failed_attempt', time(), false );
		}
		update_option( 'burst_geo_ip_failed_attempts', $failed_attempts + 1, false );
		update_option( 'burst_geo_ip_last_failed_attempt', time(), false );
	}

	/**
	 * Reset the GeoIP import retry backoff after recovery.
	 */
	private function clear_import_failures(): void {
		delete_option( 'burst_geo_ip_failed_attempts' );
		delete_option( 'burst_geo_ip_first_failed_attempt' );
		delete_option( 'burst_geo_ip_last_failed_attempt' );
	}

	/**
	 * Retry the database download from the "Retry" button on the import error task.
	 *
	 * Skips the retry backoff and the attempt throttle so the download runs in
	 * this request. The failure counters stay as they are until an import
	 * succeeds: a retry that cannot run or dies halfway must not look like a
	 * recovery. An import that is still running is left alone. A successful
	 * retry removes the task right away; a failed one keeps it, with the new error.
	 *
	 * @hooked burst_retry_task
	 * @param string $task_id The task whose retry button was used.
	 */
	public function retry_download( string $task_id ): void {
		if ( self::IMPORT_ERROR_TASK_ID !== $task_id ) {
			return;
		}

		if ( ! apply_filters( 'burst_geo_ip_enabled', true ) ) {
			return;
		}

		// Another request is downloading right now: leave its state alone.
		if ( false !== get_transient( 'burst_importing' ) ) {
			return;
		}

		if ( ! $this->get_geo_ip_database_file( true, true ) ) {
			return;
		}

		update_option( 'burst_import_geo_ip_on_activation', false, false );
		// The scheduled validation only runs after 30 seconds, so remove the task here.
		\Burst\burst_loader()->admin->tasks->dismiss_task( $task_id, false );
	}

	/**
	 * Initialize the geo ip library.
	 *
	 * @since 1.2
	 */
	public function initialize(): void {
		if ( ! apply_filters( 'burst_geo_ip_enabled', true ) ) {
			return;
		}

		if ( $this->has_admin_access() && get_option( 'burst_import_geo_ip_on_activation' ) ) {
			if ( $this->get_geo_ip_database_file( true ) ) {
				update_option( 'burst_import_geo_ip_on_activation', false, false );
			}
		}

		$file_name = get_option( 'burst_geo_ip_file' );
		if ( ! $file_name ) {
			return;
		}

		// Pro forces a re-download when the on-disk database is the wrong variant
		// (e.g. only the Country database is present but City is required).
		if ( $this->should_force_redownload( (string) $file_name ) ) {
			$this->get_geo_ip_database_file( true );
		}

		// If manually uploaded after an error was detected, the error can be removed now.
		// Compare against the first failure since the last success: later failed retries
		// would otherwise keep pushing the threshold past the manual upload's mtime.
		if ( ( $this->is_burst_page() || $this->is_logged_in_rest() ) && get_option( 'burst_geo_ip_import_error' ) ) {
			$file_name            = (string) get_option( 'burst_geo_ip_file', '' );
			$first_failed_attempt = (int) get_option( 'burst_geo_ip_first_failed_attempt', 0 );
			if ( 0 === $first_failed_attempt ) {
				$first_failed_attempt = (int) get_option( 'burst_geo_ip_last_failed_attempt', 0 );
			}
			$file_modified = file_exists( $file_name ) ? (int) filemtime( $file_name ) : 0;
			if ( file_exists( $file_name ) && ! $this->should_force_redownload( $file_name ) && ( 0 === $first_failed_attempt || $file_modified > $first_failed_attempt ) ) {
				delete_option( 'burst_geo_ip_import_error' );
				$this->clear_import_failures();
			}
		}
	}

	/**
	 * Retrieve the MaxMind geo ip database file. Pass $renew=true to force renewal of the file.
	 *
	 * @since 2.0.3
	 * @param bool $renew          Download again, also when a database is present.
	 * @param bool $ignore_backoff Skip the attempt throttle and the retry backoff, for a retry the user asked for.
	 * @return bool Whether a usable database is in place.
	 */
	private function get_geo_ip_database_file( bool $renew = false, bool $ignore_backoff = false ): bool {
		if ( ! wp_doing_cron() && ! $this->user_can_manage() ) {
			return false;
		}

		if ( $this->is_update_disabled() ) {
			return false;
		}

		if ( get_transient( 'burst_importing' ) ) {
			return false;
		}
		// prevent more than one attempt every 5 minutes.
		$last_attempt     = (int) get_option( 'burst_geo_ip_last_attempt', 0 );
		$five_minutes_ago = time() - ( 5 * MINUTE_IN_SECONDS );
		if ( ! $ignore_backoff && 0 !== $last_attempt && $last_attempt > $five_minutes_ago ) {
			return false;
		}

		$failed_attempts     = (int) get_option( 'burst_geo_ip_failed_attempts', 0 );
		$last_failed_attempt = (int) get_option( 'burst_geo_ip_last_failed_attempt', 0 );
		if ( ! $ignore_backoff && 0 < $failed_attempts && 0 !== $last_failed_attempt && $last_failed_attempt > time() - $this->get_import_retry_delay( $failed_attempts ) ) {
			return false;
		}

		$file_name        = (string) get_option( 'burst_geo_ip_file', '' );
		$has_current_file = '' !== $file_name && file_exists( $file_name ) && ! $this->should_force_redownload( $file_name );
		$needs_download   = $renew || ! $has_current_file;
		$import_succeeded = ! $needs_download;
		// only run if it doesn't exist yet, or if it should renew.
		if ( $needs_download ) {
			set_transient( 'burst_importing', true, 5 * MINUTE_IN_SECONDS );
			$import_succeeded = false;
			update_option( 'burst_geo_ip_last_attempt', time(), false );

			$expected_hash    = $this->get_remote_database_hash();
			$stored_hash      = get_option( 'burst_geo_ip_db_hash', '' );
			$stored_file_hash = get_option( 'burst_geo_ip_file_hash', '' );

			// Only hash the on-disk database once the cheap conditions hold.
			if (
				$has_current_file
				&& null !== $expected_hash
				&& is_string( $stored_hash )
				&& hash_equals( $stored_hash, $expected_hash )
				&& is_string( $stored_file_hash )
				&& '' !== $stored_file_hash
			) {
				$current_file_hash = hash_file( 'sha256', $file_name );
				if ( is_string( $current_file_hash ) && hash_equals( $stored_file_hash, strtolower( $current_file_hash ) ) ) {
					if ( get_option( 'burst_geo_ip_import_error' ) ) {
						delete_option( 'burst_geo_ip_import_error' );
						// re-run the tasks validation to ensure that the geo ip warning is removed.
						\Burst\burst_loader()->admin->tasks->schedule_task_validation();
					}
					$this->clear_import_failures();
					update_option( 'burst_last_update_geo_ip', time(), false );
					delete_transient( 'burst_importing' );
					return true;
				}
			}

			$wp_filesystem = Filesystem::connect();
			if ( null === $wp_filesystem ) {
				update_option( 'burst_geo_ip_import_error', __( 'WordPress cannot write files on this server without FTP credentials, so the GeoIP database could not be downloaded.', 'burst-statistics' ), false );
				$this->record_import_failure();
				delete_transient( 'burst_importing' );
				return false;
			}

			$upload_dir = $this->maxmind_upload_dir();
			$name       = $this->db_name;

			$zip_file_name = apply_filters( 'burst_zip_file_path', $upload_dir . $name );

			$tar_file_name    = str_replace( '.gz', '', $zip_file_name );
			$result_file_name = str_replace( '.tar.gz', '.mmdb', $name );
			$unzipped         = $upload_dir . $result_file_name;

			if ( ! $wp_filesystem->is_dir( $upload_dir ) ) {
				// try to create the directory.
				wp_mkdir_p( $upload_dir );
			}
			// Only download when the archive can actually be stored: without this
			// check every admin request would fetch the full database and discard it.
			$tmpfile = $wp_filesystem->is_dir( $upload_dir ) ? $this->download_database_archive( $expected_hash ) : null;
			// check for errors.
			if ( ! $wp_filesystem->is_dir( $upload_dir ) ) {
				// store the error for use in the callback notice for geo ip.
				update_option( 'burst_geo_ip_import_error', __( 'Required directory does not exist:', 'burst-statistics' ) . ' ' . $upload_dir, false );
			} elseif ( $this->has_open_basedir_restriction( $zip_file_name ) ) {
				// translators: %s is the directory path where the database should be uploaded.
				update_option( 'burst_geo_ip_import_error', sprintf( __( 'Open Base dir restriction detected. Please upload manually to: %s', 'burst-statistics' ), $upload_dir ), false );
			} elseif ( is_wp_error( $tmpfile ) ) {
				// store the error for use in the callback notice for geo ip.
				update_option( 'burst_geo_ip_import_error', $tmpfile->get_error_message(), false );
			} else {
				$download_hash = hash_file( 'sha256', $tmpfile );

				if ( null !== $expected_hash && ( ! is_string( $download_hash ) || ! hash_equals( $expected_hash, strtolower( $download_hash ) ) ) ) {
					$verification_error = __( 'The downloaded GeoIP database failed SHA-256 verification. The existing database has been kept.', 'burst-statistics' );
					self::error_log( $verification_error );
					update_option( 'burst_geo_ip_import_error', $verification_error, false );
					$this->record_import_failure();
					wp_delete_file( $tmpfile );
					delete_transient( 'burst_importing' );
					return false;
				}

				// Extract tar.gz.
				$new_file         = str_replace( '.mmdb', '-new.mmdb', $unzipped );
				$new_file_renamed = str_replace( '.mmdb', '-new-renamed.mmdb', $unzipped );
				// Clean up any leftover temp files from a previous failed attempt.
				if ( $wp_filesystem->is_file( $new_file ) ) {
					wp_delete_file( $new_file );
				}
				if ( $wp_filesystem->is_file( $new_file_renamed ) ) {
					wp_delete_file( $new_file_renamed );
				}

				// Always extract the archive that was just verified.
				if ( $wp_filesystem->is_file( $zip_file_name ) ) {
					wp_delete_file( $zip_file_name );
				}
				if ( ! copy( $tmpfile, $zip_file_name ) ) {
					update_option( 'burst_geo_ip_import_error', __( 'The GeoIP database archive could not be copied for extraction.', 'burst-statistics' ), false );
					$this->record_import_failure();
					wp_delete_file( $tmpfile );
					delete_transient( 'burst_importing' );
					return false;
				}

				try {
					if ( class_exists( 'PharData' ) ) {
						// unzip the file.
						$p = new \PharData( $zip_file_name );
						if ( $wp_filesystem->is_file( $tar_file_name ) ) {
							wp_delete_file( $tar_file_name );
						}
						// creates tar file.
						$p->decompress();
						// unarchive from the tar.
						$phar = new \PharData( $tar_file_name );
						$phar->extractTo( $upload_dir, null, true );
					} else {
						update_option(
							'burst_geo_ip_import_error',
							__( 'The PHP Phar extension is not available on this server. Please enable the Phar extension or contact your hosting provider.', 'burst-statistics' ),
							false
						);
					}
				} catch ( \Throwable $e ) {
					// Catches both \Exception and \Error (e.g. missing extensions).
					update_option( 'burst_geo_ip_import_error', $e->getMessage(), false );
				}

				// now look up the uncompressed folder.
				foreach ( glob( $upload_dir . '*' ) as $file ) {
					if ( $wp_filesystem->is_dir( $file ) ) {
						$wp_filesystem->chmod( $file, 0755 );
						// copy our file to the maxmind folder.
						copy( trailingslashit( $file ) . $result_file_name, $new_file );

						// delete this one.
						wp_delete_file( trailingslashit( $file ) . $result_file_name );
						// clean up txt files.
						foreach ( glob( $file . '/*' ) as $txt_file ) {
							wp_delete_file( $txt_file );
						}
						// remove the directory.
						$wp_filesystem->rmdir( $file );
					}
				}

				// Verify the new file was created before touching the original.
				if ( $wp_filesystem->is_file( $new_file ) ) {
					// Test whether rename works on this filesystem by doing a trial rename.
					if ( $wp_filesystem->move( $new_file, $new_file_renamed ) ) {
						// Rename works: safely swap old file for the new one.
						if ( $wp_filesystem->is_file( $unzipped ) ) {
							wp_delete_file( $unzipped );
						}
						if ( $wp_filesystem->move( $new_file_renamed, $unzipped ) ) {
							update_option( 'burst_geo_ip_file', $unzipped, true );
							$import_succeeded = true;
						}
					} else {
						// Rename failed: leave the original in place and report the error.
						self::error_log( 'Renaming the GeoIP database did not produce the expected file. The existing database has been kept.' );
						wp_delete_file( $new_file );
					}
				} else {
					self::error_log( 'Extracting the GeoIP database did not produce the expected file. The existing database has been kept.' );
				}

				// clean up zip file.
				if ( $wp_filesystem->is_file( $zip_file_name ) ) {
					wp_delete_file( $zip_file_name );
				}

				// clean up tar file.
				if ( file_exists( $tar_file_name ) ) {
					wp_delete_file( $tar_file_name );
				}

				// if there was an error saved previously, remove it.
				if ( $import_succeeded ) {
					delete_option( 'burst_geo_ip_import_error' );
					// re-run the tasks validation to ensure that the geo ip warning is removed.
					\Burst\burst_loader()->admin->tasks->schedule_task_validation();
					if ( is_string( $download_hash ) ) {
						update_option( 'burst_geo_ip_db_hash', strtolower( $download_hash ), false );
					}
					$file_hash = hash_file( 'sha256', $unzipped );
					if ( is_string( $file_hash ) ) {
						update_option( 'burst_geo_ip_file_hash', strtolower( $file_hash ), false );
					} else {
						delete_option( 'burst_geo_ip_file_hash' );
					}
					$this->clear_import_failures();
					update_option( 'burst_last_update_geo_ip', time(), false );
				}
			}

			// Delete temp file.
			if ( is_string( $tmpfile ) && file_exists( $tmpfile ) ) {
				wp_delete_file( $tmpfile );
			}
			delete_transient( 'burst_importing' );
			if ( ! $import_succeeded ) {
				$this->record_import_failure();
			}
		}

		return $import_succeeded;
	}

	/**
	 * Add geo ip database error to tasks list
	 *
	 * @param array $notices Existing notices.
	 * @return array<int, array{ id: string, condition: array<string, string>, msg: string, icon: string, url: string, dismissible: bool, plusone: bool, fix?: string }>
	 */
	public function add_burst_geo_ip_import_error( array $notices ): array {
		// if the plugin was activated only just now, don't show the notice yet. Maybe it's still downloading.
		if ( get_transient( 'burst_recently_activated' ) ) {
			return $notices;
		}

		// A refresh failure with a working database on disk needs different wording:
		// tracking still works with the previous database in that case.
		$file_name    = (string) get_option( 'burst_geo_ip_file', '' );
		$has_database = '' !== $file_name && file_exists( $file_name );
		$intro        = $has_database
			? __( 'The GEO IP database could not be updated. The previously downloaded database is still being used.', 'burst-statistics' )
			: __( "The GEO IP database hasn't been downloaded yet. It is necessary for tracking country information.", 'burst-statistics' );

		$notice = [
			'id'          => self::IMPORT_ERROR_TASK_ID,
			'mainwp'      => true,
			'condition'   => [
				'type'     => 'serverside',
				'function' => 'wp_option_burst_geo_ip_import_error',
			],
			'msg'         => $intro .
							// translators: %s is the actual error message returned from the failed GEO IP import.
							' ' . $this->sprintf( __( 'The following error was reported: %s', 'burst-statistics' ), get_option( 'burst_geo_ip_import_error' ) ),
			'icon'        => 'warning',
			'url'         => 'geo-ip-error/',
			'dismissible' => true,
			'plusone'     => true,
		];

		// Shows a "Retry" button that fires burst_retry_task, see retry_download().
		// Not offered when downloads are switched off: a retry could not run.
		if ( ! $this->is_update_disabled() ) {
			$notice['fix'] = 'burst_retry_geo_ip';
		}
		$notices[] = $notice;

		return $notices;
	}

	/**
	 * Get the upload directory for the MaxMind database.
	 *
	 * Uses a randomly generated directory token stored in wp_options so the
	 * database file cannot be downloaded directly via predictable paths.
	 */
	public function maxmind_upload_dir(): string {
		return $this->random_upload_dir( 'burst_maxmind_dir' );
	}

	/**
	 * Safely move a file from source to target.
	 *
	 * Attempts rename first, falling back to copy with verification that the target
	 * exists and is non-empty before deleting the source. Never destroys source if copy fails.
	 *
	 * @param string $source Source file path.
	 * @param string $target Target file path.
	 * @return bool True on success, false on failure.
	 */
	private function move_file( string $source, string $target ): bool {
		if ( ! file_exists( $source ) ) {
			return false;
		}

		if ( $source === $target ) {
			return true;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged
		if ( @rename( $source, $target ) ) {
			return true;
		}

		// Fallback to copy with verification before deleting source.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy
		if ( copy( $source, $target ) ) {
			if ( file_exists( $target ) && filesize( $target ) > 0 ) {
				wp_delete_file( $source );
				return true;
			}
			if ( file_exists( $target ) ) {
				wp_delete_file( $target );
			}
		} elseif ( file_exists( $target ) ) {
			wp_delete_file( $target );
		}

		return false;
	}

	/**
	 * Migrate the MaxMind database from the legacy predictable directory to a random directory.
	 *
	 * Moves any existing .mmdb file from wp-content/uploads/burst/maxmind/ to the random
	 * directory, updates the burst_geo_ip_file option, removes old archive files, and cleans
	 * up the legacy directory.
	 */
	public function maybe_migrate_database_directory(): void {
		if ( ! apply_filters( 'burst_geo_ip_enabled', true ) ) {
			return;
		}

		if ( $this->is_update_disabled() ) {
			return;
		}

		if ( ! wp_doing_cron() && ! $this->user_can_manage() ) {
			return;
		}

		$current_file = (string) get_option( 'burst_geo_ip_file', '' );
		$old_dir      = $this->upload_path( 'maxmind' );

		$has_old_dir  = is_dir( $old_dir );
		$has_old_file = '' !== $current_file && str_contains( str_replace( '\\', '/', $current_file ), '/burst/maxmind/' );

		if ( ! $has_old_dir && ! $has_old_file ) {
			return;
		}

		set_transient( 'burst_importing', true, 5 * MINUTE_IN_SECONDS );
		try {
			$target_dir = $this->maxmind_upload_dir();

			// Clean up leftover archives and temporary files in the legacy directory FIRST.
			if ( $has_old_dir ) {
				$patterns = [ '*.gz', '*.tar', '*.tmp', '*-new.mmdb', '*-new-renamed.mmdb' ];
				foreach ( $patterns as $pattern ) {
					$leftover_files = glob( $old_dir . $pattern );
					if ( is_array( $leftover_files ) ) {
						foreach ( $leftover_files as $leftover ) {
							if ( is_file( $leftover ) ) {
								wp_delete_file( $leftover );
							}
						}
					}
				}
			}

			// Migrate the active file recorded in wp_options if it resides in the legacy directory.
			if ( '' !== $current_file && file_exists( $current_file ) && str_contains( str_replace( '\\', '/', $current_file ), '/burst/maxmind/' ) ) {
				$target_file = $target_dir . basename( $current_file );
				if ( ! file_exists( $target_file ) || (int) filemtime( $current_file ) > (int) filemtime( $target_file ) ) {
					if ( $this->move_file( $current_file, $target_file ) ) {
						update_option( 'burst_geo_ip_file', $target_file, true );
					}
				} else {
					wp_delete_file( $current_file );
					update_option( 'burst_geo_ip_file', $target_file, true );
				}
			}

			// Look for any other .mmdb files in the legacy directory.
			if ( $has_old_dir ) {
				$mmdb_files = glob( $old_dir . '*.mmdb' );
				if ( is_array( $mmdb_files ) ) {
					foreach ( $mmdb_files as $mmdb_file ) {
						if ( ! is_file( $mmdb_file ) ) {
							continue;
						}

						// Explicitly skip temporary partial extraction files.
						if ( str_ends_with( $mmdb_file, '-new.mmdb' ) || str_ends_with( $mmdb_file, '-new-renamed.mmdb' ) ) {
							wp_delete_file( $mmdb_file );
							continue;
						}

						$target_file = $target_dir . basename( $mmdb_file );
						if ( ! file_exists( $target_file ) ) {
							if ( $this->move_file( $mmdb_file, $target_file ) ) {
								$active_file = (string) get_option( 'burst_geo_ip_file', '' );
								if ( '' === $active_file || ! file_exists( $active_file ) ) {
									update_option( 'burst_geo_ip_file', $target_file, true );
								}
							}
						} elseif ( (int) filemtime( $mmdb_file ) > (int) filemtime( $target_file ) ) {
							if ( $this->move_file( $mmdb_file, $target_file ) ) {
								update_option( 'burst_geo_ip_file', $target_file, true );
							}
						} else {
							wp_delete_file( $mmdb_file );
						}
					}
				}

				// Deep clean legacy directory (including dotfiles and leftover subdirectories) and remove it.
				$this->delete_directory( $old_dir );
			}

			// Update burst_geo_ip_file option if it still points to the old directory path.
			$active_file = (string) get_option( 'burst_geo_ip_file', '' );
			if ( '' !== $active_file && str_contains( str_replace( '\\', '/', $active_file ), '/burst/maxmind/' ) ) {
				$expected_file = $target_dir . basename( $active_file );
				if ( file_exists( $expected_file ) ) {
					update_option( 'burst_geo_ip_file', $expected_file, true );
				}
			}
		} finally {
			delete_transient( 'burst_importing' );
		}
	}
}
