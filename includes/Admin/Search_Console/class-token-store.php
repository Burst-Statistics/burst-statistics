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
	use Credential_Crypto;
	use Credential_Option;

	/**
	 * Option holding the encrypted token set. Autoload is off.
	 */
	private const OPTION = 'burst_gsc_tokens';

	/**
	 * Service account credential source fallback.
	 */
	private ?Service_Account_Store $service_account = null;

	/**
	 * Lazily return the service account credential store.
	 */
	private function service_account(): Service_Account_Store {
		if ( null === $this->service_account ) {
			$this->service_account = new Service_Account_Store();
		}
		return $this->service_account;
	}

	/**
	 * Active Search Console connection method, or 'none' when disconnected.
	 *
	 * @return string One of: oauth, service_account, none.
	 */
	public function connect_method(): string {
		if ( $this->service_account()->has_credentials() ) {
			return 'service_account';
		}

		$data = $this->raw();
		return ! empty( $data['refresh_token'] ) ? 'oauth' : 'none';
	}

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

		if ( ! $this->store( $response ) ) {
			return false;
		}

		// Replace any earlier service account credential so only one source is active.
		$this->service_account()->delete();
		return true;
	}

	/**
	 * Return a valid access token, refreshing transparently when expired.
	 * Returns null when disconnected or when a reconnect is required.
	 */
	public function get_access_token(): ?string {
		if ( $this->service_account()->has_credentials() ) {
			return $this->service_account()->get_access_token();
		}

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
		if ( $this->service_account()->has_credentials() ) {
			return $this->service_account()->refresh();
		}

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
	 * Revoke the stored OAuth grant at Google for the active connection.
	 *
	 * A service account connection has no grant to revoke, so it reports success.
	 *
	 * @return bool True when nothing needed revoking or the revoke succeeded.
	 */
	public function revoke(): bool {
		if ( $this->service_account()->has_credentials() ) {
			return true;
		}

		return $this->revoke_oauth();
	}

	/**
	 * Revoke the stored OAuth refresh token at Google.
	 *
	 * Google grants are scoped per Google account and OAuth client, so calling
	 * this revokes access for every site sharing the same Google account.
	 *
	 * @return bool True when the token was revoked, already invalid at Google,
	 *              or absent locally; false on a transient failure, or when a
	 *              token is stored but can no longer be decrypted.
	 */
	private function revoke_oauth(): bool {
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
		( new Diagnostic_Logs() )->add_remote_result(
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
	 * Delete stored credentials (both OAuth tokens and service account JSON).
	 *
	 * @return bool True when no credentials remain stored; false on DB failure.
	 */
	public function delete(): bool {
		$service_account_deleted = $this->service_account()->delete();
		$oauth_deleted           = $this->delete_oauth_only();
		return $service_account_deleted && $oauth_deleted;
	}

	/**
	 * Delete only the stored OAuth token set.
	 *
	 * @return bool True if the token option was deleted or already absent; false on DB failure.
	 */
	public function delete_oauth_only(): bool {
		return $this->delete_credential_option( self::OPTION );
	}

	/**
	 * Connection state for the UI. Never returns token material.
	 *
	 * @return string One of: connected, disconnected, needs-reconnect.
	 */
	public function status(): string {
		if ( $this->service_account()->has_credentials() ) {
			return $this->service_account()->status();
		}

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
		if ( $this->service_account()->has_credentials() ) {
			return '';
		}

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
			( new Diagnostic_Logs() )->add_remote_result( 'oauth.token', $response, $context );
			return null;
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $decoded ) ) {
			$decoded = [];
		}
		( new Diagnostic_Logs() )->add_remote_result( 'oauth.token', $response, $context );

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
}
