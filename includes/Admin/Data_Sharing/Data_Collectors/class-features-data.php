<?php

namespace Burst\Admin\Data_Sharing\Data_Collectors;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Burst\Admin\AI\Ai_Client;
use Burst\Admin\Admin_Options;
use Burst\Admin\Database\Query;
use Burst\Admin\Database\Query_Executor;
use Burst\Admin\DomainTypes\Admin_Option_Category;
use Burst\Admin\Notifications\Alert_Preferences;
use Burst\Admin\Opportunities\Opportunities;
use Burst\Admin\Reports\Report;
use Burst\Admin\Search_Console\State_Store;
use Burst\Admin\Search_Console\Token_Store;
use Burst\Admin\Statistics\Green_Hosting;
use Burst\Admin\Traffic_Peak;
use Burst\Admin\Uptime\Uptime;
use Burst\Admin\Year_In_Review\Year_In_Review;
use Burst\Admin\Year_In_Review\Year_In_Review_Builder;
use Burst\Frontend\Tracking\High_Traffic_Buffer;
use Burst\Frontend\Tracking\Spam_Block_Presets;
use Burst\Traits\Database_Helper;
use Burst\Traits\Helper;

/**
 * Class Features_Data
 *
 * Collects whether features are switched on and whether they work, so a
 * feature that is enabled but not connected or not running does not count as
 * in use. Only states and counts are shared: no names, urls or addresses.
 */
class Features_Data extends Data_Collector {
	use Helper;
	use Database_Helper;

	/**
	 * Slack connect method when no webhook is stored.
	 */
	public const SLACK_NOT_CONNECTED = 'none';

	private int $capture_data_from;

	private int $capture_data_to;

	/**
	 * Constructor.
	 *
	 * @param int $capture_data_from Start of the period that counts are taken over.
	 * @param int $capture_data_to   End of that period.
	 */
	public function __construct( int $capture_data_from, int $capture_data_to ) {
		$this->capture_data_from = $capture_data_from;
		$this->capture_data_to   = $capture_data_to;
	}

	/**
	 * Get how Slack was connected.
	 *
	 * Slack is a Pro feature, so Pro answers through the filter and free
	 * always reports no connection.
	 *
	 * @return string 'none', 'oauth' (one-click connect) or 'manual' (pasted webhook URL).
	 */
	public static function get_slack_connect_method(): string {
		$method = (string) apply_filters( 'burst_data_sharing_slack_connect_method', self::SLACK_NOT_CONNECTED );

		return in_array( $method, [ 'oauth', 'manual' ], true ) ? $method : self::SLACK_NOT_CONNECTED;
	}

	/**
	 * Collect the feature usage data.
	 *
	 * @return array<string, bool|int|string|array<int, string>|null> Feature states and counts.
	 */
	public function collect_data(): array {
		return array_merge(
			$this->get_feature_toggles(),
			$this->get_notification_usage(),
			$this->get_search_console_usage(),
			$this->get_buffer_usage(),
			$this->get_custom_event_usage(),
			( new Uptime() )->get_usage_state(),
			$this->get_search_usage(),
			$this->get_content_ideas_usage(),
			$this->get_integration_usage(),
			$this->get_goal_health_usage(),
			$this->get_data_management_usage(),
			$this->get_anomaly_counts(),
			$this->get_health_state(),
			$this->get_dashboard_usage(),
			$this->get_year_in_review_usage()
		);
	}

	/**
	 * Feature switches that are not part of the settings section.
	 *
	 * @return array<string, bool|string[]>
	 */
	private function get_feature_toggles(): array {
		return [
			'essentials_mode'              => $this->get_option_bool( 'essentials_mode' ),
			'enable_custom_events'         => $this->get_option_bool( 'enable_custom_events' ),
			'track_gtag_events'            => $this->get_option_bool( 'track_gtag_events' ),
			'track_gtag_custom_parameters' => $this->get_option_bool( 'track_gtag_custom_parameters' ),
			'track_downloads'              => $this->get_option_bool( 'track_downloads' ),
			'track_external_links'         => $this->get_option_bool( 'track_external_links' ),
			'enable_shortcodes'            => $this->get_option_bool( 'enable_shortcodes' ),
			'uses_custom_block_rules'      => $this->is_filled( $this->get_option( 'custom_block_rules', '' ) ),
			'spam_blocking_presets'        => Spam_Block_Presets::normalize_selected_presets( $this->get_option( 'spam_blocking_presets', [] ) ),
			'spam_browser_spike_detected'  => '' !== (string) ( Admin_Options::get( Admin_Option_Category::CORE, 'spam_browser_spike', [] )['browser'] ?? '' ),
			// The same condition the tracking uses: the setting only counts while Burst is network active.
			'track_network_wide'           => is_multisite() && (bool) get_site_option( 'burst_track_network_wide' ) && self::is_networkwide_active(),
			'green_hosting_checked'        => Green_Hosting::has_been_checked(),
			'uses_green_hosting'           => Green_Hosting::uses_green_hosting(),
		];
	}

