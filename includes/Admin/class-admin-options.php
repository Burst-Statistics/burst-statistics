<?php
namespace Burst\Admin;

defined( 'ABSPATH' ) || die( 'you do not have access to this page!' );

/**
 * Non-autoloaded storage for small, low-contention Burst admin options.
 *
 * Each category has its own physical WordPress option. Values are loaded only
 * in backend requests and are cached for the lifetime of the request.
 */
final class Admin_Options {
	private const OPTION_PREFIX = 'burst_admin_options_';

	/**
	 * Loaded category values, keyed by blog and category (see cache_key()).
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $options = [];

	/**
	 * Categories loaded during this request, keyed like $options.
	 *
	 * @var array<string, bool>
	 */
	private static array $loaded = [];

	/**
	 * Category locks this request holds, as nesting depth keyed by lock name.
	 *
	 * Lets a write inside with_lock() reuse the lock instead of asking MySQL
	 * for it again, which does not depend on GET_LOCK being re-entrant.
	 *
	 * @var array<string, int>
	 */
	private static array $held_locks = [];

	/**
	 * Get a value from a category.
	 *
	 * @param string $category      Category name.
	 * @param string $name          Option name.
	 * @param mixed  $default_value Default value.
	 * @param bool   $force         Whether to bypass request and object caches.
	 */
	public static function get( string $category, string $name, mixed $default_value = null, bool $force = false ): mixed {
		$category = sanitize_key( $category );
		$name     = sanitize_key( $name );

		if ( '' === $category || '' === $name ) {
			return $default_value;
		}

		$options = self::load( $category, $force );
		$value   = array_key_exists( $name, $options ) ? $options[ $name ] : $default_value;
		return apply_filters( "burst_admin_option_{$category}_$name", $value, $name, $category );
	}

	/**
	 * Read backend state owned by the current network rather than any individual site.
	 *
	 * @param string               $category Category name.
	 * @param string               $name Option name.
	 * @param array<string, mixed> $default_value Default array state.
	 * @param bool                 $fresh Bypass the WordPress option cache after acquiring a caller's lock.
	 * @return array<string, mixed> The stored array state or its default.
	 */
	public static function get_network( string $category, string $name, array $default_value = [], bool $fresh = false ): array {
		$option     = self::option_name( sanitize_key( $category ) );
		$network_id = get_current_network_id();
		if ( $fresh ) {
			wp_cache_delete( $network_id . ':' . $option, 'site-options' );
			wp_cache_delete( $network_id . ':notoptions', 'site-options' );
		}
		$options = get_network_option( $network_id, $option, [] );
		$value   = is_array( $options ) ? ( $options[ sanitize_key( $name ) ] ?? $default_value ) : $default_value;
		return is_array( $value ) ? $value : $default_value;
	}

	/**
	 * Write a network-owned category under its own cross-request lock.
	 *
	 * @param string               $category Category name.
	 * @param string               $name Option name.
	 * @param array<string, mixed> $value The network-owned array state.
	 * @return bool Whether the stored value matches the requested value.
	 */
	public static function update_network( string $category, string $name, array $value ): bool {
		$category = sanitize_key( $category );
		$name     = sanitize_key( $name );
		if ( '' === $category || '' === $name || ! self::acquire_lock( $category, true ) ) {
			return false;
		}
		try {
			$network_id = get_current_network_id();
			$option     = self::option_name( $category );
			wp_cache_delete( $network_id . ':' . $option, 'site-options' );
			wp_cache_delete( $network_id . ':notoptions', 'site-options' );
			$options = get_network_option( $network_id, $option, [] );
			$options = is_array( $options ) ? $options : [];
			if ( array_key_exists( $name, $options ) && $value === $options[ $name ] ) {
				return true;
			}
			$options[ $name ] = $value;
			return update_network_option( $network_id, $option, $options );
		} finally {
			self::release_lock( $category, true );
		}
	}

	/**
	 * Get every value of a category, read from the database.
	 *
	 * For categories that hold one key per item; the values are not passed
	 * through the per-key filter of get().
	 *
	 * @param string $category Category name.
	 * @return array<string, mixed> Values keyed by option name.
	 */
	public static function get_all( string $category ): array {
		$category = sanitize_key( $category );
		if ( '' === $category ) {
			return [];
		}

		$stored = self::read_stored( $category );
		self::remember( $category, $stored );
		return $stored;
	}

	/**
	 * Whether a category holds a value for this option.
	 *
	 * @param string $category Category name.
	 * @param string $name Option name.
	 */
	public static function has( string $category, string $name ): bool {
		$missing = new \stdClass();
		return $missing !== self::get( $category, $name, $missing );
	}

