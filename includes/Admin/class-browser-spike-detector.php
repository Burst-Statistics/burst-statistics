<?php
/**
 * Detects concentrated bot-like browser/version traffic spikes and surfaces
 * an actionable dashboard notice linking to blocking settings.
 *
 * @package Burst
 */

namespace Burst\Admin;

use Burst\Admin\Database\Query_Executor;
use Burst\Admin\DomainTypes\Admin_Option_Category;
use Burst\Frontend\Tracking\Spam_Block_Presets;
use Burst\Traits\Database_Helper;
use Burst\Traits\Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Class Browser_Spike_Detector
 */
class Browser_Spike_Detector {

	use Helper;
	use Database_Helper;

	public const TASK_ID                   = 'spam_browser_spike';
	public const OPTION_KEY                = 'spam_browser_spike';
	public const DISMISSED_KEY             = 'spam_browser_spike_dismissed';
	public const LOOKBACK_DAYS             = 7;
	public const BASELINE_DAYS             = 28;
	public const MIN_SESSIONS_ANCIENT      = 50;
	public const MIN_SESSIONS_GENERAL      = 100;
	public const MIN_SESSIONS_HIGH_VOLUME  = 500;
	public const MIN_SHARE_GENERAL         = 0.30;
	public const MIN_SHARE_HIGH_VOLUME     = 0.15;
	public const MIN_BOUNCE_ANCIENT        = 0.70;
	public const MIN_BOUNCE_GENERAL        = 0.80;
	public const MIN_DIRECT_GENERAL        = 0.75;
	public const MIN_BASELINE_VOLUME_RATIO = 1.5;
	public const MIN_BASELINE_SHARE_RATIO  = 1.5;
	public const MIN_BASELINE_SHARE_DELTA  = 0.05;
	public const DISMISS_COOLDOWN_SECONDS  = 30 * DAY_IN_SECONDS;

	/**
	 * Initialize hooks (admin, cron, WP-CLI only).
	 */
	public function init(): void {
		add_filter( 'burst_daily_jobs', [ $this, 'register_daily_jobs' ] );
		add_action( 'burst_user_dismissed_task', [ $this, 'remember_dismissed_spike' ], 10, 1 );
		add_action( 'burst_after_saved_fields', [ $this, 'sync_after_settings_save' ], 10, 0 );
		add_filter( 'burst_field', [ $this, 'attach_field_suggestion' ], 10, 2 );
	}

	/**
	 * Register daily detection job.
	 *
	 * @param array<string, array{callback: callable, weight?: string, order?: int}> $jobs Registered daily jobs.
	 * @return array<string, array{callback: callable, weight?: string, order?: int}>
	 */
	public function register_daily_jobs( array $jobs ): array {
		$jobs['browser_spike_detector'] = [
			'callback' => [ $this, 'detect_spike' ],
			'weight'   => 'light',
			'order'    => 215,
		];
		return $jobs;
	}

	/**
	 * Run daily check for suspicious browser/version traffic spikes and queue task validation.
	 */
	public function detect_spike(): void {
		$previous  = self::get_active_spike();
		$candidate = $this->find_suspicious_spike();

		if ( null === $candidate ) {
			if ( ! empty( $previous ) && $this->should_clear_existing_spike( $previous ) ) {
				Admin_Options::delete( Admin_Option_Category::CORE, self::OPTION_KEY );
				$this->schedule_task_validation();
			}
			return;
		}

		Admin_Options::update( Admin_Option_Category::CORE, self::OPTION_KEY, $candidate );

		if ( empty( $previous ) || ( $previous['browser'] ?? '' ) !== $candidate['browser'] || ( $previous['browser_version'] ?? '' ) !== $candidate['browser_version'] ) {
			$this->schedule_task_validation();
		}
	}

	/**
	 * Clear stored spike if it is already covered by current blocking settings.
	 *
	 * Runs once per settings save from the dashboard. A WP-CLI save needs no hook:
	 * the banner checks coverage on every field load and has_active_spike() clears
	 * a covered spike at the next task validation.
	 */
	public function sync_after_settings_save(): void {
		$stored = self::get_active_spike();
		if ( empty( $stored ) ) {
			return;
		}

		if ( self::is_spike_covered_by_settings( $stored ) ) {
			Admin_Options::delete( Admin_Option_Category::CORE, self::OPTION_KEY );
			if ( isset( \Burst\burst_loader()->admin->tasks ) ) {
				\Burst\burst_loader()->admin->tasks->dismiss_task( self::TASK_ID, false );
			}
		}
	}

