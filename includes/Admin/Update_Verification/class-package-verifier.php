<?php
/**
 * Package Verifier.
 *
 * Verifies Ed25519 digital signatures of update packages before installation.
 *
 * @package Burst
 */

namespace Burst\Admin\Update_Verification;

defined( 'ABSPATH' ) || die();

/**
 * Class Package_Verifier
 */
class Package_Verifier {

	/**
	 * Expected format version of the update manifest.
	 *
	 * @var int
	 */
	public const FORMAT_VERSION = 1;

	/**
	 * Expected product name in the update manifest.
	 *
	 * @var string
	 */
	public const PRODUCT_NAME = 'burst-pro';

	/**
	 * Signature prefix to prevent cross-protocol replay attacks.
	 *
	 * @var string
	 */
	public const SIGNATURE_PREFIX = "burst-update-manifest-v1\n";

	/**
	 * First Burst Pro release with a signed manifest. Older versions cannot be verified.
	 *
	 * @var string
	 */
	public const FIRST_SIGNED_VERSION = '3.7.5';

	/**
	 * Versions that can be signed and verified: 3.7.6, 3.7.6.1 or 3.7.6-beta.1. Shared with automation/sign-release.php.
	 *
	 * @var string
	 */
	public const VERSION_PATTERN = '/^\d{1,3}(\.\d{1,3}){1,3}(-[a-z0-9.]{1,20})?$/D';

	/**
	 * Host that serves the signed manifests at signatures/burst-pro/<version>.json.
	 *
	 * Only the downloads CDN: the licensing servers just redirect there, so asking them as well adds a hop and no
	 * fallback. No filter can change it; the manifest is untrusted anyway, the signature is what counts.
	 *
	 * @var string
	 */
	public const MANIFEST_SERVER = 'https://downloads.burst-statistics.com';

	/**
	 * Trusted public keys for update verification: key_id => base64 Ed25519 public key.
	 * No filter, option, or remote source may add to or override this list.
	 *
	 * @var array<string, string>
	 */
	public const PUBLIC_KEYS = [
		'burst-2026-a' => 'jNYIKUkZxor2fZrS1DXlQnyCFiB/YfimIay3dH0maHY=',
		'burst-2026-b' => 'xy+zlV2ZDeks+efV33UT7yU2fiUhffI7tXQK6jyIkyg=',
	];

	/**
	 * Active public keys map for this verifier instance.
	 *
	 * @var array<string, string>
	 */
	private array $public_keys;

	/**
	 * Constructor.
	 *
	 * @param array<string, string>|null $public_keys Optional key map for tests. Defaults to self::PUBLIC_KEYS.
	 */
	public function __construct( ?array $public_keys = null ) {
		$this->public_keys = null !== $public_keys ? $public_keys : self::PUBLIC_KEYS;
	}

	/**
	 * Create the verifier used for update and auto-installer packages.
	 *
	 * The burst_package_verifier filter lets tests inject a verifier with test keys. Anything that is
	 * not a Package_Verifier falls back to the default verifier with the bundled public keys.
	 */
	public static function create(): Package_Verifier {
		$verifier = apply_filters( 'burst_package_verifier', new self() );
		return $verifier instanceof self ? $verifier : new self();
	}

	/**
	 * Fetch the signature manifest for a downloaded package and verify the package against it.
	 *
	 * Fails closed: when the manifest cannot be fetched or does not verify the package, the update is refused.
	 *
	 * Side effect: deletes the downloaded file when verification fails, so a rejected package is not left in the temp directory.
	 *
	 * @param string $zip_path          Absolute path to the downloaded zip file.
	 * @param string $expected_version  Expected version string offered by the updater.
	 * @param string $installed_version Currently installed version string, for the anti-downgrade check.
	 * @param bool   $allow_beta        Whether packages from the beta channel are allowed.
	 * @return bool|\WP_Error True when the package is verified, WP_Error explaining the failure otherwise.
	 */
	public function verify_downloaded_package( string $zip_path, string $expected_version, string $installed_version = '', bool $allow_beta = false ): bool|\WP_Error {
		$version_error = self::check_version_format( $expected_version );
		if ( is_wp_error( $version_error ) ) {
			wp_delete_file( $zip_path );
			return $version_error;
		}

		$signature_data = $this->fetch_signature( $expected_version );
		if ( is_wp_error( $signature_data ) ) {
			wp_delete_file( $zip_path );
			return $signature_data;
		}

		$result = $this->verify( $zip_path, $signature_data, $expected_version, $installed_version, $allow_beta );
		if ( true !== $result ) {
			wp_delete_file( $zip_path );
		}

		return $result;
	}