	/**
	 * Slack connection and the channel each alert is sent to.
	 *
	 * An alert counts for a channel only when it can be sent there: the alert
	 * exists on this install (spike and drop are Pro), email has a recipient
	 * and Slack has a connected workspace. The stored switches alone default to on.
	 *
	 * @return array<string, bool|string>
	 */
	private function get_notification_usage(): array {
		$slack_connect_method = self::get_slack_connect_method();
		$usage                = [
			'slack_connect_method'    => $slack_connect_method,
			'default_report_channels' => Report::get_default_channels(),
		];

		$preferences       = new Alert_Preferences();
		$available_rows    = $preferences->get_storable_rows();
		$available_channel = [
			'email' => [] !== $preferences->get_email_recipients(),
			'slack' => self::SLACK_NOT_CONNECTED !== $slack_connect_method,
		];

		foreach ( $preferences->get_all() as $row => $channels ) {
			foreach ( Alert_Preferences::CHANNELS as $channel ) {
				$usage[ "alert_{$row}_{$channel}" ] = in_array( $row, $available_rows, true )
					&& $available_channel[ $channel ]
					&& ! empty( $channels[ $channel ] );
			}
		}

		return $usage;
	}

	/**
	 * Whether Search Console is connected and matched to a property.
	 *
	 * The property itself is the site's address and is never shared.
	 *
	 * @return array<string, string|bool|null>
	 */
	private function get_search_console_usage(): array {
		$state           = new State_Store();
		$token_store     = new Token_Store();
		$property_status = $state->property_status();

		return [
			'search_console_status'          => $token_store->status(),
			'search_console_connect_method'  => $token_store->connect_method(),
			'search_console_property_status' => $property_status,
			// Null while no property is matched, or when the match predates the stored scope.
			// A property that became unavailable stays stored, so the status decides.
			'search_console_property_exact'  => 'matched' === $property_status ? $state->property_exact() : null,
		];
	}

	/**
	 * Whether high-traffic buffer mode runs, and the traffic peak that tells
	 * which sites would need it.
	 *
	 * @return array<string, bool|int>
	 */
	private function get_buffer_usage(): array {
		return [
			// False while the mode is switched on means hits fall back to direct database writes.
			'buffer_active'           => High_Traffic_Buffer::is_active(),
			'buffer_quarantine_files' => $this->count_quarantine_files(),
			'peak_hourly_pageviews'   => Traffic_Peak::get_peak(),
		];
	}

	/**
	 * Count the buffer files with batches the processor gave up on. Failed
	 * batches from one buffer file share a quarantine file.
	 *
	 * @return int Number of quarantine files, 0 when the mode is off.
	 */
	private function count_quarantine_files(): int {
		// Resolving the buffer directory creates it, so leave it alone while the mode is off.
		if ( ! High_Traffic_Buffer::is_buffer_enabled() ) {
			return 0;
		}

		$files = glob( High_Traffic_Buffer::get_buffer_dir() . '*.quarantine' );

		return is_array( $files ) ? count( $files ) : 0;
	}

	/**
	 * Number of custom events and distinct event names in the period.
	 *
	 * @return array<string, int> Empty when the count did not finish, so a
	 *                            missing count is not reported as zero.
	 */
	private function get_custom_event_usage(): array {
		if ( ! $this->table_exists( 'burst_events' ) ) {
			return [
				'custom_events_count'      => 0,
				'custom_event_names_count' => 0,
			];
		}

		$query = Query::create()
			->select( [ 'COUNT(*) AS events', 'COUNT(DISTINCT name_id) AS names' ] )
			->from( 'burst_events' )
			->where_between( 'time', $this->capture_data_from, $this->capture_data_to, '%d' );
		$sql   = $this->add_query_timeout_hint( $query->prepare_sql(), $this->resolve_query_timeout_ms( 'burst_query_timeout_ms', 'burst_query_timeout_ms_background' ) );

		// The usage data is sent once per interval, so a cached result has no reader.
		$executor = Query_Executor::create()
			->fingerprint( 'data_sharing_custom_events' )
			->cache_ttl( 0 );
		$row      = $executor->run( $sql, 'get_row', \ARRAY_A );

		if ( ! is_array( $row ) || $executor->timed_out || $executor->failed ) {
			return [];
		}

		return [
			'custom_events_count'      => (int) ( $row['events'] ?? 0 ),
			'custom_event_names_count' => (int) ( $row['names'] ?? 0 ),
		];
	}

