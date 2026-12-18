<?php
namespace Burst\Admin\Search_Console;

use Burst\Traits\Helper;

defined( 'ABSPATH' ) || die();

/**
 * Google Search Console credential source backed by a Google Cloud service
 * account JSON key.
 *
 * Validates uploaded/pasted service account JSON, encrypts credentials at rest
 * in a non-autoloaded option, signs RS256 JWT assertions with OpenSSL, and
 * exchanges them directly with Google's fixed token endpoint without using the
 * Burst OAuth relay.
 */
class Service_Account_Store {
	use Helper;
	use Credential_Crypto;
	use Credential_Option;

	/**
	 * Option holding the encrypted service account credentials and cached access
	 * token. Autoload is off and the option name is listed in
	 * Debug::REDACTED_OPTIONS.
	 */
	private const OPTION = 'burst_gsc_service_account';

	/**
	 * Fixed Google OAuth token endpoint (and JWT audience). Never derived from
	 * the JSON key's token_uri field to prevent SSRF.
	 */
	private const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

	/**
	 * Read-only Search Console scope requested in JWT assertions.
	 */
	private const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

	/**
	 * OAuth 2.0 JWT bearer grant type (RFC 7523).
	 */
	private const GRANT_TYPE = 'urn:ietf:params:oauth:grant-type:jwt-bearer';

	/**
	 * JWT lifetime in seconds (Google's maximum is 3600).
	 */
	private const JWT_TTL = 3600;

	/**
	 * Seconds the JWT `iat` claim is backdated, so a server clock that runs a
	 * little fast does not produce a token Google considers issued in the future.
	 */
	private const CLOCK_SKEW = 60;

	/**
	 * Defensive cap on service account JSON payload size (64 KB).
	 */
	private const MAX_JSON_BYTES = 65536;

	/**
	 * OAuth error codes indicating the service account key itself was rejected.
	 */
	private const TERMINAL_ERRORS = [
		'invalid_grant',
		'invalid_client',
		'unauthorized_client',
	];

	/**
	 * Whether a service account credential record is stored on this site.
	 */
	public function has_credentials(): bool {
		$data = $this->raw();
		return ! empty( $data['private_key'] ) && ! empty( $data['client_email'] );
	}

	/**
	 * Connection state for the UI. Never returns key or token material.
	 *
	 * @return string One of: connected, disconnected, needs-reconnect.
	 */
	public function status(): string {
		if ( ! $this->has_credentials() ) {
			return 'disconnected';
		}

		$data = $this->raw();
		return empty( $data['needs_reconnect'] ) ? 'connected' : 'needs-reconnect';
	}

	/**
	 * Return a valid access token, minting a fresh one via RS256 JWT assertion
	 * when absent or expired. Returns null when unconfigured or unusable.
	 */
	public function get_access_token(): ?string {
		$data = $this->raw();
		if ( empty( $data['private_key'] ) || empty( $data['client_email'] ) || ! empty( $data['needs_reconnect'] ) ) {
			return null;
		}

		if ( ! empty( $data['access_token'] ) && isset( $data['expires_at'] ) && time() < (int) $data['expires_at'] ) {
			$token = $this->decrypt( (string) $data['access_token'] );
			if ( '' !== $token ) {
				return $token;
			}
		}

		if ( ! $this->refresh() ) {
			return null;
		}

		$data  = $this->raw();
		$token = ! empty( $data['access_token'] ) ? $this->decrypt( (string) $data['access_token'] ) : '';
		return '' !== $token ? $token : null;
	}

	/**
	 * Mint and store a new access token from the stored private key.
	 */
	public function refresh(): bool {
		$data         = $this->raw();
		$client_email = isset( $data['client_email'] ) ? (string) $data['client_email'] : '';
		$private_key  = ! empty( $data['private_key'] ) ? $this->decrypt( (string) $data['private_key'] ) : '';

		if ( '' === $client_email || '' === $private_key ) {
			$this->flag_needs_reconnect();
			return false;
		}

		$exchange = $this->exchange_credentials( $client_email, $private_key );
		if ( ! $exchange['ok'] ) {
			if ( ! empty( $exchange['terminal'] ) ) {
				$this->flag_needs_reconnect();
			}
			return false;
		}

		return $this->store( $client_email, (string) $data['private_key'], $exchange['tokens'] );
	}

