<?php
namespace Burst\Admin\Import;

use Burst\Traits\Admin_Helper;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || die();

/**
 * Class Chunked_Uploader
 *
 * Manages chunked multi-part uploads with sandboxed isolation and security verification.
 */
class Chunked_Uploader {
	use Admin_Helper;

	/**
	 * Route segment and upload folder below uploads/burst/, e.g. 'import'.
	 */
	private string $scope;

	/**
	 * File extensions this uploader accepts, spelled as file_extension() returns them.
	 *
	 * @var string[]
	 */
	private array $allowed_extensions;

	/**
	 * REST callback for the finalize route; null uses rest_upload_finalize().
	 *
	 * @var callable|null
	 */
	private $finalize_callback;

	/**
	 * Constructor. The defaults give the analytics import uploader; other
	 * features pass their own scope, so their sandboxes, routes and purges
	 * never touch the import files.
	 *
	 * @param string        $scope              Route segment and folder below uploads/burst/ (lower-case slug).
	 * @param string[]      $allowed_extensions File extensions to accept.
	 * @param callable|null $finalize_callback  REST callback for the finalize route, which processes the assembled file.
	 */
	public function __construct( string $scope = 'import', array $allowed_extensions = self::ALLOWED_EXTENSIONS, ?callable $finalize_callback = null ) {
		$this->scope              = sanitize_key( $scope );
		$this->allowed_extensions = $allowed_extensions;
		$this->finalize_callback  = $finalize_callback;
	}

	/**
	 * Register REST routes for chunked upload pipeline.
	 */
	public function register_rest_routes(): void {
		$permission_callback = function (): bool {
			return $this->user_can_manage();
		};

		register_rest_route(
			'burst/v1',
			'/' . $this->scope . '/upload/init',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_upload_init' ],
				'permission_callback' => $permission_callback,
			]
		);

