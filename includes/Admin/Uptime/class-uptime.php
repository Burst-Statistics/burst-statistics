<?php
/**
 * Uptime Monitoring Backend.
 *
 * @package Burst
 */

namespace Burst\Admin\Uptime;

use Burst\Admin\Admin_Options;
use Burst\Admin\DomainTypes\Admin_Option_Category;
use Burst\Traits\Admin_Helper;
use Burst\Traits\Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Manages uptime monitoring registration, status caching, and challenge verification.
 */
class Uptime {
	use Admin_Helper;
	use Helper;

	/**
	 * Default AWS API Endpoint.
	 *
	 * @var string
	 */
	public const DEFAULT_API_URL = 'https://uptime.burst-statistics.com';

	/**
	 * Cache TTL in seconds (5 minutes).
	 *
	 * @var int
	 */
	private const CACHE_TTL = 300;

	/**
	 * Cache TTL in seconds while a change made outside the admin is expected.
	 *
	 * @var int
	 */
	private const SHORT_CACHE_TTL = 15;

	/**
	 * Minutes between two checks of a Pro site, as the service schedules them.
	 *
	 * @var int
	 */
	private const PRO_CHECK_INTERVAL = 5;

	/**
	 * Minutes between two checks of a Free site, as the service schedules them.
	 *
	 * @var int
	 */
	private const FREE_CHECK_INTERVAL = 20;

	/**
	 * Daily test-email limit per site.
	 *
	 * @var int
	 */
	public const DAILY_TEST_EMAIL_LIMIT = 3;

	/**
	 * Days a monitor must have run before its uptime joins the community benchmark.
	 *
	 * The service measures a younger monitor since its registration, so a
	 * monitor of a week old reports 100% far more easily than one of a month.
	 *
	 * @var int
	 */
	private const BENCHMARK_MIN_DAYS = 30;

	/**
	 * Days a status from the service stays usable for the community benchmark.
	 *
	 * The daily maintenance fetches it every day; an older one means the
	 * service stopped answering, so the site may no longer be measured.
	 *
	 * @var int
	 */
	private const BENCHMARK_MAX_STATUS_AGE_DAYS = 2;

	/**
	 * Statuses for which the service reports a measured uptime percentage.
	 *
	 * @var string[]
	 */
	private const MEASURED_STATUSES = [ 'good', 'warn', 'bad', 'down' ];

	/**
	 * Initialize uptime monitoring hooks.
	 */
	public function init(): void {
		add_action( 'rest_api_init', [ $this, 'register_rest_routes' ] );
		add_action( 'burst_after_save_field', [ $this, 'after_save_field' ], 10, 4 );
		add_filter( 'burst_fieldvalue', [ $this, 'filter_fieldvalue' ], 10, 3 );
		add_filter( 'burst_today_data', [ $this, 'filter_today_data' ] );
		add_filter( 'burst_uptime_status', [ $this, 'get_status' ] );
		add_filter( 'burst_daily_jobs', [ $this, 'register_daily_jobs' ] );
	}

	/**
	 * Register Uptime daily jobs.
	 *
	 * @param array<string, array{callback: callable, weight?: string, order?: int}> $jobs Registered daily jobs.
	 * @return array<string, array{callback: callable, weight?: string, order?: int}>
	 */
	public function register_daily_jobs( array $jobs ): array {
		$jobs['uptime_daily_maintenance'] = [
			'callback' => [ $this, 'daily_maintenance' ],
			'weight'   => 'light',
			'order'    => 90,
		];
		return $jobs;
	}