	/**
	 * Check that an offered version is a plain version string, like 3.7.6 or 3.7.6-beta.1.
	 *
	 * The offered version comes from the licensing server's update response. It becomes part of the manifest URL
	 * and of error messages, which the upgrader prints as HTML, so anything else is rejected without repeating it.
	 * automation/sign-release.php accepts the same versions, so every signed version passes.
	 *
	 * @param string $version Offered version.
	 * @return true|\WP_Error True for a plain version string.
	 */
	public static function check_version_format( string $version ): bool|\WP_Error {
		if ( 1 === preg_match( self::VERSION_PATTERN, $version ) ) {
			return true;
		}

		return new \WP_Error(
			'burst_update_invalid_version',
			__( 'The offered update version is not a valid version number, so the update package cannot be verified.', 'burst-statistics' )
		);
	}

	/**
	 * Fetch the signature envelope for a given version from the manifest server.
	 *
	 * The envelope is returned unverified: verify() decides whether it can be trusted, so a compromised server can
	 * withhold a manifest but not forge one.
	 *
	 * @param string $version The version string, e.g. '3.7.5'.
	 * @return array<string, mixed>|\WP_Error Parsed JSON envelope on success, WP_Error on failure.
	 */
	public function fetch_signature( string $version ): array|\WP_Error {
		$endpoint = self::MANIFEST_SERVER . '/signatures/burst-pro/' . rawurlencode( $version ) . '.json';

		// wp_safe_remote_get() also validates every redirect target, so a compromised server cannot send each
		// updating site to an internal address.
		$response = wp_safe_remote_get(
			$endpoint,
			[
				'timeout'   => 15,
				'sslverify' => true,
			]
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$response_code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $response_code ) {
			return new \WP_Error(
				'burst_signature_fetch_failed',
				sprintf(
					/* translators: %d: HTTP response code */
					__( 'Could not fetch signature manifest (HTTP %d).', 'burst-statistics' ),
					$response_code
				)
			);
		}

		/**
		 * Decoded JSON payload from server.
		 *
		 * @var mixed $data Explained: json_decode returns mixed depending on input JSON.
		 */
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return new \WP_Error(
				'burst_signature_invalid_json',
				__( 'Signature manifest response was not valid JSON.', 'burst-statistics' )
			);
		}

