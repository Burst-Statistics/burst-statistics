<?php
namespace Burst\Admin\Burst_Wp_Cli;

use Burst\Admin\Admin;
use Burst\Admin\Filesystem;
use Burst\Admin\Cron\Job_Runner;
use Burst\Frontend\Goals\Goal;
use Burst\Frontend\Tracking\High_Traffic_Buffer;
use Burst\Pro\Admin\Licensing\Licensing;
use Burst\Traits\Admin_Helper;
use Burst\Traits\Helper;
use Burst\Traits\Save;
use WP_CLI\ExitException;

defined( 'ABSPATH' ) || die();

/**
 * Usage
 * wp burst activate_license <license_key>
 * wp burst save --enable_turbo_mode=true --enable_cookieless_tracking=one
 */
class Burst_Wp_Cli {
	use Helper;
	use Admin_Helper;
	use Save;

	public array $tasks = [];

	/**
	 * Check if WP CLI is active
	 */
	private function wp_cli_active(): bool {
		return defined( 'WP_CLI' ) && WP_CLI;
	}

	/**
	 * Activate SSL through CLI
	 *
	 * @throws ExitException //exit exception.
	 */
	public function add_goal( array $args, array $assoc_args ): void {
		if ( ! $this->wp_cli_active() ) {
			return;
		}

		if ( empty( $assoc_args ) ) {
			\WP_CLI::error( 'No properties passed' );
		}

		$goal = new Goal();
		foreach ( $assoc_args as $name => $value ) {
			$goal->$name = $value;
		}
		$goal->save();
	}