	/**
	 * Update a value in a category.
	 *
	 * @param string $category Category name.
	 * @param string $name Option name.
	 * @param mixed  $value Value to store.
	 */
	public static function update( string $category, string $name, mixed $value ): bool {
		$category = sanitize_key( $category );
		$name     = sanitize_key( $name );
		if ( '' === $category || '' === $name ) {
			return false;
		}

		// Nothing to write when the stored row already holds this value. Checked
		// against the database, not the request cache: that is a snapshot from
		// earlier in this request, and another request may have changed the row
		// since. This keeps unchanged writes on hot paths off the lock.
		$stored = self::read_stored( $category );
		if ( array_key_exists( $name, $stored ) && $stored[ $name ] === $value ) {
			self::remember( $category, $stored );
			return true;
		}

		if ( ! self::acquire_lock( $category ) ) {
			return false;
		}
		try {
			$options          = self::load( $category, true );
			$options[ $name ] = $value;
			return self::persist( $category, $options );
		} finally {
			self::release_lock( $category );
		}
	}

	/**
	 * Merge several values into a category, leaving the keys that are not in
	 * the list untouched.
	 *
	 * @param string               $category Category name.
	 * @param array<string, mixed> $values Values keyed by option name.
	 */
	public static function merge( string $category, array $values ): bool {
		$category = sanitize_key( $category );
		if ( '' === $category || [] === $values ) {
			return false;
		}

		if ( ! self::acquire_lock( $category ) ) {
			return false;
		}
		try {
			$options = self::load( $category, true );
			$merged  = array_merge( $options, $values );
			return $merged === $options || self::persist( $category, $merged );
		} finally {
			self::release_lock( $category );
		}
	}

	/**
	 * Delete a value from a category.
	 *
	 * @param string $category Category name.
	 * @param string $name Option name.
	 */
	public static function delete( string $category, string $name ): bool {
		$category = sanitize_key( $category );
		$name     = sanitize_key( $name );
		if ( '' === $category || '' === $name ) {
			return false;
		}

		// Nothing to delete when the stored row has no such key. Checked against
		// the database for the same reason as in update().
		$stored = self::read_stored( $category );
		if ( ! array_key_exists( $name, $stored ) ) {
			self::remember( $category, $stored );
			return true;
		}

		if ( ! self::acquire_lock( $category ) ) {
			return false;
		}
		try {
			$options = self::load( $category, true );
			if ( ! array_key_exists( $name, $options ) ) {
				return true;
			}
			unset( $options[ $name ] );
			return self::persist( $category, $options );
		} finally {
			self::release_lock( $category );
		}
	}

	/**
	 * Run a callback while this request holds the category lock.
	 *
	 * Writes to the category inside the callback reuse the lock, and reads see
	 * the stored row: the cached copies are dropped once the lock is held, so a
	 * value built from a read inside the callback does not overwrite what
	 * another request stored before. A caller that
	 * writes the category inside its own transaction commits from the callback,
	 * so no other writer reads the row between the write and the commit and
	 * overwrites it with its stale copy.
	 *
	 * Side effect: when the callback does not return true, the cached copies
	 * of the category are dropped, because the caller rolls back what the
	 * callback wrote. Known limit: a request killed before its commit leaves
	 * the uncommitted value in a persistent object cache until the option is
	 * written again; a reader that must not act on such a value reads inside
	 * with_lock(), which drops the cached copies first.
	 *
	 * @param string           $category Category name.
	 * @param callable(): bool $callback Work to do under the lock; returns whether it succeeded.
	 * @return bool False when the lock could not be acquired, otherwise the callback's result.
	 */
	public static function with_lock( string $category, callable $callback ): bool {
		$category = sanitize_key( $category );
		// A busy lock is no dropped write here: the caller learns it from the false result.
		if ( '' === $category || ! self::acquire_lock( $category, false, false ) ) {
			return false;
		}

		$is_done = false;
		try {
			self::forget( $category );
			$is_done = true === $callback();
			return $is_done;
		} finally {
			if ( ! $is_done ) {
				self::forget( $category );
			}
			self::release_lock( $category );
		}
	}