	/**
	 * Validate raw service account JSON, verify it can obtain an access token
	 * from Google, and store the encrypted credentials + initial token.
	 *
	 * @param string $raw_json Raw service account key JSON.
	 * @return array{ok:bool,error?:string,message?:string} Validation or connection outcome.
	 */
	public function save_and_connect( string $raw_json ): array {
		$parsed = $this->validate_and_parse( $raw_json );
		if ( ! $parsed['ok'] ) {
			return $parsed;
		}

		$encrypted_key = $this->encrypt( $parsed['private_key'] );
		if ( '' === $encrypted_key ) {
			return [
				'ok'      => false,
				'error'   => 'encryption_failed',
				'message' => __( 'Could not encrypt the service account key on this site.', 'burst-statistics' ),
			];
		}

		$exchange = $this->exchange_credentials( $parsed['client_email'], $parsed['private_key'] );
		if ( ! $exchange['ok'] ) {
			return [
				'ok'      => false,
				'error'   => $exchange['error'],
				'message' => $exchange['message'],
			];
		}

		if ( ! $this->store( $parsed['client_email'], $encrypted_key, $exchange['tokens'] ) ) {
			return [
				'ok'      => false,
				'error'   => 'storage_failed',
				'message' => __( 'Could not store the service account credentials.', 'burst-statistics' ),
			];
		}

		return [ 'ok' => true ];
	}

	/**
	 * Validate a service account JSON payload without making network calls.
	 *
	 * Enforces:
	 * - JSON object within the defensive size cap
	 * - type === 'service_account'
	 * - valid non-empty client_email
	 * - valid RSA private_key accepted by OpenSSL
	 * - ignores token_uri completely to prevent SSRF
	 *
	 * @param string $raw_json Raw JSON string.
	 * @return array{ok:bool,client_email?:string,private_key?:string,error?:string,message?:string} Parsed credentials or validation error.
	 */
	public function validate_and_parse( string $raw_json ): array {
		if ( ! function_exists( 'openssl_sign' ) || ! function_exists( 'openssl_pkey_get_private' ) ) {
			return [
				'ok'      => false,
				'error'   => 'openssl_unavailable',
				'message' => __( 'The PHP OpenSSL extension is required to use a Google service account key.', 'burst-statistics' ),
			];
		}

		$trimmed = trim( $raw_json );
		if ( '' === $trimmed ) {
			return [
				'ok'      => false,
				'error'   => 'empty_json',
				'message' => __( 'Paste or upload your Google service account JSON key first.', 'burst-statistics' ),
			];
		}

		if ( strlen( $trimmed ) > self::MAX_JSON_BYTES ) {
			return [
				'ok'      => false,
				'error'   => 'json_too_large',
				'message' => __( 'The uploaded JSON key is too large.', 'burst-statistics' ),
			];
		}

		$decoded = json_decode( $trimmed, true );
		if ( ! is_array( $decoded ) ) {
			return [
				'ok'      => false,
				'error'   => 'invalid_json',
				'message' => __( 'The service account key must be valid JSON.', 'burst-statistics' ),
			];
		}

		if ( ! isset( $decoded['type'] ) || 'service_account' !== $decoded['type'] ) {
			return [
				'ok'      => false,
				'error'   => 'invalid_type',
				'message' => __( 'The JSON key must have "type" set to "service_account".', 'burst-statistics' ),
			];
		}

		$raw_email    = isset( $decoded['client_email'] ) && is_string( $decoded['client_email'] ) ? trim( $decoded['client_email'] ) : '';
		$client_email = false !== filter_var( $raw_email, FILTER_VALIDATE_EMAIL ) ? sanitize_email( $raw_email ) : '';
		if ( '' === $client_email ) {
			return [
				'ok'      => false,
				'error'   => 'missing_client_email',
				'message' => __( 'The service account JSON must contain a valid "client_email".', 'burst-statistics' ),
			];
		}

		$private_key = isset( $decoded['private_key'] ) && is_string( $decoded['private_key'] ) ? trim( $decoded['private_key'] ) : '';
		if ( '' === $private_key ) {
			return [
				'ok'      => false,
				'error'   => 'missing_private_key',
				'message' => __( 'The service account JSON must contain a "private_key".', 'burst-statistics' ),
			];
		}

		$key_resource = openssl_pkey_get_private( $private_key );
		if ( false === $key_resource ) {
			return [
				'ok'      => false,
				'error'   => 'invalid_private_key',
				'message' => __( 'The private key in the service account JSON could not be read.', 'burst-statistics' ),
			];
		}

		if ( function_exists( 'openssl_pkey_get_details' ) ) {
			$details = openssl_pkey_get_details( $key_resource );
			if ( ! is_array( $details ) || OPENSSL_KEYTYPE_RSA !== ( $details['type'] ?? -1 ) ) {
				return [
					'ok'      => false,
					'error'   => 'invalid_key_type',
					'message' => __( 'The service account private key must be an RSA key.', 'burst-statistics' ),
				];
			}
		}

		return [
			'ok'           => true,
			'client_email' => $client_email,
			'private_key'  => $private_key,
		];
	}