	/**
	 * Attach active spike suggestion metadata to custom_block_rules field for the settings UI.
	 *
	 * @param array<string, mixed> $field    Field config.
	 * @param string               $field_id Field identifier.
	 * @return array<string, mixed>
	 */
	public function attach_field_suggestion( array $field, string $field_id ): array {
		if ( 'custom_block_rules' !== $field_id ) {
			return $field;
		}

		$spike = self::get_active_spike();
		if ( empty( $spike ) || self::is_spike_dismissed( $spike ) || self::is_spike_covered_by_settings( $spike ) ) {
			return $field;
		}

		$field['spam_spike_suggestion'] = [
			'browser'          => (string) ( $spike['browser'] ?? '' ),
			'browser_version'  => (string) ( $spike['browser_version'] ?? '' ),
			'suggested_rule'   => (string) ( $spike['suggested_rule'] ?? '' ),
			'sessions'         => (int) ( $spike['sessions'] ?? 0 ),
			'share_percent'    => (int) round( (float) ( $spike['share'] ?? 0 ) * 100 ),
			'recommend_preset' => ! empty( $spike['is_ancient'] ) ? Spam_Block_Presets::PRESET_ANCIENT_BROWSERS : '',
		];

		return $field;
	}

	/**
	 * Remember when a user dismisses the dashboard notice (or dismisses in settings)
	 * so the same browser/version wave does not immediately reappear.
	 *
	 * @param string $task_id Dismissed task ID.
	 */
	public function remember_dismissed_spike( string $task_id ): void {
		if ( self::TASK_ID !== $task_id ) {
			return;
		}

		$stored = self::get_active_spike();
		if ( empty( $stored['browser'] ) || empty( $stored['browser_version'] ) ) {
			return;
		}

		$dismissed         = Admin_Options::get( Admin_Option_Category::CORE, self::DISMISSED_KEY, [] );
		$dismissed         = is_array( $dismissed ) ? $dismissed : [];
		$key               = self::spike_key( (string) $stored['browser'], (string) $stored['browser_version'] );
		$dismissed[ $key ] = time();

		// Keep only active cooldown entries to prevent unbounded growth.
		$cutoff    = time() - self::DISMISS_COOLDOWN_SECONDS;
		$dismissed = array_filter( $dismissed, static fn( $ts ): bool => is_numeric( $ts ) && (int) $ts > $cutoff );

		Admin_Options::update( Admin_Option_Category::CORE, self::DISMISSED_KEY, $dismissed );
		Admin_Options::delete( Admin_Option_Category::CORE, self::OPTION_KEY );
	}

	/**
	 * Task condition callback: whether an active, unblocked, undismissed spike exists.
	 */
	public static function has_active_spike(): bool {
		$stored = self::get_active_spike();
		if ( empty( $stored['browser'] ) || empty( $stored['browser_version'] ) ) {
			return false;
		}

		if ( self::is_spike_dismissed( $stored ) || self::is_spike_covered_by_settings( $stored ) ) {
			Admin_Options::delete( Admin_Option_Category::CORE, self::OPTION_KEY );
			return false;
		}

		return true;
	}

	/**
	 * Retrieve currently stored spike data.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_active_spike(): array {
		$stored = Admin_Options::get( Admin_Option_Category::CORE, self::OPTION_KEY, [] );
		return is_array( $stored ) ? $stored : [];
	}

	/**
	 * Check whether the spike's browser/version is already covered by current settings.
	 *
	 * @param array<string, mixed> $spike Stored spike data.
	 */
	public static function is_spike_covered_by_settings( array $spike ): bool {
		$browser         = (string) ( $spike['browser'] ?? '' );
		$browser_version = (string) ( $spike['browser_version'] ?? '' );
		if ( '' === $browser || '' === $browser_version ) {
			return false;
		}

		$presets      = Spam_Block_Presets::normalize_selected_presets( burst_get_option( 'spam_blocking_presets', [] ) );
		$custom_rules = (string) burst_get_option( 'custom_block_rules', '' );

		return Spam_Block_Presets::is_browser_version_blocked( $presets, $custom_rules, $browser, $browser_version );
	}

