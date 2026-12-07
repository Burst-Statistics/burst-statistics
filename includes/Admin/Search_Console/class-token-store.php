<?php
namespace Burst\Admin\Search_Console;

use Burst\Traits\Helper;

defined( 'ABSPATH' ) || die();

/**
 * Stores and refreshes Google Search Console OAuth tokens.
 *
 * Both the access and refresh tokens are encrypted at rest in a single
 * non-autoloaded option. Tokens are never exposed to the browser; only
 * the connection state is. All token HTTP (code exchange, refresh, revoke) runs
 * through the Burst relay, which injects the client credentials.
 */
class Token_Store {
	use Helper;

	/**
	 * Option holding the encrypted token set. Autoload is off.
	 */
	private const OPTION = 'burst_gsc_tokens';

	/**
	 * Guards the weak-key fallback warning so it logs at most once per request.
	 */
	private static bool $key_fallback_warned = false;

	/**
	 * Exchange an authorization code for a token set (PKCE flow).
	 *
	 * @param string $code     The authorization code returned by Google.
	 * @param string $verifier The PKCE code verifier minted at connect time.
	 */
	public function exchange_code( string $code, string $verifier ): bool {
		$response = $this->request_token(
			[
				'grant_type'    => 'authorization_code',
				'code'          => $code,
				'code_verifier' => $verifier,
			]
		);

		if ( null === $response || empty( $response['access_token'] ) ) {
			return false;
		}

		return $this->store( $response );
	}