	/**
	 * Get all internal links
	 */
	public function get_internal_links(): void {
		if ( ! $this->wp_cli_active() ) {
			return;
		}

		if ( ! self::is_test() ) {
			return;
		}

		$urls = [];

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( trailingslashit( BURST_PATH ) . 'includes' ),
		);

		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() || pathinfo( $file, PATHINFO_EXTENSION ) !== 'php' ) {
				continue;
			}
			$path_name = $file->getPathname();
			// exclude vendor directory.
			if ( strpos( $path_name, 'vendor' ) !== false ) {
				continue;
			}
			if ( strpos( $path_name, 'node_modules' ) !== false ) {
				continue;
			}

			// include only php files.
			if ( strpos( $path_name, '.php' ) === false ) {
				continue;
			}

			//phpcs:ignore
			$contents = ( file_exists( $path_name ) && is_readable( $path_name ) ) ? file_get_contents( $path_name ) : '';

			// Match 'url' and ->admin_url.
			if ( preg_match_all(
				'/["\']url["\']\s*=>\s*["\']([^"\']*#[^"\']*)["\']|->admin_url\s*\(\s*[\'"]([^\'"]+)[\'"]\s*\)/',
				$contents,
				$matches
			) ) {
				foreach ( $matches[1] as $i => $match1 ) {
					if ( ! empty( $match1 ) ) {
						$urls[] = $match1;
					} elseif ( ! empty( $matches[2][ $i ] ) ) {
						$admin_url = $matches[2][ $i ];
						// if the first characters are 'burst', strip it.
						if ( strpos( $admin_url, 'burst' ) === 0 ) {
							$admin_url = substr( $admin_url, 5 );
						}
						$urls[] = $admin_url;
					}
				}
			}
		}

		// remove empty values, and duplicates.
		$urls = array_filter(
			$urls,
			function ( $v ) {
				return ! empty( $v );
			}
		);
		$urls = array_unique( $urls );
		// remove keys.
		$urls = array_values( $urls );

		echo wp_json_encode( $urls, JSON_PRETTY_PRINT );
	}

	/**
	 * Reset data
	 */
	public function reset_data(): void {
		if ( ! $this->wp_cli_active() ) {
			return;
		}
		$admin = new Admin();
		$admin->init();
		$admin->reset();
		\WP_CLI::success( 'Data reset' );
	}


	/**
	 * Activate license through CLI
	 *
	 * @throws \WP_CLI\ExitException //exit exception.
	 */
	public function activate_license( array $args, array $assoc_args ): void {
		if ( ! $this->wp_cli_active() ) {
			return;
		}

		if ( empty( $assoc_args ) ) {
			\WP_CLI::error( 'No license key passed' );
		}

		// retrieve license key from args or assoc_args.
		$license = $args[0] ?? false;
		if ( ! $license ) {
			\WP_CLI::error( 'No license key passed' );
		}

		if ( ! defined( 'BURST_PRO' ) ) {
			\WP_CLI::error( 'Not premium, no license required' );
		}

		update_site_option( 'burst_auto_installed_license', $license );
		( new Licensing() )->activate_license_after_auto_install();

		\WP_CLI::success( 'License activated' );
	}

	/**
	 * Deactivate license through CLI
	 *
	 * @throws \WP_CLI\ExitException //exit exception.
	 */
	public function deactivate_license( array $args, array $assoc_args ): void {
		if ( ! $this->wp_cli_active() ) {
			return;
		}

		if ( empty( $assoc_args ) ) {
			\WP_CLI::error( 'No license key passed' );
		}

		// retrieve license key from args or assoc_args.
		$license = $args[0] ?? false;
		if ( ! $license ) {
			\WP_CLI::error( 'No license key passed' );
		}

		if ( ! defined( 'BURST_PRO' ) ) {
			\WP_CLI::error( 'Not premium, no license required' );
		}

		update_site_option( 'burst_auto_installed_license', $license );
		( new Licensing() )->activate_license_after_auto_install();

		\WP_CLI::success( 'License activated' );
	}

	/**
	 * Run activation processing through CLI
	 */
	public function activate(): void {
		if ( ! $this->wp_cli_active() ) {
			return;
		}

		$admin = new Admin();
		$admin->init();
		$admin->activation();
		\WP_CLI::success( 'Burst activation completed' );
	}

	/**
	 * Save options through CLI
	 *
	 * @throws \WP_CLI\ExitException //exit exception.
	 */
	public function save( array $args, array $assoc_args ): void {
		if ( ! $this->wp_cli_active() ) {
			return;
		}

		if ( empty( $assoc_args ) ) {
			\WP_CLI::error( 'No options passed' );
		}
		$last_updated_name = 'none';
		foreach ( $assoc_args as $name => $value ) {
			if ( 'true' === $value ) {
				$value = true;
			} elseif ( 'false' === $value ) {
				$value = false;
			}
			if ( ! $this->update_option( $name, $value ) ) {
				// An unknown option, or a value of the wrong type or outside the field's options.
				\WP_CLI::warning( "Option $name not saved: unknown option or value not allowed" );
				continue;
			}
			$last_updated_name = $name;
		}

		if ( 'none' === $last_updated_name ) {
			\WP_CLI::error( 'No options were saved' );
		}

		$admin = new Admin();
		$admin->init();
		$admin->create_js_file();
		// response used in test. using last updated option name.
		\WP_CLI::success( "Option $last_updated_name updated" );
	}

	/**
	 * Unzip a file through CLI
	 *
	 * @throws \WP_CLI\ExitException //exit exception.
	 */
	public function unzip( array $args, array $assoc_args ): void {
		if ( ! $this->wp_cli_active() ) {
			return;
		}

		if ( empty( $assoc_args['zip_path'] ) || empty( $assoc_args['extract_to'] ) ) {
			\WP_CLI::error( 'zip_path and extract_to are required' );
		}
		$zip_path   = $assoc_args['zip_path'];
		$extract_to = $assoc_args['extract_to'];

		$zip = new \ZipArchive();
		if ( $zip->open( $zip_path ) === true ) {
			if ( ! file_exists( $extract_to ) ) {
				$wp_filesystem = Filesystem::connect();
				if ( null === $wp_filesystem ) {
					$zip->close();
					\WP_CLI::error( Filesystem::unavailable_message() );
				}
				if ( ! $wp_filesystem->is_dir( $extract_to ) ) {
					$wp_filesystem->mkdir( $extract_to, FS_CHMOD_DIR );
				}
			}
			$zip->extractTo( $extract_to );
			$zip->close();
			\WP_CLI::success( "Extracted $zip_path to $extract_to" );
		} else {
			\WP_CLI::error( "Failed to open zip file: $zip_path" );
		}
	}

	/**
	 * Send test telemetry data
	 *
	 * Usage: wp burst send_test_telemetry [--endpoint=<url>]
	 *
	 * @throws \WP_CLI\ExitException //exit exception.
	 */
	public function send_test_telemetry( array $args, array $assoc_args ): void {
		if ( ! $this->wp_cli_active() ) {
			return;
		}

		// Only allow this command in test environments or when explicitly enabled.
		if ( ! self::is_test() && ! defined( 'BURST_ALLOW_TEST_TELEMETRY' ) ) {
			\WP_CLI::error( 'Test telemetry can only be sent in test environments or when BURST_ALLOW_TEST_TELEMETRY is defined in wp-config.php' );
		}

		// Check if Data_Sharing class exists.
		if ( ! class_exists( 'Burst\Admin\Data_Sharing\Data_Sharing' ) ) {
			\WP_CLI::error( 'Data_Sharing class not found' );
		}

		$data_sharing = new \Burst\Admin\Data_Sharing\Data_Sharing();

		// Get custom endpoint if provided.
		$endpoint = $assoc_args['endpoint'] ?? null;

		if ( $endpoint ) {
			\WP_CLI::log( "Sending test telemetry to custom endpoint: $endpoint" );
		} else {
			\WP_CLI::log( 'Sending test telemetry to default endpoint' );
		}

		$response = $data_sharing->send_test_telemetry( $endpoint );

		// Output the response as JSON.
		echo wp_json_encode( $response, JSON_PRETTY_PRINT );

		if ( $response['success'] ) {
			\WP_CLI::success( 'Test telemetry sent successfully' );
		} else {
			\WP_CLI::error( 'Failed to send test telemetry: ' . ( $response['message'] ?? 'Unknown error' ) );
		}
	}

	/**
	 * Process the high-traffic hit buffer.
	 *
	 * ## EXAMPLES
	 *
	 *     wp burst process_buffer
	 *
	 * @when after_wp_load
	 */
	public function process_buffer(): void {
		if ( ! $this->wp_cli_active() ) {
			return;
		}

		$count = High_Traffic_Buffer::process_buffer();
		\WP_CLI::success( sprintf( 'Processed %d buffered hit(s).', $count ) );
	}

	/**
	 * Run daily cron jobs.
	 *
	 * ## OPTIONS
	 *
	 * [--job=<job_id>]
	 * : Run a specific registered daily job by ID.
	 *
	 * [--queue]
	 * : Enqueue jobs and trigger the runner queue instead of executing synchronously.
	 *
	 * ## EXAMPLES
	 *
	 *     wp burst run_daily
	 *     wp burst run_daily --job=create_js_file
	 *     wp burst run_daily --queue
	 *
	 * @when after_wp_load
	 */
	public function run_daily( array $args = [], array $assoc_args = [] ): void {
		if ( ! $this->wp_cli_active() ) {
			return;
		}

		if ( isset( $assoc_args['queue'] ) ) {
			Job_Runner::enqueue_daily_jobs();
			\WP_CLI::success( 'Enqueued daily jobs and scheduled the runner.' );
			return;
		}

		$registered = Job_Runner::get_registered_jobs();
		$job_ids    = [];

		if ( isset( $assoc_args['job'] ) ) {
			$job_id = sanitize_key( (string) $assoc_args['job'] );
			if ( ! isset( $registered[ $job_id ] ) ) {
				\WP_CLI::error( sprintf( 'Job "%s" is not registered in burst_daily_jobs.', $job_id ) );
				return;
			}
			$job_ids = [ $job_id ];
		}

		\WP_CLI::log( 'Executing daily jobs synchronously...' );
		$results = Job_Runner::run_all_synchronously( $job_ids );

		$table_rows = [];
		$has_errors = false;
		foreach ( $results as $id => $result ) {
			if ( 'failed' === $result['status'] ) {
				$has_errors = true;
			}
			$table_rows[] = [
				'job'      => $id,
				'status'   => $result['status'],
				'duration' => sprintf( '%.4fs', $result['duration'] ),
				'error'    => $result['error'] ?? '-',
			];
		}

		if ( function_exists( '\WP_CLI\Utils\format_items' ) ) {
			\WP_CLI\Utils\format_items( 'table', $table_rows, [ 'job', 'status', 'duration', 'error' ] );
		}

		if ( $has_errors ) {
			\WP_CLI::error( 'One or more daily jobs encountered errors.' );
		} else {
			\WP_CLI::success( sprintf( 'Executed %d daily job(s) successfully.', count( $results ) ) );
		}
	}

	/**
	 * List all registered daily cron jobs and their scheduling/telemetry details.
	 *
	 * ## EXAMPLES
	 *
	 *     wp burst list_daily_jobs
	 *
	 * @when after_wp_load
	 */
	public function list_daily_jobs(): void {
		if ( ! $this->wp_cli_active() ) {
			return;
		}

		$jobs      = Job_Runner::get_registered_jobs();
		$telemetry = Job_Runner::get_telemetry();
		$queue     = Job_Runner::get_queue();

		$table_rows = [];
		foreach ( $jobs as $id => $job ) {
			$job_telemetry = $telemetry[ $id ] ?? [];
			$last_run      = ! empty( $job_telemetry['last_run'] )
				? gmdate( 'Y-m-d H:i:s', (int) $job_telemetry['last_run'] ) . ' UTC'
				: 'Never';

			$status = in_array( $id, $queue, true ) ? 'queued' : ( $job_telemetry['status'] ?? 'idle' );

			$table_rows[] = [
				'job'      => $id,
				'weight'   => $job['weight'],
				'order'    => $job['order'],
				'status'   => $status,
				'last_run' => $last_run,
				'duration' => isset( $job_telemetry['duration'] ) ? sprintf( '%.4fs', $job_telemetry['duration'] ) : '-',
				'error'    => $job_telemetry['error'] ?? '-',
			];
		}

		if ( function_exists( '\WP_CLI\Utils\format_items' ) ) {
			\WP_CLI\Utils\format_items( 'table', $table_rows, [ 'job', 'weight', 'order', 'status', 'last_run', 'duration', 'error' ] );
		}
		\WP_CLI::success( sprintf( 'Total registered daily jobs: %d (in queue: %d)', count( $jobs ), count( $queue ) ) );
	}
}