	/**
	 * Query the last LOOKBACK_DAYS for a concentrated bot-like browser/version wave.
	 *
	 * @return array<string, mixed>|null Candidate spike summary, or null when none qualifies or query fails.
	 */
	private function find_suspicious_spike(): ?array {
		global $wpdb;

		if ( ! $this->table_exists( 'burst_statistics' ) || ! $this->table_exists( 'burst_sessions' ) || ! $this->table_exists( 'burst_browsers' ) || ! $this->table_exists( 'burst_browser_versions' ) ) {
			return null;
		}

		$end     = time();
		$start   = $end - ( self::LOOKBACK_DAYS * DAY_IN_SECONDS );
		$timeout = $this->resolve_query_timeout_ms( 'burst_query_timeout_ms', 'burst_query_timeout_ms_background' );
		$timeout = (int) apply_filters( 'burst_spam_spike_query_timeout_ms', min( 15000, $timeout ) );

		// Step 1: check overall session volume via indexed st.time.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table prefix is a core wpdb property.
		$total_sql = $wpdb->prepare(
			"SELECT COUNT(DISTINCT session_id) FROM {$wpdb->prefix}burst_statistics WHERE time BETWEEN %d AND %d",
			$start,
			$end
		);

		$total_executor = Query_Executor::create()
			->fingerprint( 'spam_spike_total_sessions' )
			->cache_ttl( 0 );
		$total_sessions = $total_executor->run( $this->add_query_timeout_hint( $total_sql, $timeout ), 'get_var' );

		if ( $total_executor->timed_out || $total_executor->failed || ! is_numeric( $total_sessions ) ) {
			return null;
		}

		$total_sessions = (int) $total_sessions;
		if ( $total_sessions < self::MIN_SESSIONS_ANCIENT ) {
			return null;
		}

		// Step 2: aggregate sessions by browser + version in SQL (top 10 above floor).
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table prefix is a core wpdb property.
		$group_sql = $wpdb->prepare(
			"SELECT
				s.browser_id,
				s.browser_version_id,
				b.name AS browser,
				v.name AS browser_version,
				COUNT(DISTINCT s.ID) AS sessions_count,
				COUNT(DISTINCT CASE WHEN s.bounce = 1 THEN s.ID END) AS bounce_sessions,
				COUNT(DISTINCT CASE WHEN s.referrer IS NULL OR s.referrer = '' THEN s.ID END) AS direct_sessions
			FROM {$wpdb->prefix}burst_statistics AS st
			INNER JOIN {$wpdb->prefix}burst_sessions AS s ON st.session_id = s.ID
			INNER JOIN {$wpdb->prefix}burst_browsers AS b ON s.browser_id = b.ID
			INNER JOIN {$wpdb->prefix}burst_browser_versions AS v ON s.browser_version_id = v.ID
			WHERE st.time BETWEEN %d AND %d
				AND b.name != ''
				AND v.name != ''
			GROUP BY s.browser_id, s.browser_version_id
			HAVING sessions_count >= %d
			ORDER BY sessions_count DESC
			LIMIT 10",
			$start,
			$end,
			self::MIN_SESSIONS_ANCIENT
		);

		$group_executor = Query_Executor::create()
			->fingerprint( 'spam_spike_browser_versions' )
			->cache_ttl( 0 );
		$rows           = $group_executor->run( $this->add_query_timeout_hint( $group_sql, $timeout ), 'get', \ARRAY_A );

		if ( $group_executor->timed_out || $group_executor->failed || ! is_array( $rows ) ) {
			return null;
		}

		$presets        = Spam_Block_Presets::normalize_selected_presets( burst_get_option( 'spam_blocking_presets', [] ) );
		$custom_rules   = (string) burst_get_option( 'custom_block_rules', '' );
		$baseline_stats = null;

		foreach ( $rows as $row ) {
			$browser_id         = (int) ( $row['browser_id'] ?? 0 );
			$browser_version_id = (int) ( $row['browser_version_id'] ?? 0 );
			$browser            = sanitize_text_field( (string) ( $row['browser'] ?? '' ) );
			$browser_version    = sanitize_text_field( (string) ( $row['browser_version'] ?? '' ) );
			$sessions           = (int) ( $row['sessions_count'] ?? 0 );
			$bounces            = (int) ( $row['bounce_sessions'] ?? 0 );
			$direct             = (int) ( $row['direct_sessions'] ?? 0 );

			if ( $browser_id <= 0 || $browser_version_id <= 0 || '' === $browser || '' === $browser_version || $sessions <= 0 ) {
				continue;
			}

			if ( Spam_Block_Presets::is_browser_version_blocked( $presets, $custom_rules, $browser, $browser_version ) ) {
				continue;
			}

			if ( self::is_spike_dismissed(
				[
					'browser'         => $browser,
					'browser_version' => $browser_version,
				]
			) ) {
				continue;
			}

			$share        = $sessions / $total_sessions;
			$bounce_rate  = $bounces / $sessions;
			$direct_share = $direct / $sessions;
			$is_ancient   = Spam_Block_Presets::matches_preset( Spam_Block_Presets::PRESET_ANCIENT_BROWSERS, $browser, $browser_version );

			$qualifies_ancient = $is_ancient
				&& $sessions >= self::MIN_SESSIONS_ANCIENT
				&& $bounce_rate >= self::MIN_BOUNCE_ANCIENT;

			$qualifies_general = (
				( $sessions >= self::MIN_SESSIONS_GENERAL && $share >= self::MIN_SHARE_GENERAL )
				|| ( $sessions >= self::MIN_SESSIONS_HIGH_VOLUME && $share >= self::MIN_SHARE_HIGH_VOLUME )
			)
				&& $bounce_rate >= self::MIN_BOUNCE_GENERAL
				&& $direct_share >= self::MIN_DIRECT_GENERAL;

			if ( ! $qualifies_ancient && ! $qualifies_general ) {
				continue;
			}

			if ( null === $baseline_stats ) {
				$baseline_stats = $this->get_baseline_window_stats( $start, $timeout );
				if ( null === $baseline_stats ) {
					return null;
				}
			}

			if ( $baseline_stats['total_sessions'] >= self::MIN_SESSIONS_ANCIENT ) {
				if ( ! $this->is_above_baseline(
					$browser_id,
					$browser_version_id,
					$sessions,
					$share,
					$baseline_stats,
					$timeout
				) ) {
					continue;
				}
			}

			$suggested_rule = Spam_Block_Presets::get_suggested_rule( $browser, $browser_version );
			if ( '' === $suggested_rule ) {
				continue;
			}

			return [
				'browser'         => $browser,
				'browser_version' => $browser_version,
				'sessions'        => $sessions,
				'share'           => round( $share, 4 ),
				'bounce_rate'     => round( $bounce_rate, 4 ),
				'direct_share'    => round( $direct_share, 4 ),
				'is_ancient'      => $is_ancient,
				'suggested_rule'  => $suggested_rule,
				'detected_at'     => time(),
			];
		}

		return null;
	}

