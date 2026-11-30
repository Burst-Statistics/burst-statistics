<?php
/**
 * Burst Multi Domain Detector
 *
 * @package Burst
 */

namespace Burst\Frontend\Tracking;

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

/**
 * Detects whether a site is really visited on more than one domain.
 *
 * The tracked host comes from the visitor's browser, so a single hit says
 * little: translation proxies, web archives, visits by IP address, scrapers
 * mirroring the site and hits without a valid URL all report a host that is
 * not the site's own.
 *
 * Every host is therefore counted in a window that starts at its first
 * pageview. A host is in use once it has enough pageviews on enough distinct
 * days within that window. The site is multi domain when two hosts are in use
 * over the same period. A host that went silent before the other one started
 * (a staging clone, a domain move) does not count.
 *
 * Runs on the tracking path for new pageviews. The state is one small
 * autoloaded option, so a pageview costs no query. It is written while a
 * host's counters still change and once a day per host after that.
 */
class Multi_Domain_Detector {

	/**
	 * Autoloaded flag: set once two domains are in use, never stored as
	 * false (the task condition treats any stored value as "detected").
	 */
	public const FLAG_OPTION = 'burst_is_multi_domain';

	/**
	 * Autoloaded option holding the counters per host, keyed by host.
	 */
	public const HOSTS_OPTION = 'burst_multi_domain_hosts';

	/**
	 * Option older versions stored the host of the first hit in.
	 */
	public const LEGACY_FIRST_DOMAIN_OPTION = 'burst_first_domain';

	/**
	 * Pageviews a host needs within its window to be in use.
	 */
	public const REQUIRED_HITS = 10;

	/**
	 * Distinct days a host needs pageviews on within its window. Three, so
	 * one visit around midnight is not enough.
	 */
	public const REQUIRED_DAYS = 3;

	/**
	 * Length of a host's window in days, counted from its first pageview.
	 * After it the host starts over, so stray hits months apart never add up.
	 */
	public const WINDOW_DAYS = 30;

	/**
	 * Days after which a host that was seen on one day only is dropped.
	 */
	public const ONE_OFF_DAYS = 7;

	/**
	 * Maximum number of hosts kept, so noise cannot grow the option.
	 */
	public const MAX_HOSTS = 10;

	/**
	 * Longest hostname DNS allows.
	 */
	private const MAX_HOST_LENGTH = 253;

	/**
	 * Hosts that serve a copy of the site, or a local copy of it. Matches the
	 * host itself and every subdomain of it.
	 *
	 * @var string[]
	 */
	private const IGNORED_HOSTS = [
		'translate.goog',
		'translate.googleusercontent.com',
		'webcache.googleusercontent.com',
		'translatetheweb.com',
		'microsofttranslator.com',
		'translated.turbopages.org',
		'web.archive.org',
		'localhost',
		'local',
		'test',
	];

	/**
	 * Register the host of a new pageview and flag the site as multi domain
	 * once two hosts are in use over the same period.
	 *
	 * Side effects: may write the host counters or the flag.
	 *
	 * @param string $host     Host of the tracked URL, without scheme.
	 * @param int    $hit_time Unix timestamp of the hit.
	 */
	public function observe( string $host, int $hit_time ): void {
		$host = self::normalize_host( $host );
		if ( '' === $host || self::is_ignored_host( $host ) ) {
			return;
		}

		$day    = intdiv( $hit_time, DAY_IN_SECONDS );
		$stored = get_option( self::HOSTS_OPTION );
		$hosts  = self::get_live_hosts( is_array( $stored ) ? $stored : [], $day );
		$is_new = ! isset( $hosts[ $host ] );

		// The common case: this host already has its pageviews and was seen
		// today. Nothing can change, so not even the flag is read.
		if ( ! $is_new && $hosts[ $host ]['last_day'] === $day && $hosts[ $host ]['hits'] >= self::REQUIRED_HITS ) {
			return;
		}

		// Before the flag is read: on a site that is not flagged that option
		// does not exist, and looking it up costs a query.
		if ( $is_new && count( $hosts ) >= self::MAX_HOSTS ) {
			return;
		}

		if ( get_option( self::FLAG_OPTION ) ) {
			// Store the option once, so a flagged site without counters does
			// not look up a missing option on every pageview.
			if ( ! is_array( $stored ) ) {
				update_option( self::HOSTS_OPTION, [], true );
			}
			return;
		}

		$counters = $is_new || self::was_replaced_meanwhile( $host, $hosts, $day ) ? self::new_counters( $day ) : $hosts[ $host ];
		$updated  = self::count_pageview( $counters, $day );
		if ( $updated === $counters ) {
			return;
		}

		$hosts[ $host ] = $updated;
		update_option( self::HOSTS_OPTION, $hosts, true );

		if ( self::has_concurrent_host_in_use( $host, $hosts ) ) {
			update_option( self::FLAG_OPTION, true, true );
		}
	}

	/**
	 * Remove the detection state, so detection starts over with the next hit.
	 *
	 * Side effects: deletes the flag, the host counters and the legacy option.
	 */
	public static function reset(): void {
		delete_option( self::FLAG_OPTION );
		delete_option( self::HOSTS_OPTION );
		delete_option( self::LEGACY_FIRST_DOMAIN_OPTION );
	}

	/**
	 * Reduce a host to the form domains are compared in: lowercase, without
	 * the www prefix, the trailing root dot and IPv6 brackets.
	 *
	 * @param string $host Raw host.
	 * @return string Normalized host, empty when there is none.
	 */
	public static function normalize_host( string $host ): string {
		$host = strtolower( trim( $host ) );
		$host = trim( $host, '[]' );
		$host = rtrim( $host, '.' );

		return (string) preg_replace( '/^www\./', '', $host );
	}