	/**
	 * Registers the public domain verification HMAC challenge route.
	 */
	public static function register_challenge_route(): void {
		register_rest_route(
			'burst/v1',
			'uptime/challenge',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ new self(), 'handle_challenge' ],
				'permission_callback' => '__return_true',
				'args'                => [
					'nonce' => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					],
				],
			]
		);
	}

	/**
	 * Register REST routes for uptime challenge and admin management.
	 */
	public function register_rest_routes(): void {
		self::register_challenge_route();

		// Admin status endpoint.
		register_rest_route(
			'burst/v1',
			'uptime/status',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'rest_get_status' ],
				'permission_callback' => function ( \WP_REST_Request $request ): bool {
					return $this->user_can_view( $request );
				},
			]
		);

		// Admin resend confirmation email.
		register_rest_route(
			'burst/v1',
			'uptime/resend',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_resend_email' ],
				'permission_callback' => function (): bool {
					return current_user_can( 'manage_burst_statistics' );
				},
			]
		);

		// Admin trigger test email.
		register_rest_route(
			'burst/v1',
			'uptime/test',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_test_email' ],
				'permission_callback' => function (): bool {
					return current_user_can( 'manage_burst_statistics' );
				},
			]
		);

		// Admin retry of a failed registration: saving again sends no unchanged toggle.
		register_rest_route(
			'burst/v1',
			'uptime/register',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'rest_retry_registration' ],
				'permission_callback' => function (): bool {
					return current_user_can( 'manage_burst_statistics' );
				},
			]
		);
	}

	/**
	 * REST handler that registers the site again after a failed registration.
	 *
	 * A settings save only sends changed fields, so with monitoring already
	 * switched on saving again never reaches register_with_aws().
	 *
	 * Side effects: calls the uptime service and stores the outcome.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response Fresh status.
	 */
	public function rest_retry_registration( \WP_REST_Request $request ): \WP_REST_Response {
		unset( $request );
		if ( $this->is_staging_clone() ) {
			return self::error_response( 403, __( 'Staging clone cannot modify uptime monitoring', 'burst-statistics' ) );
		}
		if ( ! $this->get_option_bool( 'uptime_monitoring', false ) ) {
			return self::error_response( 400, __( 'Turn on uptime monitoring and save your settings first.', 'burst-statistics' ) );
		}

		$this->register_with_aws();
		return new \WP_REST_Response( $this->get_status(), 200 );
	}

	/**
	 * Handles the domain verification HMAC challenge from AWS.
	 *
	 * @param \WP_REST_Request $request REST request object.
	 * @return \WP_REST_Response REST response.
	 */
	public function handle_challenge( \WP_REST_Request $request ): \WP_REST_Response {
		$nonce = sanitize_text_field( (string) $request->get_param( 'nonce' ) );
		$token = (string) get_option( 'burst_uptime_token', '' );

		if ( '' === $token || '' === $nonce ) {
			return new \WP_REST_Response( [ 'error' => 'No active uptime token found' ], 400 );
		}

		$challenge = hash( 'sha256', $nonce . $token );

		return new \WP_REST_Response(
			[
				'valid'     => true,
				'challenge' => $challenge,
			],
			200
		);
	}

	/**
	 * REST handler for retrieving uptime status.
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public function rest_get_status( \WP_REST_Request $request ): \WP_REST_Response {
		$force = $this->user_can_manage() && (bool) $request->get_param( 'refresh' );
		return new \WP_REST_Response( $this->get_status( $force ), 200 );
	}

	/**
	 * REST handler to resend double opt-in confirmation email.
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public function rest_resend_email( \WP_REST_Request $request ): \WP_REST_Response {
		if ( $this->is_staging_clone() ) {
			return new \WP_REST_Response( [ 'error' => __( 'Staging clone cannot modify uptime monitoring', 'burst-statistics' ) ], 403 );
		}

		$email = sanitize_email( (string) $request->get_param( 'email' ) );
		if ( ! is_email( $email ) ) {
			return new \WP_REST_Response( [ 'error' => __( 'Invalid email address', 'burst-statistics' ) ], 400 );
		}

		$response = $this->remote_request( '/resend-email', 'POST', [ 'email' => $email ] );
		$status   = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

		if ( 200 === $status ) {
			return new \WP_REST_Response( json_decode( wp_remote_retrieve_body( $response ), true ), 200 );
		}

		// Without a token the site never registered: settings were not saved yet.
		if ( 401 === $status || ( is_wp_error( $response ) && 'missing_token' === $response->get_error_code() ) ) {
			return self::error_response( 409, self::registration_error_message( 'not_registered' ) );
		}
		if ( 400 === $status ) {
			return self::error_response( 400, __( 'This address is not waiting for confirmation.', 'burst-statistics' ) );
		}
		if ( 429 === $status ) {
			return self::error_response( 429, self::confirmation_limit_message() );
		}
		return self::error_response( 502, __( 'Could not reach the uptime service. Try again later.', 'burst-statistics' ) );
	}

	/**
	 * A REST error in the shape apiFetch reads, so the admin shows the message.
	 *
	 * @param int    $status  HTTP status.
	 * @param string $message Translated message.
	 * @return \WP_REST_Response Error response.
	 */
	private static function error_response( int $status, string $message ): \WP_REST_Response {
		return new \WP_REST_Response(
			[
				'code'    => 'burst_uptime_error',
				'message' => $message,
			],
			$status
		);
	}

	/**
	 * REST handler to send a test email.
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public function rest_test_email( \WP_REST_Request $request ): \WP_REST_Response {
		unset( $request );
		if ( $this->is_staging_clone() ) {
			return new \WP_REST_Response( [ 'error' => __( 'Staging clone cannot modify uptime monitoring', 'burst-statistics' ) ], 403 );
		}

		$sent_count = self::tests_sent_today();

		if ( $sent_count >= self::DAILY_TEST_EMAIL_LIMIT ) {
			return new \WP_REST_Response(
				[
					'code'    => 'test_email_limit_reached',
					'message' => self::test_email_limit_message(),
				],
				429
			);
		}

		$response = $this->remote_request( '/test-email', 'POST' );
		$status   = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

		if ( 200 !== $status ) {
			if ( 400 === $status ) {
				// The service has no confirmed address, while the cached status may still show one,
				// e.g. after an unsubscribe. Refresh it, so the admin shows the address's real state.
				$this->get_status( true );
				return self::error_response( 400, __( 'Confirm an address first.', 'burst-statistics' ) );
			}
			return self::error_response( 0 === $status ? 502 : $status, __( 'Could not send test email.', 'burst-statistics' ) );
		}

		Admin_Options::update(
			Admin_Option_Category::NOTIFICATIONS,
			'uptime_test_emails',
			[
				'day'   => gmdate( 'Y-m-d' ),
				'count' => $sent_count + 1,
			]
		);
		return new \WP_REST_Response( json_decode( wp_remote_retrieve_body( $response ), true ), 200 );
	}

	/**
	 * Counts the test emails sent today (UTC).
	 *
	 * @return int Number of test emails sent today; 0 when the stored count is from an earlier day.
	 */
	private static function tests_sent_today(): int {
		$stored = Admin_Options::get( Admin_Option_Category::NOTIFICATIONS, 'uptime_test_emails', [] );
		if ( ! is_array( $stored ) || gmdate( 'Y-m-d' ) !== ( $stored['day'] ?? '' ) ) {
			return 0;
		}
		return (int) ( $stored['count'] ?? 0 );
	}

	/**
	 * Message shown when the daily test email limit is reached.
	 *
	 * @return string Translated message.
	 */
	private static function test_email_limit_message(): string {
		return sprintf(
			/* translators: %d: number of test emails allowed per day. */
			_n( "You've sent %d test email today. Try again tomorrow.", "You've sent %d test emails today. Try again tomorrow.", self::DAILY_TEST_EMAIL_LIMIT, 'burst-statistics' ),
			self::DAILY_TEST_EMAIL_LIMIT
		);
	}

	/**
	 * Get the current uptime status and metrics.
	 *
	 * Return array is a composite status dictionary with heterogeneous scalar and list values
	 * (status: string, emails: array, canManage: bool, etc.); mixed type explained per AGENTS.md.
	 *
	 * @param bool $force_refresh Whether to bypass cache.
	 * @return array<string, mixed> Uptime status data payload.
	 */
	public function get_status( bool $force_refresh = false ): array {
		$enabled          = $this->get_option_bool( 'uptime_monitoring', false );
		$can_manage       = current_user_can( 'manage_burst_statistics' );
		$is_pro           = $this->is_pro();
		$registered_url   = (string) Admin_Options::get( Admin_Option_Category::NOTIFICATIONS, 'uptime_registered_url', '' );
		$tests_sent_today = self::tests_sent_today();

		// Check if this site is a cloned staging copy.
		if ( $this->is_staging_clone() ) {
			return [
				'enabled'        => false,
				'status'         => 'clone',
				'tier'           => $is_pro ? 'pro' : 'free',
				'canManage'      => $can_manage,
				'notice'         => 'clone',
				'registeredUrl'  => $registered_url,
				'testsSentToday' => $tests_sent_today,
				'testEmailLimit' => self::DAILY_TEST_EMAIL_LIMIT,
			];
		}

		if ( ! $enabled ) {
			return [
				'enabled'        => false,
				'status'         => 'off',
				'tier'           => $is_pro ? 'pro' : 'free',
				'canManage'      => $can_manage,
				'notice'         => 'none',
				'registeredUrl'  => $registered_url,
				'testsSentToday' => $tests_sent_today,
				'testEmailLimit' => self::DAILY_TEST_EMAIL_LIMIT,
			];
		}

		// Read cached status from Admin_Options.
		$cached = Admin_Options::get( Admin_Option_Category::NOTIFICATIONS, 'uptime_status', [] );
		$now    = time();

		$cached_time = isset( $cached['cached_at'] ) ? (int) $cached['cached_at'] : 0;
		$ttl         = self::is_awaiting_change( $cached ) ? self::SHORT_CACHE_TTL : self::CACHE_TTL;
		$is_stale    = ( $now - $cached_time ) > $ttl;

		if ( $force_refresh || $is_stale ) {
			$refreshed = $this->fetch_remote_status();
			if ( ! empty( $refreshed ) ) {
				$refreshed['cached_at'] = $now;
				// Unlike cached_at, only set when the service answered.
				$refreshed['fetched_at'] = $now;
				Admin_Options::update( Admin_Option_Category::NOTIFICATIONS, 'uptime_status', $refreshed );
				$cached = $refreshed;
			} else {
				// Record cached_at on failure/timeout to prevent hammering the service on every 10s poll.
				$cached['cached_at'] = $now;
				Admin_Options::update( Admin_Option_Category::NOTIFICATIONS, 'uptime_status', $cached );
			}
		}

		$status         = ! empty( $cached['status'] ) ? (string) $cached['status'] : 'checking';
		$register_error = $this->current_registration_error( $cached );

		$data = [
			'enabled'          => true,
			'status'           => $status,
			'tier'             => $is_pro ? 'pro' : 'free',
			'canManage'        => $can_manage,
			'notice'           => 'none',
			'registeredUrl'    => $registered_url,
			'uptimePercent'    => ! empty( $cached['uptimePercent'] ) ? (string) $cached['uptimePercent'] : '100%',
			'emails'           => $can_manage && ! empty( $cached['emails'] ) && is_array( $cached['emails'] ) ? $cached['emails'] : [],
			'incidents'        => ! empty( $cached['incidents'] ) && is_array( $cached['incidents'] ) ? $cached['incidents'] : [],
			'lastCheck'        => ! empty( $cached['lastCheck'] ) ? (string) $cached['lastCheck'] : '',
			'lastCheckCause'   => self::last_check_cause( $cached ),
			'dailyDowntime'    => self::daily_downtime( $cached ),
			// When the service computed the days; a cached copy is shown later, so the bar anchors to this time.
			'dailyDowntimeAt'  => isset( $cached['dailyDowntimeAt'] ) && false !== strtotime( (string) $cached['dailyDowntimeAt'] ) ? (string) $cached['dailyDowntimeAt'] : '',
			'checkInterval'    => self::check_interval( $cached, $is_pro ),
			'testsSentToday'   => $tests_sent_today,
			'testEmailLimit'   => self::DAILY_TEST_EMAIL_LIMIT,
			'registerError'    => $can_manage ? self::registration_error_message( $register_error ) : '',
			'canRetry'         => $can_manage && '' !== $register_error && 'confirmation_limit' !== $register_error,
			// Null until the percentage can be compared with other sites, see get_benchmark_percent().
			'benchmarkPercent' => $this->get_benchmark_percent(),
		];

		return apply_filters( 'burst_uptime_status_data', $data );
	}

	/**
	 * The registration error to show for an enabled monitor.
	 *
	 * A withheld confirmation stops mattering once no address waits for one,
	 * and a site without a token never registered at all.
	 *
	 * Side effect: clears a stored `confirmation_limit` that no longer applies.
	 *
	 * @param array<string, mixed> $cached Cached status; mixed values per the service's JSON, explained per AGENTS.md.
	 * @return string Error code, empty for none.
	 */
	private function current_registration_error( array $cached ): string {
		$code = (string) Admin_Options::get( Admin_Option_Category::NOTIFICATIONS, 'uptime_register_error', '' );
		if ( 'confirmation_limit' === $code && ! self::has_pending_email( $cached ) ) {
			$this->store_registration_error( '' );
			$code = '';
		}
		if ( '' === $code && '' === (string) get_option( 'burst_uptime_token', '' ) ) {
			$code = 'not_registered';
		}
		return $code;
	}

	/**
	 * Whether any address in the cached status waits for confirmation.
	 *
	 * @param array<string, mixed> $cached Cached status; mixed values per the service's JSON, explained per AGENTS.md.
	 */
	private static function has_pending_email( array $cached ): bool {
		return 0 < self::count_emails_in_state( $cached, 'pending' );
	}

	/**
	 * Count the addresses in the cached status that are in one state, such as 'pending' or 'confirmed'.
	 *
	 * @param array<string, mixed> $cached Cached status; mixed values per the service's JSON, explained per AGENTS.md.
	 * @param string               $state  State reported by the service.
	 * @return int Number of addresses in that state.
	 */
	private static function count_emails_in_state( array $cached, string $state ): int {
		if ( empty( $cached['emails'] ) || ! is_array( $cached['emails'] ) ) {
			return 0;
		}
		$count = 0;
		foreach ( $cached['emails'] as $item ) {
			if ( is_array( $item ) && $state === ( $item['state'] ?? '' ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * The monitor's state for the anonymous usage data, read from what is stored.
	 *
	 * Never calls the service: the usage data is collected from cron, and a
	 * status that is a few minutes old says enough about whether the monitor
	 * works. Only states and counts, never an address or the site id.
	 *
	 * @return array{uptime_monitoring: bool, uptime_registered: bool, uptime_status: string, uptime_register_error: string, uptime_email_recipients: int, uptime_confirmed_recipients: int}
	 */
	public function get_usage_state(): array {
		$enabled    = $this->get_option_bool( 'uptime_monitoring', false );
		$recipients = $this->get_option( 'uptime_email_recipients', [] );
		$cached     = Admin_Options::get( Admin_Option_Category::NOTIFICATIONS, 'uptime_status', [] );
		$cached     = is_array( $cached ) ? $cached : [];
		// A clone keeps production's site id and status, but is not monitored itself.
		$is_monitored = $enabled && ! $this->is_staging_clone();

		$status = $enabled ? 'clone' : 'off';
		if ( $is_monitored ) {
			// The endpoint accepts at most 30 characters; a longer status from the service would reject the whole send.
			$status = ! empty( $cached['status'] ) ? substr( sanitize_key( (string) $cached['status'] ), 0, 30 ) : 'checking';
		}

		return [
			'uptime_monitoring'           => $enabled,
			// The service gives a site id once the site is registered.
			'uptime_registered'           => $is_monitored && '' !== (string) Admin_Options::get( Admin_Option_Category::NOTIFICATIONS, 'uptime_site_id', '' ),
			'uptime_status'               => $status,
			'uptime_register_error'       => $is_monitored ? substr( sanitize_key( (string) Admin_Options::get( Admin_Option_Category::NOTIFICATIONS, 'uptime_register_error', '' ) ), 0, 40 ) : '',
			'uptime_email_recipients'     => is_array( $recipients ) ? count( $recipients ) : 0,
			'uptime_confirmed_recipients' => $is_monitored ? self::count_emails_in_state( $cached, 'confirmed' ) : 0,
		];
	}

	/**
	 * The uptime percentage over the last 30 days for the community benchmark, read from what is stored.
	 *
	 * Never calls the service, like get_usage_state(). Null when the site has
	 * no monitor with a measured percentage, the monitor is younger than
	 * BENCHMARK_MIN_DAYS, or the service has not answered for
	 * BENCHMARK_MAX_STATUS_AGE_DAYS.
	 *
	 * @return float|null Percentage from 0 to 100, or null when there is nothing to compare.
	 */
	public function get_benchmark_percent(): ?float {
		if ( ! $this->get_option_bool( 'uptime_monitoring', false ) || $this->is_staging_clone() ) {
			return null;
		}

		$monitored_since = (int) Admin_Options::get( Admin_Option_Category::NOTIFICATIONS, 'uptime_monitored_since', 0 );
		if ( $monitored_since <= 0 || time() - $monitored_since < self::BENCHMARK_MIN_DAYS * DAY_IN_SECONDS ) {
			return null;
		}

		$cached = Admin_Options::get( Admin_Option_Category::NOTIFICATIONS, 'uptime_status', [] );
		if ( ! is_array( $cached ) || ! in_array( $cached['status'] ?? '', self::MEASURED_STATUSES, true ) ) {
			return null;
		}

		// A failed fetch keeps the old status, which would otherwise be shared for a site that is no longer measured.
		$fetched_at = isset( $cached['fetched_at'] ) ? (int) $cached['fetched_at'] : 0;
		if ( time() - $fetched_at > self::BENCHMARK_MAX_STATUS_AGE_DAYS * DAY_IN_SECONDS ) {
			return null;
		}

		// The service sends the percentage as text, such as "99.95%".
		$percent = isset( $cached['uptimePercent'] ) && is_string( $cached['uptimePercent'] ) ? rtrim( trim( $cached['uptimePercent'] ), '%' ) : '';
		if ( ! is_numeric( $percent ) ) {
			return null;
		}

		return round( min( 100.0, max( 0.0, (float) $percent ) ), 2 );
	}

	/**
	 * Remembers when this site's monitor started, unless that is already known.
	 *
	 * The service does not report the start, and a monitor from before this
	 * was stored has none, so the daily maintenance starts the count for it.
	 *
	 * Side effect: writes the `uptime_monitored_since` admin option.
	 */
	private function store_monitored_since(): void {
		if ( (int) Admin_Options::get( Admin_Option_Category::NOTIFICATIONS, 'uptime_monitored_since', 0 ) > 0 ) {
			return;
		}
		Admin_Options::update( Admin_Option_Category::NOTIFICATIONS, 'uptime_monitored_since', time() );
	}

	/**
	 * Minutes between two checks of this site.
	 *
	 * The service's tier sets the cycle, and it can differ from this site's tier until the tier
	 * sync runs. Before the service has reported a tier, the site's own tier is the best guess.
	 *
	 * @param array<string, mixed> $cached Cached status; mixed values per the service's JSON, explained per AGENTS.md.
	 * @param bool                 $is_pro Whether this site runs Burst Pro.
	 * @return int Minutes between two checks.
	 */
	private static function check_interval( array $cached, bool $is_pro ): int {
		$tier = isset( $cached['tier'] ) ? (string) $cached['tier'] : ( $is_pro ? 'pro' : 'free' );
		return 'pro' === $tier ? self::PRO_CHECK_INTERVAL : self::FREE_CHECK_INTERVAL;
	}

	/**
	 * Minutes of downtime per day for the 30-day bar, oldest day first, as the service reports them.
	 *
	 * The service sends this for both tiers; the incident list with times and causes stays Pro.
	 *
	 * @param array<string, mixed> $cached Cached status; mixed values per the service's JSON, explained per AGENTS.md.
	 * @return array<int, int> Up to 30 whole minutes, or an empty list when the service sent none.
	 */
	private static function daily_downtime( array $cached ): array {
		$days = $cached['dailyDowntime'] ?? [];
		if ( ! is_array( $days ) ) {
			return [];
		}
		return array_map( static fn( $minutes ): int => max( 0, (int) $minutes ), array_slice( array_values( $days ), -30 ) );
	}

	/**
	 * Cause of the last failed check, such as "HTTP 500", as the service reports it.
	 *
	 * The service returns it for both tiers, unlike the Pro-only incident list.
	 *
	 * @param array<string, mixed> $cached Cached status; mixed values per the service's JSON, explained per AGENTS.md.
	 * @return string The cause, or an empty string when the last check did not fail.
	 */
	private static function last_check_cause( array $cached ): string {
		$result = $cached['lastCheckResult'] ?? null;
		if ( ! is_array( $result ) || ! empty( $result['ok'] ) || ! isset( $result['cause'] ) ) {
			return '';
		}
		return sanitize_text_field( (string) $result['cause'] );
	}

	/**
	 * Whether the cached status is about to change outside the admin: the first check or a pending confirmation.
	 *
	 * An address is confirmed from a link in an email, which the plugin does not
	 * hear about, so a pending address keeps the cache short until it changes. A
	 * site that is down does too: whoever reads the status in the admin usually
	 * just fixed it, and should see the recovery as soon as the service does.
	 *
	 * @param array<string, mixed> $cached Cached status; mixed values per the service's JSON, explained per AGENTS.md.
	 */
	private static function is_awaiting_change( array $cached ): bool {
		$status = isset( $cached['status'] ) ? (string) $cached['status'] : '';
		return in_array( $status, [ 'checking', 'down' ], true ) || self::has_pending_email( $cached );
	}

	/**
	 * Queries AWS for fresh status.
	 *
	 * Returns parsed JSON status payload from AWS containing string, number, and list properties;
	 * mixed type explained per AGENTS.md.
	 *
	 * @return array<string, mixed>
	 */
	private function fetch_remote_status(): array {
		if ( $this->is_staging_clone() ) {
			return [];
		}

		$response = $this->remote_request( '/status', 'GET' );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return [];
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $body ) ? $body : [];
	}

	/**
	 * Filters settings values on save to enforce uptime recipient limits.
	 *
	 * Mixed $value is the setting value being saved, varying per field type;
	 * mixed type explained per AGENTS.md.
	 *
	 * @param mixed  $value Setting value.
	 * @param string $field_id Field identifier.
	 * @param string $type Field type.
	 * @return mixed Filtered setting value.
	 */
	public function filter_fieldvalue( mixed $value, string $field_id, string $type ): mixed {
		unset( $type );
		if ( 'uptime_email_recipients' === $field_id && is_array( $value ) ) {
			$cap = (int) apply_filters( 'burst_uptime_max_recipients', 1 );
			return array_slice( $value, 0, $cap );
		}
		return $value;
	}

	/**
	 * Handles settings field saves for uptime monitoring.
	 *
	 * Mixed $value/$prev_value: 'burst_after_save_field' hook callback fired for every settings field,
	 * whose value type varies per field (bool|string|int|array); kept generic per AGENTS.md.
	 *
	 * @param string $field_id Field identifier.
	 * @param mixed  $value New field value.
	 * @param mixed  $prev_value Previous field value.
	 * @param string $type Field type.
	 */
	public function after_save_field( string $field_id, mixed $value, mixed $prev_value, string $type ): void {
		unset( $type );

		if ( 'uptime_monitoring' === $field_id ) {
			if ( true === (bool) $value ) {
				$this->register_with_aws();
			} elseif ( true === (bool) $prev_value ) {
				if ( ! $this->is_staging_clone() ) {
					$this->deactivate_in_aws();
				} else {
					// A clone holds production's token and site id: forget them locally, never call AWS, or production's monitor would be deleted.
					$this->delete_local_state();
				}
			}
		}

		if ( 'uptime_email_recipients' === $field_id && $this->get_option_bool( 'uptime_monitoring', false ) ) {
			if ( ! $this->is_staging_clone() ) {
				$this->sync_recipients_with_aws( is_array( $value ) ? $value : [] );
			}
		}
	}

	/**
	 * Registers site with AWS Uptime Monitor.
	 *
	 * @param bool $is_background_sync True when daily maintenance registers again to sync the tier. The site is
	 *                                 already monitored then, so a failed attempt is not shown as a registration error.
	 * @return bool True when the service accepted the registration.
	 */
	public function register_with_aws( bool $is_background_sync = false ): bool {
		Admin_Options::delete( Admin_Option_Category::NOTIFICATIONS, 'uptime_pending_deactivation' );
		$is_clone = $this->is_staging_clone();
		$token    = (string) get_option( 'burst_uptime_token', '' );

		// If this is a cloned site, or if no token exists, generate a fresh token so we never touch production's monitor.
		if ( $is_clone || '' === $token ) {
			$token = wp_generate_password( 32, false );
			// Standalone option with autoload => false, as required by AGENTS.md.
			update_option( 'burst_uptime_token', $token, false );
			// A new token starts a new monitor, so a start time copied from production or left by an earlier one no longer applies.
			Admin_Options::delete( Admin_Option_Category::NOTIFICATIONS, 'uptime_monitored_since' );
		}

		$site_url   = home_url();
		$recipients = $this->resolve_recipients();
		$primary    = sanitize_email( (string) $recipients[0] );

		$tier = $this->is_pro() ? 'pro' : 'free';

		$license_key = '';
		if ( $this->is_pro() ) {
			$license_key = (string) apply_filters( 'burst_uptime_license_key', '' );
		}

		$payload = [
			'url'        => $site_url,
			'tier'       => $tier,
			'licenseKey' => $license_key,
			'email'      => $primary,
			'token'      => $token,
		];

		$api_url  = $this->get_api_url();
		$response = wp_remote_post(
			esc_url_raw( $api_url . '/register' ),
			[
				'headers' => [ 'Content-Type' => 'application/json' ],
				'body'    => wp_json_encode( $payload ),
				'timeout' => 15,
			]
		);

		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			if ( ! $is_background_sync ) {
				$this->store_registration_error( self::registration_error_code( $code ) );
			}
			return false;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( is_array( $body ) ) {
			$this->store_site_id( $body );
			$body['cached_at'] = time();
			// The service answered, as in get_status(): a tier sync must not make the status look stale.
			$body['fetched_at'] = $body['cached_at'];
			Admin_Options::update( Admin_Option_Category::NOTIFICATIONS, 'uptime_status', $body );
		}
		Admin_Options::update( Admin_Option_Category::NOTIFICATIONS, 'uptime_registered_url', untrailingslashit( $site_url ) );
		$this->store_monitored_since();
		$this->store_registration_error( is_array( $body ) && self::is_confirmation_withheld( $body, $primary ) ? 'confirmation_limit' : '' );
		return true;
	}

	/**
	 * The address a new monitor alerts by default: the signed-in user's, else the site's admin address.
	 *
	 * The person who turns monitoring on can confirm their own address, while
	 * the admin address is often a shared or agency inbox.
	 *
	 * @return string Email address.
	 */
	public static function default_recipient(): string {
		$user_email = function_exists( 'wp_get_current_user' ) ? (string) wp_get_current_user()->user_email : '';
		return is_email( $user_email ) ? $user_email : (string) get_option( 'admin_email' );
	}

	/**
	 * The recipients to register with: the saved list, or else the default address.
	 *
	 * A settings save only sends changed fields, so a list that was never edited
	 * is not stored. Its default depends on who is signed in, so the default is
	 * stored here, keeping later requests on the address the user saw.
	 *
	 * Side effect: stores the default list in the settings when none is stored.
	 *
	 * @return array<int, string> At least one address.
	 */
	private function resolve_recipients(): array {
		$recipients = $this->get_option( 'uptime_email_recipients' );
		if ( is_array( $recipients ) && ! empty( $recipients ) ) {
			return array_values( $recipients );
		}

		$recipients = [ self::default_recipient() ];
		burst_update_option( 'uptime_email_recipients', $recipients );
		return $recipients;
	}

	/**
	 * Whether the service registered the site but sent no confirmation email to a pending primary address.
	 *
	 * The service sends one confirmation email per address per day, so saving
	 * again on the same day sends none.
	 *
	 * @param array<string, mixed> $body    Decoded /register response; mixed values per the service's JSON, explained per AGENTS.md.
	 * @param string               $primary Primary address sent with the registration.
	 */
	private static function is_confirmation_withheld( array $body, string $primary ): bool {
		if ( false !== ( $body['confirmationSent'] ?? true ) || ! isset( $body['emails'] ) || ! is_array( $body['emails'] ) ) {
			return false;
		}

		foreach ( $body['emails'] as $item ) {
			if ( is_array( $item ) && strtolower( (string) ( $item['address'] ?? '' ) ) === strtolower( $primary ) ) {
				return 'pending' === ( $item['state'] ?? '' );
			}
		}
		return false;
	}

	/**
	 * Maps an HTTP status from /register to a stored error code.
	 *
	 * @param int $status HTTP status, 0 when the request failed.
	 * @return string Error code.
	 */
	private static function registration_error_code( int $status ): string {
		switch ( $status ) {
			case 400:
				return 'invalid_site';
			case 403:
				return 'unreachable';
			case 409:
				return 'host_taken';
			case 429:
				return 'rate_limited';
			default:
				return 'service_error';
		}
	}

	/**
	 * Stores the outcome of the last registration, or clears it.
	 *
	 * Side effect: writes or deletes the `uptime_register_error` admin option.
	 *
	 * @param string $code Error code, empty when registration succeeded.
	 */
	private function store_registration_error( string $code ): void {
		if ( '' === $code ) {
			Admin_Options::delete( Admin_Option_Category::NOTIFICATIONS, 'uptime_register_error' );
			return;
		}
		Admin_Options::update( Admin_Option_Category::NOTIFICATIONS, 'uptime_register_error', $code );
	}

	/**
	 * The message shown for a stored registration error code.
	 *
	 * @param string $code Error code from registration_error_code(), 'confirmation_limit' or 'not_registered'.
	 * @return string Translated message, empty for no error.
	 */
	private static function registration_error_message( string $code ): string {
		switch ( $code ) {
			case '':
				return '';
			case 'invalid_site':
				return __( 'Uptime monitoring needs a site address with a domain name and a valid email address.', 'burst-statistics' );
			case 'unreachable':
				return __( 'Burst could not verify your site. Make sure it is publicly reachable, then try again.', 'burst-statistics' );
			case 'host_taken':
				return __( 'Another WordPress install on this address already uses uptime monitoring.', 'burst-statistics' );
			case 'rate_limited':
				return __( 'Too many attempts today. Try again tomorrow.', 'burst-statistics' );
			case 'confirmation_limit':
				return self::confirmation_limit_message();
			case 'not_registered':
				return __( 'This site is not registered for uptime monitoring yet.', 'burst-statistics' );
			default:
				return __( 'Could not reach the uptime service. Try again later.', 'burst-statistics' );
		}
	}

	/**
	 * The message for an address that already got its confirmation email today.
	 *
	 * @return string Translated message.
	 */
	private static function confirmation_limit_message(): string {
		return __( 'A confirmation email to this address was already sent today. Check your inbox and spam folder.', 'burst-statistics' );
	}

	/**
	 * Stores the site id the service assigned at registration.
	 *
	 * The service derives the id from the normalized host. Storing its answer
	 * keeps later requests on the same id when the host is written differently
	 * (case, an IDN, a www prefix added later), which would otherwise give a 401.
	 *
	 * Side effect: writes the `uptime_site_id` admin option.
	 *
	 * @param array<string, mixed> $body Decoded /register response; mixed values per the service's JSON, explained per AGENTS.md.
	 */
	private function store_site_id( array $body ): void {
		$site_id = isset( $body['siteId'] ) && is_string( $body['siteId'] ) ? strtolower( $body['siteId'] ) : '';
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $site_id ) ) {
			return;
		}
		Admin_Options::update( Admin_Option_Category::NOTIFICATIONS, 'uptime_site_id', $site_id );
	}

	/**
	 * Forgets this site's registration locally: token, site id, cached status and registered URL.
	 *
	 * Side effect: deletes the token option and the uptime admin options.
	 */
	private function delete_local_state(): void {
		delete_option( 'burst_uptime_token' );
		Admin_Options::delete( Admin_Option_Category::NOTIFICATIONS, 'uptime_status' );
		Admin_Options::delete( Admin_Option_Category::NOTIFICATIONS, 'uptime_registered_url' );
		Admin_Options::delete( Admin_Option_Category::NOTIFICATIONS, 'uptime_site_id' );
		Admin_Options::delete( Admin_Option_Category::NOTIFICATIONS, 'uptime_pending_deactivation' );
		Admin_Options::delete( Admin_Option_Category::NOTIFICATIONS, 'uptime_register_error' );
		Admin_Options::delete( Admin_Option_Category::NOTIFICATIONS, 'uptime_tier_sync' );
		Admin_Options::delete( Admin_Option_Category::NOTIFICATIONS, 'uptime_monitored_since' );
	}

	/**
	 * Deactivates monitoring and purges data in AWS.
	 *
	 * @param bool $force Whether to force delete local token even if remote call fails.
	 * @return bool True if remote deletion succeeded or was forced.
	 */
	public function deactivate_in_aws( bool $force = false ): bool {
		if ( $this->is_staging_clone() ) {
			return false;
		}

		$token   = (string) get_option( 'burst_uptime_token', '' );
		$success = true;

		if ( '' !== $token ) {
			$response = $this->remote_request( '/delete-site', 'POST' );
			$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

			// 200: deleted. 401: the service no longer accepts this token, because the site was
			// already deleted or re-registered with another token; it answers 401 rather than 404
			// so outsiders cannot learn which sites are registered. Either way this token controls
			// nothing anymore, so keeping it only blocks a clean disable.
			if ( ! in_array( $code, [ 200, 401, 404 ], true ) ) {
				$success = false;
			}
		}

		if ( $success || $force ) {
			$this->delete_local_state();
		} else {
			Admin_Options::update( Admin_Option_Category::NOTIFICATIONS, 'uptime_pending_deactivation', true );
		}

		return $success;
	}

	/**
	 * Deregisters every site of this install from the uptime service when the plugin is uninstalled.
	 *
	 * Called from uninstall.php, where the plugin itself is not loaded, so this
	 * only depends on the autoloader and WordPress core. A failed call keeps the
	 * token; the service removes registrations whose plugin stopped contacting it.
	 */
	public static function deactivate_on_uninstall(): void {
		if ( ! is_multisite() ) {
			( new self() )->deactivate_in_aws();
			return;
		}

		$site_ids = get_sites(
			[
				'fields' => 'ids',
				'number' => 0,
			]
		);
		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			if ( '' !== (string) get_option( 'burst_uptime_token', '' ) ) {
				( new self() )->deactivate_in_aws();
			}
			restore_current_blog();
		}
	}

	/**
	 * Syncs recipients with AWS when email list changes.
	 *
	 * @param array<int, string> $new_emails New email recipient list.
	 */
	private function sync_recipients_with_aws( array $new_emails ): void {
		if ( $this->is_staging_clone() ) {
			return;
		}

		$token = (string) get_option( 'burst_uptime_token', '' );
		if ( '' === $token ) {
			return;
		}

		$cap        = (int) apply_filters( 'burst_uptime_max_recipients', 1 );
		$new_emails = array_slice( $new_emails, 0, $cap );
		$cached     = Admin_Options::get( Admin_Option_Category::NOTIFICATIONS, 'uptime_status', [] );
		$old        = [];
		if ( ! empty( $cached['emails'] ) && is_array( $cached['emails'] ) ) {
			foreach ( $cached['emails'] as $item ) {
				if ( isset( $item['address'] ) ) {
					$old[] = strtolower( trim( (string) $item['address'] ) );
				}
			}
		}

		$normalized_new = array_map( 'strtolower', array_map( 'trim', $new_emails ) );

		// Remove first: the service refuses an address while the site is at its cap, so a
		// replaced address would otherwise be refused and the site left without any.
		$removed = array_diff( $old, $normalized_new );
		foreach ( $removed as $email ) {
			$this->remote_request( '/remove-email', 'DELETE', [ 'email' => $email ] );
		}

		$added = array_diff( $normalized_new, $old );
		foreach ( $added as $email ) {
			if ( is_email( $email ) ) {
				$this->remote_request( '/add-email', 'POST', [ 'email' => $email ] );
			}
		}
	}

	/**
	 * Get the site ID: the one the service assigned at registration, or else the SHA-256 hash of the normalized home host.
	 *
	 * @return string 64-character hex site id.
	 */
	public function get_site_id(): string {
		$stored = (string) Admin_Options::get( Admin_Option_Category::NOTIFICATIONS, 'uptime_site_id', '' );
		if ( 1 === preg_match( '/^[a-f0-9]{64}$/', $stored ) ) {
			return $stored;
		}

		return hash( 'sha256', self::normalize_host( home_url() ) );
	}

	/**
	 * The host of a URL the way the service reads it: lowercase, and an IDN in punycode.
	 *
	 * The service hashes the WHATWG `URL.hostname`, which applies the same steps.
	 *
	 * @param string $url URL to read the host from.
	 * @return string Normalized host, or an empty string when the URL has none.
	 */
	public static function normalize_host( string $url ): string {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host || ! function_exists( 'idn_to_ascii' ) || 1 !== preg_match( '/[^\x00-\x7F]/', $host ) ) {
			return $host;
		}

		$ascii = idn_to_ascii( $host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46 );
		return false === $ascii ? $host : $ascii;
	}

	/**
	 * Sends an authenticated request to the remote uptime service.
	 *
	 * Appends siteId to query parameters and request body, and sets Authorization header.
	 *
	 * Returns HTTP response array from wp_remote_request or WP_Error on network failure;
	 * mixed type explained per AGENTS.md.
	 *
	 * @param string                $endpoint   API endpoint (e.g. '/status', '/delete-site').
	 * @param string                $method     HTTP method ('GET', 'POST', 'DELETE').
	 * @param array<string, mixed>  $body       Request body.
	 * @param array<string, string> $query_args Additional query parameters.
	 * @param int                   $timeout    Timeout in seconds.
	 * @return array<string, mixed>|\WP_Error Response from wp_remote_request.
	 */
	public function remote_request(
		string $endpoint,
		string $method = 'GET',
		array $body = [],
		array $query_args = [],
		int $timeout = 10
	): array|\WP_Error {
		$token = (string) get_option( 'burst_uptime_token', '' );
		if ( '' === $token ) {
			return new \WP_Error( 'missing_token', 'No active uptime token found' );
		}

		$site_id    = $this->get_site_id();
		$query_args = array_merge( [ 'siteId' => $site_id ], $query_args );
		$url        = add_query_arg( $query_args, $this->get_api_url() . $endpoint );

		$args = [
			'method'  => $method,
			'headers' => [
				'Authorization' => 'Bearer ' . $token,
				'Accept'        => 'application/json',
			],
			'timeout' => $timeout,
		];

		if ( 'GET' !== $method ) {
			$args['headers']['Content-Type'] = 'application/json';
			$body['siteId']                  = $site_id;
			$args['body']                    = wp_json_encode( $body );
		}

		return wp_remote_request( esc_url_raw( $url ), $args );
	}

	/**
	 * Checks whether this site runs at another address than the one it registered with (a staging copy).
	 *
	 * Host and path count; the scheme, case of the host and a leading www do not.
	 * A switch from http to https or a www prefix is still the same site, and
	 * treating it as a clone would block disabling it, leaving the registration
	 * orphaned. A staging copy in a subfolder of the live domain has another
	 * path, so it stays a clone and cannot touch production's monitor.
	 */
	public function is_staging_clone(): bool {
		$registered = (string) Admin_Options::get( Admin_Option_Category::NOTIFICATIONS, 'uptime_registered_url', '' );
		if ( '' === $registered ) {
			return false;
		}

		return self::comparable_address( home_url() ) !== self::comparable_address( $registered );
	}

	/**
	 * The address of a URL for clone detection: normalized host without a trailing dot or a leading www, plus the path.
	 *
	 * @param string $url URL to read the address from.
	 * @return string Address to compare.
	 */
	private static function comparable_address( string $url ): string {
		$host = rtrim( self::normalize_host( $url ), '.' );
		$host = str_starts_with( $host, 'www.' ) ? substr( $host, 4 ) : $host;
		$port = (string) wp_parse_url( $url, PHP_URL_PORT );
		$path = untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		return $host . ( '' === $port ? '' : ':' . $port ) . $path;
	}

	/**
	 * Injects uptime status into Today block data payload.
	 *
	 * Today block payload contains mixed metrics, series arrays, and status maps;
	 * mixed type explained per AGENTS.md.
	 *
	 * @param array<string, mixed> $data Today block data.
	 * @return array<string, mixed>
	 */
	public function filter_today_data( array $data ): array {
		$data['uptime'] = $this->get_status();
		return $data;
	}

	/**
	 * Daily maintenance: retries pending deactivations, or re-syncs status and tier if active.
	 */
	public function daily_maintenance(): void {
		if ( ! $this->get_option_bool( 'uptime_monitoring', false ) ) {
			if ( (bool) Admin_Options::get( Admin_Option_Category::NOTIFICATIONS, 'uptime_pending_deactivation', false ) ) {
				$this->deactivate_in_aws();
			}
			return;
		}

		if ( $this->is_staging_clone() ) {
			return;
		}

		$this->get_status( true );
		$this->maybe_sync_tier();

		// Only a registered site is monitored. The registered URL is stored when the service accepts the
		// registration; the token is stored before that, so a failed registration has one too.
		if ( '' !== (string) Admin_Options::get( Admin_Option_Category::NOTIFICATIONS, 'uptime_registered_url', '' ) ) {
			$this->store_monitored_since();
		}
	}

	/**
	 * Registers again when the uptime service holds another tier than this site should have.
	 *
	 * The service sets the tier only when a site registers, so an upgrade to Pro, a license
	 * activated after registration, or a license that expired would otherwise never reach it.
	 * Each registration emails unconfirmed addresses, and the plugin's cached license status can
	 * disagree with the service's live check for weeks, so the same mismatch is synced at most once
	 * a week. It is still retried, because the service may have answered with a temporary failure.
	 */
	private function maybe_sync_tier(): void {
		$cached      = Admin_Options::get( Admin_Option_Category::NOTIFICATIONS, 'uptime_status', [] );
		$remote_tier = is_array( $cached ) && isset( $cached['tier'] ) ? (string) $cached['tier'] : '';
		if ( '' === $remote_tier ) {
			return;
		}

		$expected_tier = $this->expected_tier();
		if ( $expected_tier === $remote_tier ) {
			Admin_Options::delete( Admin_Option_Category::NOTIFICATIONS, 'uptime_tier_sync' );
			return;
		}

		$mismatch  = $expected_tier . '>' . $remote_tier;
		$last_sync = Admin_Options::get( Admin_Option_Category::NOTIFICATIONS, 'uptime_tier_sync', [] );
		$is_recent = is_array( $last_sync )
			&& ( $last_sync['mismatch'] ?? '' ) === $mismatch
			&& (int) ( $last_sync['at'] ?? 0 ) > time() - WEEK_IN_SECONDS;
		if ( $is_recent ) {
			return;
		}

		if ( $this->register_with_aws( true ) ) {
			Admin_Options::update(
				Admin_Option_Category::NOTIFICATIONS,
				'uptime_tier_sync',
				[
					'mismatch' => $mismatch,
					'at'       => time(),
				]
			);
		}
	}

	/**
	 * Tier the uptime service should hold: Pro only for the Pro plugin with a valid license.
	 *
	 * @return string 'pro' or 'free'.
	 */
	private function expected_tier(): string {
		return $this->is_pro() && (bool) apply_filters( 'burst_uptime_license_valid', false ) ? 'pro' : 'free';
	}


	/**
	 * Get the API URL, allowing filter for local development or testing.
	 */
	public function get_api_url(): string {
		return (string) apply_filters( 'burst_uptime_api_url', self::DEFAULT_API_URL );
	}
}