	/**
	 * Return a valid access token, refreshing transparently when expired.
	 * Returns null when disconnected or when a reconnect is required.
	 */
	public function get_access_token(): ?string {
		$data = $this->raw();
		if ( empty( $data['refresh_token'] ) || ! empty( $data['needs_reconnect'] ) ) {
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
	 * Refresh the access token. The original refresh token is preserved because
	 * a refresh grant returns none. A dead refresh token flags a reconnect.
	 */
	public function refresh(): bool {
		$refresh = $this->get_refresh_token();
		if ( '' === $refresh ) {
			$this->flag_needs_reconnect();
			return false;
		}

		$response = $this->request_token(
			[
				'grant_type'    => 'refresh_token',
				'refresh_token' => $refresh,
			]
		);

		// Network error / rate limit / 5xx: transient, leave the connection intact.
		if ( null === $response ) {
			return false;
		}

		// Only invalid_grant (refresh token revoked / expired) is terminal and
		// must force a reconnect. Any other OAuth error (e.g. a transient
		// invalid_request from a relay hiccup) leaves the still-valid refresh
		// token in place so a later refresh can recover.
		if ( isset( $response['error'] ) && 'invalid_grant' === $response['error'] ) {
			$this->flag_needs_reconnect( 'invalid_grant' );
			return false;
		}

		// Any other error, or a response missing the access token: transient,
		// leave the connection intact.
		if ( ! empty( $response['error'] ) || empty( $response['access_token'] ) ) {
			return false;
		}

		return $this->store( $response );
	}

	/**
	 * Revoke the stored refresh token at Google.
	 *
	 * Google grants are scoped per Google account and OAuth client, so calling
	 * this revokes access for every site sharing the same Google account.
	 *
	 * @return bool True when the token was revoked, already invalid at Google,
	 *              or absent locally; false on a transient failure, or when a
	 *              token is stored but can no longer be decrypted.
	 */
	public function revoke(): bool {
		$data = $this->raw();
		if ( empty( $data['refresh_token'] ) ) {
			return true;
		}

		// A stored token that no longer decrypts (changed salts or key) cannot be
		// sent to Google, so nothing is revoked and the caller must not claim so.
		$refresh = $this->get_refresh_token();
		if ( '' === $refresh ) {
			return false;
		}

		$endpoint = 'https://oauth2.googleapis.com/revoke';
		$args     = [
			'timeout'   => 25,
			'sslverify' => true,
			'body'      => [ 'token' => $refresh ],
		];
		$started  = microtime( true );
		$response = wp_remote_post(
			$endpoint,
			$args
		);
		$this->log_remote_result(
			'oauth.revoke',
			$response,
			[
				'request'     => [
					'method'  => 'POST',
					'url'     => $endpoint,
					'timeout' => $args['timeout'],
				],
				'duration_ms' => (int) round( ( microtime( true ) - $started ) * 1000 ),
			]
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 === $code ) {
			return true;
		}

		// Google returns 400 invalid_token when the grant was already revoked or expired.
		if ( 400 === $code ) {
			$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( is_array( $decoded ) && 'invalid_token' === ( $decoded['error'] ?? '' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Delete the stored token set.
	 *
	 * @return bool True if the token option was deleted or already absent; false on DB failure.
	 */
	public function delete(): bool {
		if ( false === get_option( self::OPTION ) ) {
			return true;
		}
		$deleted = delete_option( self::OPTION );
		if ( ! $deleted ) {
			// WordPress core adds the option to `notoptions` before checking $wpdb->delete(),
			// so undo that cache entry when the DB delete fails to keep get_option() accurate.
			$notoptions = wp_cache_get( 'notoptions', 'options' );
			if ( is_array( $notoptions ) && isset( $notoptions[ self::OPTION ] ) ) {
				unset( $notoptions[ self::OPTION ] );
				wp_cache_set( 'notoptions', $notoptions, 'options' );
			}
			wp_cache_delete( self::OPTION, 'options' );
		}
		return $deleted;
	}

	/**
	 * Connection state for the UI. Never returns token material.
	 *
	 * @return string One of: connected, disconnected, needs-reconnect.
	 */
	public function status(): string {
		$data = $this->raw();
		if ( empty( $data['refresh_token'] ) ) {
			return 'disconnected';
		}
		return empty( $data['needs_reconnect'] ) ? 'connected' : 'needs-reconnect';
	}

	/**
	 * Reason the connection requires a reconnect (e.g. invalid_grant), or '' when none is stored.
	 */
	public function reconnect_reason(): string {
		$data = $this->raw();
		if ( empty( $data['refresh_token'] ) || empty( $data['needs_reconnect'] ) ) {
			return '';
		}
		return sanitize_key( (string) ( $data['reconnect_reason'] ?? '' ) );
	}

	/**
	 * Persist a token set. Both tokens are stored encrypted; a refresh grant
	 * carries no refresh token, so the previously stored (encrypted) refresh
	 * value is retained.
	 *
	 * @param array $tokens Decoded token response from the relay.
	 * @return bool False when a token could not be encrypted (nothing is stored).
	 */
	private function store( array $tokens ): bool {
		$existing = $this->raw();

		if ( isset( $tokens['refresh_token'] ) && '' !== (string) $tokens['refresh_token'] ) {
			$refresh_enc = $this->encrypt( (string) $tokens['refresh_token'] );
			if ( '' === $refresh_enc ) {
				// Encryption failed; refuse to persist a token we cannot protect.
				return false;
			}
		} else {
			$refresh_enc = (string) ( $existing['refresh_token'] ?? '' );
		}

		$access     = isset( $tokens['access_token'] ) ? (string) $tokens['access_token'] : '';
		$access_enc = '' !== $access ? $this->encrypt( $access ) : '';
		if ( '' !== $access && '' === $access_enc ) {
			// Encryption failed; refuse to persist a token we cannot protect.
			return false;
		}

		$expires_in = isset( $tokens['expires_in'] ) ? (int) $tokens['expires_in'] : 3600;

		update_option(
			self::OPTION,
			[
				'access_token'    => $access_enc,
				'refresh_token'   => $refresh_enc,
				'expires_at'      => time() + $expires_in - 60,
				'scope'           => isset( $tokens['scope'] ) ? (string) $tokens['scope'] : '',
				'needs_reconnect' => false,
			],
			false
		);

		return true;
	}

	/**
	 * Raw stored token array (refresh token still encrypted).
	 */
	private function raw(): array {
		$data = get_option( self::OPTION, [] );
		return is_array( $data ) ? $data : [];
	}

	/**
	 * Decrypted refresh token, or '' when absent/undecryptable.
	 */
	private function get_refresh_token(): string {
		$data = $this->raw();
		if ( empty( $data['refresh_token'] ) ) {
			return '';
		}
		return $this->decrypt( (string) $data['refresh_token'] );
	}

	/**
	 * Record that the grant was revoked at Google while the tokens are still
	 * stored, so the connection reads as needing a reconnect.
	 */
	public function mark_grant_revoked(): void {
		$this->flag_needs_reconnect( 'invalid_grant' );
	}

	/**
	 * Mark the connection as needing a reconnect, optionally storing the error reason.
	 *
	 * @param string $reason Terminal OAuth error code such as invalid_grant.
	 */
	private function flag_needs_reconnect( string $reason = '' ): void {
		$data = $this->raw();
		if ( empty( $data ) ) {
			return;
		}
		$data['needs_reconnect'] = true;
		if ( '' !== $reason ) {
			$data['reconnect_reason'] = sanitize_key( $reason );
		} else {
			unset( $data['reconnect_reason'] );
		}
		update_option( self::OPTION, $data, false );
	}

	/**
	 * POST a grant to the relay's /token endpoint.
	 *
	 * @param array $body Grant body.
	 * @return array|null Decoded body on a 200 or a definitive OAuth error (400),
	 *                    null on a transient failure (network / 429 / 5xx).
	 */
	private function request_token( array $body ): ?array {
		$endpoint = Search_Console::relay_base() . '/token';
		$args     = [
			'timeout'   => 25,
			'sslverify' => true,
			'headers'   => [ 'HTTP_X_BURST_SIGNATURE' => BURST_PUBLIC_KEY ],
			'body'      => $body,
		];
		$started  = microtime( true );
		$response = wp_remote_post(
			$endpoint,
			$args
		);
		$context  = [
			'request'     => [
				'method'     => 'POST',
				'url'        => $endpoint,
				'timeout'    => $args['timeout'],
				'grant_type' => (string) ( $body['grant_type'] ?? '' ),
			],
			'duration_ms' => (int) round( ( microtime( true ) - $started ) * 1000 ),
		];

		if ( is_wp_error( $response ) ) {
			// Network-level message only; never the request/response body.
			self::error_log( 'GSC token request failed: ' . $response->get_error_message() );
			$this->log_remote_result( 'oauth.token', $response, $context );
			return null;
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $decoded ) ) {
			$decoded = [];
		}
		$this->log_remote_result( 'oauth.token', $response, $context );

		if ( 200 === $code ) {
			return $decoded;
		}

		// A 400 with an OAuth error is definitive and the caller must act on it.
		if ( 400 === $code && ! empty( $decoded['error'] ) ) {
			return $decoded;
		}

		self::error_log( 'GSC token request returned HTTP ' . $code );
		return null;
	}

	/**
	 * Store the OAuth request outcome without recording its request or response
	 * body. Diagnostics retain only operational metadata and error codes.
	 *
	 * @param string          $event    Event name.
	 * @param \WP_Error|array $response The wp_remote_* result.
	 * @param array           $context  Request context.
	 */
	private function log_remote_result( string $event, \WP_Error|array $response, array $context ): void {
		if ( is_wp_error( $response ) ) {
			( new Diagnostic_Logs() )->add(
				$event,
				'error',
				'OAuth request failed before receiving a response.',
				array_merge(
					$context,
					[
						'wp_error' => [
							'code'    => $response->get_error_code(),
							'message' => $response->get_error_message(),
						],
					]
				)
			);
			return;
		}

		$raw     = wp_remote_retrieve_body( $response );
		$decoded = json_decode( $raw, true );
		( new Diagnostic_Logs() )->add(
			$event,
			200 === (int) wp_remote_retrieve_response_code( $response ) ? 'success' : 'error',
			'OAuth request completed.',
			array_merge(
				$context,
				[
					'response' => [
						'http_status' => (int) wp_remote_retrieve_response_code( $response ),
						'body_bytes'  => strlen( $raw ),
						'error_code'  => is_scalar( $decoded['error'] ?? null ) ? sanitize_key( (string) $decoded['error'] ) : '',
					],
				]
			)
		);
	}

	/**
	 * Encrypt a value with libsodium (authenticated). Output is base64( nonce . cipher ).
	 * Returns '' when the CSPRNG or libsodium fails, so the caller can fail closed.
	 */
	private function encrypt( string $plaintext ): string {
		try {
			$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = sodium_crypto_secretbox( $plaintext, $nonce, $this->key() );
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encodes encrypted token bytes for storage, not obfuscation.
			return base64_encode( $nonce . $cipher );
		} catch ( \Exception $e ) {
			self::error_log( 'GSC: token encryption failed: ' . $e->getMessage() );
			return '';
		}
	}

	/**
	 * Decrypt a value produced by encrypt(). Returns '' on any failure, which
	 * fails closed to a reconnect rather than throwing.
	 */
	private function decrypt( string $encoded ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes stored ciphertext, not obfuscation.
		$decoded = base64_decode( $encoded, true );
		if ( false === $decoded || strlen( $decoded ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		try {
			$nonce  = substr( $decoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = substr( $decoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$plain  = sodium_crypto_secretbox_open( $cipher, $nonce, $this->key() );
			return false === $plain ? '' : $plain;
		} catch ( \Exception ) {
			return '';
		}
	}

	/**
	 * Derive the 32-byte encryption key from a secret kept outside the database
	 * where possible: a dedicated constant, else WordPress' AUTH_KEY (a wp-config
	 * constant on standard installs), else the auth salt as a last resort.
	 *
	 * @throws \SodiumException Throws SodiumException from sodium_crypto_generichash function.
	 */
	private function key(): string {
		if ( defined( 'BURST_GSC_ENCRYPTION_KEY' ) && '' !== (string) BURST_GSC_ENCRYPTION_KEY ) {
			$material = (string) BURST_GSC_ENCRYPTION_KEY;
		} elseif ( defined( 'AUTH_KEY' ) && '' !== (string) AUTH_KEY ) {
			$material = AUTH_KEY;
		} else {
			// wp_salt() persists its salt in the database, so it is weaker against a
			// DB compromise than a wp-config constant. Warn once and fall back.
			if ( ! self::$key_fallback_warned ) {
				self::$key_fallback_warned = true;
				self::error_log( 'GSC: AUTH_KEY is not defined; falling back to wp_salt for token encryption, which is weaker against a database compromise. Define AUTH_KEY or BURST_GSC_ENCRYPTION_KEY in wp-config.php.' );
			}
			$material = wp_salt( 'auth' );
		}
		return sodium_crypto_generichash( $material, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}
}