		return $data;
	}

	/**
	 * Remove the downloaded file from an earlier upgrader_pre_download error, so the upgrader cannot install it.
	 *
	 * With signature checks on, download_url() returns a "softfail" WP_Error that carries the downloaded file in its
	 * softfail-filename data, and WP_Upgrader::run() installs that file anyway. For Burst Pro no file may reach the
	 * upgrader without passing verify().
	 *
	 * Side effect: deletes that file.
	 *
	 * @param \WP_Error $error Error returned by an earlier upgrader_pre_download filter.
	 * @return \WP_Error The same error code and message, without data.
	 */
	public static function discard_softfail_file( \WP_Error $error ): \WP_Error {
		$file = $error->get_error_data( 'softfail-filename' );
		if ( is_string( $file ) && '' !== $file ) {
			wp_delete_file( $file );
		}

		return new \WP_Error( $error->get_error_code(), $error->get_error_message() );
	}

	/**
	 * Get the local package file to verify for an upgrader_pre_download call.
	 *
	 * A file an earlier filter already downloaded is verified like our own download: skipping it would let any
	 * plugin that handles downloads switch verification off.
	 *
	 * Side effect: downloads the package to a temporary file when no earlier filter did.
	 *
	 * @param mixed  $reply   Explained: the upgrader_pre_download reply of earlier filters (false, a file path, or anything else a filter returned).
	 * @param string $package The package URL.
	 * @return string|\WP_Error Path of the local package file.
	 */
	public static function get_package_file( mixed $reply, string $package ): string|\WP_Error {
		if ( is_string( $reply ) && '' !== $reply ) {
			return $reply;
		}

		if ( false !== $reply ) {
			return new \WP_Error(
				'burst_update_unexpected_reply',
				__( 'Another plugin handled the update download in a way that cannot be verified.', 'burst-statistics' )
			);
		}

		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		return download_url( $package );
	}

	/**
	 * Verify an update zip package against a signature manifest.
	 *
	 * @param string               $zip_path          Absolute path to the downloaded zip file.
	 * @param array<string, mixed> $signature_data    Decoded envelope containing base64 manifest and signature.
	 * @param string               $expected_version  Expected version string offered by updater.
	 * @param string               $installed_version Currently installed version string, for anti-downgrade check.
	 * @param bool                 $allow_beta        Whether packages from the beta channel are allowed.
	 * @return bool|\WP_Error True on success, WP_Error explaining verification failure.
	 */
	public function verify( string $zip_path, array $signature_data, string $expected_version, string $installed_version = '', bool $allow_beta = false ): bool|\WP_Error {
		// 1. Envelope format and base64 decoding.
		if ( empty( $signature_data['manifest'] ) || ! is_string( $signature_data['manifest'] ) || empty( $signature_data['signature'] ) || ! is_string( $signature_data['signature'] ) ) {
			return new \WP_Error(
				'burst_signature_missing_envelope',
				__( 'Signature data is missing manifest or signature envelope.', 'burst-statistics' )
			);
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$manifest_raw = base64_decode( $signature_data['manifest'], true );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$signature_raw = base64_decode( $signature_data['signature'], true );

		if ( false === $manifest_raw || false === $signature_raw ) {
			return new \WP_Error(
				'burst_signature_invalid_base64',
				__( 'Manifest or signature could not be base64-decoded.', 'burst-statistics' )
			);
		}

		// 2. Decode manifest JSON.
		/**
		 * Decoded manifest array.
		 *
		 * @var mixed $manifest Explained: json_decode returns mixed depending on input JSON.
		 */
		$manifest = json_decode( $manifest_raw, true );
		if ( ! is_array( $manifest ) ) {
			return new \WP_Error(
				'burst_manifest_invalid_json',
				__( 'Decoded manifest is not valid JSON.', 'burst-statistics' )
			);
		}

		// 3. Look up key_id in public keys list.
		$key_id = isset( $manifest['key_id'] ) && is_string( $manifest['key_id'] ) ? $manifest['key_id'] : '';
		if ( '' === $key_id || ! isset( $this->public_keys[ $key_id ] ) ) {
			return new \WP_Error(
				'burst_signature_unknown_key',
				__( 'Unknown signing key ID.', 'burst-statistics' )
			);
		}

		$public_key_b64 = $this->public_keys[ $key_id ];
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$public_key_raw = base64_decode( $public_key_b64, true );

		if ( false === $public_key_raw || strlen( $public_key_raw ) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES ) {
			return new \WP_Error(
				'burst_signature_invalid_public_key',
				__( 'Public key is invalid.', 'burst-statistics' )
			);
		}

		if ( strlen( $signature_raw ) !== SODIUM_CRYPTO_SIGN_BYTES ) {
			return new \WP_Error(
				'burst_signature_invalid',
				__( 'Package signature verification failed.', 'burst-statistics' )
			);
		}

		// 4. Verify Ed25519 signature over exact manifest bytes with prefix.
		$signed_payload = self::SIGNATURE_PREFIX . $manifest_raw;
		try {
			$verified = sodium_crypto_sign_verify_detached( $signature_raw, $signed_payload, $public_key_raw );
		} catch ( \SodiumException $e ) {
			$verified = false;
		}

		if ( ! $verified ) {
			return new \WP_Error(
				'burst_signature_invalid',
				__( 'Package signature verification failed.', 'burst-statistics' )
			);
		}

		// 5. Validate manifest fields.
		if ( ! isset( $manifest['format'] ) || (int) $manifest['format'] !== self::FORMAT_VERSION ) {
			return new \WP_Error(
				'burst_manifest_unsupported_format',
				__( 'Unsupported manifest format version.', 'burst-statistics' )
			);
		}

		if ( ! isset( $manifest['product'] ) || self::PRODUCT_NAME !== $manifest['product'] ) {
			return new \WP_Error(
				'burst_manifest_unsupported_product',
				__( 'Manifest product does not match Burst Pro.', 'burst-statistics' )
			);
		}

		$channel = isset( $manifest['channel'] ) && is_string( $manifest['channel'] ) ? $manifest['channel'] : '';
		if ( 'beta' === $channel ) {
			if ( ! $allow_beta ) {
				return new \WP_Error(
					'burst_manifest_channel_not_allowed',
					__( 'Beta channel package not allowed on this site.', 'burst-statistics' )
				);
			}
		} elseif ( 'stable' !== $channel ) {
			return new \WP_Error(
				'burst_manifest_unknown_channel',
				__( 'Manifest channel is not supported.', 'burst-statistics' )
			);
		}

		$manifest_version = isset( $manifest['version'] ) && is_string( $manifest['version'] ) ? $manifest['version'] : '';
		if ( '' === $manifest_version ) {
			return new \WP_Error(
				'burst_manifest_invalid_version',
				__( 'Manifest version is missing.', 'burst-statistics' )
			);
		}

		if ( $manifest_version !== $expected_version ) {
			return new \WP_Error(
				'burst_manifest_version_mismatch',
				sprintf(
					/* translators: 1: manifest version, 2: expected version */
					__( 'Manifest version %1$s does not match expected version %2$s.', 'burst-statistics' ),
					esc_html( $manifest_version ),
					esc_html( $expected_version )
				)
			);
		}

		if ( '' !== $installed_version && version_compare( $manifest_version, $installed_version, '<=' ) ) {
			return new \WP_Error(
				'burst_manifest_version_downgrade',
				sprintf(
					/* translators: 1: manifest version, 2: installed version */
					__( 'Manifest version %1$s is not newer than installed version %2$s.', 'burst-statistics' ),
					esc_html( $manifest_version ),
					esc_html( $installed_version )
				)
			);
		}

		// 6. Check downloaded zip file existence, size, and SHA-256 hash.
		if ( ! file_exists( $zip_path ) || ! is_readable( $zip_path ) ) {
			return new \WP_Error(
				'burst_package_file_missing',
				__( 'Downloaded package file not found.', 'burst-statistics' )
			);
		}

		$expected_size = isset( $manifest['size'] ) ? (int) $manifest['size'] : 0;
		if ( 0 === $expected_size && isset( $manifest['package']['size'] ) ) {
			$expected_size = (int) $manifest['package']['size'];
		}
		$actual_size = (int) filesize( $zip_path );
		if ( $actual_size !== $expected_size ) {
			return new \WP_Error(
				'burst_package_size_mismatch',
				sprintf(
					/* translators: 1: expected size in bytes, 2: actual size in bytes */
					__( 'Package size mismatch: expected %1$d bytes, got %2$d bytes.', 'burst-statistics' ),
					$expected_size,
					$actual_size
				)
			);
		}

		$expected_sha256 = isset( $manifest['sha256'] ) && is_string( $manifest['sha256'] ) ? $manifest['sha256'] : '';
		if ( '' === $expected_sha256 && isset( $manifest['package']['sha256'] ) && is_string( $manifest['package']['sha256'] ) ) {
			$expected_sha256 = $manifest['package']['sha256'];
		}
		$actual_sha256 = hash_file( 'sha256', $zip_path );
		if ( false === $actual_sha256 || ! hash_equals( strtolower( $expected_sha256 ), strtolower( $actual_sha256 ) ) ) {
			return new \WP_Error(
				'burst_package_hash_mismatch',
				__( 'Package SHA-256 hash mismatch.', 'burst-statistics' )
			);
		}

		return true;
	}
}