	/**
	 * Whether WordPress searches are tracked, and how many were tracked in the period.
	 *
	 * @return array<string, bool|int> The count is left out when it did not
	 *                                 finish, so a missing count is not reported as zero.
	 */
	private function get_search_usage(): array {
		$usage = [ 'track_search' => $this->get_option_bool( 'track_search', true ) ];

		if ( ! $this->table_exists( 'burst_statistics_searches' ) ) {
			$usage['site_searches_count'] = 0;
			return $usage;
		}

		$query = Query::create()
			->select( [ 'COUNT(*) AS searches' ] )
			->from( 'burst_statistics_searches' )
			->where_between( 'created', $this->capture_data_from, $this->capture_data_to, '%d' );
		$sql   = $this->add_query_timeout_hint( $query->prepare_sql(), $this->resolve_query_timeout_ms( 'burst_query_timeout_ms', 'burst_query_timeout_ms_background' ) );

		// The usage data is sent once per interval, so a cached result has no reader.
		$executor = Query_Executor::create()
			->fingerprint( 'data_sharing_site_searches' )
			->cache_ttl( 0 );
		$count    = $executor->run( $sql, 'get_var' );

		if ( ! is_numeric( $count ) || $executor->timed_out || $executor->failed ) {
			return $usage;
		}

		$usage['site_searches_count'] = (int) $count;
		return $usage;
	}

	/**
	 * Whether Content Ideas can run and was used in the period.
	 *
	 * Content Ideas is a Pro feature, so Pro answers through the filter and
	 * free reports it as unused. Only the keys of the defaults pass, each with
	 * the type of its default: the endpoint rejects a payload with an unknown key.
	 *
	 * @return array<string, bool|int>
	 */
	private function get_content_ideas_usage(): array {
		$availability = Ai_Client::get_availability();
		$defaults     = [
			'content_ideas_generated'       => false,
			'content_draft_requested'       => false,
			'content_ideas_min_searches'    => 0,
			'content_ideas_blocklist_terms' => 0,
		];

		$usage = apply_filters( 'burst_data_sharing_content_ideas_usage', $defaults, $this->capture_data_from, $this->capture_data_to );
		$usage = is_array( $usage ) ? array_intersect_key( $usage, $defaults ) + $defaults : $defaults;

		foreach ( $defaults as $key => $default ) {
			$usage[ $key ] = is_bool( $default ) ? (bool) $usage[ $key ] : max( 0, (int) $usage[ $key ] );
		}

		// Content Ideas and the AI assistant need a configured AI provider.
		$usage['ai_client_ready'] = ! empty( $availability['enabled'] );

		return $usage;
	}

	/**
	 * Whether an integration that needs a second step is connected, not only switched on.
	 *
	 * @return array<string, bool>
	 */
	private function get_integration_usage(): array {
		return [
			// Stored on the first signed request from a MainWP dashboard; the address itself is not shared.
			'mainwp_dashboard_paired' => '' !== (string) get_option( 'burst_mainwp_dashboard_url', '' ),
		];
	}

	/**
	 * Whether the "goal stopped counting" task is open, and how many goals the user put aside.
	 *
	 * @return array<string, bool|int>
	 */
	private function get_goal_health_usage(): array {
		$tasks = \Burst\burst_loader()->admin->tasks ?? null;

		return [
			// The task list, not the stored goal: a dismissal leaves the goal stored until the next task check.
			'goal_not_counting'           => null !== $tasks && $tasks->has_task( 'goal_not_counting' ),
			'goal_not_counting_dismissed' => $this->count_admin_option_list( Admin_Option_Category::CORE, 'goal_not_counting_dismissed' ),
		];
	}

	/**
	 * Which sources were imported and whether a scheduled export is on.
	 *
	 * @return array<string, bool|array<int, string>>
	 */
	private function get_data_management_usage(): array {
		$schedule = get_option( 'burst_export_schedule', [] );

		return [
			'import_sources'   => $this->get_import_sources(),
			'export_scheduled' => is_array( $schedule ) && ! empty( $schedule['enabled'] ),
		];
	}