	/**
	 * Build an RS256-signed JWT assertion for Google's OAuth 2.0 jwt-bearer flow.
	 *
	 * @param string   $client_email Service account client_email.
	 * @param string   $private_key  PEM-encoded RSA private key.
	 * @param int|null $issued_at    Optional `iat` claim for deterministic testing. Defaults to
	 *                               the current time minus CLOCK_SKEW.
	 * @return string|null Compact JWS string, or null when signing fails.
	 */
	public function build_jwt_assertion( string $client_email, string $private_key, ?int $issued_at = null ): ?string {
		if ( ! function_exists( 'openssl_sign' ) || ! function_exists( 'openssl_pkey_get_private' ) ) {
			return null;
		}

		$key_resource = openssl_pkey_get_private( $private_key );
		if ( false === $key_resource ) {
			return null;
		}

		$now    = $issued_at ?? time() - self::CLOCK_SKEW;
		$header = wp_json_encode(
			[
				'alg' => 'RS256',
				'typ' => 'JWT',
			]
		);
		$claims = wp_json_encode(
			[
				'iss'   => $client_email,
				'scope' => self::SCOPE,
				'aud'   => self::TOKEN_ENDPOINT,
				'iat'   => $now,
				'exp'   => $now + self::JWT_TTL,
			]
		);

		if ( false === $header || false === $claims ) {
			return null;
		}

		$signing_input = $this->base64url_encode( $header ) . '.' . $this->base64url_encode( $claims );
		$signature     = '';
		if ( ! openssl_sign( $signing_input, $signature, $key_resource, OPENSSL_ALGO_SHA256 ) ) {
			return null;
		}

		return $signing_input . '.' . $this->base64url_encode( $signature );
	}

	/**
	 * Encode bytes using URL-safe Base64 without padding (RFC 7515 / RFC 7519).
	 */
	private function base64url_encode( string $data ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required by JWT JWS serialization, not obfuscation.
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}

	/**
	 * Delete stored service account credentials locally.
	 *
	 * @return bool True if the credentials were deleted or already absent; false on DB failure.
	 */
	public function delete(): bool {
		return $this->delete_credential_option( self::OPTION );
	}

	/**
	 * Resolve the Google OAuth token endpoint. Uses the fixed constant endpoint;
	 * overridable only via the BURST_GSC_TOKEN_URL PHP constant for local/E2E tests.
	 */
	public static function token_endpoint(): string {
		$endpoint = ( defined( 'BURST_GSC_TOKEN_URL' ) && '' !== BURST_GSC_TOKEN_URL )
			? BURST_GSC_TOKEN_URL
			: self::TOKEN_ENDPOINT;
		return esc_url_raw( $endpoint );
	}

	/**
	 * Sign a JWT and exchange it for an access token at the fixed token endpoint.
	 *
	 * @param string $client_email Service account client_email.
	 * @param string $private_key  Decrypted PEM private key.
	 * @return array{ok:bool,tokens?:array,error?:string,message?:string,terminal?:bool} Exchange outcome.
	 */
	private function exchange_credentials( string $client_email, string $private_key ): array {
		$assertion = $this->build_jwt_assertion( $client_email, $private_key );
		if ( null === $assertion ) {
			return [
				'ok'       => false,
				'terminal' => false,
				'error'    => 'signing_failed',
				'message'  => __( 'Could not sign the service account authentication request.', 'burst-statistics' ),
			];
		}

		$endpoint = self::token_endpoint();
		$args     = [
			'timeout'   => 25,
			'sslverify' => true,
			'body'      => [
				'grant_type' => self::GRANT_TYPE,
				'assertion'  => $assertion,
			],
		];
		$started  = microtime( true );
		$response = wp_remote_post( $endpoint, $args );
		$context  = [
			'request'     => [
				'method'     => 'POST',
				'url'        => $endpoint,
				'timeout'    => $args['timeout'],
				'grant_type' => 'jwt-bearer',
			],
			'duration_ms' => (int) round( ( microtime( true ) - $started ) * 1000 ),
		];

		if ( is_wp_error( $response ) ) {
			self::error_log( 'GSC service account token request failed: ' . $response->get_error_message() );
			( new Diagnostic_Logs() )->add_remote_result( 'sa.token', $response, $context );
			return [
				'ok'       => false,
				'terminal' => false,
				'error'    => 'network_error',
				'message'  => __( 'Could not reach Google to verify the service account key. Check your server’s internet connection and try again.', 'burst-statistics' ),
			];
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $decoded ) ) {
			$decoded = [];
		}
		( new Diagnostic_Logs() )->add_remote_result( 'sa.token', $response, $context );

