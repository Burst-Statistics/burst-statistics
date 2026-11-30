<?php

namespace Burst\Admin\Share\Services;

use Burst\Traits\Database_Helper;

defined( 'ABSPATH' ) || die();

/**
 * Storage for the share tokens in the burst_share_tokens option.
 *
 * All tokens live in one option row, so every change is a read-modify-write of
 * the whole list. Without a mutex, a request that read the list before another
 * request revoked a token writes the revoked token back. Every write therefore
 * goes through update(), which takes an advisory lock and re-reads the stored
 * list inside it, so it never writes back a snapshot from earlier in a request.
 */
class Share_Token_Store {
	use Database_Helper;

	public const OPTION_NAME = 'burst_share_tokens';

	/**
	 * Seconds to wait for another writer. Writes are rare (a link created or
	 * revoked, a report sent, an expired token pruned), so a short wait is
	 * enough and keeps a stuck writer from holding up a request for long.
	 */
	private const LOCK_TIMEOUT = 2;

	/**
	 * All stored tokens, as cached for this request. Fine for reading; never
	 * write a list derived from this back, use update() instead.
	 *
	 * @return array<int|string, mixed> The stored token list.
	 */
	public static function get_all(): array {
		$tokens = get_option( self::OPTION_NAME, [] );
		return is_array( $tokens ) ? $tokens : [];
	}

	/**
	 * The tokens that have not expired. When the stored list holds an expired
	 * or malformed entry, it is pruned, without waiting for the lock: readers
	 * skip those entries anyway, so the cleanup can wait for a later request.
	 *
	 * Side effect: may write the burst_share_tokens option.
	 *
	 * @param int $now Current Unix time.
	 * @return array<int, array<string, mixed>> The valid tokens.
	 */
	public static function get_valid( int $now ): array {
		$tokens = self::get_all();
		$valid  = array_values(
			array_filter(
				$tokens,
				static fn( $token_data ): bool => ! self::is_expired( $token_data, $now )
			)
		);

		if ( count( $valid ) !== count( $tokens ) ) {
			self::update( static fn( array $stored ): array => self::without_expired( $stored, $now ), 0 );
		}

		return $valid;
	}

	/**
	 * Whether a stored entry is no longer a valid token. An expiry of 0 never
	 * expires. An entry that is not an array or has no integer expiry counts as
	 * expired, so a malformed entry never grants access.
	 *
	 * @param mixed $token_data The stored entry. Mixed because the option is stored data that may be malformed.
	 * @param int   $now        Current Unix time.
	 */
	public static function is_expired( mixed $token_data, int $now ): bool {
		if ( ! is_array( $token_data ) || ! is_int( $token_data['expires'] ?? null ) ) {
			return true;
		}
		$expires = $token_data['expires'];
		return 0 !== $expires && $expires < $now;
	}

	/**
	 * Whether a token belongs to a report.
	 *
	 * @param array<string, mixed> $token_data The stored token.
	 * @param int                  $report_id  The report id.
	 */
	public static function belongs_to_report( array $token_data, int $report_id ): bool {
		return (int) ( $token_data['report_id'] ?? 0 ) === $report_id;
	}

	/**
	 * Change the stored token list under the lock. The callback gets the list
	 * as stored right now and returns the new list; nothing is written when it
	 * returns the list unchanged.
	 *
	 * Side effect: writes the burst_share_tokens option (not autoloaded).
	 *
	 * @param callable $mutator      Receives the current list (array) and returns the new list (array).
	 * @param int      $lock_timeout Seconds to wait for the lock, 0 to give up at once.
	 * @return bool False when the lock could not be taken or the write failed, so the list is unchanged.
	 */
	public static function update( callable $mutator, int $lock_timeout = self::LOCK_TIMEOUT ): bool {
		$store     = new self();
		$lock_name = $store->lock_name();
		if ( ! $store->acquire_db_lock( $lock_name, $lock_timeout ) ) {
			return false;
		}

		try {
			$tokens  = self::read_stored();
			$updated = $mutator( $tokens );
			if ( ! is_array( $updated ) ) {
				return false;
			}
			if ( $updated === $tokens ) {
				return true;
			}
			// update_option() also returns false for a value equal to the stored
			// one, so a false only counts as a failure when the row differs.
			return update_option( self::OPTION_NAME, $updated, false ) || self::read_stored() === $updated;
		} finally {
			$store->release_db_lock( $lock_name );
		}
	}

	/**
	 * Remove one token.
	 *
	 * @param string $token The token to remove.
	 * @return bool False when the list could not be changed.
	 */
	public static function remove_token( string $token ): bool {
		return self::revoke_matching(
			static fn( array $token_data ): bool => ( $token_data['token'] ?? '' ) === $token
		);
	}