	/**
	 * Get the sources of the completed imports, such as 'matomo' or 'plausible'.
	 *
	 * @return array<int, string> Distinct source keys.
	 */
	private function get_import_sources(): array {
		if ( ! $this->table_exists( 'burst_imports' ) ) {
			return [];
		}

		global $wpdb;
		$sources = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT source FROM {$wpdb->prefix}burst_imports WHERE status = %s ORDER BY source",
				'completed'
			)
		);

		return array_values( array_map( 'sanitize_key', $sources ) );
	}

	/**
	 * Number of traffic spikes and drops detected in the last week.
	 *
	 * Anomaly detection keeps an anomaly for a week and then removes it, so
	 * the stored list is that week and cannot cover the whole period. Only
	 * Pro detects and removes anomalies: after a switch to free the stored
	 * list no longer changes, so it is not counted there.
	 *
	 * @return array<string, int>
	 */
	private function get_anomaly_counts(): array {
		if ( ! $this->is_pro() ) {
			return [
				'anomaly_spikes_last_week' => 0,
				'anomaly_dips_last_week'   => 0,
			];
		}

		return [
			'anomaly_spikes_last_week' => $this->count_admin_option_list( Admin_Option_Category::ANOMALY, 'spikes' ),
			'anomaly_dips_last_week'   => $this->count_admin_option_list( Admin_Option_Category::ANOMALY, 'dips' ),
		];
	}

	/**
	 * Tracking health and the state of upgrades and the visitor index.
	 *
	 * @return array<string, bool|int|string>
	 */
	private function get_health_state(): array {
		$health = Admin_Options::get( Admin_Option_Category::DIAGNOSTICS, 'tracking_health', [] );
		$health = is_array( $health ) ? $health : [];

		return [
			'tracking_health_status'        => sanitize_key( (string) ( $health['status'] ?? 'unknown' ) ),
			'tracking_health_incident_days' => max( 0, (int) ( $health['incident_days'] ?? 0 ) ),
			'upgrade_incomplete'            => '' !== (string) Admin_Options::get( Admin_Option_Category::CORE, 'upgrade_incomplete', '' ),
			'db_upgrade_stalled'            => ! empty( get_option( 'burst_db_upgrade_stalled', [] ) ),
			'visitor_bitmaps_error'         => ! empty( get_option( 'burst_visitor_bitmaps_last_error', [] ) ),
			'ajax_fallback_active'          => (bool) Admin_Options::get( Admin_Option_Category::CORE, 'ajax_fallback_active', false ),
		];
	}

	/**
	 * How often dashboard tasks and quick wins were put aside, plus AI opportunities usage.
	 *
	 * @return array<string, bool|int>
	 */
	private function get_dashboard_usage(): array {
		return [
			'tasks_permanently_dismissed' => $this->count_admin_option_list( Admin_Option_Category::TASKS, 'permanently_dismissed' ),
			'quick_wins_dismissed'        => $this->count_admin_option_list( Admin_Option_Category::QUICK_WINS, 'dismissed' ),
			'quick_wins_snoozed'          => $this->count_admin_option_list( Admin_Option_Category::QUICK_WINS, 'snoozed' ),
			'ai_opportunities_connected'  => Opportunities::is_ai_opted_in() && Opportunities::is_ai_connected(),
			'ai_opportunities_generated'  => Opportunities::count_generated_in_period( $this->capture_data_from, $this->capture_data_to ),
		];
	}

	/**
	 * Whether last year's story was counted, had enough data, and was opened.
	 *
	 * @return array<string, bool>
	 */
	private function get_year_in_review_usage(): array {
		$year   = Year_In_Review::story_year();
		$status = Year_In_Review_Builder::get_status();
		$ready  = $year === $status['year'] && $status['eligible'];
		return [
			'year_in_review_ready'  => $ready,
			'year_in_review_viewed' => $ready && Year_In_Review::get_viewed_year() === $year,
		];
	}

	/**
	 * Count the entries of a list stored as an admin option.
	 *
	 * @param string $category Admin option category.
	 * @param string $key      Admin option key.
	 * @return int Number of entries, 0 when the option is not a list.
	 */
	private function count_admin_option_list( string $category, string $key ): int {
		$list = Admin_Options::get( $category, $key, [] );

		return is_array( $list ) ? count( $list ) : 0;
	}
}