		register_rest_route(
			'burst/v1',
			'/' . $this->scope . '/upload/chunk',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_upload_chunk' ],
				'permission_callback' => $permission_callback,
			]
		);

		register_rest_route(
			'burst/v1',
			'/' . $this->scope . '/upload/finalize',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => $this->finalize_callback ?? [ $this, 'rest_upload_finalize' ],
				'permission_callback' => $permission_callback,
			]
		);
	}


	/**
	 * File extensions an import upload may have: the single allowlist behind
	 * the upload endpoints and Import_Manager::start_import(). A '.sql.gz'
	 * name is reported as 'sql.gz' by file_extension(); the bare 'gz' covers a
	 * gzip export without the '.sql' part.
	 *
	 * @var string[]
	 */
	public const ALLOWED_EXTENSIONS = [ 'csv', 'sql', 'gz', 'sql.gz', 'zip', 'json', 'ndjson' ];

	/**
	 * Seconds without activity after which a new upload session of a scope other than 'import'
	 * removes a sandbox. A sandbox in use gets a chunk, or a step that reads it, far more often,
	 * so an upload that another tab or user started is not deleted while it is processed.
	 */
	private const IDLE_SECONDS = 10 * MINUTE_IN_SECONDS;

	/**
	 * The extension of a filename as the allowlist spells it, lower-case;
	 * '.sql.gz' resolves to 'sql.gz'.
	 */
	public static function file_extension( string $filename ): string {
		$ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		if ( 'gz' === $ext && str_ends_with( strtolower( $filename ), '.sql.gz' ) ) {
			$ext = 'sql.gz';
		}
		return $ext;
	}

	/**
	 * Whether a filename has an extension the importer accepts. Checked before
	 * an upload session is created and again before the chunks are assembled,
	 * so nothing but an import file is ever written to the sandbox.
	 */
	public static function is_allowed_file( string $filename ): bool {
		return in_array( self::file_extension( $filename ), self::ALLOWED_EXTENSIONS, true );
	}

	/**
	 * Whether a filename has an extension this uploader instance accepts.
	 *
	 * @param string $filename File name.
	 * @return bool True when the extension is on this instance's allowlist.
	 */
	private function accepts_file( string $filename ): bool {
		return in_array( self::file_extension( $filename ), $this->allowed_extensions, true );
	}

	/**
	 * Whether a string is a well-formed upload id: exactly 32 lower-case hex
	 * characters, the shape random_token() produces. The single gate every
	 * caller runs before an upload id reaches the filesystem, so a 32-character
	 * string of other characters can never be mapped onto a sandbox path.
	 */
	public static function is_valid_upload_id( string $upload_id ): bool {
		return 1 === preg_match( '/^[a-f0-9]{32}$/', $upload_id );
	}

	/**
	 * Get (and create) the base sandbox upload directory of this scope. Created
	 * and hardened by the shared Helper::upload_dir(), like the sandboxes below it.
	 *
	 * @return string Absolute path to uploads/burst/{scope} (no trailing slash).
	 */
	public function get_base_upload_dir(): string {
		return rtrim( $this->upload_dir( $this->scope ), '/' );
	}

	/**
	 * Get (and create) the sandbox upload directory for a given upload ID.
	 *
	 * Delegates to the shared Helper::upload_dir() which creates the directory,
	 * hardens it with index.php and .htaccess and honours the burst_upload_dir
	 * filter. Because it creates, only rest_upload_init() and the tests that
	 * seed a sandbox use it; reads go through sandbox_path().
	 *
	 * Callers validate the id with is_valid_upload_id() first; the
	 * normalisation here is a last line of defence that keeps the path inside
	 * the import directory, not a substitute for that check (a stripped id
	 * would silently point at a different, shorter sandbox name).
	 *
	 * @param string $upload_id 32-hex upload identifier, already validated.
	 * @return string Absolute directory path (no trailing slash).
	 */
	public function get_upload_dir( string $upload_id ): string {
		$clean_id = preg_replace( '/[^a-f0-9]/', '', strtolower( $upload_id ) );
		// upload_dir() returns a trailing-slashed path; strip it for consistency with callers.
		return rtrim( $this->upload_dir( $this->scope . '/' . $clean_id ), '/' );
	}

	/**
	 * The sandbox path of a validated upload id without creating anything on
	 * disk, so a request for an unknown id leaves no directory behind.
	 *
	 * @param string $upload_id 32-hex upload identifier, already validated.
	 * @return string Absolute directory path (no trailing slash).
	 */
	private function sandbox_path( string $upload_id ): string {
		return $this->get_base_upload_dir() . '/' . $upload_id;
	}

	/**
	 * Initialize upload session.
	 *
	 * Purges any pre-existing import sandboxes before creating the new one,
	 * enforcing a single-active-upload-file policy so the import directory
	 * never accumulates stale uploads.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function rest_upload_init( WP_REST_Request $request ): WP_REST_Response {
		$params   = $request->get_json_params() ?: [];
		$filename = sanitize_file_name( (string) ( $params['filename'] ?? 'export.csv' ) );
		$filesize = (int) ( $params['filesize'] ?? 0 );
		$chunks   = (int) ( $params['total_chunks'] ?? 1 );

		if ( ! $this->accepts_file( $filename ) ) {
			return new WP_REST_Response( [ 'error' => $this->unsupported_file_message() ], 400 );
		}

		// Enforce single-file policy: remove pre-existing upload sandboxes that are not in use.
		$this->purge_upload_sandboxes( 'import' === $this->scope ? 0 : self::IDLE_SECONDS );

		$upload_id = $this->random_token();

		$sandbox_dir = $this->get_upload_dir( $upload_id );
		$meta_file   = $sandbox_dir . '/upload_meta.json';

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents(
			$meta_file,
			wp_json_encode(
				[
					'upload_id'    => $upload_id,
					'filename'     => $filename,
					'filesize'     => $filesize,
					'total_chunks' => $chunks,
					'created_at'   => time(),
				]
			)
		);

		return new WP_REST_Response(
			[
				'success'    => true,
				'upload_id'  => $upload_id,
				// 4MB chunks
				'chunk_size' => 4 * 1024 * 1024,
			],
			200
		);
	}

	/**
	 * Ingest a single uploaded chunk.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function rest_upload_chunk( WP_REST_Request $request ): WP_REST_Response {
		$upload_id   = sanitize_text_field( (string) $request->get_param( 'upload_id' ) );
		$chunk_index = (int) $request->get_param( 'chunk_index' );

		if ( ! self::is_valid_upload_id( $upload_id ) ) {
			return new WP_REST_Response( [ 'error' => __( 'Invalid upload ID.', 'burst-statistics' ) ], 400 );
		}

		$sandbox_dir = $this->sandbox_path( $upload_id );

		// Only a session created by rest_upload_init() may receive chunks; without
		// this, any valid-looking id would create a fresh sandbox on disk.
		if ( ! file_exists( $sandbox_dir . '/upload_meta.json' ) ) {
			return new WP_REST_Response( [ 'error' => __( 'Upload session expired or invalid.', 'burst-statistics' ) ], 400 );
		}

		$files = $request->get_file_params();

		if ( empty( $files['file']['tmp_name'] ) ) {
			return new WP_REST_Response( [ 'error' => __( 'Missing chunk file data.', 'burst-statistics' ) ], 400 );
		}

		$chunk_file = $sandbox_dir . '/chunk_' . sprintf( '%05d', $chunk_index ) . '.part';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_move_uploaded_file
		$moved = move_uploaded_file( $files['file']['tmp_name'], $chunk_file );

		if ( ! $moved && ! is_uploaded_file( $files['file']['tmp_name'] ) && file_exists( $files['file']['tmp_name'] ) ) {
			// Fallback exclusively for CLI and test runners where files are not HTTP-uploaded.
			// This must never run in a standard web request — is_uploaded_file() exists to reject exactly this.
			$is_cli      = defined( 'WP_CLI' ) && WP_CLI;
			$is_test_env = ( defined( 'BURST_TEST_ENV' ) && BURST_TEST_ENV ) || defined( 'DIR_TESTDATA' );
			if ( $is_cli || $is_test_env ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy
				$moved = copy( $files['file']['tmp_name'], $chunk_file );
				if ( $moved ) {
					wp_delete_file( $files['file']['tmp_name'] );
				}
			}
		}

		if ( ! $moved ) {
			return new WP_REST_Response( [ 'error' => __( 'Failed to save chunk to disk.', 'burst-statistics' ) ], 500 );
		}

		return new WP_REST_Response(
			[
				'success'     => true,
				'chunk_index' => $chunk_index,
			],
			200
		);
	}

	/**
	 * Finalize upload session: assemble chunks and validate payload.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function rest_upload_finalize( WP_REST_Request $request ): WP_REST_Response {
		$params      = $request->get_json_params() ?: [];
		$upload_id   = sanitize_text_field( (string) ( $params['upload_id'] ?? '' ) );
		$target_file = $this->assemble_upload( $upload_id );
		if ( is_wp_error( $target_file ) ) {
			return self::error_response( $target_file );
		}

		$file_hash = hash_file( 'sha256', $target_file );
		if ( false !== $file_hash ) {
			global $wpdb;
			( new Import_Manager() )->maybe_update_schema();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$existing = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT id, created_at FROM {$wpdb->prefix}burst_imports WHERE file_hash = %s AND status IN ('processing', 'completed') ORDER BY id DESC LIMIT 1",
					$file_hash
				),
				ARRAY_A
			);

			if ( ! empty( $existing ) ) {
				$this->cleanup_upload( $upload_id );
				$import_date = date_i18n( get_option( 'date_format', 'Y-m-d' ), (int) $existing['created_at'] );
				return new WP_REST_Response(
					[
						'error' => sprintf(
							/* translators: 1: Import ID, 2: Import date */
							__( 'This file has already been imported (Import #%1$d on %2$s). Duplicate file imports are not allowed to prevent duplicate data.', 'burst-statistics' ),
							(int) $existing['id'],
							$import_date
						),
					],
					400
				);
			}
		}

		return new WP_REST_Response(
			[
				'success'   => true,
				'upload_id' => $upload_id,
				'file_path' => $upload_id,
				'filename'  => basename( $target_file ),
				'filesize'  => filesize( $target_file ),
			],
			200
		);
	}

	/**
	 * Assemble the chunks of an upload session into one file in its sandbox.
	 *
	 * Validates the upload id and the session's file name first. A file name
	 * this instance does not accept removes the sandbox; other failures leave
	 * it for the caller (or the next purge) to clean up.
	 *
	 * @param string $upload_id Upload id from the request, not yet validated.
	 * @return string|\WP_Error Absolute path of the assembled file, or the error with an HTTP status in its data.
	 */
	public function assemble_upload( string $upload_id ): string|\WP_Error {
		$session = $this->read_session( $upload_id );
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		$sandbox_dir = $session['dir'];
		$meta        = $session['meta'];
		$target_file = $session['file'];

		// Assemble chunks into final file.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$out_handle = fopen( $target_file, 'wb' );
		if ( false === $out_handle ) {
			return new \WP_Error( 'burst_upload_target', __( 'Failed to create target file on server.', 'burst-statistics' ), [ 'status' => 500 ] );
		}

		$total_chunks = (int) ( $meta['total_chunks'] ?? 1 );

		for ( $i = 0; $i < $total_chunks; $i++ ) {
			$chunk_path = $sandbox_dir . '/chunk_' . sprintf( '%05d', $i ) . '.part';
			if ( ! file_exists( $chunk_path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				fclose( $out_handle );
				/* translators: %d: chunk index */
				return new \WP_Error( 'burst_upload_missing_chunk', sprintf( __( 'Missing chunk #%d.', 'burst-statistics' ), $i ), [ 'status' => 400 ] );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			$in_handle = fopen( $chunk_path, 'rb' );
			if ( false === $in_handle ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				fclose( $out_handle );
				/* translators: %d: chunk index */
				return new \WP_Error( 'burst_upload_read_chunk', sprintf( __( 'Failed to read chunk #%d.', 'burst-statistics' ), $i ), [ 'status' => 500 ] );
			}
			while ( ! feof( $in_handle ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fread
				fwrite( $out_handle, fread( $in_handle, 65536 ) );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $in_handle );
			wp_delete_file( $chunk_path );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $out_handle );

		return $target_file;
	}

	/**
	 * The assembled file of a finalized upload session, for a step that reads it after finalize.
	 *
	 * Runs the same checks as assemble_upload() on the id and the session's file name.
	 *
	 * Side effect: marks the session as active, so a purge of idle sandboxes keeps it while
	 * its steps run.
	 *
	 * @param string $upload_id Upload id from the request, not yet validated.
	 * @return string|\WP_Error Absolute path of the assembled file, or the error with an HTTP status in its data.
	 */
	public function assembled_file( string $upload_id ): string|\WP_Error {
		$session = $this->read_session( $upload_id );
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		if ( ! is_file( $session['file'] ) ) {
			return new \WP_Error( 'burst_upload_expired', __( 'Upload session expired or invalid.', 'burst-statistics' ), [ 'status' => 400 ] );
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_touch
		@touch( $session['dir'] . '/upload_meta.json' );
		return $session['file'];
	}

	/**
	 * Delete the files of a finished upload, but keep its session with the result.
	 *
	 * A client whose last response was lost asks again; finished_result() then answers with
	 * the result instead of an expired session. The purge of idle sandboxes removes the rest.
	 *
	 * Side effect: replaces the sandbox with one that only holds the session metadata.
	 *
	 * @param string               $upload_id Upload id, already accepted by assembled_file().
	 * @param array<string, mixed> $result    Result to answer with. Mixed: the caller's response fields.
	 */
	public function finish_upload( string $upload_id, array $result ): void {
		$session = $this->read_session( $upload_id );
		if ( is_wp_error( $session ) ) {
			return;
		}
		$this->delete_sandbox( $session['dir'] );
		$meta           = $session['meta'];
		$meta['result'] = $result;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $this->get_upload_dir( $upload_id ) . '/upload_meta.json', (string) wp_json_encode( $meta ) );
	}

	/**
	 * The result finish_upload() stored for a session.
	 *
	 * @param string $upload_id Upload id from the request, not yet validated.
	 * @return array<string, mixed>|null The result, or null when the session is not finished or does not exist. Mixed: the caller's response fields.
	 */
	public function finished_result( string $upload_id ): ?array {
		$session = $this->read_session( $upload_id );
		if ( is_wp_error( $session ) || ! is_array( $session['meta']['result'] ?? null ) ) {
			return null;
		}
		return $session['meta']['result'];
	}

	/**
	 * Validate an upload id and read its session.
	 *
	 * A file name this instance does not accept removes the sandbox.
	 *
	 * @param string $upload_id Upload id from the request, not yet validated.
	 * @return array{dir: string, meta: array<string, mixed>, file: string}|\WP_Error Sandbox, metadata and target file path, or the error with an HTTP status in its data. Mixed: decoded JSON metadata.
	 */
	private function read_session( string $upload_id ): array|\WP_Error {
		if ( ! self::is_valid_upload_id( $upload_id ) ) {
			return new \WP_Error( 'burst_upload_invalid_id', __( 'Invalid upload ID.', 'burst-statistics' ), [ 'status' => 400 ] );
		}

		$sandbox_dir = $this->sandbox_path( $upload_id );
		$meta_file   = $sandbox_dir . '/upload_meta.json';

		if ( ! file_exists( $meta_file ) ) {
			return new \WP_Error( 'burst_upload_expired', __( 'Upload session expired or invalid.', 'burst-statistics' ), [ 'status' => 400 ] );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$meta     = json_decode( (string) file_get_contents( $meta_file ), true ) ?: [];
		$filename = sanitize_file_name( (string) ( $meta['filename'] ?? '' ) );
		if ( ! $this->accepts_file( $filename ) ) {
			$this->cleanup_upload( $upload_id );
			return new \WP_Error( 'burst_upload_file_type', $this->unsupported_file_message(), [ 'status' => 400 ] );
		}

		return [
			'dir'  => $sandbox_dir,
			'meta' => $meta,
			'file' => $sandbox_dir . '/' . $filename,
		];
	}

	/**
	 * Turn an upload error into the REST response the upload client reads.
	 *
	 * @param \WP_Error $error Error with an HTTP status in its data.
	 * @return WP_REST_Response Response with an 'error' message.
	 */
	public static function error_response( \WP_Error $error ): WP_REST_Response {
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;
		return new WP_REST_Response( [ 'error' => $error->get_error_message() ], $status );
	}

	/**
	 * The message for a file this uploader does not accept.
	 *
	 * @return string Translated message.
	 */
	private function unsupported_file_message(): string {
		return 'import' === $this->scope
			? __( 'File format not supported for analytics import.', 'burst-statistics' )
			: __( 'This file type is not supported.', 'burst-statistics' );
	}

	/**
	 * Clean up and remove the sandbox directory for an upload ID.
	 *
	 * @param string $upload_id 32-hex upload identifier.
	 */
	public function cleanup_upload( string $upload_id ): void {
		if ( ! self::is_valid_upload_id( $upload_id ) ) {
			return;
		}
		$this->delete_sandbox( $this->sandbox_path( $upload_id ) );
	}

	/**
	 * Purge sandboxes of uploads without activity for $max_age seconds.
	 *
	 * For cron: an upload abandoned halfway is otherwise only removed when the
	 * next upload starts, which may never happen.
	 *
	 * @param int $max_age Minimum idle time in seconds of a sandbox to delete.
	 */
	public function purge_stale_upload_sandboxes( int $max_age ): void {
		$this->purge_upload_sandboxes( max( 0, $max_age ) );
	}

	/**
	 * Delete the upload sandboxes of this scope that are idle for at least $max_age seconds.
	 *
	 * Only subdirectories whose names consist entirely of hex characters are
	 * treated as sandboxes to avoid accidentally removing unrelated
	 * directories, and a sandbox a running import still reads from is kept:
	 * deleting it would fail that import mid-way.
	 *
	 * @param int $max_age Minimum idle time in seconds; 0 deletes every sandbox.
	 */
	private function purge_upload_sandboxes( int $max_age ): void {
		$base_dir = realpath( rtrim( $this->upload_dir( $this->scope ), '/' ) );
		if ( ! $base_dir || ! is_dir( $base_dir ) ) {
			return;
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$entries = @scandir( $base_dir );
		if ( ! is_array( $entries ) ) {
			return;
		}

		$in_use = $this->sandboxes_in_use();
		foreach ( $entries as $entry ) {
			// Only process 32-char hex directory names (valid upload_id sandboxes).
			$sandbox_dir = $base_dir . DIRECTORY_SEPARATOR . $entry;
			if ( preg_match( '/^[a-f0-9]{32}$/', $entry ) && ! isset( $in_use[ $entry ] ) && $this->sandbox_age( $sandbox_dir ) >= $max_age ) {
				$this->delete_sandbox( $sandbox_dir );
			}
		}
	}

	/**
	 * Seconds since the last activity of an upload session: the newest of its start, from its
	 * metadata, and the modification times of the sandbox and the files in it. A chunk, a step
	 * that reads the upload (see assembled_file()) and a growing unpacked file each count.
	 *
	 * @param string $sandbox_dir Sandbox directory path.
	 * @return int Idle time in seconds.
	 */
	private function sandbox_age( string $sandbox_dir ): int {
		$meta_file = $sandbox_dir . '/upload_meta.json';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors.Discouraged
		$meta   = file_exists( $meta_file ) ? json_decode( (string) @file_get_contents( $meta_file ), true ) : null;
		$latest = max( is_array( $meta ) ? (int) ( $meta['created_at'] ?? 0 ) : 0, (int) filemtime( $sandbox_dir ) );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		foreach ( (array) @scandir( $sandbox_dir ) as $entry ) {
			$path = $sandbox_dir . DIRECTORY_SEPARATOR . $entry;
			if ( is_file( $path ) && ! is_link( $path ) ) {
				$latest = max( $latest, (int) filemtime( $path ) );
			}
		}
		return max( 0, time() - $latest );
	}

	/**
	 * The sandbox ids a running import still reads from: the upload file and
	 * the uncompressed working file of every `processing` row in burst_imports
	 * both live in that upload's sandbox (see Import_Manager::start_import()).
	 * Other scopes have no import rows, so nothing of theirs is in use.
	 *
	 * @return array<string, true> Keyed by 32-hex sandbox id.
	 */
	private function sandboxes_in_use(): array {
		global $wpdb;
		$in_use = [];
		if ( 'import' !== $this->scope ) {
			return $in_use;
		}

		// The table is created on the first import; before that there is nothing in use.
		$suppress = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_col( "SELECT settings FROM {$wpdb->prefix}burst_imports WHERE status = 'processing'" );
		$wpdb->suppress_errors( $suppress );

		foreach ( (array) $rows as $json ) {
			$settings = json_decode( (string) $json, true );
			if ( ! is_array( $settings ) ) {
				continue;
			}
			foreach ( [ 'file_path', 'working_file' ] as $key ) {
				$path = (string) ( $settings[ $key ] ?? '' );
				if ( '' === $path ) {
					continue;
				}
				$sandbox = basename( dirname( $path ) );
				if ( preg_match( '/^[a-f0-9]{32}$/', $sandbox ) ) {
					$in_use[ $sandbox ] = true;
				}
			}
		}

		return $in_use;
	}

	/**
	 * Delete a sandbox directory with everything in it, including the
	 * sub-directories adapters before 3.7.6 extracted archives into (plausible_unpacked,
	 * burst_extracted_{id}), which a flat file delete left behind. Confined to
	 * the base directory of this scope: anything that resolves outside it, or to the
	 * base directory itself, is left alone.
	 *
	 * @param string $sandbox_dir Sandbox directory path.
	 */
	private function delete_sandbox( string $sandbox_dir ): void {
		$base_dir = realpath( rtrim( $this->upload_dir( $this->scope ), '/' ) );
		$real_dir = realpath( $sandbox_dir );

		if ( ! $real_dir || ! $base_dir || $real_dir === $base_dir || ! str_starts_with( $real_dir, $base_dir . DIRECTORY_SEPARATOR ) || ! is_dir( $real_dir ) ) {
			return;
		}

		$this->delete_directory( $real_dir );
	}
}