		if ( 200 === $code && ! empty( $decoded['access_token'] ) ) {
			return [
				'ok'     => true,
				'tokens' => $decoded,
			];
		}

		$oauth_error = isset( $decoded['error'] ) && is_scalar( $decoded['error'] )
			? sanitize_key( (string) $decoded['error'] )
			: '';

		if ( 400 === $code && $this->is_clock_error( $decoded ) ) {
			// The key is fine; the server clock is off. Not terminal, so a later
			// refresh can succeed once the clock is corrected.
			self::error_log( 'GSC service account token request rejected: the server clock is out of sync.' );
			return [
				'ok'       => false,
				'terminal' => false,
				'error'    => 'clock_skew',
				'message'  => __( 'Google rejected the request because this server’s clock is out of sync. Ask your host to sync the server time, then try again.', 'burst-statistics' ),
			];
		}

		if ( 400 === $code && in_array( $oauth_error, self::TERMINAL_ERRORS, true ) ) {
			return [
				'ok'       => false,
				'terminal' => true,
				'error'    => $oauth_error,
				'message'  => __( 'Google rejected the service account key. Check that the key is active in Google Cloud and that the Search Console API is enabled.', 'burst-statistics' ),
			];
		}

		self::error_log( 'GSC service account token request returned HTTP ' . $code );
		return [
			'ok'       => false,
			'terminal' => false,
			'error'    => '' !== $oauth_error ? $oauth_error : 'token_exchange_failed',
			'message'  => __( 'Google did not return an access token for this service account key. Please try again.', 'burst-statistics' ),
		];
	}

	/**
	 * Whether Google rejected the JWT for its `iat`/`exp` timeframe. Google
	 * reports this as `invalid_grant`, the same code as a deleted or disabled
	 * key, so only the description tells a clock problem apart.
	 *
	 * @param array $decoded Decoded token error response.
	 * @return bool True when Google rejected the JWT timeframe, not the key.
	 */
	private function is_clock_error( array $decoded ): bool {
		if ( 'invalid_grant' !== ( $decoded['error'] ?? '' ) || ! isset( $decoded['error_description'] ) || ! is_string( $decoded['error_description'] ) ) {
			return false;
		}

		$description = strtolower( $decoded['error_description'] );
		return str_contains( $description, 'timeframe' ) || str_contains( $description, 'iat and exp' );
	}

	/**
	 * Persist the encrypted private key and encrypted access token with autoload off.
	 *
	 * @param string $client_email  Sanitized service account client_email.
	 * @param string $encrypted_key Already-encrypted PEM private key.
	 * @param array  $tokens        Decoded Google token response.
	 * @return bool False when encryption fails (nothing persisted).
	 */
	private function store( string $client_email, string $encrypted_key, array $tokens ): bool {
		if ( '' === $encrypted_key ) {
			return false;
		}

		$access     = isset( $tokens['access_token'] ) ? (string) $tokens['access_token'] : '';
		$access_enc = '' !== $access ? $this->encrypt( $access ) : '';
		if ( '' !== $access && '' === $access_enc ) {
			return false;
		}

		$expires_in = isset( $tokens['expires_in'] ) ? (int) $tokens['expires_in'] : self::JWT_TTL;

		update_option(
			self::OPTION,
			[
				'client_email'    => $client_email,
				'private_key'     => $encrypted_key,
				'access_token'    => $access_enc,
				'expires_at'      => time() + $expires_in - 60,
				'needs_reconnect' => false,
			],
			false
		);

		return true;
	}

	/**
	 * Raw stored credential array.
	 */
	private function raw(): array {
		$data = get_option( self::OPTION, [] );
		return is_array( $data ) ? $data : [];
	}

	/**
	 * Mark stored service account credentials as needing reconnection.
	 */
	private function flag_needs_reconnect(): void {
		$data = $this->raw();
		if ( empty( $data ) ) {
			return;
		}
		$data['needs_reconnect'] = true;
		update_option( self::OPTION, $data, false );
	}
}
