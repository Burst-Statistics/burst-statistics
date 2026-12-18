<?php
namespace Burst\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Burst\Admin\App\App;
use Burst\Admin\Abilities_Api\Abilities_Api;
use Burst\Admin\Archive\Archive;
use Burst\Admin\Burst_Wp_Cli\Burst_Wp_Cli;
use Burst\Admin\Capability\Network_Guard;
use Burst\Admin\Cron\Cron;
use Burst\Admin\Dashboard_Widget\Dashboard_Widget;
use Burst\Admin\Data_Sharing\Data_Sharing;
use Burst\Admin\Diagnostics\Tracking_Diagnostics;
use Burst\Admin\Diagnostics\Tracking_Health_Email;
use Burst\Admin\DB_Upgrade\DB_Upgrade;
use Burst\Admin\DB_Upgrade\Page_Url_Id_Migration;
use Burst\Admin\Debug\Debug;
use Burst\Admin\Editor\Editor;
use Burst\Admin\DomainTypes\Admin_Option_Category;
use Burst\Admin\Plugins\Plugin_Updates;
use Burst\Admin\Posts\Posts;
use Burst\Admin\Reports\Report_Logs;
use Burst\Admin\Reports\Reports;
use Burst\Admin\Search\Search;
use Burst\Admin\Errors\Errors;
use Burst\Admin\Events\Events;
use Burst\Admin\Export\Export_Manager;
use Burst\Admin\Import\Import_Manager;
use Burst\Admin\Integrations\Integrations_Settings;
use Burst\Admin\Opportunities\Opportunities;
use Burst\Admin\Search_Console\Search_Console;
use Burst\Admin\Engagement\Page_Weight;
use Burst\Admin\Feedback\Feedback;
use Burst\Admin\Engagement\Reading_Engagement;
use Burst\Admin\Share\Share;
use Burst\Admin\Tour\Tour;
use Burst\Admin\Uptime\Uptime;
use Burst\Admin\Year_In_Review\Year_In_Review;
use Burst\Admin\Geo_Ip\Geo_Ip;
use Burst\Admin\Statistics\Geo_Statistics;
use Burst\Admin\Statistics\Green_Hosting;
use Burst\Admin\Statistics\Goal_Statistics;
use Burst\Admin\Statistics\Statistics;
use Burst\Frontend\Goals\Goal;
use Burst\Frontend\Goals\Goals;
use Burst\Frontend\Tracking\Tracking;
use Burst\Traits\Admin_Helper;
use Burst\Traits\Database_Helper;
use Burst\Traits\Helper;
use Burst\Traits\Save;

class Admin {
	use Database_Helper;
	use Helper;
	use Admin_Helper;
	use Save;

	/**
	 * Hits removed per batch by the anomalous visitor cleanup; also the
	 * length of every IN () list it builds.
	 */
	private const CLEANUP_BATCH_SIZE = 1000;

	public Tasks $tasks;
	public Statistics $statistics;
	public App $app;
	public Share $share;

	/**
	 * Initialize the admin class
	 */
	public function init(): void {
		$recalculate_cron_interval = apply_filters( 'burst_recalculate_cron_interval', 'burst_every_ten_minutes' );
		add_action( $recalculate_cron_interval, [ $this, 'update_last_statistic_data' ] );
		add_action( 'burst_recalculate_bounces_cron', [ $this, 'recalculate_bounces' ] );
		// Outside the track-only gate: the frontend picks its tracking transport from the stored test result.
		$endpoint_test = new Endpoint_Test();
		$endpoint_test->init();

		if ( ! BURST_TRACK_ONLY ) {
			/**
			 * Tell the consent API we're following the api
			 */
			$plugin = BURST_PLUGIN;
			add_filter( "wp_consent_api_registered_$plugin", '__return_true' );
			add_filter( "plugin_action_links_$plugin", [ $this, 'plugin_settings_link' ] );
			add_filter( "network_admin_plugin_action_links_$plugin", [ $this, 'plugin_settings_link' ] );

			// deactivating.
			add_action( 'admin_footer', [ $this, 'deactivate_popup' ], 40 );
			add_action( 'admin_init', [ $this, 'listen_for_deactivation' ], 40 );
			add_action( 'admin_init', [ $this, 'add_privacy_info' ], 10 );

			// remove tables on multisite uninstall.
			add_filter( 'wpmu_drop_tables', [ $this, 'ms_remove_tables' ], 10, 2 );
			add_filter( 'burst_do_action', [ $this, 'maybe_delete_all_data' ], 10, 3 );
			add_action( 'burst_after_updated_goals', [ $this, 'create_js_file' ], 10, 1 );
			add_action( 'burst_after_saved_fields', [ $this, 'create_js_file' ], 10, 1 );
			// The baked should_load_ecommerce and consent_api_active tracking options depend on
			// which plugins are active, so the combined js file must be refreshed on (de)activation.
			add_action( 'activated_plugin', [ $this, 'schedule_js_file_refresh_on_plugin_change' ], 10, 2 );
			add_action( 'deactivated_plugin', [ $this, 'schedule_js_file_refresh_on_plugin_change' ], 10, 2 );
			add_action( 'burst_create_js_file', [ $this, 'create_js_file' ] );
			add_action( 'burst_detect_malicious_data', [ $this, 'detect_malicious_data' ] );
			add_action( 'burst_dismiss_task', [ $this, 'dismiss_malicious_data_notice' ], 10, 1 );
			// After run_table_init_hook (priority 10), so the goals table exists when the file is baked.
			add_action( 'wp_initialize_site', [ $this, 'create_js_file_for_new_site' ], 20, 1 );
			add_action( 'admin_init', [ $this, 'activation' ], 3, 1 );
			add_action( 'burst_activation', [ $this, 'setup_defaults' ], 20, 1 );
			add_action( 'burst_activation', [ $this, 'run_table_init_hook' ], 10, 0 );
			add_action( 'after_reset_stats', [ $this, 'run_table_init_hook' ], 10, 0 );
			add_action( 'wp_initialize_site', [ $this, 'run_table_init_hook' ], 10, 0 );
			add_action( 'burst_upgrade_before', [ $this, 'run_table_init_hook' ], 10, 0 );
			add_action( 'burst_cron_table_upgrade', [ $this, 'run_table_init_hook' ], 10, 0 );
			add_action( 'burst_validate_tasks', [ $this, 'validate_tasks' ] );
			add_action( 'plugins_loaded', [ $this, 'init_wpcli' ] );
			add_action( 'burst_scheduled_task_fix_malicious_data_removal', [ $this, 'clean_malicious_data' ] );
			add_action( 'burst_attempt_database_fix', [ $this, 'test_database_tables' ] );
			add_action( 'burst_weekly', [ $this, 'cleanup_bf_dismissed_tasks' ] );
			add_filter( 'burst_daily_jobs', [ $this, 'register_daily_jobs' ] );
			add_filter( 'burst_menu', [ $this, 'add_ecommerce_menu_item' ] );

			$this->maybe_update_site_scheme();
			$upgrade = new Upgrade();
			$upgrade->init();
			$db_upgrade = new DB_Upgrade();
			$db_upgrade->init();
			$cron = new Cron();
			$cron->init();

			$this->init_tracking_health();

			$archive = new Archive();
			$archive->init();

			$goal_statistics = new Goal_Statistics();
			$goal_statistics->init();
			$this->statistics = new Statistics();
			$this->statistics->init();
			$geo_statistics = new Geo_Statistics();
			$geo_statistics->init();
			$green_hosting = new Green_Hosting();
			$green_hosting->init();
			// The Country GeoIP database manager ships in free. Pro replaces it with
			// its City variant (Geo_Ip_Pro), so only load the core manager when Pro
			// is not active.
			if ( ! defined( 'BURST_PRO_FILE' ) ) {
				$geo_ip = new Geo_Ip();
				$geo_ip->init();
			}
			$search = new Search();
			$search->init();
			$errors = new Errors();
			$errors->init();
			$events = new Events();
			$events->init();
			$integrations_settings = new Integrations_Settings();
			$integrations_settings->init();
			$search_console = new Search_Console();
			$search_console->init();
			$reading_engagement = new Reading_Engagement();
			$reading_engagement->init();
			$page_weight = new Page_Weight();
			$page_weight->init();
			$feedback = new Feedback();
			$feedback->init();
			$reports = new Reports();
			$reports->init();
			$reports_logs = Report_Logs::instance();
			$reports_logs->init();
			$this->app = new App();
			$this->app->init();
			$abilities_api = new Abilities_Api();
			$abilities_api->init();

			$posts = new Posts();
			$posts->init();
			$editor = new Editor();
			$editor->init();

			$import_manager = new Import_Manager();
			$import_manager->init();
			$export_manager = new Export_Manager();
			$export_manager->init();

			// On init after Upgrade::check_upgrade() (priority 10): the review
			// notice queries the statistics table, which must be upgraded first.
			$review = new Review();
			add_action( 'init', [ $review, 'init' ], 20 );

			$tour = new Tour();
			$tour->init();

			// Smart update timing (Features > Smart update timing). Hooks
			// register unconditionally and gate themselves on the settings
			// toggles and stored opt-ins, so cron events keep a handler, stored
			// per-plugin opt-ins keep updating inside the window and enabling a
			// toggle takes effect in the request that saves it.
			$plugin_updates = new Plugin_Updates();
			$plugin_updates->init();

			$this->tasks = new Tasks();
			add_action( 'burst_tour_completed', [ $this->tasks, 'on_tour_completed' ] );

			$opportunities = new Opportunities();
			$opportunities->init();

			$widget = new Dashboard_Widget();
			$widget->init();

			$debug = new Debug();
			$debug->init();

			$milestones = new Milestones();
			$milestones->init();

			$traffic_peak = new Traffic_Peak();
			$traffic_peak->init();

			$year_in_review = new Year_In_Review();
			$year_in_review->init();

			$browser_spike_detector = new Browser_Spike_Detector();
			$browser_spike_detector->init();

			// Always initialized: it listens for the opt-in, and gates the sends itself.
			$data_sharing = new Data_Sharing();
			$data_sharing->init();

			$this->share = new Share();
			$this->share->init();

			$uptime = new Uptime();
			$uptime->init();
		}
	}