	/**
	 * Drop the request and object cache copies of a category, so the next read loads the stored row.
	 *
	 * @param string $category Category name.
	 */
	private static function forget( string $category ): void {
		$key         = self::cache_key( $category );
		$option_name = self::option_name( $category );
		unset( self::$loaded[ $key ], self::$options[ $key ] );
		wp_cache_delete( $option_name, 'options' );

		// A row that was missing earlier in the request is remembered as missing; another request may have created it since.
		$notoptions = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $notoptions ) && isset( $notoptions[ $option_name ] ) ) {
			unset( $notoptions[ $option_name ] );
			wp_cache_set( 'notoptions', $notoptions, 'options' );
		}
	}

	/**
	 * Load one category once per request.
	 *
	 * @param string $category Category name.
	 * @param bool   $force Whether to bypass request and WordPress option caches, including a notoptions entry.
	 * @return array<string, mixed>
	 */
	private static function load( string $category, bool $force = false ): array {
		$option_name = self::option_name( $category );
		$key         = self::cache_key( $category );

		if ( $force ) {
			self::forget( $category );
		} elseif ( isset( self::$loaded[ $key ] ) ) {
			return self::$options[ $key ];
		}

		$options = get_option( $option_name, [] );
		self::remember( $category, is_array( $options ) ? $options : [] );
		return self::$options[ $key ];
	}

	/**
	 * Request-cache key for a category on the current blog.
	 *
	 * The row is per blog, so code that loops over a network with
	 * switch_to_blog() must not read the previous blog's cached row.
	 *
	 * @param string $category Category name.
	 * @return string Cache key.
	 */
	private static function cache_key( string $category ): string {
		return get_current_blog_id() . ':' . $category;
	}

	/**
	 * Read the stored row straight from the database, bypassing the request and
	 * object caches. Used for the no-op check before a write, so it sees what
	 * another request may have written, without evicting the cached row for
	 * other workers as a forced load() would.
	 *
	 * @param string $category Category name.
	 * @return array<string, mixed>
	 */
	private static function read_stored( string $category ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The cached copy is exactly what may be stale.
		$raw    = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::option_name( $category ) ) );
		$stored = null === $raw ? [] : maybe_unserialize( $raw );
		return is_array( $stored ) ? $stored : [];
	}

	/**
	 * Store a freshly read row in the request cache, so later reads in this
	 * request see the stored state.
	 *
	 * @param string               $category Category name.
	 * @param array<string, mixed> $options Category values.
	 */
	private static function remember( string $category, array $options ): void {
		$key                   = self::cache_key( $category );
		self::$options[ $key ] = $options;
		self::$loaded[ $key ]  = true;
	}

	/**
	 * Persist a category with autoload disabled.
	 *
	 * @param string               $category Category name.
	 * @param array<string, mixed> $options Category values.
	 */
	private static function persist( string $category, array $options ): bool {
		$option_name = self::option_name( $category );
		$current     = get_option( $option_name, [] );
		if ( ! update_option( $option_name, $options, false ) && ( ! is_array( $current ) || $current !== $options ) ) {
			self::report_failed_write( $category, 'write' );
			return false;
		}
		self::remember( $category, $options );
		return true;
	}

	/**
	 * Acquire the category-specific database mutex.
	 *
	 * @param string $category    Category name.
	 * @param bool   $network     Whether to take the network lock of the category.
	 * @param bool   $is_dropping Whether a failure drops a write, so it is reported as one.
	 */
	private static function acquire_lock( string $category, bool $network = false, bool $is_dropping = true ): bool {
		global $wpdb;
		$lock_name = self::lock_name( $category, $network );
		if ( isset( self::$held_locks[ $lock_name ] ) ) {
			++self::$held_locks[ $lock_name ];
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL advisory lock is the cross-request mutex.
		if ( 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 2 )', $lock_name ) ) ) {
			self::$held_locks[ $lock_name ] = 1;
			return true;
		}
		if ( $is_dropping ) {
			self::report_failed_write( $category, 'lock' );
		}
		return false;
	}

	/**
	 * Report a write that could not be stored, so a dropped value is
	 * observable instead of silent. Listeners must not write an admin option
	 * themselves: a write that keeps failing would fire this again.
	 *
	 * @param string $category Category name.
	 * @param string $reason lock for a mutex that could not be acquired, write for a failed option write.
	 */
	private static function report_failed_write( string $category, string $reason ): void {
		do_action( 'burst_admin_option_write_failed', $category, $reason );
	}

	/** Release the category-specific database mutex once the outermost holder in this request is done. */
	private static function release_lock( string $category, bool $network = false ): void {
		global $wpdb;
		$lock_name = self::lock_name( $category, $network );
		if ( isset( self::$held_locks[ $lock_name ] ) && 0 < --self::$held_locks[ $lock_name ] ) {
			return;
		}
		unset( self::$held_locks[ $lock_name ] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the matching advisory lock.
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock_name ) );
	}

	/** Build a site-specific advisory lock name. */
	private static function lock_name( string $category, bool $network = false ): string {
		if ( $network ) {
			global $wpdb;
			return 'burst_network_options_' . substr( hash( 'sha256', $wpdb->base_prefix . ':' . get_current_network_id() . ':' . $category ), 0, 32 );
		}
		global $wpdb;
		return 'burst_admin_options_' . substr( hash( 'sha256', $wpdb->prefix . ':' . $category ), 0, 32 );
	}

	/**
	 * Build the physical WordPress option name for a category. Public because
	 * code that reads wp_options directly (the Site Health export) must not
	 * hardcode the prefix.
	 *
	 * @param string $category Category name.
	 */
	public static function option_name( string $category ): string {
		return self::OPTION_PREFIX . sanitize_key( $category );
	}
}