	/**
	 * Fetch overall session volume and active day span for the baseline window
	 * preceding the current 7-day lookback window.
	 *
	 * @param int $current_start Start timestamp of the current lookback window.
	 * @param int $timeout       Query timeout in milliseconds.
	 * @return array{start: int, end: int, total_sessions: int, days: int}|null
	 */
	private function get_baseline_window_stats( int $current_start, int $timeout ): ?array {
		global $wpdb;

		$baseline_end   = $current_start - 1;
		$baseline_start = $current_start - ( self::BASELINE_DAYS * DAY_IN_SECONDS );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table prefix is a core wpdb property.
		$baseline_sql = $wpdb->prepare(
			"SELECT COUNT(DISTINCT session_id) AS total_sessions, MIN(time) AS first_time
			FROM {$wpdb->prefix}burst_statistics
			WHERE time BETWEEN %d AND %d",
			$baseline_start,
			$baseline_end
		);

		$executor = Query_Executor::create()
			->fingerprint( 'spam_spike_baseline_total' )
			->cache_ttl( 0 );
		$row      = $executor->run( $this->add_query_timeout_hint( $baseline_sql, $timeout ), 'get_row', \ARRAY_A );

		if ( $executor->timed_out || $executor->failed || ! is_array( $row ) ) {
			return null;
		}

		$total_sessions = (int) ( $row['total_sessions'] ?? 0 );
		$first_time     = (int) ( $row['first_time'] ?? 0 );
		$days           = $first_time > 0
			? min( self::BASELINE_DAYS, max( 1, (int) ceil( ( $baseline_end - $first_time + 1 ) / DAY_IN_SECONDS ) ) )
			: self::BASELINE_DAYS;

		return [
			'start'          => $baseline_start,
			'end'            => $baseline_end,
			'total_sessions' => $total_sessions,
			'days'           => $days,
		];
	}