	/**
	 * Remove the tokens a predicate selects. When at least one was removed,
	 * listeners are told, so the viewer sessions opened through share links end
	 * right away instead of at the daily cleanup.
	 *
	 * Side effects: writes the token list and fires burst_share_tokens_revoked.
	 *
	 * @param callable $predicate Receives one token entry (array) and returns true to remove it.
	 * @return bool False when the list could not be changed.
	 */
	private static function revoke_matching( callable $predicate ): bool {
		$has_revoked = false;
		$is_stored   = self::update(
			static function ( array $tokens ) use ( $predicate, &$has_revoked ): array {
				// Counted on the predicate: without() also drops malformed
				// entries, and that is not a revoked link.
				$has_revoked = [] !== array_filter(
					$tokens,
					static fn( $token_data ): bool => is_array( $token_data ) && $predicate( $token_data )
				);
				return self::without( $tokens, $predicate );
			}
		);

		if ( $is_stored && $has_revoked ) {
			do_action( 'burst_share_tokens_revoked' );
		}

		return $is_stored;
	}

	/**
	 * Remove the tokens that belong to a report, so the story link of a
	 * deleted report stops working.
	 *
	 * @param int $report_id The report id.
	 * @return bool False when the list could not be changed.
	 */
	public static function remove_report_tokens( int $report_id ): bool {
		if ( $report_id <= 0 ) {
			return true;
		}
		return self::revoke_matching(
			static fn( array $token_data ): bool => self::belongs_to_report( $token_data, $report_id )
		);
	}

	/**
	 * Remove the tokens of all reports. Used when the reports table is emptied:
	 * report ids then start over, and a new report would otherwise take over
	 * the story link of an old one.
	 *
	 * @return bool False when the list could not be changed.
	 */
	public static function remove_all_report_tokens(): bool {
		return self::revoke_matching(
			static fn( array $token_data ): bool => (int) ( $token_data['report_id'] ?? 0 ) > 0
		);
	}

	/**
	 * The token list without expired or malformed entries.
	 *
	 * @param array<int|string, mixed> $tokens The token list.
	 * @param int                      $now    Current Unix time.
	 * @return array<int|string, mixed>
	 */
	private static function without_expired( array $tokens, int $now ): array {
		$kept = array_filter(
			$tokens,
			static fn( $token_data ): bool => ! self::is_expired( $token_data, $now )
		);
		return count( $kept ) === count( $tokens ) ? $tokens : array_values( $kept );
	}

	/**
	 * The token list without the entries a predicate matches. Returns the list
	 * unchanged (same keys) when nothing matches, so update() skips the write.
	 * Malformed entries are dropped as well: no reader accepts them.
	 *
	 * @param array<int|string, mixed> $tokens    The token list.
	 * @param callable                 $predicate Receives a token (array) and returns true to drop it.
	 * @return array<int|string, mixed>
	 */
	private static function without( array $tokens, callable $predicate ): array {
		$kept = array_filter(
			$tokens,
			static fn( $token_data ): bool => is_array( $token_data ) && ! $predicate( $token_data )
		);
		return count( $kept ) === count( $tokens ) ? $tokens : array_values( $kept );
	}

	/**
	 * Read the list as stored now. The cached copy may be a snapshot from
	 * earlier in this request (or a stale persistent cache entry), and
	 * update_option() compares against that cache, so every cache that can
	 * answer for this option is cleared first:
	 * - the option's own entry;
	 * - notoptions, which remembers that the row did not exist. Left in place,
	 *   the read returns the default and add_option() overwrites the row
	 *   another request has created meanwhile;
	 * - alloptions, because early versions stored the option without an
	 *   autoload argument, so on older sites it can still be autoloaded.
	 *
	 * @return array<int|string, mixed> The stored token list.
	 */
	private static function read_stored(): array {
		wp_cache_delete( self::OPTION_NAME, 'options' );

		$notoptions = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $notoptions ) && isset( $notoptions[ self::OPTION_NAME ] ) ) {
			unset( $notoptions[ self::OPTION_NAME ] );
			wp_cache_set( 'notoptions', $notoptions, 'options' );
		}

		if ( array_key_exists( self::OPTION_NAME, wp_load_alloptions() ) ) {
			wp_cache_delete( 'alloptions', 'options' );
		}

		return self::get_all();
	}

	/**
	 * Site-specific advisory lock name (the table prefix differs per blog).
	 */
	private function lock_name(): string {
		global $wpdb;
		return 'burst_share_tokens_' . substr( hash( 'sha256', $wpdb->prefix ), 0, 32 );
	}
}