	/**
	 * Whether a normalized host can never be a domain of the site: not a
	 * plain hostname, an IP address, a local host or a proxy that serves a
	 * copy of the page.
	 *
	 * @param string $host Normalized host.
	 * @return bool True when the host is left out of the detection.
	 */
	public static function is_ignored_host( string $host ): bool {
		// The host is a key in an autoloaded option and comes from the
		// request, so anything that is not a plain hostname is left out.
		if ( strlen( $host ) > self::MAX_HOST_LENGTH || 1 !== preg_match( '/^[a-z0-9.-]+$/', $host ) ) {
			return true;
		}

		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return true;
		}

		foreach ( self::IGNORED_HOSTS as $ignored_host ) {
			if ( $host === $ignored_host || str_ends_with( $host, '.' . $ignored_host ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a host has enough pageviews on enough days to be in use.
	 *
	 * @param array{first_day: int, last_day: int, days: int, hits: int} $counters Host counters.
	 * @return bool True when the host is in use.
	 */
	private static function is_in_use( array $counters ): bool {
		return $counters['hits'] >= self::REQUIRED_HITS && $counters['days'] >= self::REQUIRED_DAYS;
	}

	/**
	 * Whether the given host and another host are in use over the same
	 * period: each had a pageview after the other one's first.
	 *
	 * A host that was last seen on or before the day the other one started
	 * was replaced by it, not used next to it.
	 *
	 * @param string                                                                    $host  The host that was just counted.
	 * @param array<string, array{first_day: int, last_day: int, days: int, hits: int}> $hosts Live host counters keyed by host.
	 * @return bool True when two hosts are in use together.
	 */
	private static function has_concurrent_host_in_use( string $host, array $hosts ): bool {
		$counters = $hosts[ $host ];
		if ( ! self::is_in_use( $counters ) ) {
			return false;
		}

		foreach ( $hosts as $other_host => $other ) {
			if ( $other_host === $host || ! self::is_in_use( $other ) ) {
				continue;
			}
			if ( $other['last_day'] > $counters['first_day'] && $counters['last_day'] > $other['first_day'] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a host returns after a silence in which another host came into
	 * use: a staging copy pushed back to the live domain, or a domain switch
	 * that was rolled back. Its earlier pageviews then say nothing about the
	 * two being used together, so it starts over.
	 *
	 * @param string                                                                    $host  The host that is seen again.
	 * @param array<string, array{first_day: int, last_day: int, days: int, hits: int}> $hosts Live host counters keyed by host.
	 * @param int                                                                       $day   Day number of the pageview.
	 * @return bool True when the host's counters must restart.
	 */
	private static function was_replaced_meanwhile( string $host, array $hosts, int $day ): bool {
		$last_day = $hosts[ $host ]['last_day'];
		if ( $day - $last_day <= 1 ) {
			return false;
		}

		foreach ( $hosts as $other_host => $other ) {
			if ( $other_host !== $host && self::is_in_use( $other ) && $other['first_day'] >= $last_day && $other['first_day'] < $day ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Counters for a host first seen on the given day.
	 *
	 * @param int $day Day number (days since the Unix epoch).
	 * @return array{first_day: int, last_day: int, days: int, hits: int}
	 */
	private static function new_counters( int $day ): array {
		return [
			'first_day' => $day,
			// One day before the first, so the first pageview counts its day.
			'last_day'  => $day - 1,
			'days'      => 0,
			'hits'      => 0,
		];
	}

	/**
	 * Add one pageview on the given day. Hits and days stop at their
	 * threshold, so a host in use is written once a day at most.
	 *
	 * @param array{first_day: int, last_day: int, days: int, hits: int} $counters Host counters.
	 * @param int                                                        $day      Day number of the pageview.
	 * @return array{first_day: int, last_day: int, days: int, hits: int} Updated counters, identical when nothing changed.
	 */
	private static function count_pageview( array $counters, int $day ): array {
		if ( $counters['hits'] < self::REQUIRED_HITS ) {
			++$counters['hits'];
		}

		// Only a later day counts: buffered hits can arrive out of order.
		if ( $day > $counters['last_day'] ) {
			$counters['last_day'] = $day;
			if ( $counters['days'] < self::REQUIRED_DAYS ) {
				++$counters['days'];
			}
		}

		return $counters;
	}

	/**
	 * The well-formed stored hosts whose window has not ended.
	 *
	 * @param array<int|string, mixed> $stored The stored host list; mixed because the stored option is not trusted.
	 * @param int                      $day    Current day number (days since the Unix epoch).
	 * @return array<string, array{first_day: int, last_day: int, days: int, hits: int}> Live host counters keyed by host.
	 */
	private static function get_live_hosts( array $stored, int $day ): array {
		$live = [];
		foreach ( $stored as $stored_host => $counters ) {
			if ( ! is_array( $counters ) || ! isset( $counters['first_day'], $counters['last_day'], $counters['days'], $counters['hits'] ) ) {
				continue;
			}
			$age = $day - (int) $counters['first_day'];
			if ( $age > self::WINDOW_DAYS ) {
				continue;
			}
			// A host seen on one day only leaves early, so one-off hosts do
			// not hold a place in the list for a whole window.
			if ( $age > self::ONE_OFF_DAYS && (int) $counters['days'] < 2 ) {
				continue;
			}
			$live[ (string) $stored_host ] = [
				'first_day' => (int) $counters['first_day'],
				'last_day'  => (int) $counters['last_day'],
				'days'      => (int) $counters['days'],
				'hits'      => (int) $counters['hits'],
			];
		}

		return $live;
	}
}