	/**
	 * Check whether the candidate browser+version increased significantly in both
	 * volume rate and traffic share compared to the prior baseline window.
	 *
	 * @param int                                                         $browser_id         Browser ID.
	 * @param int                                                         $browser_version_id Browser version ID.
	 * @param int                                                         $sessions           Current 7-day sessions.
	 * @param float                                                       $share              Current 7-day share.
	 * @param array{start: int, end: int, total_sessions: int, days: int} $baseline           Baseline summary.
	 * @param int                                                         $timeout            Query timeout in milliseconds.
	 */
	private function is_above_baseline(
		int $browser_id,
		int $browser_version_id,
		int $sessions,
		float $share,
		array $baseline,
		int $timeout
	): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table prefix is a core wpdb property.
		$pair_sql = $wpdb->prepare(
			"SELECT COUNT(DISTINCT s.ID)
			FROM {$wpdb->prefix}burst_statistics AS st
			INNER JOIN {$wpdb->prefix}burst_sessions AS s ON st.session_id = s.ID
			WHERE st.time BETWEEN %d AND %d
				AND s.browser_id = %d
				AND s.browser_version_id = %d",
			$baseline['start'],
			$baseline['end'],
			$browser_id,
			$browser_version_id
		);

		$executor       = Query_Executor::create()
			->fingerprint( 'spam_spike_baseline_pair' )
			->cache_ttl( 0 );
		$baseline_pairs = $executor->run( $this->add_query_timeout_hint( $pair_sql, $timeout ), 'get_var' );

		if ( $executor->timed_out || $executor->failed || ! is_numeric( $baseline_pairs ) ) {
			return false;
		}

		$baseline_pairs = (int) $baseline_pairs;
		if ( 0 === $baseline_pairs ) {
			return true;
		}

		$expected_7d    = $baseline_pairs * ( self::LOOKBACK_DAYS / max( 1, $baseline['days'] ) );
		$baseline_share = $baseline_pairs / max( 1, $baseline['total_sessions'] );

		$has_volume_increase = $sessions >= ( $expected_7d * self::MIN_BASELINE_VOLUME_RATIO );
		$has_share_increase  = $share >= ( $baseline_share * self::MIN_BASELINE_SHARE_RATIO )
			&& ( $share - $baseline_share ) >= self::MIN_BASELINE_SHARE_DELTA;

		return $has_volume_increase && $has_share_increase;
	}

	/**
	 * Determine whether a previously stored spike should be cleared when no new candidate is found.
	 * Clears immediately if covered by settings or older than the lookback window.
	 *
	 * @param array<string, mixed> $previous Previously stored spike data.
	 */
	private function should_clear_existing_spike( array $previous ): bool {
		if ( self::is_spike_covered_by_settings( $previous ) ) {
			return true;
		}

		$detected_at = (int) ( $previous['detected_at'] ?? 0 );
		return $detected_at > 0 && ( time() - $detected_at ) > ( self::LOOKBACK_DAYS * DAY_IN_SECONDS );
	}

	/**
	 * Check whether the user dismissed this (browser, browser_version) within the cooldown window.
	 *
	 * @param array<string, mixed> $spike Spike array containing browser and browser_version.
	 */
	private static function is_spike_dismissed( array $spike ): bool {
		$browser         = (string) ( $spike['browser'] ?? '' );
		$browser_version = (string) ( $spike['browser_version'] ?? '' );
		if ( '' === $browser || '' === $browser_version ) {
			return false;
		}

		$dismissed = Admin_Options::get( Admin_Option_Category::CORE, self::DISMISSED_KEY, [] );
		if ( ! is_array( $dismissed ) ) {
			return false;
		}

		$key          = self::spike_key( $browser, $browser_version );
		$dismissed_at = (int) ( $dismissed[ $key ] ?? 0 );

		return $dismissed_at > 0 && ( time() - $dismissed_at ) < self::DISMISS_COOLDOWN_SECONDS;
	}

	/**
	 * Build lookup key for dismissal tracking.
	 */
	private static function spike_key( string $browser, string $browser_version ): string {
		return $browser . '|' . $browser_version;
	}

	/**
	 * Trigger task re-evaluation when admin tasks component is loaded.
	 */
	private function schedule_task_validation(): void {
		if ( isset( \Burst\burst_loader()->admin->tasks ) ) {
			\Burst\burst_loader()->admin->tasks->schedule_task_validation();
		}
	}
}