	/**
	 * Initialize the tracking health stack: the detector, the diagnostic
	 * collectors that run when it reports an issue, and the diagnostic email.
	 */
	private function init_tracking_health(): void {
		$tracking_health = new Tracking_Health();
		$tracking_health->init();

		$tracking_diagnostics = new Tracking_Diagnostics();
		$tracking_diagnostics->init();

		$tracking_health_email = new Tracking_Health_Email();
		$tracking_health_email->init();
	}

	/**
	 * Persist the detected SSL scheme so cron requests can use it as a fallback.
	 * Only runs outside of cron, where is_ssl() is reliable.
	 */
	private function maybe_update_site_scheme(): void {
		if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			return;
		}
		$detected_scheme = is_ssl() ? 'https' : 'http';
		if ( get_option( 'burst_site_scheme' ) !== $detected_scheme ) {
			update_option( 'burst_site_scheme', $detected_scheme, false );
		}
	}


	/**
	 * Cron to update the last 10 minutes of user data for bounces.
	 * first_time_visit needs no recalculation: it is set synchronously at
	 * session creation (the uid dictionary insert is the "first time ever
	 * seen" event); the finalize step of the uid migration backstops its
	 * window and cleans up the legacy known-uids table and crons.
	 */
	public function update_last_statistic_data(): void {
		if ( ! wp_next_scheduled( 'burst_recalculate_bounces_cron' ) ) {
			wp_schedule_single_event( time() + 60, 'burst_recalculate_bounces_cron' );
		}
	}

	/**
	 * Recalculate bounces using until last non-bounce
	 */
	public function recalculate_bounces(): void {
		$last_update    = get_option( 'burst_last_bounces_update', time() - 15 * MINUTE_IN_SECONDS );
		$default_cutoff = time() - apply_filters( 'burst_cron_update_range_seconds', 15 * MINUTE_IN_SECONDS );
		$time_cutoff    = ( $last_update < $default_cutoff ) ? $last_update : $default_cutoff;

		global $wpdb;

		$bounce_time_milliseconds = apply_filters( 'burst_bounce_time', 5000 );
		// Find sessions with >1 pageview or long time_on_page (engaged), then mark them as not bounced.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}burst_sessions sess
            INNER JOIN (
                SELECT session_id
                FROM {$wpdb->prefix}burst_statistics
                WHERE time > %d
                GROUP BY session_id
                HAVING COUNT(*) > 1
                    OR MAX(time_on_page) > %d
            ) nb ON sess.ID = nb.session_id
            SET sess.bounce = 0
            WHERE sess.bounce = 1",
				$time_cutoff,
				$bounce_time_milliseconds
			)
		);

		update_option( 'burst_last_bounces_update', time(), false );
	}

	/**
	 * Remove CM and BF tasks from the permanently dismissed array if it is february.
	 */
	public function cleanup_bf_dismissed_tasks(): void {
		if ( (int) gmdate( 'n' ) === 2 ) {
			\Burst\burst_loader()->admin->tasks->undismiss_task( 'bf_notice' );
			\Burst\burst_loader()->admin->tasks->undismiss_task( 'cm_notice' );
		}
	}

	/**
	 * Run a daily check if all database tables exist.
	 */
	public function test_database_tables(): void {
		// do not run if the plugin is just activated.
		$plugin_activated_time = get_option( 'burst_activation_time', 0 );
		$one_hour_ago          = time() - HOUR_IN_SECONDS;
		if ( $plugin_activated_time === 0 || $one_hour_ago < $plugin_activated_time ) {
			return;
		}

		$table_names    = $this->get_table_list();
		$missing_tables = [];
		foreach ( $table_names as $table_name ) {
			if ( ! $this->table_exists( $table_name ) ) {
				$missing_tables[] = $table_name;
			}
		}

		if ( ! empty( $missing_tables ) ) {
			$first_attempt = ! Admin_Options::get( Admin_Option_Category::CORE, 'attempt_database_fix', false );
			if ( $first_attempt ) {
				// first, try installing them.
				$this->run_table_init_hook();
				Admin_Options::update( Admin_Option_Category::CORE, 'attempt_database_fix', true );
				wp_schedule_single_event( time() + 10, 'burst_attempt_database_fix' );
			} else {
				Admin_Options::update( Admin_Option_Category::CORE, 'missing_tables', implode( ',', $missing_tables ) );
			}
		} else {
			Admin_Options::delete( Admin_Option_Category::CORE, 'missing_tables' );
			Admin_Options::delete( Admin_Option_Category::CORE, 'attempt_database_fix' );
		}
	}

	/**
	 * Initialize WP CLI
	 *
	 * @throws \Exception //exception.
	 */
	public function init_wpcli(): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}

		// Register the command.
		\WP_CLI::add_command( 'burst', Burst_Wp_Cli::class );
	}

	/**
	 * Offload the malicious data detection two minutes later in the future.
	 * This also resolves a missing table error right after deactivating, and activating the plugin again with data reset.
	 */
	public function schedule_detect_malicious_data_cron(): void {
		if ( ! wp_next_scheduled( 'burst_detect_malicious_data' ) ) {
			wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, 'burst_detect_malicious_data' );
		}
	}
	/**
	 * Check if there is anomalous data in the past 24 hours, over 1000 requests from one visitor.
	 */
	public function detect_malicious_data(): void {
		if ( ! $this->user_can_manage() ) {
			return;
		}

		// Pre-migration sites still store varchar uid strings; skip until the uid
		// dictionary migration completes (within days) — detection resumes then.
		if ( ! $this->uid_id_active() ) {
			return;
		}

		// A visitor whose hits are being removed still has hits until the last
		// batch ran; detecting it again would bring the task back mid-cleanup.
		if ( (int) get_option( 'burst_cleanup_running_uid', 0 ) > 0 ) {
			return;
		}

		$interval_days = (int) apply_filters( 'burst_data_cleanup_interval_days', 1 );
		$data_treshold = (int) apply_filters( 'burst_data_cleanup_treshold', 1000 );
		global $wpdb;
		$uids = $wpdb->get_results(
			$wpdb->prepare(
				"
            SELECT uid_id, COUNT(*) as record_count
            FROM {$wpdb->prefix}burst_statistics
            WHERE time > UNIX_TIMESTAMP(NOW() - INTERVAL %d DAY)
            GROUP BY uid_id
            HAVING COUNT(*) > %d LIMIT 1;
        ",
				$interval_days,
				$data_treshold
			),
			ARRAY_A
		);

		// Post-migration statistics.uid_id holds integer dictionary ids, so the
		// detected value is stored normalized as a positive int.
		$uid = ! empty( $uids ) ? absint( reset( $uids )['uid_id'] ) : 0;
		if ( $uid > 0 ) {
			update_option( 'burst_cleanup_uid', $uid, false );
			$total_hits   = array_sum( wp_list_pluck( $uids, 'record_count' ) );
			$average_hits = round( $total_hits / count( $uids ) );
			update_option( 'burst_cleanup_uid_visits', $average_hits, false );
			update_option( 'burst_cleanup_data_detected_time', time(), false );
		} else {
			// if this notice is over two weeks old, clear it.
			$detected_time     = (int) get_option( 'burst_cleanup_data_detected_time', time() );
			$max_age_threshold = time() - ( 14 * DAY_IN_SECONDS );
			if ( $detected_time < $max_age_threshold ) {
				$this->clear_malicious_data_notice();
			}
		}
	}

	/**
	 * Register Admin daily jobs.
	 *
	 * @param array<string, array{callback: callable, weight?: string, order?: int}> $jobs Registered daily jobs.
	 * @return array<string, array{callback: callable, weight?: string, order?: int}>
	 */
	public function register_daily_jobs( array $jobs ): array {
		$jobs['create_js_file']                      = [
			'callback' => [ $this, 'create_js_file' ],
			'weight'   => 'light',
			'order'    => 10,
		];
		$jobs['schedule_detect_malicious_data_cron'] = [
			'callback' => [ $this, 'schedule_detect_malicious_data_cron' ],
			'weight'   => 'light',
			'order'    => 20,
		];
		$jobs['validate_tasks']                      = [
			'callback' => [ $this, 'validate_tasks' ],
			'weight'   => 'light',
			'order'    => 30,
		];
		$jobs['test_database_tables']                = [
			'callback' => [ $this, 'test_database_tables' ],
			'weight'   => 'light',
			'order'    => 40,
		];
		$jobs['cleanup_orphaned_block_goals']        = [
			'callback' => [ $this, 'cleanup_orphaned_block_goals' ],
			'weight'   => 'light',
			'order'    => 50,
		];

		return $jobs;
	}

	/**
	 * Handle the dismissal of the anomalous visitor task. The task's "fix"
	 * button sets burst_clean_data and then dismisses the task in the same
	 * request, so a dismissal with burst_clean_data set starts the cleanup;
	 * a plain dismissal discards the detection.
	 *
	 * @param string $task_id The dismissed task.
	 */
	public function dismiss_malicious_data_notice( string $task_id ): void {
		if ( $task_id !== 'malicious_data_removal' ) {
			return;
		}

		if ( get_option( 'burst_clean_data' ) ) {
			$this->start_malicious_data_cleanup();
		}
		$this->clear_malicious_data_notice();
	}

	/**
	 * Delete the detection state of the anomalous visitor task.
	 */
	private function clear_malicious_data_notice(): void {
		delete_option( 'burst_cleanup_data_detected_time' );
		delete_option( 'burst_clean_data' );
		delete_option( 'burst_cleanup_uid' );
		delete_option( 'burst_cleanup_uid_visits' );
	}

	/**
	 * Hand the detected visitor over to the batched cleanup: store its id in
	 * burst_cleanup_running_uid and the time of its first hit, from which the
	 * visitor bitmaps are rebuilt once the cleanup is done. A detection that
	 * is invalid or over two weeks old starts nothing.
	 */
	private function start_malicious_data_cleanup(): void {
		$uid_raw       = get_option( 'burst_cleanup_uid' );
		$detected_time = (int) get_option( 'burst_cleanup_data_detected_time', time() );

		// Detection stores an integer dictionary id; anything else is invalid.
		if ( ! is_scalar( $uid_raw ) || ! ctype_digit( (string) $uid_raw ) || (int) $uid_raw <= 0 ) {
			self::error_log( 'Invalid uid dictionary id, cleanup aborted.' );
			return;
		}
		if ( $detected_time < time() - ( 14 * DAY_IN_SECONDS ) ) {
			return;
		}

		$uid = (int) $uid_raw;
		global $wpdb;
		$first_hit = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MIN(time) FROM {$wpdb->prefix}burst_statistics WHERE uid_id = %d", $uid ) );
		update_option( 'burst_cleanup_running_uid', $uid, false );
		update_option( 'burst_cleanup_running_from', $first_hit > 0 ? $first_hit : time(), false );
	}

	/**
	 * Remove every hit of the anomalous visitor, with the rows that belong
	 * to those hits and the sessions they leave empty. Runs on the cron event
	 * the task's "fix" button schedules, in batches within a time budget, and
	 * schedules itself again while hits remain, so a visitor with hundreds of
	 * thousands of hits never exceeds a request's time limit.
	 *
	 * @hooked burst_scheduled_task_fix_malicious_data_removal
	 */
	public function clean_malicious_data(): void {
		if ( ! $this->user_can_manage() ) {
			return;
		}

		// Pre-migration the identity is still the varchar uid string, so an integer comparison
		// would match the wrong rows; skip until the uid dictionary migration
		// completes (within days) — the armed cleanup resumes then.
		if ( ! $this->uid_id_active() ) {
			return;
		}

		$uid = (int) get_option( 'burst_cleanup_running_uid', 0 );
		if ( $uid <= 0 ) {
			return;
		}

		$deadline = microtime( true ) + (float) apply_filters( 'burst_data_cleanup_time_budget', 10.0 );
		do {
			$deleted = $this->delete_visitor_hits_batch( $uid );
		} while ( $deleted >= self::CLEANUP_BATCH_SIZE && microtime( true ) < $deadline );

		if ( $deleted >= self::CLEANUP_BATCH_SIZE ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'burst_scheduled_task_fix_malicious_data_removal' );
			return;
		}

		$this->finish_malicious_data_cleanup();
	}

	/**
	 * Delete one batch of a visitor's hits, the rows that reference them and
	 * the sessions left without hits. The batch size also bounds every IN ()
	 * list, keeping each query far below a host's query length cap (WP
	 * Engine never runs a query over ~16,000 characters).
	 *
	 * @param int $uid Visitor dictionary id (burst_statistics.uid_id).
	 * @return int Hits deleted; fewer than CLEANUP_BATCH_SIZE means none remain.
	 */
	private function delete_visitor_hits_batch( int $uid ): int {
		global $wpdb;
		$hits = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, session_id FROM {$wpdb->prefix}burst_statistics WHERE uid_id = %d LIMIT %d",
				$uid,
				self::CLEANUP_BATCH_SIZE
			)
		);
		if ( ! is_array( $hits ) || empty( $hits ) ) {
			return 0;
		}

		$this->delete_hit_child_rows( array_map( static fn( object $hit ): int => (int) $hit->ID, $hits ) );
		$this->delete_hits( $hits );
		return count( $hits );
	}

	/**
	 * Delete the rows that reference the given hits by statistic_id, so the
	 * cleanup leaves no orphans behind. Orders are not touched: sales data is
	 * never removed by a traffic cleanup.
	 *
	 * @param int[] $statistic_ids Hit ids, at most CLEANUP_BATCH_SIZE.
	 */
	private function delete_hit_child_rows( array $statistic_ids ): void {
		global $wpdb;
		$tables       = (array) apply_filters(
			'burst_cleanup_hit_child_tables',
			[ 'burst_goal_statistics', 'burst_statistics_searches', 'burst_statistics_external_links', 'burst_parameters', 'burst_campaigns', 'burst_forms' ]
		);
		$placeholders = implode( ',', array_fill( 0, count( $statistic_ids ), '%d' ) );
		foreach ( $tables as $table ) {
			$table = sanitize_key( (string) $table );
			if ( ! $this->table_exists( $table ) ) {
				continue;
			}
			$sql = "DELETE FROM {$wpdb->prefix}{$table} WHERE statistic_id IN ($placeholders)";
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table checked with table_exists(), placeholders are %d only.
			$wpdb->query( $wpdb->prepare( $sql, ...$statistic_ids ) );
		}
	}

	/**
	 * Close the cleanup: re-arm the visitor bitmap builder from the day of
	 * the visitor's first hit and bump the generation, so cached day sets
	 * that still count the removed visitor rebuild.
	 */
	private function finish_malicious_data_cleanup(): void {
		$affected_from = wp_date( 'Y-m-d', (int) get_option( 'burst_cleanup_running_from', time() ) );
		$rebuild_from  = (string) get_option( 'burst_visitor_bitmaps_rebuild_from' );
		if ( '' === $rebuild_from || $affected_from < $rebuild_from ) {
			update_option( 'burst_visitor_bitmaps_rebuild_from', $affected_from, false );
		}
		update_option( 'burst_visitor_bitmaps_generation', (string) time(), false );

		delete_option( 'burst_cleanup_running_uid' );
		delete_option( 'burst_cleanup_running_from' );
	}

	/**
	 * Once a day, check if any tasks need to be added again
	 */
	public function validate_tasks(): void {
		$this->tasks->validate_tasks();
	}

	/**
	 * Activation processing
	 */
	public function activation(): void {
		if ( ! $this->has_admin_access() ) {
			return;
		}

		if ( get_option( 'burst_run_activation' ) ) {
			do_action( 'burst_activation' );
			update_option( 'burst_run_activation', false );
		}
	}

	/**
	 * Compile js file from settings and javascript so we can prevent inline variables
	 */
	public function create_js_file(): void {
		if ( ! $this->user_can_manage() ) {
			return;
		}

		$localize_args = \Burst\burst_loader()->frontend->tracking->get_options();

		// window.burst = window.burst || {} + Object.assign (not `let burst = {...}`): a `let`
		// declaration here would create a lexical binding scoped to this file, shadowing
		// window.burst entirely and silently ignoring a pre-init placeholder a theme/plugin
		// set on window.burst before this combined file loaded (see class-frontend.php).
		$js = $this->get_burst_bootstrap_script( $localize_args );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$js                .= file_get_contents( BURST_PATH . 'assets/js/build/' . $this->get_tracking_script_basename() );
		$ghost_mode_enabled = apply_filters( 'burst_obfuscate_filename', $this->get_option_bool( 'ghost_mode' ) );
		$filename           = $this->get_frontend_js_filename( $ghost_mode_enabled );
		$upload_dir         = $this->upload_dir( 'js', $ghost_mode_enabled, true );
		$file               = $upload_dir . $filename;

		// copy the other tracking-path scripts to uploads dir if ghost mode is enabled.
		$script_copy_failed = false;
		if ( $ghost_mode_enabled ) {
			$js = $this->strip_window_exports( $js );
			foreach ( $this->get_ghost_mode_scripts() as $bundled_file => $ghost_file ) {
				$original_file   = BURST_PATH . $bundled_file;
				$obfuscated_file = $upload_dir . $ghost_file;
				// also refresh an existing copy when the bundled file is newer, e.g. after a plugin update.
				if ( ! file_exists( $obfuscated_file ) || filemtime( $original_file ) > filemtime( $obfuscated_file ) ) {
					$script_copy_failed = ! copy( $original_file, $obfuscated_file ) || $script_copy_failed;
				}
			}
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		global $wp_filesystem;
		$written = false;
		if ( WP_Filesystem() && $wp_filesystem->is_dir( $upload_dir ) && $wp_filesystem->is_writable( $upload_dir ) ) {
			// Write to a temp file and rename it into place, so a request served
			// mid-write never loads a truncated script. The temp name is unique per
			// call: concurrent runs (e.g. parallel requests during an upgrade) would
			// otherwise rename each other's temp file away mid-write.
			$temp_file = $file . '.' . uniqid( '', true ) . '.tmp';
			$written   = (bool) $wp_filesystem->put_contents( $temp_file, $js, FS_CHMOD_FILE );
			if ( $written ) {
				$written = $wp_filesystem->move( $temp_file, $file, true );
			}
			if ( ! $written && $wp_filesystem->exists( $temp_file ) ) {
				$wp_filesystem->delete( $temp_file );
			}
		}

		// Only clear the error flag once everything is actually on disk: put_contents()
		// can fail with a writable directory (e.g. an unwritable existing file), and
		// WP_Filesystem() itself can fail (e.g. FS_METHOD ftpext without credentials).
		if ( $written && ! $script_copy_failed ) {
			Admin_Options::delete( Admin_Option_Category::CORE, 'js_write_error' );
			$this->delete_js_files( $ghost_mode_enabled );
		} else {
			Admin_Options::update( Admin_Option_Category::CORE, 'js_write_error', true );
		}
	}

	/**
	 * Delete generated tracking JS files from the uploads directory.
	 *
	 * @param bool|null $keep_ghost_mode When a mode is passed, that mode's files are kept and
	 *                                   only the other mode's files are removed, so toggling
	 *                                   ghost mode does not leave orphaned public files behind.
	 *                                   Null removes the files of both modes.
	 */
	public function delete_js_files( ?bool $keep_ghost_mode = null ): void {
		if ( ! $this->user_can_manage() ) {
			return;
		}

		$files = [];
		if ( $keep_ghost_mode !== true ) {
			$files[] = $this->upload_dir( 'js', true, true ) . $this->get_frontend_js_filename( true );
			foreach ( $this->get_ghost_mode_scripts() as $ghost_file ) {
				$files[] = $this->upload_dir( 'js', true, true ) . $ghost_file;
			}
		}
		if ( $keep_ghost_mode !== false ) {
			$files[] = $this->upload_dir( 'js', false, true ) . $this->get_frontend_js_filename( false );
		}
		foreach ( $files as $file ) {
			if ( file_exists( $file ) ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Create the js file for a newly created multisite site, in the context of that site.
	 *
	 * @param \WP_Site $new_site The site being initialized.
	 */
	public function create_js_file_for_new_site( \WP_Site $new_site ): void {
		switch_to_blog( (int) $new_site->blog_id );
		$this->create_js_file();
		restore_current_blog();
	}

	/**
	 * Schedule a combined js file refresh when a plugin that changes the baked tracking
	 * options is (de)activated: an ecommerce integration (should_load_ecommerce) or the
	 * WP Consent API (consent_api_active).
	 *
	 * Deferred to a single cron event on purpose: during the (de)activation request itself the
	 * baked values would be stale — the ecommerce tracking filter was registered from the
	 * pre-change plugin state, and plugin_is_active() and is_wp_consent_api_active() check
	 * constants and functions that are still loaded while a plugin is being deactivated.
	 *
	 * A network-wide (de)activation changes the baked values on every site, so the refresh is
	 * scheduled on the first 100 sites (the get_sites() default). The loop is capped to keep the
	 * (de)activation request fast: a fatal here would leave the network change unsaved, and
	 * burst_daily rebuilds the files of the remaining sites within a day. The loop goes through
	 * Network_Guard::for_each_site(), which runs it for a network admin and WP-CLI, and for a
	 * network-active Burst also in cron, an upgrade and its activation. When the guard refuses,
	 * the refresh is still scheduled for the current site.
	 *
	 * @param string $plugin       Plugin file as passed by the (de)activated_plugin hooks.
	 * @param bool   $network_wide Whether the plugin was (de)activated for the whole network.
	 */
	public function schedule_js_file_refresh_on_plugin_change( string $plugin, bool $network_wide = false ): void {
		if ( ! $this->plugin_change_affects_js_file( $plugin ) ) {
			return;
		}

		if ( ! $network_wide || ! is_multisite() ) {
			$this->schedule_js_file_refresh();
			return;
		}

		$ran_for_network = Network_Guard::for_each_site(
			function (): void {
				$this->schedule_js_file_refresh();
			}
		);
		if ( ! $ran_for_network ) {
			$this->schedule_js_file_refresh();
		}
	}

	/**
	 * Check whether (de)activating this plugin changes a value baked into the combined js file.
	 *
	 * @param string $plugin Plugin file as passed by the (de)activated_plugin hooks.
	 */
	private function plugin_change_affects_js_file( string $plugin ): bool {
		return dirname( $plugin ) === 'wp-consent-api'
			|| \Burst\burst_loader()->integrations->is_ecommerce_integration_plugin( $plugin );
	}

	/**
	 * Strip window export statements from JavaScript file.
	 *
	 * @param string $js_content The JavaScript content.
	 * @return string The processed JavaScript content.
	 */
	private function strip_window_exports( string $js_content ): string {
		$pattern    = '/,window\.burst_uid\s*=\s*burst_uid\s*,\s*window\.burst_use_cookies\s*=\s*burst_use_cookies\s*,\s*window\.burst_fingerprint\s*=\s*burst_fingerprint\s*,\s*window\.burst_update_hit\s*=\s*burst_update_hit\s*;?/';
		$js_content = preg_replace( $pattern, '', $js_content );
		return preg_replace( '/\n{3,}/', "\n\n", $js_content );
	}

	/**
	 * Install or update the Burst tables, on multisite for every site as well.
	 *
	 * Hooked with zero accepted arguments, so hook arguments (wp_initialize_site
	 * passes a WP_Site) never reach $include_subsites.
	 *
	 * @param bool $include_subsites Whether to run burst_install_tables on every
	 *                               site of the network too. A caller acting on
	 *                               one site only (the reset) passes false, so a
	 *                               site administrator does not run DDL on sites
	 *                               they hold no role on.
	 * @return bool True when burst_install_tables actually fired, false on each
	 *              of the exits below: the install already ran in this request,
	 *              the plugin is being uninstalled, or another request holds the
	 *              upgrade lock.
	 */
	public function run_table_init_hook( bool $include_subsites = true ): bool {
		// if already running, exit.
		if ( defined( 'BURST_INSTALL_TABLES_RUNNING' ) ) {
			return false;
		}

		define( 'BURST_INSTALL_TABLES_RUNNING', true );
		// What Upgrade::check_upgrade() reads is the result of this run.
		Upgrade::reset_install_state();

		// don't run on uninstall.
		if ( defined( 'BURST_UNINSTALLING' ) ) {
			return false;
		}

		if ( ! $this->acquire_upgrade_lock() ) {
			// Upgrade::check_upgrade() fires this install through
			// burst_upgrade_before and cannot read the return value of an
			// action callback, so it learns about the contention here.
			Upgrade::record_install_lock_contention();
			return false;
		}

		do_action( 'burst_install_tables' );
		// we need to run table creation across subsites as well.
		// Deliberately left reachable from a site admin: after "delete all data"
		// on their own site, the next upgrade check runs this loop. It is the
		// idempotent schema install that activation, upgrades and cron run anyway,
		// so excluding that path is not worth its complexity.
		if ( $include_subsites && is_multisite() ) {
			$sites = get_sites();
			if ( count( $sites ) > 0 ) {
				foreach ( $sites as $site ) {
					switch_to_blog( (int) $site->blog_id );
					do_action( 'burst_install_tables' );
					restore_current_blog();
				}
			}
		}
		Upgrade::finish_install_run();
		$this->release_upgrade_lock();
		return true;
	}

	/**
	 * Register the suggested privacy policy text with WordPress.
	 *
	 * Side effect: adds the text to the privacy policy guide under
	 * Settings > Privacy.
	 */
	public function add_privacy_info(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			'Burst Statistics',
			wp_kses_post( wpautop( $this->get_privacy_policy_content(), false ) )
		);
	}

	/**
	 * Build the suggested privacy policy text for the current settings.
	 *
	 * The text names what Burst stores in the visitor's browser, which depends
	 * on how visitors are recognized, and whether a Global Privacy Control
	 * signal stops tracking. WordPress shows a notice when this text changes,
	 * so a site owner who switches the recognition mode is told to update the
	 * privacy page.
	 *
	 * @return string Plain text with paragraphs separated by blank lines.
	 */
	public function get_privacy_policy_content(): string {
		$paragraphs   = [];
		$paragraphs[] = sprintf(
			// translators: 1: opening anchor tag to the privacy statement, 2: closing anchor tag.
			__( 'This website uses Burst Statistics to analyze how visitors use the site. The statistics are stored on this website\'s own server and are not shared with other parties. For more information, please read the %1$sPrivacy Statement%2$s from Burst.', 'burst-statistics' ),
			'<a href="https://burst-statistics.com/legal/privacy-statement/" target="_blank">',
			'</a>'
		);
		$paragraphs[] = $this->get_privacy_policy_recognition_text();
		if ( $this->get_option_bool( 'enable_do_not_track' ) ) {
			$paragraphs[] = __( 'If your browser sends a Global Privacy Control or Do Not Track signal, your visit is not tracked.', 'burst-statistics' );
		}
		$paragraphs[] = $this->get_privacy_policy_opt_out_text();

		return implode( "\n\n", $paragraphs );
	}

	/**
	 * Describe how Burst recognizes visitors, for the privacy policy text.
	 *
	 * Follows the tracker: only "cookie" sets the burst_uid cookie, "private_mode"
	 * hashes the request on the server, and any other value makes the tracker
	 * send a fingerprint.
	 *
	 * @return string One paragraph for the configured privacy level.
	 */
	private function get_privacy_policy_recognition_text(): string {
		$privacy_level = $this->get_option( 'privacy_level', 'cookie' );
		if ( 'private_mode' === $privacy_level ) {
			return __( 'Burst uses no cookie to recognize you and does not recognize you across days. Your visit is counted with an identifier made from your IP address and browser, combined with a value that changes daily. Your IP address is not stored with the statistics.', 'burst-statistics' );
		}
		if ( 'cookie' !== $privacy_level ) {
			return __( 'Burst uses no cookie to recognize you. To recognize returning visitors, it creates an identifier from properties of your browser and device, such as screen size, language and browser version.', 'burst-statistics' );
		}
		$retention_days = Tracking::get_cookie_retention_days();
		// The tracker sends nothing when the browser blocks cookies, see
		// burst_skip_visitor() in burst.js.
		return sprintf(
			// translators: 1: cookie name, 2: number of days the cookie is kept.
			_n(
				'To recognize returning visitors, Burst places a first-party cookie named %1$s. It holds a random identifier and expires after %2$d day. If your browser blocks cookies, your visit is not counted.',
				'To recognize returning visitors, Burst places a first-party cookie named %1$s. It holds a random identifier and expires after %2$d days. If your browser blocks cookies, your visit is not counted.',
				$retention_days,
				'burst-statistics'
			),
			'burst_uid',
			$retention_days
		);
	}

	/**
	 * Describe how a visitor can opt out, for the privacy policy text.
	 *
	 * The shortcode renders a button the visitor can use to refuse tracking.
	 * It sits inside the sentence, which its markup allows: the wrapper is a
	 * span, so wpautop's paragraph is not broken by it. The button stores the
	 * choice in its own cookie (see opt-out.js) unless a consent tool registers a
	 * consent type through the WP Consent API. That is only known in the browser,
	 * so the text always names the cookie: naming one that is not set misleads
	 * less than leaving out one that is.
	 *
	 * @return string One paragraph with the opt-out shortcode.
	 */
	private function get_privacy_policy_opt_out_text(): string {
		$text = __( 'You can opt out of this analysis at any time:', 'burst-statistics' ) . ' [burst_opt_out]';
		return $text . ' ' . sprintf(
			// translators: %s: cookie name.
			__( 'Your choice is saved in a cookie named %s for one year.', 'burst-statistics' ),
			'burst_consent'
		);
	}

	/**
	 * Setup default settings used for tracking
	 */
	public function setup_defaults(): void {
		if ( get_option( 'burst_set_defaults' ) ) {
			update_option( 'burst_activation_time', time(), false );
			update_option( 'burst_last_cron_hit', time(), false );
			// Fresh install: download the GeoIP database (the burst_locations country
			// lookup is seeded by install_locations_table). No "available from" notice
			// is shown on a fresh install — only on an upgrade from an existing site.
			update_option( 'burst_import_geo_ip_on_activation', true, false );
			$this->update_option( 'combine_vars_and_script', true );
			$this->update_option( 'enable_turbo_mode', true );
			$this->update_option( 'privacy_level', 'cookie' );
			$this->update_option( 'plugin_update_suggestions', true );
			$this->update_option( 'alert_email_recipients', [ get_option( 'admin_email' ) ] );
			// The combined script bakes in the tracking transport, so test the endpoint
			// before building it. Otherwise the script is written with the beacon off and
			// stays that way until the next daily rebuild.
			( new Endpoint_Test() )->run_test();
			$this->create_js_file();

			$this->tasks->add_initial_tasks();
			// Serverside task conditions (the import task's tool detection among
			// them) run on cron only; validate once, 30 seconds after activation.
			$this->tasks->schedule_task_validation();
			flush_rewrite_rules();
			if ( ! $this->table_exists( 'burst_goals' ) ) {
				return;
			}

			// set default goal.
			// if there is no default goal, then insert one.
			$goals = ( new Goals() )->get_goals();
			$count = count( $goals );
			if ( $count === 0 ) {
				$goal        = new Goal();
				$goal->title = __( 'Default goal', 'burst-statistics' );
				$goal->save();
			}
			delete_option( 'burst_set_defaults' );
		}
	}

	/**
	 * Add custom links (Settings, Support, Upgrade) to the plugin actions row on the Plugins page.
	 *
	 * @hook plugin_action_links_$plugin
	 * @param array<int, string> $links An array of existing plugin action links.
	 * @return array<int, string> Modified array with additional plugin links.
	 */
	public function plugin_settings_link( array $links ): array {
		// Add "Upgrade to Pro" link at the start if not Pro version.
		if ( ! defined( 'BURST_PRO' ) ) {
			$upgrade_link
				= '<a style="color:#2e8a37;font-weight:bold" target="_blank" href="' . $this->get_website_url( 'pricing', [ 'utm_source' => 'plugin-overview' ] ) . '">'
					. __( 'Upgrade to Pro', 'burst-statistics' ) . '</a>';
			array_unshift( $links, $upgrade_link );
		}

		// Get menu links from configuration and add them after upgrade.
		$menu_links = $this->get_menu_links_from_config();
		foreach ( array_reverse( $menu_links ) as $menu_link ) {
			array_unshift( $links, $menu_link );
		}

		// Add support link at the end.
		$support_link = defined( 'BURST_FREE' )
			? 'https://wordpress.org/support/plugin/burst-statistics'
			: $this->get_website_url(
				'support',
				[
					'utm_source'  => 'plugin-overview',
					'utm_content' => 'support-link',
				]
			);
		$faq_link     = '<a target="_blank" href="' . $support_link . '">'
						. __( 'Support', 'burst-statistics' ) . '</a>';
		array_push( $links, $faq_link );

		return $links;
	}

	/**
	 * Get menu links from menu configuration for plugin action links
	 *
	 * @return array<int, string> Array of menu links HTML
	 */
	private function get_menu_links_from_config(): array {
		$menu_config = $this->app->menu->get();
		$menu_links  = [];

		foreach ( $menu_config as $menu_item ) {
			// Skip items that shouldn't appear in WordPress admin menu.
			if ( ! isset( $menu_item['show_in_plugin_overview'] ) || ! $menu_item['show_in_plugin_overview'] ) {
				continue;
			}

			$title     = $menu_item['title'] ?? '';
			$menu_slug = $menu_item['menu_slug'] ?? 'burst';
			$css_class = 'burst-' . ( $menu_item['id'] ?? 'menu' ) . '-link';

			$menu_links[] = '<a href="'
							. admin_url( 'admin.php?page=' . $menu_slug )
							. '" class="' . esc_attr( $css_class ) . '">'
							. esc_html( $title ) . '</a>';
		}

		return $menu_links;
	}

	/**
	 * Check if the current day falls within the Black Friday week.
	 */
	public static function is_bf(): bool {
		// Use current GMT timestamp.
		$now = time();
		// Get current year.
		$year = gmdate( 'Y' );

		// Calculate Thanksgiving.
		$thanksgiving = strtotime( "fourth thursday of november $year" );
		// Black Friday is the day after Thanksgiving.
		$black_friday = strtotime( '+1 day', $thanksgiving );

		// Monday before Black Friday.
		$start = strtotime( '-4 days', $black_friday );
		// Saturday after Black Friday, end of day.
		$end = strtotime( '+1 day 23:59:59', $black_friday );

		return ( $now >= $start && $now <= $end );
	}

	/**
	 * Check if this is the Cyber Monday period.
	 */
	public static function is_cm(): bool {
		// Use current GMT timestamp.
		$now = time();
		// Get current year.
		$year = gmdate( 'Y' );

		// Calculate Thanksgiving.
		$thanksgiving = strtotime( "fourth thursday of november $year" );
		// Black Friday is the day after Thanksgiving.
		$black_friday = strtotime( '+1 day', $thanksgiving );

		// Sunday after Black Friday.
		$start = strtotime( '+2 days', $black_friday );
		// Cyber Monday, end of day.
		$end = strtotime( '+3 days 23:59:59', $black_friday );

		return ( $now >= $start && $now <= $end );
	}

	/**
	 * Add a button and thickbox to deactivate the plugin
	 *
	 * @since  1.0
	 * @access public
	 */
	public function deactivate_popup(): void {
		// only on plugins page.
		$screen = get_current_screen();
		if ( empty( $screen ) || ( $screen->base !== 'plugins' && $screen->base !== 'plugins-network' ) ) {
			return;
		}
		$networkwide = $screen->base === 'plugins-network';
		$slug        = sanitize_title( BURST_PLUGIN_NAME );
		?>
		<?php add_thickbox(); ?>
		<style>

			#TB_ajaxContent.burst-deactivation-popup {
				text-align: center !important;
			}

			#TB_window.burst-deactivation-popup {
				height: min-content !important;
				margin-top: initial !important;
				margin-left: initial !important;
				display: flex;
				flex-direction: column;
				top: 50% !important;
				left: 50%;
				transform: translate(-50%, -50%);
				width: 500px !important;
				border-radius: 12px !important;
				min-width: min-content;
			}

			.burst-deactivation-popup #TB_title {
				padding-bottom: 20px;
				border-radius: 12px;
				border-bottom: none !important;
				background: #fff !important;
			}

			.burst-deactivation-popup #TB_ajaxWindowTitle {
				font-weight: bold;
				font-size: 20px;
				padding: 20px;
				background: #fff !important;
				border-radius: 12px 12px 0 0;
				width: calc(100% - 40px);
			}

			.burst-deactivation-popup .tb-close-icon {
				color: #333;
				width: 25px;
				height: 25px;
				top: 12px;
				right: 20px;
			}

			.burst-deactivation-popup .tb-close-icon:before {
				font: normal 25px/25px dashicons;
			}

			.burst-deactivation-popup #TB_closeWindowButton:focus .tb-close-icon {
				outline: 0;
				color: #666;
			}

			.burst-deactivation-popup #TB_closeWindowButton .tb-close-icon:hover {
				color: #666;
			}

			.burst-deactivation-popup #TB_closeWindowButton:focus {
				outline: 0;
			}

			.burst-deactivation-popup #TB_ajaxContent {
				width: 90% !important;
				height: initial !important;
				padding-left: 20px !important;
			}

			.burst-deactivation-popup .button-burst-tertiary.button {
				background-color: #D7263D !important;
				color: white !important;
				border-color: #D7263D;
			}

			.burst-deactivation-popup .button-burst-tertiary.button:hover {
				background-color: #f1f1f1 !important;
				color: #d7263d !important;
			}

			.burst-deactivate-notice-content h3, .burst-deactivate-notice-content ul {
			}

			.burst-deactivate-notice-footer {
				display: flex;
				gap: 10px;
				padding: 15px 10px 0 10px;
			}

			.burst-deactivation-popup ul {
				list-style: disc;
				padding-left: 20px;
			}

			.burst-deactivate-notice-footer .button {
				min-width: fit-content;
				white-space: nowrap;
				cursor: pointer;
				text-decoration: none;
				text-align: center;
			}
		</style>
		<script>
			jQuery(document).ready(function($) {
				$('#burst_close_tb_window').click(tb_remove);
				<?php //phpcs:ignore ?>
				$(document).on('click', '#deactivate-<?php echo $slug; ?>', function(e) {
					e.preventDefault();
					tb_show('', '#TB_inline?height=420&inlineId=deactivate_and_delete_data', 'null');
					$('#TB_window').addClass('burst-deactivation-popup');

				});
				<?php //phpcs:ignore ?>
				if ($('#deactivate-<?php echo $slug; ?>').length) {
					<?php //phpcs:ignore ?>
					$('.burst-button-deactivate').attr('href', $('#deactivate-<?php echo $slug; ?>').attr('href'));
				}

			});
		</script>

		<div id="deactivate_and_delete_data" style="display: none;">
			<div class="burst-deactivate-notice-content">
				<h4 style="margin:0 0 20px 0; text-align: left; font-size: 1.1em;">
					<?php esc_html_e( 'Are you sure? With Burst Statistics active:', 'burst-statistics' ); ?></h4>
				<ul style="text-align: left;">
					<li><?php esc_html_e( 'You have access to your analytical data', 'burst-statistics' ); ?></li>
					<li><?php esc_html_e( 'Asking consent for statistics often not required.', 'burst-statistics' ); ?></li>
					<li><?php esc_html_e( 'Your data securely on your own server.', 'burst-statistics' ); ?></li>
				</ul>
			</div>

			<?php
			$token                              = wp_create_nonce( 'burst_deactivate_plugin' );
			$deactivate_and_remove_all_data_url = add_query_arg(
				[
					'action'      => 'uninstall_delete_all_data',
					'networkwide' => $networkwide ? '1' : '0',
					'token'       => $token,
				],
				admin_url( 'plugins.php' )
			);
			?>
			<div class="burst-deactivate-notice-footer">
				<a class="button button-default" href="#"
					id="burst_close_tb_window"><?php esc_html_e( 'Cancel', 'burst-statistics' ); ?></a>
				<a class="button button-primary burst-button-deactivate"
					href="#"><?php esc_html_e( 'Deactivate', 'burst-statistics' ); ?></a>
				<a class="button burst-button-deactivate-delete button-burst-tertiary"
					href="<?php echo esc_url( $deactivate_and_remove_all_data_url ); ?>"><?php esc_html_e( 'Deactivate and delete all data', 'burst-statistics' ); ?></a>
			</div>
		</div>
		<?php
	}

	/**
	 * Deactivate the plugin, based on made choice regarding data
	 */
	public function listen_for_deactivation(): void {
		// check user role.
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		// check nonce. ignore phpcs: no data is stored here. only verified.
		//phpcs:ignore
		if ( ! isset( $_GET['token'] ) || ( ! $this->verify_nonce( $_GET['token'], 'burst_deactivate_plugin' ) ) ) {
			return;
		}

		// check for action.
		//phpcs:ignore
		if ( isset( $_GET['action'] ) && $_GET['action'] === 'uninstall_delete_all_data' ) {
			//phpcs:ignore
			$networkwide = isset( $_GET['networkwide'] ) && $_GET['networkwide'] === '1';
			// The scope comes from the request, so a site administrator could ask for it: only a user who manages network plugins may wipe and deactivate the whole network.
			if ( $networkwide && ! current_user_can( 'manage_network_plugins' ) ) {
				return;
			}

			define( 'BURST_NO_UPGRADE', true );
			define( 'BURST_UNINSTALLING', true );
			\Burst\burst_clear_scheduled_hooks();

			if ( $networkwide && is_multisite() ) {
				$sites = get_sites(
					[
						'network_id' => get_current_network_id(),
						'number'     => 0,
					]
				);
				if ( count( $sites ) > 0 ) {
					foreach ( $sites as $site ) {
						switch_to_blog( (int) $site->blog_id );
						$this->delete_all_burst_data();
						// Before delete_all_burst_configuration(), which removes the capability its guard checks.
						$this->delete_js_files();
						$this->delete_all_burst_configuration();
						restore_current_blog();
					}
				}
				/**
				 * Remove shared data only during the authorized network uninstall.
				 */
				do_action( 'burst_delete_network_data' );
				$this->delete_network_burst_configuration();
			}
			$this->delete_all_burst_data();
			// Before delete_all_burst_configuration(), which removes the capability its guard checks.
			$this->delete_js_files();
			$this->delete_all_burst_configuration();
			\Burst\burst_clear_scheduled_hooks();
			$this->delete_all_burst_cron_events();

			deactivate_plugins( BURST_PLUGIN, false, $networkwide );
			$redirect_slug = $networkwide ? 'network/plugins.php' : 'plugins.php';

			wp_safe_redirect( admin_url( $redirect_slug ) );
			exit;
		}
	}

	/**
	 * Delete all scheduled cron events related to Burst, including single events.
	 */
	private function delete_all_burst_cron_events(): void {
		$crons = _get_cron_array();

		if ( empty( $crons ) ) {
			return;
		}

		foreach ( $crons as $timestamp => $cron ) {
			foreach ( $cron as $hook => $events ) {
				if ( str_starts_with( $hook, 'burst_' ) ) {
					foreach ( $events as $event ) {
						wp_unschedule_event( $timestamp, $hook, $event['args'] );
					}
				}
			}
		}
	}

	/**
	 * Clear all data from the reset button in the settings.
	 *
	 * @param array  $output The initial output array.
	 * @param string $action The action to perform.
	 * @param ?array $data   Additional data for processing.
	 * @return array<string, mixed> The modified output array.
	 */
	public function maybe_delete_all_data( array $output, string $action, ?array $data ): array {
		// fix phpcs warning.
		unset( $data );
		if ( ! $this->user_can_manage() ) {
			return $output;
		}

		if ( $action === 'reset' ) {
			$this->reset();
			$output = [
				'success' => true,
				'message' => __( 'Successfully cleared data.', 'burst-statistics' ),
			];
		}

		return $output;
	}

	/**
	 * Reset data. Used by the WP CLI command and react reset button
	 */
	public function reset(): void {
		if ( ! $this->user_can_manage() ) {
			return;
		}
		// Truncate instead of drop: concurrent requests (dashboard polling,
		// tracking hits) must never hit a missing table during a reset.
		$this->truncate_all_burst_data();

		// TRUNCATE restarts every auto-increment, but the object cache still
		// maps event names, property values and lookup rows to the ids just
		// released: a beacon in the next five minutes would attribute its
		// events to whichever new rows reuse those ids.
		$this->flush_burst_object_cache();

		// The bitmap cursor and the uid-pipeline watermarks describe data that
		// no longer exists after the truncate: a stale bitmap cursor would
		// permanently skip the wiped range (built_until only moves forward),
		// and stale backfill watermarks would skip rows a re-run should visit.
		delete_option( 'burst_visitor_bitmaps_built_until' );
		delete_option( 'burst_visitor_bitmaps_rebuild_from' );
		update_option( 'burst_visitor_bitmaps_generation', (string) time(), false );
		delete_option( 'burst_db_upgrade_seed_uid_dictionary_last_id' );
		delete_option( 'burst_db_upgrade_statistics_uid_id_last_id' );
		delete_option( 'burst_db_upgrade_sessions_first_time_last_id' );
		delete_option( 'burst_db_upgrade_sessions_has_pageview_last_id' );
		// New IDs restart at 1, below the page_url_id repair's start.
		( new Page_Url_Id_Migration() )->rescan_from_start();

		// immediately run setup defaults, so db tables get made.
		$this->setup_defaults();

		// ensure any missing tables are created and lookups re-seeded. Only on
		// this site: the reset only emptied this site's tables.
		$this->release_upgrade_lock();
		$this->run_table_init_hook( false );

		/**
		 * Fires after all Burst data has been reset, so features can drop the
		 * options that describe state derived from the (now empty) tables.
		 */
		do_action( 'burst_after_reset' );
	}

	/**
	 * Drop the 'burst' object-cache group: the dictionary and lookup memos
	 * (event names, property values, browser and platform rows, active goals)
	 * that describe rows a reset has just removed. Flushed as a group where the
	 * object cache supports it (WP 6.1+ API; the common Redis and Memcached
	 * drop-ins do), never as a site-wide wp_cache_flush(). Elsewhere the
	 * entries expire by their own TTL of at most five minutes, and a
	 * non-persistent cache never outlives the request.
	 */
	private function flush_burst_object_cache(): void {
		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( 'burst' );
		}
	}

	/**
	 * Empty all Burst tables without dropping them, so concurrent requests
	 * never hit a missing table. TRUNCATE also resets the auto-increment.
	 * The uninstall flow keeps using delete_all_burst_data(), which drops the
	 * tables entirely.
	 */
	private function truncate_all_burst_data(): void {
		if ( ! $this->user_can_manage() ) {
			return;
		}

		global $wpdb;

		foreach ( $this->get_existing_burst_tables( $wpdb->prefix ) as $table ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name comes from SHOW TABLES on the burst prefix.
			$wpdb->query( "TRUNCATE TABLE `{$table}`" );
		}
		// TRUNCATE resets the burst_uids auto-increment: a cached uid id would be handed out again to another visitor.
		self::flush_uid_id_cache();
	}

	/**
	 * Every Burst table that actually exists for a blog prefix, as full table
	 * names. Enumerated from the database rather than from the allowlist:
	 * feature tables that register on burst_all_tables only while their
	 * feature is enabled (Search Console) would otherwise be skipped by the
	 * cleanup paths and left behind after uninstall or site deletion.
	 * Underscores are escaped, so `wp_` never matches a subsite's `wp_2_`.
	 * Legacy tables of old Burst versions (burst_summary, burst_known_uids,
	 * burst_page_weights, ...) are included, which the allowlist never was.
	 *
	 * Another plugin that happens to use the same prefix can keep its tables
	 * out of the cleanup via the burst_cleanup_tables filter (full names).
	 *
	 * @param string $prefix The blog table prefix (e.g. wp_ or wp_2_).
	 * @return string[] Full table names.
	 */
	private function get_existing_burst_tables( string $prefix ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $prefix . 'burst_' ) . '%' ) );
		$tables = array_map( 'strval', $tables );

		/**
		 * Filter the Burst tables the truncate / drop cleanup paths act on.
		 *
		 * @param string[] $tables Full table names found under {$prefix}burst_.
		 * @param string   $prefix The blog table prefix.
		 */
		$tables = apply_filters( 'burst_cleanup_tables', $tables, $prefix );
		return array_values( array_filter( $tables, static fn( $table ) => is_string( $table ) && str_starts_with( $table, $prefix . 'burst_' ) ) );
	}

	/**
	 * Clear plugin data
	 */
	public function delete_all_burst_data(): void {
		if ( ! $this->user_can_manage() ) {
			return;
		}

		global $wpdb;

		foreach ( $this->get_existing_burst_tables( $wpdb->prefix ) as $table ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name comes from SHOW TABLES on the burst prefix.
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
		}
		self::flush_table_exists_cache();
		self::flush_uid_id_cache();
	}

	/**
	 * Delete the Burst options and capabilities of the current site.
	 *
	 * Other sites and the network options are left alone, so a site administrator
	 * only removes the configuration of their own site. The network-wide uninstall
	 * calls this once per site and removes the network options with
	 * delete_network_burst_configuration().
	 */
	public function delete_all_burst_configuration(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		global $wp_roles;
		global $wpdb;

		// capabilities to delete.
		$roles        = $wp_roles->roles;
		$capabilities = [
			'manage_burst_statistics',
			'view_burst_statistics',
		];

		// delete user capabilities from all user roles.
		foreach ( $roles as $role_name => $role_info ) {
			foreach ( $capabilities as $capability ) {
				$wp_roles->remove_cap( $role_name, $capability );
			}
		}

		// Deactivate uptime monitoring in AWS before options and tokens are deleted.
		if ( class_exists( '\Burst\Admin\Uptime\Uptime' ) ) {
			( new \Burst\Admin\Uptime\Uptime() )->deactivate_in_aws( true );
		}

		// delete all burst options.
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'burst\_%'" );

		// get all burst transients.
		$results = $wpdb->get_results(
			"SELECT `option_name` AS `name`, `option_value` AS `value`
                                FROM  $wpdb->options
                                WHERE `option_name` LIKE '%transient_burst%'
                                ORDER BY `option_name`",
			'ARRAY_A'
		);
		// loop through all burst transients and delete.
		foreach ( $results as $key => $value ) {
			$transient_name = substr( $value['name'], 11 );
			delete_transient( $transient_name );
		}
	}

	/**
	 * Delete the Burst options stored for the whole network, such as the license.
	 *
	 * Only the network-wide uninstall runs this, so a site administrator cannot
	 * remove settings that belong to the network.
	 */
	private function delete_network_burst_configuration(): void {
		if ( ! is_multisite() || ! current_user_can( 'manage_network_plugins' ) ) {
			return;
		}

		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s AND site_id = %d", $wpdb->esc_like( 'burst_' ) . '%', get_current_network_id() ) );
	}

	/**
	 * Drop tables during the site deletion.
	 *
	 * @param array $tables  The tables to drop.
	 * @param int   $blog_id The site ID.
	 * @return array<int, string> The modified list of tables to drop.
	 */
	public function ms_remove_tables(
		array $tables,
		int $blog_id
	): array {
		global $wpdb;

		return array_merge( $tables, $this->get_existing_burst_tables( $wpdb->get_blog_prefix( $blog_id ) ) );
	}

	/**
	 * Add ecommerce menu item to the admin menu
	 *
	 * @param array $menu_items The existing menu items.
	 * @return array The modified menu items including the ecommerce menu item.
	 */
	public function add_ecommerce_menu_item( array $menu_items ): array {
		if ( ! $this->has_admin_access() ) {
			return $menu_items;
		}

		$should_load_ecommerce = \Burst\burst_loader()->integrations->should_load_ecommerce();
		if ( ! $should_load_ecommerce ) {
			return $menu_items;
		}

		$ecommerce_menu_item = [
			'id'             => 'sales',
			'title'          => __( 'Sales', 'burst-statistics' ),
			'description'    => __( 'Track ecommerce performance, sales revenue, orders, conversion rates, and product analytics.', 'burst-statistics' ),
			'default_hidden' => false,
			'menu_items'     => [],
			// Free never grants view_sales_burst_statistics; there the page is only
			// the Pro upsell, without sales data, so every Burst viewer may see it.
			'capabilities'   => $this->is_pro() ? 'view_sales_burst_statistics' : 'view_burst_statistics',
			'menu_slug'      => 'burst#/sales',
			'show_in_admin'  => true,
			'pro'            => true,
			'shareable'      => true,
		];

		// Put ecommerce menu item before the id: settings menu item.
		$settings_index = null;
		foreach ( $menu_items as $index => $item ) {
			if ( isset( $item['id'] ) && 'reporting' === $item['id'] ) {
				$settings_index = $index;
				break;
			}
		}

		if ( null !== $settings_index ) {
			array_splice( $menu_items, $settings_index, 0, [ $ecommerce_menu_item ] );
		} else {
			$menu_items[] = $ecommerce_menu_item;
		}

		return $menu_items;
	}

	/**
	 * Clean up orphaned block goals that were created but never saved (or deleted without trace).
	 */
	public function cleanup_orphaned_block_goals(): void {
		global $wpdb;
		$table_name   = $wpdb->prefix . 'burst_goals';
		$table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) === $table_name;
		if ( ! $table_exists ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$block_goals = $wpdb->get_results( "SELECT * FROM {$table_name} WHERE block_goal = 1", ARRAY_A );
		if ( empty( $block_goals ) ) {
			return;
		}

		// Query only post_content from non-trash, non-revision posts/pages.
		$post_statuses_escaped = [];
		foreach ( [ 'publish', 'draft', 'pending', 'private', 'future' ] as $status ) {
			$post_statuses_escaped[] = (string) esc_sql( $status );
		}
		$post_statuses_str = "'" . implode( "', '", $post_statuses_escaped ) . "'";

		$post_types = get_post_types( [ 'public' => true ] );
		if ( empty( $post_types ) || ! is_array( $post_types ) ) {
			$post_types = [ 'post', 'page' ];
		}
		$post_types_escaped = [];
		foreach ( $post_types as $type ) {
			if ( is_string( $type ) ) {
				$post_types_escaped[] = (string) esc_sql( $type );
			}
		}
		$post_types_str = "'" . implode( "', '", $post_types_escaped ) . "'";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$posts = $wpdb->get_col( "SELECT post_content FROM {$wpdb->posts} WHERE post_status IN ($post_statuses_str) AND post_type IN ($post_types_str) AND post_content LIKE '%data-burst-goal=%'" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$elementor_meta = $wpdb->get_col( "SELECT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID WHERE pm.meta_key = '_elementor_data' AND p.post_status IN ($post_statuses_str) AND p.post_type IN ($post_types_str) AND pm.meta_value LIKE '%burst_goal_uid%'" );
		$merged_content = ( is_array( $posts ) ? implode( ' ', $posts ) : '' ) . ' ' . ( is_array( $elementor_meta ) ? implode( ' ', $elementor_meta ) : '' );

		foreach ( $block_goals as $goal ) {
			// Skip goals created within the last 3 hours to avoid race conditions while editing.
			if ( time() - (int) $goal['date_created'] < 3 * HOUR_IN_SECONDS ) {
				continue;
			}

			$goal_id = (int) $goal['ID'];
			$uid     = '';
			if ( preg_match( '/data-burst-goal="([^"]+)"/', $goal['selector'], $matches ) ) {
				$uid = $matches[1];
			}
			if ( empty( $uid ) ) {
				continue;
			}

			if ( strpos( $merged_content, $uid ) === false ) {
				\Burst\Frontend\Goals\Goals::retire_goal_if_orphaned( $goal_id );
			}
		}

		// Ensure updates are synchronized.
		do_action( 'burst_after_updated_goals' );
	}
}
