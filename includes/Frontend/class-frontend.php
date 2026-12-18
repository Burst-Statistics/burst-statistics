<?php
namespace Burst\Frontend;

use Burst\Admin\Abilities_Api\Abilities_Api;
use Burst\Admin\Database\Query_Executor;
use Burst\Frontend\Events\Events;
use Burst\Frontend\Goals\Goals;
use Burst\Frontend\Goals\Goals_Tracker;
use Burst\Frontend\Ip\Ip;
use Burst\Frontend\Search\Search;
use Burst\Frontend\Share\Share_Expired;
use Burst\Frontend\Share\Viewer_Lockdown;
use Burst\Frontend\Tracking\Tracking;
use Burst\Traits\Database_Helper;
use Burst\Traits\Helper;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Frontend {
	use Database_Helper;
	use Helper;

	public Tracking $tracking;

	/**
	 * Option holding the auto debug window state: remaining budget, collected
	 * browser errors and the arm timestamp. A window collects for
	 * DEBUG_WINDOW_COLLECT_SECONDS after arming; its errors are retained for
	 * DEBUG_WINDOW_RETENTION, after which a new incident can open a fresh one.
	 *
	 * Deliberately autoloaded (an empty array when idle): debug_window_active()
	 * runs on every front-end pageload, so the state must ride along with
	 * alloptions instead of costing a DB query per pageload like a transient.
	 * Expiry is enforced inline and the option is reset on `burst_daily`.
	 *
	 * @var string
	 */
	private const DEBUG_WINDOW_OPTION = 'burst_debug_tracking_errors';

	/**
	 * How long an armed debug window collects browser errors. Kept short on
	 * purpose: while collecting, every pageload injects the debug flag and
	 * failing visitors POST error reports to admin-ajax, so the extra server
	 * load must last no longer than needed to capture a handful of samples.
	 *
	 * @var int
	 */
	private const DEBUG_WINDOW_COLLECT_SECONDS = DAY_IN_SECONDS;

	/**
	 * How long the collected errors are retained after arming. The floor is the
	 * weekly diagnostic e-mail throttle: the follow-up e-mail a week after
	 * arming must still find the collected errors, so an earlier daily check
	 * must not re-arm (and thereby empty) the window. The extra days are slack
	 * for incidents that flap around the throttle boundary and for skipped
	 * cron days — each day of slack tolerates one such day.
	 *
	 * @var int
	 */
	private const DEBUG_WINDOW_RETENTION = WEEK_IN_SECONDS + 3 * DAY_IN_SECONDS;

	/**
	 * Number of browser error reports collected per debug window.
	 *
	 * @var int
	 */
	private const DEBUG_WINDOW_BUDGET = 10;

	/**
	 * Maximum reports a single reporter (IP) can contribute to one window.
	 *
	 * The reporting endpoint is anonymous and nonce-less by design (it runs on
	 * cached frontend pages), so without a per-reporter share one client could
	 * spend the entire budget and crowd out genuine visitor errors.
	 *
	 * @var int
	 */
	private const DEBUG_WINDOW_REPORTER_BUDGET = 3;

	/**
	 * Memoized result of uses_obfuscated_combined_file().
	 */
	private ?bool $uses_obfuscated_combined_file = null;

	/**
	 * Constructor
	 */
	public function init(): void {
		add_action( 'admin_init', [ $this, 'maybe_redirect_to_settings_page' ], 1 );

		add_action( 'init', [ $this, 'register_pageviews_block' ] );
		add_filter( 'register_block_type_args', [ $this, 'register_burst_goal_block_attributes' ], 10, 2 );
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_burst_block_editor_assets' ] );
		add_filter( 'render_block', [ $this, 'render_block_filter' ], 10, 2 );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_burst_tracking_script' ], 0 );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_burst_events_scripts' ], 0 );
		add_filter( 'script_loader_tag', [ $this, 'defer_burst_tracking_script' ], 10, 3 );
		add_action( 'init', [ $this, 'use_logged_out_state_for_tests' ], 0 );
		add_action( 'wp_ajax_burst_tracking_error', [ $this, 'log_tracking_error' ] );
		add_action( 'wp_ajax_nopriv_burst_tracking_error', [ $this, 'log_tracking_error' ] );
		// Priority 20: both callbacks discard collected errors (re-arm wipes them,
		// reset clears an expired window), so they must run after the priority-10
		// health check → diagnostics → summary email chain has read those errors.
		add_action( 'burst_tracking_health_checked', [ $this, 'maybe_arm_debug_window' ], 20 );
		add_filter( 'burst_daily_jobs', [ $this, 'register_daily_jobs' ] );
		add_action( 'template_redirect', [ $this, 'start_buffer' ] );
		add_action( 'shutdown', [ $this, 'end_buffer' ], 999 );
		$sessions = new Sessions();
		$sessions->init();
		$events = new Events();
		$events->init();
		$this->tracking = new Tracking();
		$this->tracking->init();
		$goals = new Goals();
		$goals->init();

		// Only init goals tracker and search capture on front-end or ajax requests.
		if ( ! is_admin() || wp_doing_ajax() ) {
			if ( $this->is_feature_enabled( 'goals' ) ) {
				$goals_tracker = new Goals_Tracker();
				$goals_tracker->init();
			}

			$search = new Search();
			$search->init();
		}

		// Check if shortcodes option is enabled.
		if ( $this->get_option_bool( 'enable_shortcodes' ) ) {
			$shortcodes = new Shortcodes();
			$shortcodes->init();
		}

		// Not behind enable_shortcodes: that option guards shortcodes that expose
		// statistics, and the badge only repeats a public hosting check.
		$green_hosting_badge = new Green_Hosting_Badge_Block();
		$green_hosting_badge->init();

		// Not behind enable_shortcodes either: that option guards shortcodes that
		// expose statistics, and this one only lets a visitor refuse tracking.
		$opt_out_block = new Opt_Out_Block();
		$opt_out_block->init();

		$share = new Share_Expired();
		$share->init();

		$viewer_lockdown = new Viewer_Lockdown();
		$viewer_lockdown->init();

		// Check if MainWP integration option is enabled.
		if ( $this->get_option_bool( 'enable_mainwp_integration' ) ) {
			$mainwp_proxy = new MainWP_Proxy();
			$mainwp_proxy->init();
		}

		$this->register_abilities_hooks();
	}

	/**
	 * Hook Burst ability registration on every request when the Abilities API setting is on.
	 *
	 * MCP connectors call abilities through their own endpoints and auth schemes, which
	 * has_admin_access() can't recognise, so this can't live behind the admin bootstrap.
	 * The callbacks are class-name strings, so the Abilities_Api class only loads when the
	 * abilities registry actually initializes. Each ability's permission_callback still
	 * requires manage_burst_statistics. Track-only mode never boots the admin services the
	 * abilities execute against, so no abilities are registered there.
	 */
	private function register_abilities_hooks(): void {
		if ( BURST_TRACK_ONLY || ! $this->get_option_bool( 'enable_abilities_api' ) ) {
			return;
		}

		add_action( 'wp_abilities_api_categories_init', [ Abilities_Api::class, 'register_category' ] );
		add_action( 'wp_abilities_api_init', [ Abilities_Api::class, 'register' ] );
		add_action( 'abilities_api_init', [ Abilities_Api::class, 'register' ] );
	}

	/**
	 * After activation, redirect the user to the settings page.
	 *
	 * Side effect: deletes the burst_redirect_to_settings_page transient, then redirects and exits.
	 */
	public function maybe_redirect_to_settings_page(): void {
		if ( ! is_admin() || wp_doing_ajax() || wp_doing_cron() || wp_is_serving_rest_request() ) {
			return;
		}

		// WP-CLI 3 loads `wp plugin` and `wp theme` commands as an administrator in the admin
		// context, so the redirect's exit would end the command silently with exit code 0.
		// The transient stays, so the user still lands on the settings page in the browser.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}

		if ( ! get_transient( 'burst_redirect_to_settings_page' ) ) {
			return;
		}

		if ( ! $this->user_can_view() ) {
			return;
		}

		delete_transient( 'burst_redirect_to_settings_page' );

		// Already on the page the redirect leads to: the redirect is used up, so a later
		// admin page does not unexpectedly send the user back here.
		// not processing form data, only a conditional redirect, which is available only temporarily.
		// phpcs:ignore
		if ( isset( $_GET['page'] ) && $_GET['page'] === 'burst' ) {
			return;
		}

		// we don't redirect when installed through the onboarding of another plugin.
		if ( get_site_option( 'teamupdraft_installation_source_burst-statistics' ) ) {
			return;
		}

		wp_safe_redirect( $this->admin_url( 'burst' ) );
		exit;
	}

	/**
	 * Start buffer
	 */
	public function start_buffer(): void {
		ob_start( [ $this, 'insert_page_identifier' ] );
	}

	/**
	 * Insert the page identifier into the current page.
	 *
	 * @param string $html the page html.
	 * @return string the adjusted html.
	 */
	public function insert_page_identifier( string $html ): string {
		// skip if file is xml.
		if ( strpos( $html, '<?xml' ) === 0 ) {
			return $html;
		}

		$identifier         = $this->get_current_page_identifier();
		$id                 = (int) $identifier['ID'];
		$type               = (string) $identifier['type'];
		$ghost_mode_enabled = (bool) apply_filters( 'burst_obfuscate_filename', $this->get_option_bool( 'ghost_mode' ) );
		$prefix             = $ghost_mode_enabled ? 'b' : 'burst';
		if ( $id > -1 && strpos( $html, '<body' ) !== false ) {
			$data_attr = 'data-' . $prefix . '_id="' . esc_attr( (string) $id ) . '" data-' . $prefix . '_type="' . esc_attr( $type ) . '"';
			$html      = preg_replace( '/(<body[^>]*?)>/i', '$1 ' . $data_attr . '>', $html, 1 );
		}
		return $html;
	}

	/**
	 * Flush the output buffer
	 *
	 * @since  2.0
	 * @access public
	 */
	public function end_buffer(): void {
		if ( ob_get_length() ) {
			ob_end_flush();
		}
	}

	/**
	 * Get an identifier for the current page.
	 *
	 * The ID is a WP post id or 0 — never a term or user id. The tracker
	 * stores it as statistics.page_id, whose key space is hard split:
	 * positive = WP post id, negative = burst_page_urls.ID (assigned by the
	 * tracker for urls that resolve to no post, see Tracking::track_hit()).
	 * Archives (category, tag, taxonomy, author, post type) therefore report
	 * 0: their queried object id is a term, user or post type — a value that
	 * collides with post ids under page-grain grouping, so the archive's hits
	 * would merge into an unrelated post or hydrate to an empty url.
	 *
	 * @return array<string, int|string>
	 */
	private function get_current_page_identifier(): array {
		// All post types with ID (posts, pages, custom post types).
		if ( is_singular() || ( is_front_page() && is_page() ) ) {
			$post_id = get_queried_object_id();
			return [
				'ID'   => $post_id,
				'type' => get_post_type( $post_id ),
			];
		}

		// Homepage (posts page, not a static page).
		if ( is_front_page() ) {
			return [
				'ID'   => 0,
				'type' => 'front-page',
			];
		}

		// Blog index page.
		if ( is_home() ) {
			return [
				'ID'   => 0,
				'type' => 'blog-index',
			];
		}

		// Category archives.
		if ( is_category() ) {
			return [
				'ID'   => 0,
				'type' => 'category',
			];
		}

		// Tag archives.
		if ( is_tag() ) {
			return [
				'ID'   => 0,
				'type' => 'tag',
			];
		}

		// Custom taxonomy archives.
		if ( is_tax() ) {
			return [
				'ID'   => 0,
				'type' => 'tax',
			];
		}

		// Author archives.
		if ( is_author() ) {
			return [
				'ID'   => 0,
				'type' => 'author',
			];
		}

		// Date archives.
		if ( is_date() ) {
			return [
				'ID'   => 0,
				'type' => 'date-archive',
			];
		}

		if ( is_search() ) {
			return [
				'ID'   => 0,
				'type' => 'search',
			];
		}

		if ( is_404() ) {
			return [
				'ID'   => 0,
				'type' => '404',
			];
		}

		if ( is_post_type_archive() ) {
			return [
				'ID'   => 0,
				'type' => 'archive',
			];
		}

		if ( is_archive() ) {
			return [
				'ID'   => 0,
				'type' => 'archive-generic',
			];
		}

		// WooCommerce.
		if ( function_exists( 'is_woocommerce' ) ) {
			if ( function_exists( 'is_shop' ) && is_shop() && ! is_page() ) {
				return [
					'ID'   => 0,
					'type' => 'wc-shop',
				];
			}
		}

		return [
			'ID'   => -1,
			'type' => '',
		];
	}

	/**
	 * Log payload of 400 response errors on tracking requests if BURST_DEBUG or the auto debug window is enabled
	 */
	public function log_tracking_error(): void {
		$debug_constant = defined( 'BURST_DEBUG' ) && BURST_DEBUG;
		if ( ! $debug_constant && ! $this->debug_window_active() ) {
			// If debug mode is not enabled, do not log errors.
			return;
		}

		// No form data processed, only exit if not present.
		// phpcs:ignore
		if ( ! isset( $_POST['status'] ) || ! isset( $_POST['data'] ) || ! isset( $_POST['error'] ) ) {
			$this::error_log( 'Posted log error, but missing required POST parameters.' );
			return;
		}

		// no nonce verification, as we are logging public 400 response errors.
		// phpcs:ignore
		$status = (int) ( $_POST['status'] );
		// phpcs:ignore
		$raw_data = stripslashes( $_POST['data'] );
		$data     = json_decode( $raw_data, true );
		if ( ! is_array( $data ) ) {
			$data = [];
		}

		$data = [
			'uid'             => isset( $data['uid'] ) && is_string( $data['uid'] ) ? sanitize_text_field( $data['uid'] ) : false,
			'fingerprint'     => isset( $data['fingerprint'] ) && is_string( $data['fingerprint'] ) ? sanitize_text_field( $data['fingerprint'] ) : false,
			'url'             => isset( $data['url'] ) ? esc_url_raw( $data['url'] ) : '',
			'referrer_url'    => isset( $data['referrer_url'] ) ? esc_url_raw( $data['referrer_url'] ) : '',
			'user_agent'      => isset( $data['user_agent'] ) ? sanitize_text_field( $data['user_agent'] ) : '',
			'time_on_page'    => isset( $data['time_on_page'] ) ? (int) $data['time_on_page'] : 0,
			'completed_goals' => isset( $data['completed_goals'] ) && is_array( $data['completed_goals'] )
				? array_map( 'intval', $data['completed_goals'] )
				: [],
		];
		// no nonce verification, as we are logging public 400 response errors.
		// phpcs:ignore
		$error = sanitize_text_field( $_POST['error'] );

		if ( $debug_constant ) {
			// usage of print_r is intentional here, as this is a debug log.
			// phpcs:ignore
			$this::error_log( "Burst tracking error: status=$status, error=$error, data=" . print_r( $data, true ) );
		}

		$this->record_debug_window_error( $status, $error, $data );
	}

	/**
	 * Open the auto debug window when the tracking health check reports an issue.
	 *
	 * Browser-side tracking errors are only reported when debug mode is enabled,
	 * so on a suspected drop we temporarily enable error reporting with a small
	 * budget. An existing window — even one that stopped collecting — is never
	 * re-armed until its retention (DEBUG_WINDOW_RETENTION) has passed, so the
	 * collected errors survive until the follow-up e-mail has been sent.
	 *
	 * @param array $health_result The result fired by Tracking_Health.
	 */
	public function maybe_arm_debug_window( array $health_result ): void {
		$status = $health_result['status'] ?? 'ok';
		if ( ! in_array( $status, [ 'suspect', 'down' ], true ) ) {
			return;
		}

		$window = get_option( self::DEBUG_WINDOW_OPTION );
		if ( is_array( $window ) && isset( $window['armed_at'] ) && ! $this->debug_window_expired( $window ) ) {
			return;
		}

		update_option(
			self::DEBUG_WINDOW_OPTION,
			[
				'budget'   => self::DEBUG_WINDOW_BUDGET,
				'errors'   => [],
				'armed_at' => time(),
			],
			true
		);
	}

	/**
	 * Whether the auto debug window is collecting errors: armed, budget left and
	 * the collection period has not closed yet.
	 */
	private function debug_window_active(): bool {
		$window = get_option( self::DEBUG_WINDOW_OPTION );
		return is_array( $window ) && ( $window['budget'] ?? 0 ) > 0 && ! $this->debug_window_collection_closed( $window );
	}

	/**
	 * Whether a debug window is past its collection period: the debug flag is
	 * no longer injected and reported errors are no longer stored.
	 *
	 * @param array $window The stored debug window state.
	 */
	private function debug_window_collection_closed( array $window ): bool {
		return (int) ( $window['armed_at'] ?? 0 ) + self::DEBUG_WINDOW_COLLECT_SECONDS < time();
	}

	/**
	 * Whether a debug window is past its retention after arming: the collected
	 * errors are no longer needed and the window may be cleared or re-armed.
	 *
	 * @param array $window The stored debug window state.
	 */
	private function debug_window_expired( array $window ): bool {
		return (int) ( $window['armed_at'] ?? 0 ) + self::DEBUG_WINDOW_RETENTION < time();
	}

	/**
	 * Register Frontend daily jobs.
	 *
	 * @param array<string, array{callback: callable, weight?: string, order?: int}> $jobs Registered daily jobs.
	 * @return array<string, array{callback: callable, weight?: string, order?: int}>
	 */
	public function register_daily_jobs( array $jobs ): array {
		$jobs['reset_expired_debug_window'] = [
			'callback' => [ $this, 'reset_expired_debug_window' ],
			'weight'   => 'light',
			'order'    => 70,
		];
		return $jobs;
	}

	/**
	 * Keep the debug window option autoloaded and current: seed the idle state
	 * when the option does not exist yet — a missing option would cost a DB
	 * query on every pageload — and clear an expired window so its collected
	 * errors do not stay in alloptions forever. Runs on `burst_daily`.
	 */
	public function reset_expired_debug_window(): void {
		$window = get_option( self::DEBUG_WINDOW_OPTION );
		if ( ! is_array( $window ) || $this->debug_window_expired( $window ) ) {
			update_option( self::DEBUG_WINDOW_OPTION, [], true );
		}
	}

	/**
	 * Store a reported tracking error in the debug window and decrement its budget.
	 *
	 * At budget zero or after the collection period closes the window stops
	 * collecting; the window is kept until its retention passes, storing the
	 * collected errors for the summary email.
	 *
	 * @param int    $status HTTP status reported by the browser.
	 * @param string $error  Error message reported by the browser.
	 * @param array  $data   Sanitized tracking payload.
	 */
	private function record_debug_window_error( int $status, string $error, array $data ): void {
		$window = get_option( self::DEBUG_WINDOW_OPTION );
		if ( ! is_array( $window ) || ( $window['budget'] ?? 0 ) <= 0 || $this->debug_window_collection_closed( $window ) ) {
			return;
		}

		// Cap field lengths: the endpoint is unauthenticated and sanitize_text_field /
		// esc_url_raw do not limit length, so without a cap a handful of multi-MB
		// reports would bloat the option that is loaded on every pageview while
		// the window is active.
		$error      = mb_substr( $error, 0, 500 );
		$url        = mb_substr( $data['url'] ?? '', 0, 500 );
		$user_agent = mb_substr( $data['user_agent'] ?? '', 0, 300 );

		// A repeat of an already-collected report adds no diagnostic signal;
		// drop it without a write so repeats can neither spend the budget nor
		// invalidate the alloptions cache on every request.
		foreach ( $window['errors'] ?? [] as $entry ) {
			if ( ( $entry['status'] ?? 0 ) === $status && ( $entry['error'] ?? '' ) === $error && ( $entry['url'] ?? '' ) === $url ) {
				return;
			}
		}

		// Per-reporter share of the budget; salted so the stored hash cannot be
		// reversed to an IP from a pasted Site Health export (this option is
		// part of the burst_% options dump).
		$reporter       = hash( 'sha256', wp_salt( 'nonce' ) . Ip::get_ip_address() );
		$reporter_count = (int) ( $window['reporters'][ $reporter ] ?? 0 );
		if ( $reporter_count >= self::DEBUG_WINDOW_REPORTER_BUDGET ) {
			return;
		}
		$window['reporters'][ $reporter ] = $reporter_count + 1;

		--$window['budget'];
		$window['errors'][] = [
			'time'       => time(),
			'status'     => $status,
			'error'      => $error,
			'url'        => $url,
			'user_agent' => $user_agent,
		];

		update_option( self::DEBUG_WINDOW_OPTION, $window, true );
	}

	/**
	 * The browser errors collected by the auto debug window, for the diagnostics summary.
	 *
	 * @return array<int, array{time: int, status: int, error: string, url: string, user_agent: string}>
	 */
	public function get_debug_window_errors(): array {
		$window = get_option( self::DEBUG_WINDOW_OPTION );
		if ( ! is_array( $window ) || ! isset( $window['errors'] ) || ! is_array( $window['errors'] ) ) {
			return [];
		}
		return $window['errors'];
	}

	/**
	 * Check if the tracking script is served as the combined file under an obfuscated (ghost mode) name.
	 *
	 * Memoized, so the events and tracking script enqueues share one decision and their
	 * handle prefixes can never diverge within a request: the tracking script declares
	 * its events bootstrap dependency as "{prefix}-events-bootstrap", so a diverging prefix
	 * would point to an unregistered handle and WordPress would silently drop the tracking script.
	 */
	private function uses_obfuscated_combined_file(): bool {
		if ( $this->uses_obfuscated_combined_file !== null ) {
			return $this->uses_obfuscated_combined_file;
		}

		$ghost_mode_enabled = (bool) apply_filters( 'burst_obfuscate_filename', $this->get_option_bool( 'ghost_mode' ) );
		if ( ! $ghost_mode_enabled || ! $this->get_option_bool( 'combine_vars_and_script', true ) ) {
			$this->uses_obfuscated_combined_file = false;
			return $this->uses_obfuscated_combined_file;
		}

		$file                                = $this->upload_dir( 'js', true, true ) . $this->get_frontend_js_filename( true );
		$this->uses_obfuscated_combined_file = $this->is_combined_file_current( $file );
		return $this->uses_obfuscated_combined_file;
	}

	/**
	 * Whether a combined tracking file written to uploads can be served: it exists
	 * and is not older than the bundled build it was made from.
	 *
	 * Only admin, cron and WP-CLI requests rewrite the combined file, so after a
	 * plugin update visitors would otherwise get the previous tracker until one of
	 * those runs, without the scripts it relied on. The bundled build is served
	 * until then.
	 *
	 * @param string $file Path of the combined file.
	 */
	private function is_combined_file_current( string $file ): bool {
		if ( ! file_exists( $file ) ) {
			return false;
		}
		return filemtime( $file ) >= filemtime( BURST_PATH . 'assets/js/build/' . $this->get_tracking_script_basename() );
	}

	/**
	 * Enqueue the custom events scripts: the early bootstrap in <head>, so
	 * burst.event() can be called before the tracker loads, and the events API,
	 * loaded like the tracking script. Only when custom events are enabled.
	 */
	public function enqueue_burst_events_scripts(): void {
		if ( ! $this->should_load_events_scripts() ) {
			return;
		}

		$bootstrap = $this->get_tracking_script_file( 'assets/js/build/burst-events-early-bootstrap.min.js' );
		wp_enqueue_script(
			$bootstrap['prefix'] . '-events-bootstrap',
			$bootstrap['src'],
			[],
			filemtime( $bootstrap['path'] ),
			false
		);

		$events = $this->get_tracking_script_file( 'assets/js/build/burst-events.min.js' );
		wp_enqueue_script(
			$events['prefix'] . '-events',
			$events['src'],
			[ $bootstrap['prefix'] . '-events-bootstrap' ],
			filemtime( $events['path'] ),
			$this->get_option_bool( 'enable_turbo_mode' )
		);
	}

	/**
	 * Whether the custom events scripts load on this request: custom events are
	 * enabled and the tracking script itself loads.
	 */
	private function should_load_events_scripts(): bool {
		return $this->get_option_bool( 'enable_custom_events' ) && ! $this->exclude_from_tracking();
	}

	/**
	 * Resolve a tracking-path script's handle prefix, URL and path. In ghost mode
	 * the script is served from the obfuscated uploads directory under the 'b'
	 * prefix, falling back to the bundled file if the uploads copy is missing, so
	 * the src stays loadable while the handle keeps matching the tracking script.
	 *
	 * @param string $bundled_file Path of the bundled script, relative to the plugin root; a key of get_ghost_mode_scripts().
	 * @return array{prefix: string, src: string, path: string}
	 */
	private function get_tracking_script_file( string $bundled_file ): array {
		$script = [
			'prefix' => 'burst',
			'src'    => BURST_URL . $bundled_file,
			'path'   => BURST_PATH . $bundled_file,
		];
		if ( ! $this->uses_obfuscated_combined_file() ) {
			return $script;
		}

		$script['prefix'] = 'b';
		$upload_path      = $this->upload_dir( 'js', true, true );
		$ghost_file       = $this->get_ghost_mode_scripts()[ $bundled_file ];
		if ( file_exists( $upload_path . $ghost_file ) ) {
			$script['src']  = $this->upload_url( 'js', true ) . $ghost_file;
			$script['path'] = $upload_path . $ghost_file;
		}
		return $script;
	}

	/**
	 * Path fragments of every file the cookie-mode tracking script can be served
	 * from, for consent plugins that block scripts by matching their src.
	 *
	 * The list does not depend on the current request or on which file is current:
	 * consent plugins cache it (Complianz for 30 minutes), and enqueue_burst_tracking_script()
	 * falls back from the combined uploads file to the bundled build at runtime.
	 *
	 * @return string[] Fragments that occur in the src of the enqueued tracking script.
	 */
	public function get_tracking_script_src_fragments(): array {
		return [
			'assets/js/build/burst.min.js',
			'assets/js/build/burst-essentials.min.js',
			'burst/js/' . $this->get_frontend_js_filename( false ),
			'js/' . $this->get_frontend_js_filename( true ),
		];
	}

	/**
	 * When a tracking test or iframe preview is running, we don't want to show the logged in state.
	 * Forces logged out user state and hides the admin bar for previewing click goals and per-page modal previews.
	 */
	public function use_logged_out_state_for_tests(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_preview = isset( $_GET['burst_preview'] ) && '1' === (string) sanitize_text_field( wp_unslash( $_GET['burst_preview'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_force_logged_out = isset( $_GET['burst_force_logged_out'] ) && '1' === (string) sanitize_text_field( wp_unslash( $_GET['burst_force_logged_out'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_test_hit = isset( $_GET['burst_test_hit'] );

		if ( ! $is_preview && ! $is_force_logged_out && ! $is_test_hit ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce = isset( $_GET['nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['nonce'] ) ) : '';
		if ( '' === $nonce || false === wp_verify_nonce( $nonce, 'burst_nonce' ) ) {
			return;
		}

		add_filter( 'determine_current_user', '__return_null', 999999 );
		add_filter( 'show_admin_bar', '__return_false', 999999 );
		wp_set_current_user( 0 );
		show_admin_bar( false );
	}

	/**
	 * Enqueue some assets
	 */
	public function enqueue_burst_tracking_script( string $hook ): void {
		// fix phpcs warning.
		unset( $hook );
		if ( ! $this->exclude_from_tracking() ) {
			$prefix                  = 'burst';
			$in_footer               = $this->get_option_bool( 'enable_turbo_mode' );
			$combine_vars_and_script = $this->get_option_bool( 'combine_vars_and_script', true );
			$file_basename           = $this->get_tracking_script_basename();
			$file_url                = BURST_URL . 'assets/js/build/' . $file_basename;
			$file_path               = BURST_PATH . 'assets/js/build/' . $file_basename;
			$add_localize_script     = true;
			if ( $combine_vars_and_script ) {
				$ghost_mode_enabled = $this->uses_obfuscated_combined_file();
				$filename           = $this->get_frontend_js_filename( $ghost_mode_enabled );
				$upload_url         = $this->upload_url( 'js', $ghost_mode_enabled );
				$upload_path        = $this->upload_dir( 'js', $ghost_mode_enabled, true );

				// Only use the written file if it is current. For ghost mode that check
				// is part of uses_obfuscated_combined_file(), so the prefix always matches
				// the events handles registered in enqueue_burst_events_scripts().
				if ( $ghost_mode_enabled || $this->is_combined_file_current( $upload_path . $filename ) ) {
					$prefix              = $ghost_mode_enabled ? 'b' : 'burst';
					$file_url            = $upload_url . $filename;
					$file_path           = $upload_path . $filename;
					$add_localize_script = false;
				}
			}
			$deps = [];
			if ( wp_script_is( 'wp-consent-api', 'registered' ) || function_exists( 'wp_has_consent' ) ) {
				$deps[] = 'wp-consent-api';
			}
			// Print the events bootstrap first: its inline options must not replace the
			// tracker's, and burst.event() must exist before the tracker can run.
			if ( $this->should_load_events_scripts() ) {
				$deps[] = $prefix . '-events-bootstrap';
			}
			wp_enqueue_script(
				$prefix,
				$file_url,
				apply_filters( 'burst_script_dependencies', $deps ),
				filemtime( $file_path ),
				$in_footer
			);

			if ( $add_localize_script ) {
				// Merge onto window.burst instead of wp_localize_script()'s unconditional
				// `var burst = {...}`, which would wipe out a pre-init snippet's placeholder
				// (window.burst = window.burst || { q: [], event: fn }) added by a theme/plugin
				// before this script loads.
				$js = $this->get_burst_bootstrap_script( $this->tracking->get_options() );
				wp_add_inline_script( $prefix, $js, 'before' );
			}

			if ( $this->debug_window_active() ) {
				// The debug flag must be injected inline on every request.
				// Localized script data gets baked into the combined script file when in ghost mode,
				// so a flag passed that way is frozen at file generation time and cannot be toggled at runtime.
				wp_add_inline_script( $prefix, 'window.burst_debug = 1;', 'before' );
			}
		}
	}

	/**
	 * Add defer or async to the script tag
	 */
	public function defer_burst_tracking_script( string $tag, string $handle, string $src ): string {
		// fix phpcs warning.
		unset( $src );

		// Ghost mode registers the scripts under the obfuscated 'b' prefix instead of 'burst',
		// so we have to match both handle variants here. Otherwise the tracking script loses
		// its defer/async attribute in ghost mode, which changes when it executes.
		// The events API loads like the tracking script; its early bootstrap stays
		// synchronous so burst.event() exists before other scripts run.
		$is_tracking = in_array( $handle, [ 'burst', 'b', 'burst-events', 'b-events' ], true );

		if ( ! $is_tracking ) {
			return $tag;
		}

		if ( $this->get_option_bool( 'enable_turbo_mode' ) ) {
			return str_replace( ' src', ' defer src', $tag );
		}

		return str_replace( ' src', ' async src', $tag );
	}

	/**
	 * Check if this should be excluded from tracking
	 */
	public function exclude_from_tracking(): bool {
		// no form data processed, only excluding from tracking.
		// phpcs:ignore
		if ( isset( $_GET['burst_force_logged_out'] ) ) {
			return true;
		}

		if ( is_user_logged_in() ) {
			// a track hit is used by the onboarding process.
			// Only an exists check, for the test. Enqueued scripts are public, so no need to check for nonce.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['burst_test_hit'] ) ) {
				return false;
			}

			$user                = wp_get_current_user();
			$user_role_blocklist = $this->get_option( 'user_role_blocklist' );
			$get_excluded_roles  = is_array( $user_role_blocklist ) ? $user_role_blocklist : [];
			$excluded_roles      = apply_filters( 'burst_roles_excluded_from_tracking', $get_excluded_roles );
			if ( count( array_intersect( $excluded_roles, $user->roles ) ) > 0 ) {
				return true;
			}
			if ( is_preview() || $this->is_pagebuilder_preview() || $this->is_plugin_preview() ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Register the pageviews block for the Block Editor
	 */
	public function register_pageviews_block(): void {
		wp_register_script(
			'burst-pageviews-block-editor',
			plugins_url( 'blocks/pageviews/index.js', __FILE__ ),
			[ 'wp-blocks', 'wp-element', 'wp-block-editor' ],
			filemtime( plugin_dir_path( __FILE__ ) . 'blocks/pageviews/index.js' ),
			true
		);
		wp_set_script_translations( 'burst-pageviews-block-editor', 'burst-statistics', BURST_PATH . '/languages' );

		// The name, the editor metadata and the editor script handle come from
		// blocks/pageviews/block.json. Wordpress.org lists a plugin's blocks
		// from its block.json files only, so a block registered by name here
		// would be missing from the plugin page.
		register_block_type(
			__DIR__ . '/blocks/pageviews',
			[
				'render_callback' => [ $this, 'render_burst_pageviews' ],
			]
		);
	}

	/**
	 * Enqueue the Burst block-editor integration script.
	 * Adds a "Burst Goal" inspector panel to clickable blocks, or to all blocks unless the block_editor_goal_panel setting is "clickable".
	 */
	public function enqueue_burst_block_editor_assets(): void {
		if ( ! $this->user_can_manage() ) {
			return;
		}

		$handle    = 'burst-block-editor';
		$file      = 'blocks/burst-block-editor.js';
		$src       = plugins_url( $file, __FILE__ );
		$file_path = plugin_dir_path( __FILE__ ) . $file;

		if ( ! file_exists( $file_path ) ) {
			return;
		}

		wp_enqueue_script(
			$handle,
			$src,
			[
				'wp-blocks',
				'wp-element',
				'wp-block-editor',
				'wp-hooks',
				'wp-components',
				'wp-compose',
				'wp-i18n',
				'wp-api-fetch',
				'wp-data',
				'wp-plugins',
			],
			filemtime( $file_path ),
			true
		);

		// Localize settings for the block editor script.
		global $wpdb;
		$goal_count         = 0;
		$active_block_goals = [];
		$goals_list         = [];

		$table_name   = $wpdb->prefix . 'burst_goals';
		$table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) === $table_name;
		if ( $table_exists ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$goal_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}burst_goals WHERE status = 'active'" );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$raw_goals = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}burst_goals", ARRAY_A );

			// Batch retrieve goals that have statistics to avoid N+1 queries.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$goals_with_stats = $wpdb->get_col( "SELECT DISTINCT goal_id FROM {$wpdb->prefix}burst_goal_statistics" );
			$goals_with_stats = is_array( $goals_with_stats ) ? array_map( 'intval', $goals_with_stats ) : [];

			if ( is_array( $raw_goals ) ) {
				foreach ( $raw_goals as $g ) {
					$selector = $g['selector'];
					$uid      = str_replace( [ '[data-burst-goal="', '"]' ], '', $selector );
					$goal_id  = (int) $g['ID'];

					$has_data = in_array( $goal_id, $goals_with_stats, true );

					$page_id = isset( $g['page_id'] ) ? (int) $g['page_id'] : 0;
					if ( 0 === $page_id && ! empty( $g['url'] ) && '*' !== $g['url'] ) {
						static $url_to_post_id_cache = [];
						if ( ! isset( $url_to_post_id_cache[ $g['url'] ] ) ) {
							$url_to_post_id_cache[ $g['url'] ] = url_to_postid( home_url( $g['url'] ) );
						}
						$page_id = $url_to_post_id_cache[ $g['url'] ];
					}

					$goals_list[] = [
						'id'                => $goal_id,
						'title'             => $g['title'],
						'type'              => $g['type'],
						'status'            => $g['status'],
						'url'               => $g['url'],
						'conversion_metric' => $g['conversion_metric'],
						'selector'          => $g['selector'],
						'block_goal'        => (int) $g['block_goal'],
						'uid'               => $uid,
						'has_data'          => $has_data ? 1 : 0,
						'page_id'           => $page_id,
						'is_draft'          => ( $page_id > 0 ) ? ( get_post_status( $page_id ) !== 'publish' ) : false,
					];

					if ( (int) $g['block_goal'] === 1 && ! empty( $uid ) ) {
						if ( $g['status'] === 'active' ) {
							$active_block_goals[] = $uid;
						}
					}
				}
			}
		}
		$is_pro_valid = burst_license_is_valid();
		$goal_limit   = $is_pro_valid ? -1 : \Burst\Frontend\Goals\Goal::LIMIT_FREE;

		wp_localize_script(
			$handle,
			'burstBlockEditor',
			[
				'rest_url'               => get_rest_url(),
				'nonce'                  => wp_create_nonce( 'wp_rest' ),
				'burst_nonce'            => wp_create_nonce( 'burst_nonce' ),
				'user_can_manage'        => 1,
				'goal_count'             => $goal_count,
				'goal_limit'             => $goal_limit,
				'is_pro'                 => $is_pro_valid ? 1 : 0,
				'active_block_goal_uids' => $active_block_goals,
				'goals'                  => $goals_list,
				'clickable_blocks'       => \Burst\Frontend\Goals\Goals::get_clickable_blocks(),
				'panel_scope'            => 'clickable' === $this->get_option( 'block_editor_goal_panel', 'all' ) ? 'clickable' : 'all',
			]
		);

		wp_set_script_translations( $handle, 'burst-statistics', BURST_PATH . '/languages' );
	}



	/**
	 * Get the pageviews in a time range for a single post.
	 *
	 * Executes a single cached COUNT(*) query by post ID for public frontend
	 * rendering (e.g. render_burst_pageviews block).
	 *
	 * @param int $post_id WordPress post ID.
	 * @param int $start   Start timestamp.
	 * @param int $end     End timestamp.
	 */
	public function get_post_pageviews( int $post_id, int $start = 0, int $end = 0 ): int {
		if ( $post_id <= 0 ) {
			return 0;
		}

		$cache_key    = 'burst_post_views_' . $post_id . $start . $end;
		$cached_views = wp_cache_get( $cache_key, 'burst' );

		// Get last midnight (start of today).
		$end_default   = self::convert_date_to_unix( gmdate( 'Y-m-d', strtotime( 'today' ) ) . ' 00:00:00' );
		$start_default = $end_default - 30 * DAY_IN_SECONDS;
		$end           = 0 === $end ? $end_default : $end;
		$start         = 0 === $start ? $start_default : $start;

		if ( false !== $cached_views ) {
			return (int) $cached_views;
		}

		global $wpdb;
		$timeout_ms = $this->resolve_query_timeout_ms( 'burst_query_timeout_ms', 'burst_query_timeout_ms_background' );
		$sql        = $wpdb->prepare(
			"SELECT COUNT(*) as pageviews FROM {$wpdb->prefix}burst_statistics WHERE page_id = %d AND time >= %d AND time <= %d",
			$post_id,
			$start,
			$end
		);
		$sql        = $this->add_query_timeout_hint( $sql, $timeout_ms );

		$page_views = Query_Executor::create()
			->fingerprint( 'fe_post_views' )
			->cache_ttl( HOUR_IN_SECONDS )
			->timeout_ms( $timeout_ms )
			->run( $sql, 'get_var' );

		$page_views = ! empty( $page_views ) ? (int) $page_views : 0;
		wp_cache_set( $cache_key, $page_views, 'burst', HOUR_IN_SECONDS );

		return $page_views;
	}


	/**
	 * Render the pageviews on the front-end
	 */
	public function render_burst_pageviews(): string {
		global $post;
		$count = $this->get_post_pageviews( $post->ID );
		// translators: %d is the number of times the page has been viewed.
		$text = sprintf( _n( 'This page has been viewed %d time.', 'This page has been viewed %d times.', $count, 'burst-statistics' ), $count );

		return '<p class="burst-pageviews">' . esc_html( $text ) . '</p>';
	}

	/**
	 * Register Burst goal block attributes in the PHP block registry.
	 *
	 * Ensures server-side rendered blocks (e.g. wpforms/form-selector, WooCommerce)
	 * and the /wp/v2/block-renderer endpoint validate burstGoal* attributes added
	 * by the block editor script without throwing "Invalid parameter(s): attributes" errors.
	 *
	 * No defaults are declared on purpose: only the schema properties matter for
	 * validation, while a default would make prepare_attributes_for_render() inject
	 * these keys into the attributes of every dynamic block on every render. The
	 * block editor script supplies its own client-side defaults.
	 *
	 * @param array<string, mixed> $args       Array of block type arguments.
	 * @param string               $block_type Block type name.
	 * @return array<string, mixed> Filtered block type arguments.
	 */
	public function register_burst_goal_block_attributes( array $args, string $block_type ): array {
		if ( 'core/freeform' === $block_type ) {
			return $args;
		}

		if ( ! isset( $args['attributes'] ) || ! is_array( $args['attributes'] ) ) {
			$args['attributes'] = [];
		}

		$args['attributes']['burstGoalUid']    = [ 'type' => 'string' ];
		$args['attributes']['burstGoalActive'] = [ 'type' => 'boolean' ];
		$args['attributes']['burstGoalId']     = [ 'type' => 'number' ];
		$args['attributes']['burstGoalType']   = [ 'type' => 'string' ];

		return $args;
	}

	/**
	 * Filter to inject data-burst-goal attribute to dynamic blocks.
	 *
	 * @param string $block_content The HTML content of the block.
	 * @param array  $block         The parsed block structure.
	 * @return string The modified block content.
	 */
	public function render_block_filter( string $block_content, array $block ): string {
		// The attribute check runs first: it is free, while the essentials mode
		// check reads an option, and this filter runs for every block on a page.
		if ( empty( $block['attrs']['burstGoalActive'] ) || empty( $block['attrs']['burstGoalUid'] ) ) {
			return $block_content;
		}

		if ( ! $this->is_feature_enabled( 'goals' ) ) {
			return $block_content;
		}

		$uid = sanitize_key( $block['attrs']['burstGoalUid'] );

		// Only inject if not already present in the block content.
		if ( strpos( $block_content, 'data-burst-goal' ) !== false ) {
			return $block_content;
		}

		// Inject data-burst-goal attribute into the first HTML tag opening.
		$pattern = '/^<([a-zA-Z0-9\-]+)/';
		if ( preg_match( $pattern, $block_content, $matches ) ) {
			$tag           = $matches[1];
			$replacement   = '<' . $tag . ' data-burst-goal="' . esc_attr( $uid ) . '"';
			$block_content = preg_replace( $pattern, $replacement, $block_content, 1 );
		}

		return $block_content;
	}
}
