<?php
namespace Burst\Admin\App;

use Burst\Admin\App\Fields\Fields;
use Burst\Admin\App\Fields\Reporting_Fields;
use Burst\Admin\Admin_Options;
use Burst\Admin\DomainTypes\Admin_Option_Category;
use Burst\Admin\App\Menu\Menu;
use Burst\Admin\Capability\Network_Guard;
use Burst\Admin\Burst_Onboarding\Burst_Onboarding;
use Burst\Admin\Reports\Reports;
use Burst\Admin\Statistics\Filter_Registry;
use Burst\Admin\Statistics\Goal_Statistics;
use Burst\Admin\Statistics\Post_Visibility;
use Burst\Admin\Goals\Hook_Scanner;
use Burst\Admin\Statistics\Statistics_Query;
use Burst\Admin\Tracking_Health;
use Burst\Frontend\Endpoint;
use Burst\Frontend\Goals\Goal;
use Burst\Frontend\Goals\Goals;
use Burst\Frontend\Tracking\Tracking;
use Burst\TeamUpdraft\Installer\Installer;
use Burst\Traits\Admin_Helper;
use Burst\Traits\Database_Helper;
use Burst\Traits\Helper;
use Burst\Traits\Sanitize;
use Burst\Traits\Save;
use Burst\UserAgentParser\UserAgentParser;

use function Burst\burst_loader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once BURST_PATH . 'includes/Admin/App/rest-api-optimizer/rest-api-optimizer.php';
require_once BURST_PATH . 'includes/Admin/App/media/media-override.php';

class App {
	use Helper;
	use Admin_Helper;
	use Database_Helper;
	use Save;
	use Sanitize;

	public Menu $menu;
	public Fields $fields;
	private ?array $cached_datatable_configs = null;

	/**
	 * Seconds a list of filter options stays in the object cache, so new
	 * values (a new campaign, browser or page) show up without a cache flush.
	 */
	private const FILTER_OPTIONS_CACHE_TTL = HOUR_IN_SECONDS;

	/**
	 * Reporting fields.
	 */
	public Reporting_Fields $reporting_fields;
	public string $nonce_expired_feedback = 'Session expired. Try refreshing the page.';

	/**
	 * Initialize the App class
	 */
	public function init(): void {
		add_action( 'admin_menu', [ $this, 'add_menu' ] );
		add_action( 'wp_ajax_burst_rest_api_fallback_do_action', [ $this, 'rest_api_fallback_do_action' ] );
		add_action( 'wp_ajax_burst_rest_api_fallback_get_action', [ $this, 'rest_api_fallback_get_action' ] );
		add_action( 'admin_footer', [ $this, 'fix_duplicate_menu_item' ], 1 );
		add_action( 'burst_after_save_field', [ $this, 'update_for_multisite' ], 10, 4 );
		add_action( 'rest_api_init', [ $this, 'settings_rest_route' ], 8 );
		add_filter( 'burst_localize_script', [ $this, 'extend_localized_settings_for_dashboard' ], 10, 1 );
		add_action( 'burst_weekly', [ $this, 'init_cleanup' ] );
		add_action( 'burst_weekly_clear_referrers_cron', [ $this, 'weekly_clear_referrers_table' ] );
		add_action( 'burst_weekly_clear_spam_browsers_cron', [ $this, 'weekly_clear_spam_browsers' ] );
		add_filter( 'burst_daily_jobs', [ $this, 'register_daily_jobs' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'dequeue_conflicting_styles' ], 99999 );
		add_action( 'admin_print_styles', [ $this, 'dequeue_conflicting_styles' ], 99999 );
		add_action( 'admin_head', [ $this, 'dequeue_conflicting_styles' ], 99999 );

		$this->menu             = new Menu();
		$this->fields           = new Fields();
		$this->reporting_fields = new Reporting_Fields();
		$this->reporting_fields->init();

		$onboarding = new Burst_Onboarding();
		$onboarding->init();
	}

	/**
	 * Register App daily jobs.
	 *
	 * @param array<string, array{callback: callable, weight?: string, order?: int}> $jobs Registered daily jobs.
	 * @return array<string, array{callback: callable, weight?: string, order?: int}>
	 */
	public function register_daily_jobs( array $jobs ): array {
		$jobs['maybe_update_plugin_slug'] = [
			'callback' => [ $this, 'maybe_update_plugin_slug' ],
			'weight'   => 'light',
			'order'    => 90,
		];
		return $jobs;
	}

	/**
	 * Check plugin slug daily and maybe update if the plugin directory was renamed.
	 * Only the validated slug is stored, not a filesystem path.
	 */
	public function maybe_update_plugin_slug(): void {
		$current_slug = basename( untrailingslashit( BURST_PATH ) );
		if ( ! preg_match( '/^[a-zA-Z0-9_-]+$/', $current_slug ) ) {
			return;
		}
		$stored_slug = get_option( 'burst_plugin_slug', '' );
		if ( $stored_slug !== $current_slug ) {
			update_option( 'burst_plugin_slug', $current_slug, true );
		}
	}

	/**
	 * Dequeue conflicting third-party styles and scripts on the Burst admin page.
	 */
	public function dequeue_conflicting_styles(): void {
		if ( ! $this->is_burst_page() ) {
			return;
		}

		global $wp_styles, $wp_scripts;

		if ( $wp_styles instanceof \WP_Styles && ! empty( $wp_styles->queue ) ) {
			foreach ( $wp_styles->queue as $handle ) {
				if ( ! isset( $wp_styles->registered[ $handle ] ) ) {
					continue;
				}
				$src          = $wp_styles->registered[ $handle ]->src;
				$handle_lower = strtolower( (string) $handle );
				$src_lower    = is_string( $src ) ? strtolower( $src ) : '';

				if (
					strpos( $handle_lower, 'mpcs' ) !== false ||
					strpos( $handle_lower, 'memberpress' ) !== false ||
					strpos( $handle_lower, 'mepr' ) !== false ||
					strpos( $src_lower, 'memberpress-courses' ) !== false ||
					strpos( $src_lower, 'memberpress' ) !== false
				) {
					wp_dequeue_style( $handle );
				}
			}
		}

		if ( $wp_scripts instanceof \WP_Scripts && ! empty( $wp_scripts->queue ) ) {
			foreach ( $wp_scripts->queue as $handle ) {
				if ( ! isset( $wp_scripts->registered[ $handle ] ) ) {
					continue;
				}
				$src          = $wp_scripts->registered[ $handle ]->src;
				$handle_lower = strtolower( (string) $handle );
				$src_lower    = is_string( $src ) ? strtolower( $src ) : '';

				if (
					strpos( $handle_lower, 'mpcs' ) !== false ||
					strpos( $handle_lower, 'memberpress' ) !== false ||
					strpos( $handle_lower, 'mepr' ) !== false ||
					strpos( $src_lower, 'memberpress-courses' ) !== false ||
					strpos( $src_lower, 'memberpress' ) !== false
				) {
					wp_dequeue_script( $handle );
				}
			}
		}
	}

	/**
	 * Remove the fallback notice if REST API is working again
	 */
	public function remove_fallback_notice(): void {
		if ( Admin_Options::get( Admin_Option_Category::CORE, 'ajax_fallback_active', false ) !== false ) {
			Admin_Options::delete( Admin_Option_Category::CORE, 'ajax_fallback_active' );
			Admin_Options::delete( Admin_Option_Category::CORE, 'ajax_fallback_active_timestamp' );
			burst_loader()->admin->tasks->schedule_task_validation();
		}
	}

	/**
	 * Fix the duplicate menu item
	 */
	public function fix_duplicate_menu_item(): void {
		/**
		 * Handles URL changes to update the active menu item
		 * Ensures the WordPress admin menu stays in sync with the React app navigation
		 */
		// not processing form data, only a conditional script on the burst page.
		// phpcs:ignore
		if ( isset( $_GET['page'] ) && $_GET['page'] === 'burst' ) {
			?>
			<script>
				window.addEventListener("load", () => {
					const submenu = document.querySelector('li.wp-has-current-submenu.toplevel_page_burst .wp-submenu');
					const burstMain = document.querySelector('li.toplevel_page_burst ul.wp-submenu li.wp-first-item a');
					if (burstMain) burstMain.href = '#/';
					if (!submenu) return;

					const menuItems = submenu.querySelectorAll('li');

					const getBaseHash = (url) => {
						const [base, hash = ''] = url.split('#');
						// Ignore filter params in the hash, e.g. #/statistics?range=last-90-days&_=123.
						const section = hash.split(/[/?]/)[1] || '';
						return `${base}#/${section}`;
					};

					const normalize = (url) => {
						try {
							const u = new URL(url);
							const page = u.searchParams.get('page');
							if (!page) return url;
							const hash = url.includes('#') ? '#' + url.split('#')[1] : '';
							return getBaseHash(`${u.origin}${u.pathname}?page=${page}${hash}`);
						} catch {
							return url;
						}
					};

					const updateActiveMenu = () => {
						const current = normalize(location.href);
						menuItems.forEach(item => {
							const link = item.querySelector('a');
							item.classList.toggle('current', link && normalize(link.href) === current);
						});
					};

					updateActiveMenu();

					['pushState', 'replaceState'].forEach(type => {
						const original = history[type];
						history[type] = function () {
							original.apply(this, arguments);
							updateActiveMenu();
						};
					});

					window.addEventListener('popstate', updateActiveMenu);
					window.addEventListener('hashchange', updateActiveMenu);
				});
			</script>
			<?php
		}
	}


	/**
	 * Add a menu item for the plugin
	 */
	public function add_menu(): void {
		if ( ! $this->user_can_view() ) {
			return;
		}

		// if track network wide is enabled, show the menu only on the main site.
		if ( is_multisite() && get_site_option( 'burst_track_network_wide' ) && self::is_networkwide_active() ) {
			if ( ! is_main_site() ) {
				return;
			}
		}

		$menu_label    = __( 'Statistics', 'burst-statistics' );
		$count         = burst_loader()->admin->tasks->plusone_count();
		$warning_title = esc_attr( $this->sprintf( '%d plugin warnings', $count ) );
		if ( $count > 0 ) {
			$warning_title .= ' ' . esc_attr( $this->sprintf( '(%d plus ones)', $count ) );
			$menu_label    .=
				"<span class='update-plugins count-$count' title='$warning_title'>
			<span class='update-count'>
				" . number_format_i18n( $count ) . '
			</span>
		</span>';
		}

		$page_hook_suffix = add_menu_page(
			'Burst Statistics',
			$menu_label,
			'view_burst_statistics',
			'burst',
			[ $this, 'dashboard' ],
			BURST_URL . 'assets/img/burst-wink.svg',
			apply_filters( 'burst_menu_position', 3 )
		);

		// Get menu configuration and create submenu items dynamically.
		$menu_config = $this->menu->get();
		$this->create_submenu_items( $menu_config );

		// Add "Upgrade to Pro" menu item if not Pro version.
		$this->add_upgrade_menu_item();

		add_action(
			"load-{$page_hook_suffix}",
			function (): void {
				add_filter( 'screen_options_show_screen', '__return_false' );
			}
		);
		add_action( "admin_print_scripts-{$page_hook_suffix}", [ $this, 'plugin_admin_scripts' ], 1 );
	}

	/**
	 * Create submenu items from configuration
	 *
	 * @param array<int, array<string, mixed>> $menu_config Menu configuration array.
	 */
	private function create_submenu_items( array $menu_config ): void {
		foreach ( $menu_config as $menu_item ) {
			// Skip items that shouldn't appear in WordPress admin menu.
			if ( ! isset( $menu_item['show_in_admin'] ) || ! $menu_item['show_in_admin'] ) {
				continue;
			}

			// Menu::get() already left out the pages the user cannot open; add_submenu_page() still needs the capability.
			$capability = $this->menu->get_item_capability( $menu_item );

			$page_title = $menu_item['title'] ?? '';
			$menu_title = $menu_item['title'] ?? '';
			$menu_slug  = $menu_item['menu_slug'] ?? 'burst';

			$sub_hook = add_submenu_page(
				'burst',
				$page_title,
				$menu_title,
				$capability,
				$menu_slug,
				[ $this, 'dashboard' ]
			);

			if ( $sub_hook ) {
				add_action(
					"load-{$sub_hook}",
					function (): void {
						add_filter( 'screen_options_show_screen', '__return_false' );
					}
				);
			}
		}
	}

	/**
	 * Add "Upgrade to Pro" menu item if not Pro version
	 */
	// phpcs:disable
	private function add_upgrade_menu_item(): void {
		if ( defined( 'BURST_PRO' ) ) {
			return;
		}

		global $submenu;
		if ( ! isset( $submenu['burst'] ) ) {
			return;
		}

		$class              = 'burst-link-upgrade';
		$highest_index      = count( $submenu['burst'] );
		$submenu['burst'][] = [
			__( 'Upgrade to Pro', 'burst-statistics' ),
			'manage_burst_statistics',
			$this->get_website_url( 'pricing/', [ 'utm_source' => 'plugin-submenu-upgrade' ] ),
		];

		if ( isset( $submenu['burst'][ $highest_index ] ) ) {
			if ( ! isset( $submenu['burst'][ $highest_index ][4] ) ) {
				$submenu['burst'][ $highest_index ][4] = '';
			}
			$submenu['burst'][ $highest_index ][4] .= ' ' . $class;
		}
	}
	// phpcs:enable

	/**
	 * Enqueue scripts for the plugin
	 */
	public function plugin_admin_scripts(): void {
		$js_data = $this->get_chunk_translations( 'includes/Admin/App/build' );
		if ( empty( $js_data['js_file'] ) ) {
			return;
		}

		$version = $js_data['version'];
		wp_enqueue_style(
			'burst-tailwind',
			plugins_url( '/build/tailwind.generated.css', __FILE__ ),
			[],
			$version
		);

		// @phpstan-ignore-next-line
		burst_wp_enqueue_media();

		// add 'wp-core-data' to the dependencies.
		$js_data['dependencies'][] = 'wp-core-data';

		// Load the main script in the head with high priority.
		wp_enqueue_script(
			'burst-settings',
			plugins_url( 'build/' . $js_data['js_file'], __FILE__ ),
			$js_data['dependencies'],
			$js_data['version'],
			[
				'strategy'  => 'async',
				'in_footer' => false,
			]
		);

		// Add high priority to the script.
		add_filter(
			'script_loader_tag',
			function ( $tag, $handle, $src ) {
				// Unused variable, but required by the function signature.
				unset( $src );
				if ( $handle === 'burst-settings' ) {
					// The onerror flag feeds the ad blocker detection in dashboard(): a
					// blocked/failed bundle request is the only reliable signal that
					// something is actually preventing the app from loading.
					return str_replace( ' src', ' onerror="window.burstScriptFailed=true" fetchpriority="high" src', $tag );
				}
				return $tag;
			},
			10,
			3
		);

		$path = defined( 'BURST_PRO' ) ? BURST_PATH . 'languages' : false;
		wp_set_script_translations( 'burst-settings', 'burst-statistics', $path );

		wp_localize_script(
			'burst-settings',
			'burst_settings',
			$this->localized_settings( $js_data )
		);

		wp_enqueue_editor();
	}

	/**
	 * Extend the localized settings for the dashboard.
	 *
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	public function extend_localized_settings_for_dashboard( array $data ): array {
		$data['menu']           = $this->menu->get();
		$data['fields']         = $this->fields->get();
		$community_data         = get_transient( 'burst_community_data' );
		$data['community_data'] = is_array( $community_data ) ? $community_data : null;
		$pinned_filters         = get_user_meta( get_current_user_id(), 'burst_pinned_filters', true );
		$data['pinned_filters'] = is_array( $pinned_filters ) ? $pinned_filters : (object) [];

		$goal_types = [];
		foreach ( $this->fields->get_goal_fields() as $field ) {
			if ( is_array( $field ) && ( $field['id'] ?? null ) === 'type' && isset( $field['options'] ) && is_array( $field['options'] ) ) {
				$goal_types = array_keys( $field['options'] );
				break;
			}
		}
		$data['goal_types'] = $goal_types;
		return $data;
	}

	/**
	 * AJAX fallback handler for write actions (manage capability).
	 */
	public function rest_api_fallback_do_action(): void {
		if ( ! $this->user_can_manage() ) {
			$this->send_ajax_fallback_forbidden_response();
		}

		$this->rest_api_fallback( 'do_action' );
	}

	/**
	 * AJAX fallback handler for read actions (view capability).
	 */
	public function rest_api_fallback_get_action(): void {
		if ( ! $this->user_can_view() ) {
			$this->send_ajax_fallback_forbidden_response();
		}

		$this->rest_api_fallback( 'get_action' );
	}

	/**
	 * Return a standardized forbidden response for AJAX fallback requests.
	 */
	private function send_ajax_fallback_forbidden_response(): void {
		$response = new \WP_REST_Response(
			[
				'success' => false,
				'message' => 'You do not have permission to perform this action.',
			]
		);

		if ( ob_get_length() ) {
			ob_clean();
		}
		header( 'Content-Type: application/json' );
		echo wp_json_encode( $response );
		exit;
	}

	/**
	 * Endpoints the AJAX fallback serves with one fixed handler, by the name
	 * resolve_fallback_handler() returns for them.
	 *
	 * @var array<string, string>
	 */
	private const FALLBACK_ENDPOINT_HANDLERS = [
		'fields/get'             => 'fields_get',
		'fields/set'             => 'fields_set',
		'goals/get'              => 'goals_get',
		'goals/add'              => 'goals_add',
		'goals/add_predefined'   => 'goals_add_predefined',
		'goals/upsert_for_block' => 'goals_upsert_for_block',
		'goals/delete'           => 'goals_delete',
		'goals/set'              => 'goals_set',
		'goals/hooks'            => 'goals_hooks',
		'posts'                  => 'posts',
		'reports'                => 'reports',
	];

	/**
	 * Fallback handlers that change data, and so belong to the do_action
	 * AJAX action, which requires the manage capability.
	 *
	 * @var string[]
	 */
	private const FALLBACK_WRITE_HANDLERS = [ 'fields_set', 'goals_add', 'goals_add_predefined', 'goals_delete', 'goals_set', 'do_action' ];

	/**
	 * The Burst endpoint an AJAX fallback request asks for, relative to
	 * burst/v1/ and without a query string, e.g. 'get_action/tasks'.
	 *
	 * The one place the fallback reads the requested path. Authorization, the
	 * choice of handler and the action or data type all work on this value,
	 * so they cannot disagree. It is everything after the first 'burst/v1/',
	 * the same rule Share_Routing::get_current_rest_endpoint_path() applies
	 * to the share-link tab check: whatever precedes it is dropped and never
	 * selects a handler.
	 *
	 * @param string $path The rest_action parameter or the 'path' of the JSON body.
	 * @return string The endpoint, or an empty string when the path names no Burst endpoint.
	 */
	private function resolve_fallback_endpoint( string $path ): string {
		// The client glues its parameters on with '?', or with '&' on plain
		// permalinks, and a POST sends that path as it is.
		$path = substr( $path, 0, strcspn( $path, '?&' ) );
		if ( ! preg_match( '#burst/v1/(.+)$#i', $path, $matches ) ) {
			return '';
		}

		return trim( $matches[1], '/' );
	}

	/**
	 * The handler the AJAX fallback runs for an endpoint.
	 *
	 * Matched on the whole endpoint, or on its first segment for the routes
	 * that take a name: never on a fragment somewhere in the path.
	 *
	 * @param string $endpoint Endpoint from resolve_fallback_endpoint().
	 * @return string Handler name, or an empty string when the fallback does not serve the endpoint.
	 */
	private function resolve_fallback_handler( string $endpoint ): string {
		if ( isset( self::FALLBACK_ENDPOINT_HANDLERS[ $endpoint ] ) ) {
			return self::FALLBACK_ENDPOINT_HANDLERS[ $endpoint ];
		}

		foreach ( [ 'data', 'do_action', 'get_action' ] as $handler ) {
			if ( str_starts_with( $endpoint, $handler . '/' ) ) {
				return $handler;
			}
		}

		if ( in_array( $endpoint, $this->registered_fallback_endpoints(), true ) ) {
			return 'registered';
		}

		return '';
	}

	/**
	 * Read-only endpoints that other code (Pro) serves on the AJAX fallback.
	 *
	 * Each one is matched exactly and dispatched through the
	 * burst_ajax_fallback_dispatch filter. They are never write handlers, so
	 * the do_action AJAX action cannot reach them.
	 *
	 * @return string[] Endpoints relative to burst/v1/, e.g. 'campaign-links'.
	 */
	private function registered_fallback_endpoints(): array {
		$endpoints = apply_filters( 'burst_ajax_fallback_endpoints', [] );
		if ( ! is_array( $endpoints ) ) {
			return [];
		}

		return array_values( array_filter( $endpoints, 'is_string' ) );
	}

	/**
	 * Determine whether a fallback endpoint belongs to the write/do_action scope.
	 *
	 * @param string $endpoint Endpoint from resolve_fallback_endpoint().
	 * @return bool True when its handler changes data.
	 */
	private function is_do_action_fallback_request( string $endpoint ): bool {
		return in_array( $this->resolve_fallback_handler( $endpoint ), self::FALLBACK_WRITE_HANDLERS, true );
	}

	/**
	 * Derive the dispatch data type from the final, authorized REST action.
	 *
	 * Single source of truth for the AJAX fallback: the type that selects which
	 * query runs MUST come from the same $action string the permission checks
	 * authorized. Deriving it from a separately-parsed rest_action while
	 * authorizing the POST body 'path' is what allowed the auth/dispatch desync,
	 * where a share viewer named a granted endpoint in 'path' while rest_action
	 * pointed at a non-granted one.
	 * REST dispatch also uses this resolver to keep its type tied to the
	 * matched route rather than overridable request parameters.
	 *
	 * @param string $action The final, authoritative REST action path.
	 * @return array{type: string, is_ecommerce: bool} Empty type when $action is not a /data/ endpoint.
	 */
	private function resolve_fallback_data_type( string $action ): array {
		// Matched on the start of the endpoint, lowercased as WordPress matches
		// routes, so a fragment further on never selects a type.
		$endpoint = strtolower( $this->resolve_fallback_endpoint( $action ) );
		$prefixes = [
			'data/ecommerce/datatable/' => [ 'datatable-', true ],
			'data/datatable/'           => [ 'datatable-', false ],
			'data/ecommerce/'           => [ '', true ],
			'data/'                     => [ '', false ],
		];

		foreach ( $prefixes as $prefix => [ $type_prefix, $is_ecommerce ] ) {
			if ( str_starts_with( $endpoint, $prefix ) ) {
				return [
					'type'         => $type_prefix . substr( $endpoint, strlen( $prefix ) ),
					'is_ecommerce' => $is_ecommerce,
				];
			}
		}

		return [
			'type'         => '',
			'is_ecommerce' => false,
		];
	}

	/**
	 * If the rest api is blocked, the code will try an admin ajax call as fall back.
	 */
	public function rest_api_fallback( string $context = '' ): void {
		$response = [];
		$error    = false;
		$action   = false;
		$data     = [];

		if ( ! $this->user_can_view() ) {
			$error = true;
		}

		// --- Parse GET ---
		// Only the action path is read here. The dispatch 'type' is derived later
		// from the final, authorized $action (see resolve_fallback_data_type) — never
		// from rest_action independently, because a POST body 'path' can override
		// $action after this point. Deriving the type from a different field than the
		// one that is authorized is what allowed the auth/dispatch desync.
		// phpcs:ignore
		if ( isset( $_GET['rest_action'] ) ) {
			// phpcs:ignore
			$action = sanitize_text_field( $_GET['rest_action'] );
		}

		// --- Collect GET params ---
		// phpcs:ignore
		$get_params = $_GET;
		unset( $get_params['rest_action'] );

		// --- Parse POST body, if present ---
		$request_data = json_decode( file_get_contents( 'php://input' ), true );
		if ( is_array( $request_data ) ) {
			$req_path = isset( $request_data['path'] ) ? sanitize_text_field( $request_data['path'] ) : false;
			if ( $req_path ) {
				// Override if provided by POST. The dispatch 'type' is derived from
				// this final $action further down, so it can never point at a
				// different (non-granted) endpoint than the one authorized below.
				$action = $req_path;
			}
			$data = isset( $request_data['data'] ) && is_array( $request_data['data'] ) ? $request_data['data'] : [];
		}

		// From here on only the resolved endpoint is used: the checks below, the
		// handler and the action or data type are all derived from it. $action
		// becomes its canonical form, without anything a caller put in front of
		// 'burst/v1/' or behind a '?'.
		$endpoint = $this->resolve_fallback_endpoint( (string) $action );
		$handler  = $this->resolve_fallback_handler( $endpoint );
		$action   = '' === $endpoint ? '' : 'burst/v1/' . $endpoint;
		if ( '' === $handler ) {
			$error = true;
		}

		// Enforce read/write split for fallback handlers.
		if ( $context !== '' ) {
			$is_do_action = $this->is_do_action_fallback_request( $endpoint );

			if ( ( $context === 'do_action' && ! $is_do_action ) || ( $context === 'get_action' && $is_do_action ) ) {
				$this->send_ajax_fallback_forbidden_response();
			}
		}

		// Authorize against the final action, after a JSON body path has overridden
		// rest_action. This keeps shared-link tab checks aligned with dispatch.
		$authorization_request = new \WP_REST_Request( 'GET', '/' . $action );
		if ( ! $this->user_can_view( $authorization_request ) ) {
			$error = true;
		}
		$dispatch = $this->resolve_fallback_data_type( $action );
		if ( $dispatch['is_ecommerce'] && ! $this->user_can_view_sales( $authorization_request ) ) {
			$error = true;
		}

		$nonce = $get_params['nonce'] ?? ( $request_data['data']['nonce'] ?? null );
		if ( ! $this->verify_nonce( $nonce, 'burst_nonce' ) ) {
			$response = new \WP_REST_Response(
				[
					'success' => false,
					'message' => $this->nonce_expired_feedback,
				]
			);
			ob_get_clean();
			header( 'Content-Type: application/json' );
			echo wp_json_encode( $response );
			exit;
		}

		// Fallback notice.
		$fallback_already_active = (int) Admin_Options::get( Admin_Option_Category::CORE, 'ajax_fallback_active_timestamp', 0 );
		if ( $fallback_already_active === 0 ) {
			Admin_Options::update( Admin_Option_Category::CORE, 'ajax_fallback_active_timestamp', time() );
		}
		if ( $fallback_already_active > 0 && ( time() - $fallback_already_active ) > 48 * HOUR_IN_SECONDS ) {
			Admin_Options::update( Admin_Option_Category::CORE, 'ajax_fallback_active', true );
		}

		// Normalize/merge params from GET and POST data.
		$merged = $get_params;
		foreach ( [ 'goal_id', 'type', 'date_start', 'date_end', 'args', 'search', 'filters', 'metrics', 'group_by', 'isOnboarding', 'id', 'is_ecommerce' ] as $k ) {
			if ( array_key_exists( $k, $data ) ) {
				$merged[ $k ] = $data[ $k ];
			}
		}

		// Convert metrics string -> array.
		if ( isset( $merged['metrics'] ) && is_string( $merged['metrics'] ) ) {
			$merged['metrics'] = explode( ',', $merged['metrics'] );
		}

		// Handle filters slashes (string JSON coming from GET); keep arrays as-is.
		if ( isset( $merged['filters'] ) && is_string( $merged['filters'] ) ) {
			$merged['filters'] = stripslashes( $merged['filters'] );
		}

		// Build WP_REST_Request with merged params.
		$request = new \WP_REST_Request( 'GET', $authorization_request->get_route() );
		foreach ( [ 'goal_id', 'type', 'nonce', 'date_start', 'date_end', 'args', 'search', 'filters', 'metrics', 'group_by', 'id', 'is_ecommerce' ] as $arg ) {
			if ( isset( $merged[ $arg ] ) ) {
				$request->set_param( $arg, $merged[ $arg ] );
			}
		}

		// Set the dispatch 'type' from the SAME authoritative $action that the
		// permission checks above validated — the single source of truth for the
		// fallback. Deriving it from a separately-parsed rest_action is what let a
		// share viewer authorize a granted endpoint (in the POST body 'path') while a
		// non-granted endpoint (in rest_action) actually dispatched.
		if ( '' !== $dispatch['type'] ) {
			$request->set_param( 'type', $dispatch['type'] );
			if ( $dispatch['is_ecommerce'] ) {
				$request->set_param( 'is_ecommerce', true );
			}
		}

		// Authoritative authorization (post-override). The POST body 'path' can
		// override $action *after* the initial user_can_view() check above, so the
		// permission decision must be re-evaluated against the endpoint we are
		// actually about to dispatch. Setting the route lets
		// user_can_view()/user_can_view_sales() resolve the shared-link tab from the
		// same $action that selects the data, closing the auth/execution desync: a
		// one-tab share viewer could otherwise name an allowed endpoint in
		// rest_action and a non-granted endpoint in the POST path.
		if ( '' !== $action ) {
			$request->set_route( $action );

			if ( ! $this->user_can_view( $request ) ) {
				$error = true;
			} elseif ( $dispatch['is_ecommerce'] && ! $this->user_can_view_sales( $request ) ) {
				$error = true;
			}
		}

		// Mirror rest_pre_dispatch for the fallback: filters that short-circuit
		// Burst REST mutations (the tour's mock mode, Tour::intercept_tour_mutations())
		// never see admin-ajax requests, so without this a blocked REST API
		// turns mocked writes into real ones. Same signature as rest_pre_dispatch;
		// the method reflects the write/read split the handlers enforce above.
		$pre_dispatch = null;
		if ( ! $error ) {
			$pre_dispatch_request = new \WP_REST_Request(
				$this->is_do_action_fallback_request( $endpoint ) ? 'POST' : 'GET',
				$authorization_request->get_route()
			);
			$pre_dispatch         = apply_filters( 'burst_ajax_fallback_pre_dispatch', null, rest_get_server(), $pre_dispatch_request );
		}

		if ( $pre_dispatch instanceof \WP_REST_Response ) {
			$response = $pre_dispatch;
		} elseif ( ! $error ) {
			// The name of a do_action or get_action route: what follows the first segment.
			$name = strtolower( substr( $endpoint, strlen( $handler ) + 1 ) );
			switch ( $handler ) {
				case 'fields_get':
					$response = $this->rest_api_fields_get( $request );
					break;
				case 'fields_set':
					$response = $this->rest_api_fields_set( $request, $data );
					break;
				case 'goals_get':
					$response = $this->rest_api_goals_get( $request );
					break;
				case 'goals_add':
					$response = $this->rest_api_goals_add( $request, $data );
					break;
				case 'goals_add_predefined':
					$response = $this->rest_api_goals_add_predefined( $request, $data );
					break;
				case 'goals_upsert_for_block':
					$response = $this->rest_api_goals_upsert_for_block( $request, $data );
					break;
				case 'goals_delete':
					$response = $this->rest_api_goals_delete( $request, $data );
					break;
				case 'goals_set':
					$response = $this->rest_api_goals_set( $request, $data );
					break;
				case 'goals_hooks':
					$response = $this->rest_api_goals_hooks( $request );
					break;
				case 'posts':
					$response = $this->get_posts( $request, $data );
					break;
				case 'data':
					$response = $this->get_data( $request );
					break;
				case 'reports':
					$response = ( new Reports() )->get_reports( $request );
					break;
				case 'do_action':
					$req = new \WP_REST_Request();
					$req->set_param( 'action', $name );
					$response = $this->do_action( $req, $data );
					break;
				case 'get_action':
					$req = new \WP_REST_Request();
					$req->set_param( 'action', $name );
					$response = $this->get_action( $req, $merged );
					break;
				case 'registered':
					// A read endpoint Pro registered through burst_ajax_fallback_endpoints;
					// its handler checks its own permission as well.
					$custom = apply_filters( 'burst_ajax_fallback_dispatch', null, $action, $merged, $data, $request );
					if ( null !== $custom ) {
						$response = $custom;
					}
					break;
			}
		}

		ob_get_clean();
		header( 'Content-Type: application/json' );
		echo wp_json_encode( $response );
		exit;
	}

	/**
	 * Render the settings page
	 */
	public function dashboard(): void {
		if ( ! $this->user_can_view() ) {
			return;
		}
		?>
		<style id="burst-skeleton-styles">
			/* Hide notices in the Burst menu from the first paint, with the same
				selectors as .burst-statistics-wrapper in wrapper.css, which takes
				over once the app has loaded. */
			.toplevel_page_burst #wpbody-content :is(.error, .notice, .update-nag, .notice-info):not(.burst-review) {
				display: none !important;
			}

			.toplevel_page_burst #wpbody-content .burst-review {
				margin: var(--rsp-grid-gap);
			}

			/* Reset container-type and layout interference on WordPress admin parent wrappers */
			body.toplevel_page_burst #wpwrap,
			body.toplevel_page_burst #wpcontent,
			body.toplevel_page_burst #wpbody,
			body.toplevel_page_burst #wpbody-content,
			body.toplevel_page_burst .wrap {
				container-type: normal !important;
				container-name: none !important;
			}

			/* Skeleton color tokens. Dark values are single-sourced on :root so both
				the .dark class path and the media-query path reuse the same literals. */
			:root {
				--burst-skeleton-dark-page: oklch(0.184 0.015 144.76);
				--burst-skeleton-dark-panel: oklch(0.234 0.0095 144.76);
				--burst-skeleton-dark-pulse: oklch(0.34 0.0147 144.76);
				--burst-skeleton-dark-border: oklch(0.3 0.012 144.76);
			}

			/* The rules below mirror the app's base styles (base/typography.css)
				and Tailwind utilities, so the skeleton has the same geometry before
				and after the app's CSS loads. The markup matches RootPendingSkeleton
				and PendingSkeleton; keep all three in sync. Scoped to .burst-skeleton,
				so they never match the app's DOM before this style is removed. */
			#burst-statistics {
				--burst-skeleton-panel: rgb(255 255 255);
				--burst-skeleton-pulse: rgb(229 231 235);
				--burst-skeleton-border: rgb(229 231 235);
				container-type: inline-size;
				box-sizing: border-box;
				margin: 0 0 0 -1.25rem;
				line-height: 1.5rem;
			}

			#burst-statistics *,
			#burst-statistics *::before,
			#burst-statistics *::after {
				box-sizing: inherit;
			}

			@media (width < 768px) {
				#burst-statistics {
					margin-left: -9px;
				}
			}

			#burst-statistics .burst-skeleton .bg-white {
				background-color: var(--burst-skeleton-panel);
			}

			#burst-statistics .burst-skeleton .bg-gray-200 {
				background-color: var(--burst-skeleton-pulse);
			}

			/* Layout */
			#burst-statistics .burst-skeleton .mx-auto {
				margin-left: auto;
				margin-right: auto;
			}

			#burst-statistics .burst-skeleton .flex {
				display: flex;
			}

			#burst-statistics .burst-skeleton .grid {
				display: grid;
			}

			#burst-statistics .burst-skeleton .grid-cols-12 {
				grid-template-columns: repeat(12, minmax(0, 1fr));
			}

			#burst-statistics .burst-skeleton .col-span-12 {
				grid-column: span 12 / span 12;
			}

			#burst-statistics .burst-skeleton .row-span-2 {
				grid-row: span 2 / span 2;
			}

			#burst-statistics .burst-skeleton .items-center {
				align-items: center;
			}

			#burst-statistics .burst-skeleton .relative {
				position: relative;
			}

			#burst-statistics .burst-skeleton .overflow-hidden {
				overflow: hidden;
			}

			/* Spacing */
			#burst-statistics .burst-skeleton .gap-3 {
				gap: 0.75rem;
			}

			#burst-statistics .burst-skeleton .gap-5 {
				gap: 1.25rem;
			}

			#burst-statistics .burst-skeleton .p-3 {
				padding: 0.75rem;
			}

			#burst-statistics .burst-skeleton .p-5 {
				padding: 1.25rem;
			}

			#burst-statistics .burst-skeleton .px-3 {
				padding-left: 0.75rem;
				padding-right: 0.75rem;
			}

			#burst-statistics .burst-skeleton .px-5 {
				padding-left: 1.25rem;
				padding-right: 1.25rem;
			}

			#burst-statistics .burst-skeleton .py-2 {
				padding-top: 0.5rem;
				padding-bottom: 0.5rem;
			}

			#burst-statistics .burst-skeleton .py-5 {
				padding-top: 1.25rem;
				padding-bottom: 1.25rem;
			}

			#burst-statistics .burst-skeleton .mb-5 {
				margin-bottom: 1.25rem;
			}

			/* Sizing */
			#burst-statistics .burst-skeleton .h-6 {
				height: 1.5rem;
			}

			#burst-statistics .burst-skeleton .h-\[372px\] {
				height: 372px;
			}

			#burst-statistics .burst-skeleton .h-\[418px\] {
				height: 418px;
			}

			@media (width >= 48rem) {
				#burst-statistics .burst-skeleton .md\:h-\[380px\] {
					height: 380px;
				}

				#burst-statistics .burst-skeleton .md\:h-\[426px\] {
					height: 426px;
				}
			}

			#burst-statistics .burst-skeleton .min-h-16 {
				min-height: 4rem;
			}

			#burst-statistics .burst-skeleton .min-h-full {
				min-height: 100%;
			}

			#burst-statistics .burst-skeleton .w-32 {
				width: 8rem;
			}

			#burst-statistics .burst-skeleton .w-1\/2 {
				width: 50%;
			}

			#burst-statistics .burst-skeleton .w-4\/5 {
				width: 80%;
			}

			#burst-statistics .burst-skeleton .w-5\/6 {
				width: 83.333333%;
			}

			#burst-statistics .burst-skeleton .w-full {
				width: 100%;
			}

			#burst-statistics .burst-skeleton .max-w-\(--breakpoint-2xl\) {
				max-width: 1600px;
			}

			/* Typography: sets the height of the menu link placeholder. */
			#burst-statistics .burst-skeleton .text-md {
				font-size: 0.875rem;
				line-height: 1.375rem;
			}

			/* Effects */
			#burst-statistics .burst-skeleton .shadow-xs {
				box-shadow: 0 1px 2px 0 rgb(0 0 0 / 0.05);
			}

			#burst-statistics .burst-skeleton .shadow-sm {
				box-shadow: 0 1px 3px 0 rgb(0 0 0 / 0.1), 0 1px 2px -1px rgb(0 0 0 / 0.1);
			}

			#burst-statistics .burst-skeleton .rounded-md {
				border-radius: 0.375rem;
			}

			#burst-statistics .burst-skeleton .rounded-xl {
				border-radius: 0.75rem;
			}

			#burst-statistics .burst-skeleton .animate-pulse {
				animation: pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;
			}

			@keyframes pulse {
				50% {
					opacity: .5;
				}
			}

			/* Borders */
			#burst-statistics .burst-skeleton .border {
				border: 1px solid var(--burst-skeleton-border);
			}

			#burst-statistics .burst-skeleton .border-y-4 {
				border-top: 4px solid transparent;
				border-bottom: 4px solid transparent;
			}

			/* Container queries, at the breakpoints set in tailwind.css. */
			@container (width < 1024px) {
				#burst-statistics .burst-skeleton .\@max-lg\:hidden {
					display: none;
				}

				#burst-statistics .burst-skeleton .\@max-lg\:px-4 {
					padding-left: 1rem;
					padding-right: 1rem;
				}
			}

			@container (width >= 1024px) {
				#burst-statistics .burst-skeleton .\@lg\:col-span-6 {
					grid-column: span 6 / span 6;
				}

				#burst-statistics .burst-skeleton .\@lg\:h-\[426px\] {
					height: 426px;
				}

				#burst-statistics .burst-skeleton .\@lg\:gap-5 {
					gap: 1.25rem;
				}

				#burst-statistics .burst-skeleton .\@lg\:px-10 {
					padding-left: 2.5rem;
					padding-right: 2.5rem;
				}

				#burst-statistics .burst-skeleton .\@lg\:py-5 {
					padding-top: 1.25rem;
					padding-bottom: 1.25rem;
				}
			}

			@container (width >= 1280px) {
				#burst-statistics .burst-skeleton .\@xl\:col-span-6 {
					grid-column: span 6 / span 6;
				}

				#burst-statistics .burst-skeleton .\@xl\:col-span-3 {
					grid-column: span 3 / span 3;
				}
			}

			/* Dark mode overrides — mirror token values from dark-scope-tokens.css so the
				skeleton renders correctly before Tailwind loads. Utility rules keep using
				--burst-skeleton-panel/pulse; we just swap those to the dark literals here.
				background-color on #burst-statistics itself covers the container bg. */
			#burst-statistics.dark {
				--burst-skeleton-panel: var(--burst-skeleton-dark-panel);
				--burst-skeleton-pulse: var(--burst-skeleton-dark-pulse);
				--burst-skeleton-border: var(--burst-skeleton-dark-border);
				background-color: var(--burst-skeleton-dark-page);
			}

			/* System dark preference — applies from first paint, independent of JS,
				and also covers the WP admin body bg around the skeleton to prevent flash.
				The :not(.light) / :not(.burst-light) guards let an explicit user
				choice (set synchronously by the inline script below) override the
				system preference — otherwise a user who forces light on a dark OS
				would briefly see the dark skeleton. */
			@media (prefers-color-scheme: dark) {
				body.toplevel_page_burst:not(.burst-light) {
					background-color: var(--burst-skeleton-dark-page);
				}

				#burst-statistics:not(.light) {
					--burst-skeleton-panel: var(--burst-skeleton-dark-panel);
					--burst-skeleton-pulse: var(--burst-skeleton-dark-pulse);
					--burst-skeleton-border: var(--burst-skeleton-dark-border);
					background-color: var(--burst-skeleton-dark-page);
				}
			}
		</style>
		<div id="burst-statistics" class="burst">
			<script>
				// Apply theme class from stored preference or system preference to prevent flash.
				// Stored value is JSON-stringified by the React app (setLocalStorage) and may be
				// '"light"', '"dark"', or '"system"'. Treat 'system' and missing value as "follow OS".
				// When the user has explicitly forced light, we add a .light / .burst-light class
				// so the prefers-color-scheme: dark media query above is suppressed.
				(function() {
					var raw = localStorage.getItem( 'burst_theme_preference' );
					var pref = null;
					if ( raw ) {
						try { pref = JSON.parse( raw ); } catch ( e ) { pref = raw; }
					}
					var prefersDark = window.matchMedia && window.matchMedia( '(prefers-color-scheme: dark)' ).matches;
					var isDark = pref === 'dark' || ( ( !pref || pref === 'system' ) && prefersDark );
					var el = document.getElementById( 'burst-statistics' );
					if ( isDark ) {
						el.classList.add( 'dark' );
					} else if ( pref === 'light' ) {
						el.classList.add( 'light' );
						if ( document.body ) {
							document.body.classList.add( 'burst-light' );
						}
					}
				})();
			</script>
			<div class="burst-skeleton">
				<div class="bg-white shadow-sm">
					<div class="mx-auto flex max-w-(--breakpoint-2xl) items-center gap-5 px-3 @lg:px-10 @max-lg:px-4 min-h-16">
						<div class="h-6 w-32 bg-gray-200 rounded-md animate-pulse"></div>
						<div class="@max-lg:hidden py-5 border-y-4 text-md" aria-hidden="true">&nbsp;</div>
					</div>
				</div>
				<div class="mx-auto flex max-w-(--breakpoint-2xl)">
					<div class="p-3 grid min-h-full w-full grid-cols-12 gap-3 @lg:py-5 @lg:px-10 @lg:gap-5 relative">
					<?php
					$skeleton_blocks = [
						'h-[418px] md:h-[426px] @xl:col-span-6',
						'h-[372px] md:h-[380px] @lg:h-[426px] @lg:col-span-6 @xl:col-span-3',
						'h-[418px] md:h-[426px] @lg:col-span-6 @xl:col-span-3',
					];
					foreach ( $skeleton_blocks as $skeleton_block ) :
						?>
						<div class="<?php echo esc_attr( $skeleton_block ); ?> row-span-2 col-span-12 overflow-hidden rounded-xl border bg-white p-5 shadow-xs">
							<div class="h-6 w-1/2 px-5 py-2 bg-gray-200 rounded-md mb-5 animate-pulse"></div>
							<div class="h-6 w-4/5 px-5 py-2 bg-gray-200 rounded-md mb-5 animate-pulse"></div>
							<div class="h-6 w-full px-5 py-2 bg-gray-200 rounded-md mb-5 animate-pulse"></div>
							<div class="h-6 w-5/6 px-5 py-2 bg-gray-200 rounded-md mb-5 animate-pulse"></div>
							<div class="h-6 w-4/5 px-5 py-2 bg-gray-200 rounded-md mb-5 animate-pulse"></div>
							<div class="h-6 w-5/6 px-5 py-2 bg-gray-200 rounded-md mb-5 animate-pulse"></div>
							<div class="h-6 w-full px-5 py-2 bg-gray-200 rounded-md mb-5 animate-pulse"></div>
							<div class="h-6 w-5/6 px-5 py-2 bg-gray-200 rounded-md mb-5 animate-pulse"></div>
						</div>
					<?php endforeach; ?>
					</div>
				</div>
			</div>
		</div>
		<div id="burst-adblocker-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.6);z-index:var(--z-max,150000);align-items:center;justify-content:center;pointer-events:auto;">
			<div style="background:#fff;border-radius:12px;padding:32px;max-width:520px;width:90%;box-shadow:0 20px 60px rgba(0,0,0,0.15);font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;pointer-events:auto;">
				<div style="display:flex;align-items:center;gap:12px;margin-bottom:16px;">
					<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#f59e0b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
					<h2 style="margin:0;font-size:18px;font-weight:600;color:#111827;"><?php esc_html_e( 'Burst Statistics could not load', 'burst-statistics' ); ?></h2>
				</div>
				<p id="burst-adblocker-modal-reason" data-timeout-text="<?php esc_attr_e( 'Burst Statistics is taking unusually long to load. This can be caused by a slow connection or server, or by something blocking the request.', 'burst-statistics' ); ?>" style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#4b5563;">
					<?php esc_html_e( 'It looks like an ad blocker or browser extension is preventing Burst Statistics from loading. Burst Statistics does not display ads, but some ad blockers may block analytics tools.', 'burst-statistics' ); ?>
				</p>
				<p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#4b5563;">
					<?php esc_html_e( 'Please disable your ad blocker for this site and reload the page.', 'burst-statistics' ); ?>
				</p>
				<div style="display:flex;gap:12px;">
					<button type="button" onclick="location.reload();" style="padding:8px 20px;background:#4f46e5;color:#fff;border:none;border-radius:6px;font-size:14px;font-weight:500;cursor:pointer;">
						<?php esc_html_e( 'Reload page', 'burst-statistics' ); ?>
					</button>
					<button type="button" onclick="document.getElementById('burst-adblocker-modal').style.display='none';" style="padding:8px 20px;background:#f3f4f6;color:#374151;border:1px solid #d1d5db;border-radius:6px;font-size:14px;font-weight:500;cursor:pointer;">
						<?php esc_html_e( 'Dismiss', 'burst-statistics' ); ?>
					</button>
				</div>
			</div>
		</div>
		<?php
		// Ad blocker detection, minified because it is inlined on every load of
		// this page. Polls every 1s, gives up after 5 min. Readable logic:
		// - window.burstLoaded set by the app (initApp) => hide any warning, stop.
		// - "failed" means a real blocker signature: the bundle request failed
		// (script onerror set window.burstScriptFailed), or the burst-settings
		// script tag was removed / neutralized (type rewritten to a
		// non-javascript, non-module value) before it could run.
		// - Show the ad blocker text on "failed"; after 30s without any failure
		// signal show the neutral data-timeout-text instead (slow host is not
		// proof of blocking).
		// - The modal is moved into #onboarding-modal-root when present: Radix UI
		// Dialog intercepts pointer events outside its portal container, inside
		// it our buttons stay clickable.
		?>
		<script>
			(function(){var t=Date.now(),c=setInterval(function(){var m=document.getElementById('burst-adblocker-modal'),e=Date.now()-t;if(window.burstLoaded){m&&(m.style.display='none');clearInterval(c);return}if(!m)return;var s=document.getElementById('burst-settings-js'),f=window.burstScriptFailed||!s||!!s.type&&'module'!==s.type&&s.type.toLowerCase().indexOf('javascript')<0;if((f||e>3e4)&&'flex'!==m.style.display){var p=document.getElementById('onboarding-modal-root')||document.body;p!==m.parentNode&&p.appendChild(m);if(!f){var r=document.getElementById('burst-adblocker-modal-reason');r&&r.dataset.timeoutText&&(r.textContent=r.dataset.timeoutText)}m.style.display='flex'}e>3e5&&clearInterval(c)},1e3)})();
		</script>
		<?php
	}

	/**
	 * Register REST API routes for the plugin.
	 */
	public function settings_rest_route(): void {
		// for our ajax fallback test, we don't want to register the REST API routes.
		if ( defined( 'BURST_FALLBACK_TEST' ) ) {
			return;
		}

		if ( $this->upgrade_lock_active() ) {
			self::error_log( 'Database installation in progress, delaying REST API response with 2 seconds.' );
			// sleep for 0.5 seconds to allow the database installation to finish.
			usleep( 500000 );
		}

		register_rest_route(
			'burst/v1',
			'fields/get',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'rest_api_fields_get' ],
				'permission_callback' => function () {
					return $this->user_can_manage();
				},
			]
		);

		register_rest_route(
			'burst/v1',
			'fields/set',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'rest_api_fields_set' ],
				'permission_callback' => function () {
					return $this->user_can_manage();
				},
			]
		);

		register_rest_route(
			'burst/v1',
			'goals/get',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'rest_api_goals_get' ],
				'permission_callback' => function ( \WP_REST_Request $request ) {
					return $this->user_can_view( $request );
				},
			]
		);

		register_rest_route(
			'burst/v1',
			'goals/delete',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'rest_api_goals_delete' ],
				'permission_callback' => function () {
					return $this->user_can_manage();
				},
			]
		);

		register_rest_route(
			'burst/v1',
			'goals/add_predefined',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'rest_api_goals_add_predefined' ],
				'permission_callback' => function () {
					return $this->user_can_manage();
				},
			]
		);
		// add_predefined.
		register_rest_route(
			'burst/v1',
			'goals/add',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'rest_api_goals_add' ],
				'permission_callback' => function () {
					return $this->user_can_manage();
				},
			]
		);

		register_rest_route(
			'burst/v1',
			'goals/upsert_for_block',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'rest_api_goals_upsert_for_block' ],
				'permission_callback' => function () {
					return $this->user_can_manage();
				},
			]
		);

		register_rest_route(
			'burst/v1',
			'goals/set',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'rest_api_goals_set' ],
				'permission_callback' => function () {
					return $this->user_can_manage();
				},
			]
		);

		register_rest_route(
			'burst/v1',
			'goals/hooks',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'rest_api_goals_hooks' ],
				'permission_callback' => function () {
					return $this->user_can_manage();
				},
				'args'                => [
					'search' => [
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'default'           => '',
					],
				],
			]
		);

		register_rest_route(
			'burst/v1',
			'data/ecommerce/datatable/(?P<type>[a-z\_\-]+)',
			[
				'methods'             => 'GET',
				'callback'            => function ( \WP_REST_Request $request ) {
					$request->set_param( 'is_ecommerce', true );
					// Prepend prefix to identify as datatable request.
					$request->set_param( 'type', 'datatable-' . $request->get_url_params()['type'] );

					return $this->get_data( $request );
				},
				'permission_callback' => function ( \WP_REST_Request $request ) {
					return $this->user_can_view_sales( $request );
				},
			]
		);

		register_rest_route(
			'burst/v1',
			'data/ecommerce/(?P<type>[a-z\_\-]+)',
			[
				'methods'             => 'GET',
				'callback'            => function ( \WP_REST_Request $request ) {
					$request->set_param( 'is_ecommerce', true );
					return $this->get_data( $request );
				},
				'permission_callback' => function ( \WP_REST_Request $request ) {
					return $this->user_can_view_sales( $request );
				},
			]
		);

		register_rest_route(
			'burst/v1',
			'data/datatable/(?P<type>[a-z\_\-]+)',
			[
				'methods'             => 'GET',
				'callback'            => function ( \WP_REST_Request $request ) {
					// Prepend prefix to identify as datatable request.
					$request->set_param( 'type', 'datatable-' . $request->get_url_params()['type'] );
					return $this->get_data( $request );
				},
				'permission_callback' => function ( \WP_REST_Request $request ) {
					return $this->user_can_view( $request );
				},
			]
		);

		register_rest_route(
			'burst/v1',
			'data/(?P<type>[a-z\_\-]+)',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_data' ],
				'permission_callback' => function ( \WP_REST_Request $request ) {
					return $this->user_can_view( $request );
				},
			]
		);

		register_rest_route(
			'burst/v1',
			'do_action/(?P<action>[a-z\_\-]+)',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'do_action' ],
				'permission_callback' => function () {
					return $this->user_can_manage();
				},
			]
		);

		register_rest_route(
			'burst/v1',
			'get_action/(?P<action>[a-z\_\-]+)',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_action' ],
				'permission_callback' => function ( \WP_REST_Request $request ) {
					return $this->user_can_view( $request );
				},
			]
		);

		register_rest_route(
			'burst/v1',
			'get_action/ecommerce/(?P<action>[a-z\_\-]+)',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_action' ],
				'permission_callback' => function ( \WP_REST_Request $request ) {
					return $this->user_can_view_sales( $request );
				},
			]
		);

		register_rest_route(
			'burst/v1',
			'/posts/',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_posts' ],
				'args'                => [
					'search_input' => [
						'required'          => false,
						'sanitize_callback' => 'sanitize_title',
					],
				],
				'permission_callback' => function () {
					return $this->user_can_manage();
				},
			]
		);
	}

	/**
	 * The action a do_action or get_action request runs.
	 *
	 * Taken from the route that WordPress matched, because that is the value
	 * the permission callback and the share-link tab check authorize. In
	 * WP_REST_Request, query and body parameters take precedence over route
	 * parameters, so get_param( 'action' ) on get_action/license_notices?action=get_archives
	 * returns get_archives: an action the request was never authorized for.
	 * Requests that Burst builds itself (the AJAX fallback, internal calls)
	 * match no route and carry the action as a plain parameter.
	 *
	 * @param \WP_REST_Request $request The REST request.
	 * @return string The raw, unsanitized action.
	 */
	public function get_requested_action( \WP_REST_Request $request ): string {
		$url_params = $request->get_url_params();
		if ( isset( $url_params['action'] ) ) {
			return (string) $url_params['action'];
		}

		return (string) $request->get_param( 'action' );
	}

	/**
	 * Perform a specific action based on the provided request.
	 *
	 * @param \WP_REST_Request $request //The REST API request object.
	 * @param array            $ajax_data //Optional AJAX data to process.
	 * @return \WP_REST_Response //The response object or error.
	 */
	public function do_action( \WP_REST_Request $request, array $ajax_data = [] ): \WP_REST_Response {
		// ← was user_can_view
		if ( ! $this->user_can_manage() ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => 'You do not have permission to perform this action.',
				]
			);
		}

		$action = sanitize_title( $this->get_requested_action( $request ) );
		$data   = empty( $ajax_data ) ? $request->get_params() : $ajax_data;
		$nonce  = $data['nonce'];
		if ( ! $this->verify_nonce( $nonce, 'burst_nonce' ) ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => $this->nonce_expired_feedback,
				]
			);
		}

		// No handler runs for an action that is not registered with a capability.
		if ( ! $this->user_can_run_action( 'do_action', $action, $request ) ) {
			return $this->create_rest_response( [] );
		}

		$data = $data['action_data'];
		if ( empty( $ajax_data ) ) {
			$this->remove_fallback_notice();
		}

		// Capture any stray output (PHP notices/warnings) emitted while handling
		// the action so it can never corrupt the JSON response body.
		ob_start();

		switch ( $action ) {
			case 'plugin_actions':
				$data = $this->plugin_actions( $request, $data );
				break;
			case 'fix_task':
				$task_id   = $data['task_id'];
				$task      = burst_loader()->admin->tasks->get_task_by_id( $task_id );
				$option_id = sanitize_text_field( $task['fix'] );
				$task_id   = sanitize_text_field( $task['id'] );
				// A retry reports its own outcome: the handler removes the task when
				// the retry succeeds, and a failed retry keeps the task visible.
				if ( str_starts_with( $option_id, 'burst_retry_' ) ) {
					do_action( 'burst_retry_task', $task_id );
					break;
				}
				// should start with burst_ .
				if ( str_starts_with( $option_id, 'burst_option_' ) ) {
					$burst_option_id = str_replace( 'burst_option_', '', $option_id );
					$this->update_option( $burst_option_id, true );
				} elseif ( str_starts_with( $option_id, 'burst_' ) ) {
					update_option( $option_id, true );
					wp_schedule_single_event( time(), 'burst_scheduled_task_fix_' . $task_id );
				}

				burst_loader()->admin->tasks->dismiss_task( $task_id );
				break;
			case 'dismiss_task':
				if ( isset( $data['id'] ) ) {
					$id = sanitize_title( $data['id'] );
					burst_loader()->admin->tasks->dismiss_task( $id );
				}
				break;
			case 'save_pinned_filters':
				if ( isset( $data['filters'] ) && is_array( $data['filters'] ) ) {
					$valid_filter_keys = array_merge( array_keys( Filter_Registry::all() ), [ 'source_category' ] );
					$clean_filters     = [];
					foreach ( $data['filters'] as $key => $val ) {
						$sanitized_key = sanitize_key( $key );
						if ( in_array( $sanitized_key, $valid_filter_keys, true ) && is_scalar( $val ) && '' !== (string) $val ) {
							$clean_filters[ $sanitized_key ] = sanitize_text_field( (string) $val );
						}
					}
					if ( ! empty( $clean_filters ) ) {
						update_user_meta( get_current_user_id(), 'burst_pinned_filters', $clean_filters );
					} else {
						delete_user_meta( get_current_user_id(), 'burst_pinned_filters' );
					}
				} else {
					delete_user_meta( get_current_user_id(), 'burst_pinned_filters' );
				}
				$pinned_filters = get_user_meta( get_current_user_id(), 'burst_pinned_filters', true );
				$data           = [
					'success'        => true,
					'pinned_filters' => is_array( $pinned_filters ) ? $pinned_filters : (object) [],
				];
				break;
			default:
				$data = is_array( $data ) ? $data : [];
				$data = apply_filters( 'burst_do_action', [], $action, $data );
		}

		// Discard any captured stray output; only the JSON response is returned.
		if ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		return $this->create_rest_response( $data );
	}

	/**
	 * Perform a read-only action based on the provided GET request.
	 * Only actions requiring burst_viewer capability should be handled here.
	 *
	 * @param \WP_REST_Request $request   The REST API request object.
	 * @param array            $ajax_data Optional AJAX data (used by rest_api_fallback).
	 */
	public function get_action( \WP_REST_Request $request, array $ajax_data = [] ): \WP_REST_Response {
		if ( ! $this->user_can_view() ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => 'You do not have permission to perform this action.',
				]
			);
		}

		$action = sanitize_title( $this->get_requested_action( $request ) );
		$data   = empty( $ajax_data ) ? $request->get_params() : $ajax_data;
		$nonce  = $data['nonce'] ?? '';

		if ( ! $this->verify_nonce( $nonce, 'burst_nonce' ) ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => $this->nonce_expired_feedback,
				]
			);
		}

		// No handler runs for an action that is not registered with a capability,
		// or for a user who lacks it. The response is the same empty result a
		// handler gives for an action it does not know.
		if ( ! $this->user_can_run_action( 'get_action', $action, $request ) ) {
			return $this->create_rest_response( [] );
		}

		if ( empty( $ajax_data ) ) {
			$this->remove_fallback_notice();
		}

		// Capture any stray output (PHP notices/warnings) emitted while handling
		// the action so it can never corrupt the JSON response body.
		ob_start();

		switch ( $action ) {
			case 'tasks':
				$data = burst_loader()->admin->tasks->get();
				break;
			case 'tracking':
				$data = Endpoint::get_tracking_status_and_time();
				// The loopback probe is unreliable (server can't reach itself,
				// firewall, CDN, staging auth). Don't raise a tracking error while
				// hits are still being recorded — only a genuine absence of recent
				// hits counts as an error.
				if ( 'error' === $data['status'] && ( new Tracking_Health() )->has_recent_hits() ) {
					$data['status'] = 'recording';
				}
				break;
			case 'get_article_data':
				$data = $this->get_articles();
				break;
			case 'get_filter_options':
				$data_type = isset( $data['data_type'] ) ? sanitize_title( $data['data_type'] ) : '';
				$search    = isset( $data['search'] ) ? sanitize_text_field( $data['search'] ) : '';
				$data      = $this->get_filter_options( $data_type, $search );
				break;
			case 'otherpluginsdata':
				$data = $this->other_plugins_data();
				break;
			default:
				$data = is_array( $data ) ? $data : [];
				$data = apply_filters( 'burst_get_action', [], $action, $data, $request );
		}

		// Discard any captured stray output; only the JSON response is returned.
		if ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		return $this->create_rest_response( $data );
	}

	/**
	 * Get advanced filter options.
	 *
	 * @param string $data_type The specific data type to return (devices, browsers, platforms, countries, pages, referrers, campaigns).
	 * @param string $search The search string, optional.
	 * @return array the filter options.
	 */
	private function get_filter_options( string $data_type, string $search = '' ): array {
		if ( ! $this->user_can_view() ) {
			return [];
		}

		// Independent can_filter boundary: filter options are a filter-dependent
		// resource, so deny shared viewers without that permission regardless of
		// how execution reached this handler (defense-in-depth for the routing).
		if ( $this->shared_viewer_cannot_filter() ) {
			return [];
		}

		global $wpdb;
		$valid_types = [ 'hosts', 'devices', 'browsers', 'platforms', 'countries', 'states', 'continents', 'cities', 'pages', 'referrers', 'campaigns', 'sources', 'mediums', 'contents', 'terms', 'traffic_sources', 'source_categories' ];

		// Return invalid data type error.
		if ( empty( $data_type ) || ! in_array( $data_type, $valid_types, true ) ) {
			return [
				'success' => false,
				'message' => 'Invalid data type',
			];
		}
		$where_queries = [];
		$search        = sanitize_text_field( $search );
		if ( strlen( $search ) > 0 ) {
			$like          = '%' . $wpdb->esc_like( $search ) . '%';
			$where_queries = [
				'pages' => $wpdb->prepare( 'WHERE page_url LIKE %s ', $like ),
			];
		}

		$where = $where_queries[ $data_type ] ?? '';
		// The page options follow the same visibility rule as the page lists.
		$visibility     = Post_Visibility::create();
		$visibility_sql = 'pages' === $data_type ? $visibility->get_sql( 'page_id' ) : '';
		if ( '' !== $visibility_sql ) {
			$where .= ( '' === $where ? 'WHERE ' : 'AND ' ) . $visibility_sql . ' ';
		}
		// Define data type queries.
		$queries = [
			'devices'           => "SELECT MIN(ID) as ID, name FROM {$wpdb->prefix}burst_devices GROUP BY name ORDER BY name ASC",
			'browsers'          => "SELECT MIN(ID) as ID, name FROM {$wpdb->prefix}burst_browsers GROUP BY name ORDER BY name ASC",
			'platforms'         => "SELECT MIN(ID) as ID, name FROM {$wpdb->prefix}burst_platforms GROUP BY name ORDER BY name ASC",
			'states'            => "SELECT DISTINCT state AS name FROM {$wpdb->prefix}burst_locations ORDER BY name ASC",
			'cities'            => "SELECT DISTINCT city AS name FROM {$wpdb->prefix}burst_locations ORDER BY name ASC",
			// The page dictionary holds every non-404 url with traffic — a
			// LIKE over its ~thousands of rows replaces a full GROUP BY scan
			// over the statistics table. Fallback until the seed completed.
			'pages'             => $this->page_dictionary_ready()
				? "SELECT page_url as name FROM {$wpdb->prefix}burst_page_urls $where ORDER BY name ASC limit 1000"
				: "SELECT page_url as name FROM {$wpdb->prefix}burst_statistics $where GROUP BY page_url HAVING COUNT(*) > 1 ORDER BY COUNT(*) DESC limit 1000",
			'campaigns'         => "SELECT DISTINCT campaign AS name FROM {$wpdb->prefix}burst_campaigns ORDER BY name ASC",
			'sources'           => "SELECT DISTINCT source AS name FROM {$wpdb->prefix}burst_campaigns ORDER BY name ASC",
			'mediums'           => "SELECT DISTINCT medium AS name FROM {$wpdb->prefix}burst_campaigns ORDER BY name ASC",
			'contents'          => "SELECT DISTINCT content AS name FROM {$wpdb->prefix}burst_campaigns ORDER BY name ASC",
			'terms'             => "SELECT DISTINCT term AS name FROM {$wpdb->prefix}burst_campaigns ORDER BY name ASC",
			'hosts'             => "SELECT DISTINCT host as name FROM {$wpdb->prefix}burst_sessions ORDER BY name ASC",
			'traffic_sources'   => "SELECT DISTINCT source AS name FROM {$wpdb->prefix}burst_sessions WHERE source IS NOT NULL AND source != '' ORDER BY name ASC",
			'source_categories' => "SELECT DISTINCT source_category AS name FROM {$wpdb->prefix}burst_sessions WHERE source_category IS NOT NULL AND source_category != '' ORDER BY name ASC",
		];

		// Get raw data based on data type.
		if ( $data_type === 'countries' ) {
			$raw_data = apply_filters( 'burst_countries', [] );
			// filter out localhost.
			unset( $raw_data['LO'] );
			$raw_data = array_map(
				fn( $key, $value ) => [
					'ID'   => $key,
					'name' => $value,
				],
				array_keys( $raw_data ),
				$raw_data
			);
		} elseif ( $data_type === 'continents' ) {
			$raw_data = apply_filters( 'burst_continents', [] );
			$raw_data = array_map(
				function ( $key, $value ) {
					return [
						'ID'   => $key,
						'name' => $value,
					];
				},
				array_keys( $raw_data ),
				array_values( $raw_data )
			);
		} elseif ( $data_type === 'referrers' ) {
			$raw_data = $this->get_referrer_options( $search );
			$raw_data = array_map(
				fn( $value ) => [
					'ID'   => $value['name'],
					'name' => $value['name'],
				],
				array_values( $raw_data )
			);
		} else {
			// The cache key is the data type only, so only a list every reader
			// gets the same is cached. A restricted list is not: a post can turn
			// private within the cache lifetime. A searched list is not either:
			// the search is part of the query, and a result cached under the
			// type would be served to every later request, searched or not.
			$is_searched  = isset( $where_queries[ $data_type ] );
			$is_cacheable = ! $is_searched && ( 'pages' !== $data_type || ! $visibility->is_restricted() );
			$cache_key    = $data_type;
			$cache_group  = 'burst';
			$raw_data     = $is_cacheable ? wp_cache_get( $cache_key, $cache_group ) : false;

			if ( false === $raw_data ) {
				// Cache miss - get from database.
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $queries are predefined and safe.
				$raw_data = $wpdb->get_results( $queries[ $data_type ], ARRAY_A );

				// Store in cache, unless the query failed: its empty result
				// would hide every option for the whole cache lifetime.
				if ( $is_cacheable && '' === $wpdb->last_error ) {
					wp_cache_set( $cache_key, $raw_data, $cache_group, self::FILTER_OPTIONS_CACHE_TTL );
				}
			}
			// While the dictionary is not ready the options come from the hits,
			// which hold 404 paths without a post id: check those on the rows.
			if ( 'pages' === $data_type ) {
				$raw_data = $visibility->filter_rows( (array) $raw_data, 'name' );
			}
			$raw_data = array_filter(
				$raw_data,
				function ( $item ) {
					foreach ( [ 'name', 'id', 'key' ] as $field ) {
						if ( isset( $item[ $field ] ) ) {
							$value = trim( (string) $item[ $field ] );
							if ( $value === '' || $value === '-1' || $value === 'null' ) {
								return false;
							}
						}
					}

					return true;
				}
			);

			if ( $data_type === 'devices' ) {
				$raw_data = array_map(
					function ( $item ) {
						$item['key'] = $item['name'];
						// get nicename for device.
						switch ( $item['name'] ) {
							case 'desktop':
								$item['name'] = __( 'Desktop', 'burst-statistics' );
								break;
							case 'mobile':
								$item['name'] = __( 'Mobile', 'burst-statistics' );
								break;
							case 'tablet':
								$item['name'] = __( 'Tablet', 'burst-statistics' );
								break;
							default:
								$item['name'] = __( 'Other', 'burst-statistics' );
								break;
						}

						return $item;
					},
					$raw_data
				);
			}
		}

		return [
			'success' => true,
			'data'    => [
				$data_type => $raw_data,
			],
		];
	}

	/**
	 * Initialize weekly cleanup cron jobs
	 * Schedules both referrer and browser cleanup if not already scheduled
	 */
	public function init_cleanup(): void {
		if ( ! wp_next_scheduled( 'burst_weekly_clear_referrers_cron' ) ) {
			wp_schedule_single_event( time() + 60, 'burst_weekly_clear_referrers_cron' );
		}

		if ( ! wp_next_scheduled( 'burst_weekly_clear_spam_browsers_cron' ) ) {
			wp_schedule_single_event( time() + 120, 'burst_weekly_clear_spam_browsers_cron' );
		}
	}

	/**
	 * On a weekly basis, clear the referrers table.
	 *
	 * @hooked burst_weekly
	 */
	public function weekly_clear_referrers_table(): void {
		if ( ! $this->user_can_manage() ) {
			return;
		}

		if ( ! $this->table_exists( 'burst_referrers' ) ) {
			return;
		}

		global $wpdb;
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}burst_referrers" );
	}

	/**
	 * Weekly cleanup of spam/invalid browsers from the database.
	 * Removes every junk browser and its statistics in a single sweep.
	 */
	public function weekly_clear_spam_browsers(): void {
		if ( ! $this->user_can_manage() ) {
			return;
		}

		$this->clear_spam_browsers();
	}

	/**
	 * Remove spam/invalid browsers and their visit data from the database.
	 *
	 * A browser name is considered junk when it is not part of the user agent
	 * parser allowlist (see UserAgentParser::is_invalid_browser_name()). The
	 * browser id lives on the sessions table; the matching sessions and their
	 * statistics (pageviews) are deleted along with the browser entry - junk
	 * hits carry no useful data, so there is nothing to preserve and no orphan
	 * rows are left behind.
	 *
	 * @param int $max_browsers Maximum number of junk browsers to remove in this
	 *                          run (0 = no limit). Used to batch large cleanups.
	 * @return int Number of junk browsers removed during this run.
	 */
	public function clear_spam_browsers( int $max_browsers = 0 ): int {
		if ( ! $this->table_exists( 'burst_browsers' ) || ! $this->column_exists( 'burst_sessions', 'browser_id' ) ) {
			return 0;
		}

		global $wpdb;

		$browsers = $wpdb->get_results(
			"SELECT ID, name FROM {$wpdb->prefix}burst_browsers",
			ARRAY_A
		);

		if ( empty( $browsers ) ) {
			return 0;
		}

		$parser     = new UserAgentParser();
		$junk_ids   = [];
		$junk_names = [];
		foreach ( $browsers as $browser ) {
			if ( ! $parser->is_invalid_browser_name( $browser['name'] ) ) {
				continue;
			}

			$junk_ids[]   = (int) $browser['ID'];
			$junk_names[] = (string) $browser['name'];
			if ( $max_browsers > 0 && count( $junk_ids ) >= $max_browsers ) {
				break;
			}
		}

		if ( empty( $junk_ids ) ) {
			return 0;
		}

		$placeholders = implode( ',', array_fill( 0, count( $junk_ids ), '%d' ) );

		// Delete the pageviews of junk sessions in batches to keep queries fast.
		$stats_sql = "DELETE FROM {$wpdb->prefix}burst_statistics
			WHERE session_id IN (
				SELECT ID FROM {$wpdb->prefix}burst_sessions WHERE browser_id IN ($placeholders)
			) LIMIT 5000";
		do {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- values are prepared above.
			$deleted = (int) $wpdb->query( $wpdb->prepare( $stats_sql, ...$junk_ids ) );
		} while ( $deleted > 0 );

		// Delete the junk sessions themselves.
		$sessions_sql = "DELETE FROM {$wpdb->prefix}burst_sessions WHERE browser_id IN ($placeholders) LIMIT 5000";
		do {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- values are prepared above.
			$deleted = (int) $wpdb->query( $wpdb->prepare( $sessions_sql, ...$junk_ids ) );
		} while ( $deleted > 0 );

		// Delete the browser lookup entries.
		$browsers_sql = "DELETE FROM {$wpdb->prefix}burst_browsers WHERE ID IN ($placeholders)";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- values are prepared above.
		$wpdb->query( $wpdb->prepare( $browsers_sql, ...$junk_ids ) );

		// Invalidate the per-value tracking lookup cache for each removed browser,
		// so a later hit re-resolves the name instead of reusing a deleted id.
		foreach ( $junk_names as $junk_name ) {
			wp_cache_delete( Tracking::lookup_cache_key( 'browser', $junk_name ), 'burst' );
		}

		self::error_log( sprintf( 'Burst: removed %d spam browser(s) and their visit data.', count( $junk_ids ) ) );

		return count( $junk_ids );
	}

	/**
	 * Populate the referrers table from the sessions table if it is empty.
	 * Used both by the filter UI (lazy populate on first read) and by data sharing
	 * (which otherwise sees an empty table right after the weekly TRUNCATE).
	 */
	public function maybe_populate_referrers_table(): void {
		global $wpdb;

		if ( ! $this->table_exists( 'burst_referrers' ) ) {
			return;
		}

		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}burst_referrers" );
		if ( $count > 0 ) {
			return;
		}

		$wpdb->query(
			"INSERT IGNORE INTO {$wpdb->prefix}burst_referrers (name)
             SELECT TRIM(TRAILING '/' FROM domain) AS domain
             FROM (
               SELECT
                 LOWER(SUBSTRING_INDEX(referrer, '/', 1)) AS domain
               FROM {$wpdb->prefix}burst_sessions
               WHERE referrer IS NOT NULL
                 AND referrer != ''
                 AND referrer NOT LIKE '/%'
             ) AS derived
             WHERE domain != ''
               AND SUBSTRING_INDEX(domain, ':', 1) NOT REGEXP '^[0-9]{1,3}(\\.[0-9]{1,3}){3}$'
             GROUP BY domain
             ORDER BY COUNT(*) DESC
             LIMIT 2000;"
		);
	}

	/**
	 * Get referrer options for the advanced filter. The table is cleared weekly, to ensure up to date data.
	 *
	 * @param string $search the optional search string.
	 * @return array the referrer options.
	 */
	private function get_referrer_options( string $search = '' ): array {
		global $wpdb;

		$this->maybe_populate_referrers_table();

		$search = sanitize_text_field( $search );
		$like   = '%' . $wpdb->esc_like( $search ) . '%';
		$where  = strlen( $search ) > 0 ? $wpdb->prepare( 'WHERE name LIKE %s ', $like ) : '';
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is prepared above.
		return $wpdb->get_results( "SELECT TRIM(TRAILING '/' FROM name) as name FROM {$wpdb->prefix}burst_referrers $where ORDER BY ID ASC limit 1000", ARRAY_A );
	}

	/**
	 * Process plugin installation or activation actions based on the provided request.
	 *
	 * @param \WP_REST_Request      $request The REST API request object.
	 * @param array<string, string> $data    Associative array with 'slug' and 'pluginAction'.
	 * @return array<string, mixed>     Plugin data for the affected plugin.
	 */
	public function plugin_actions( \WP_REST_Request $request, array $data ): array {
		if ( ! $this->user_can_manage() ) {
			return [];
		}
		$slug      = sanitize_title( $data['slug'] );
		$action    = sanitize_title( $data['action'] );
		$installer = new Installer( 'burst-statistics', $slug );
		if ( $action === 'download' ) {
			$installer->download_plugin();
		} elseif ( $action === 'activate' ) {
			$installer->activate_plugin();
		}
		return $this->other_plugins_data( $slug );
	}

	/**
	 * Get plugin data for the "Other Plugins" section.
	 *
	 * @param string $slug Optional plugin slug to retrieve a single plugin entry.
	 * @return array<string, mixed>|array<int, array<string, mixed>> A single plugin data array if $slug is provided
	 *                       and matches, or a list of plugin data arrays otherwise.
	 */
	public function other_plugins_data( string $slug = '' ): array {
		if ( ! $this->user_can_view() ) {
			return [];
		}

		$installer = new Installer( 'burst-statistics' );
		if ( empty( $slug ) ) {
			return $installer->get_plugins( true );
		} else {
			return $installer->get_plugin( $slug );
		}
	}

	/**
	 * Process common REST API request patterns
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @param string           $permission_level 'view' or 'manage'.
	 * @return array<string, mixed> Processed request data or error.
	 */
	private function process_rest_request( \WP_REST_Request $request, string $permission_level = 'view' ): array {
		$can_access = $permission_level === 'manage' ? $this->user_can_manage() : $this->user_can_view( $request );
		if ( ! $can_access ) {
			return [
				'success' => false,
				'type'    => 'error',
				'message' => 'Invalid permissions',
			];
		}

		$nonce = $request->get_param( 'nonce' );
		if ( ! $this->verify_nonce( $nonce, 'burst_nonce' ) ) {
			return [
				'success' => false,
				'type'    => 'error',
				'message' => 'Invalid nonce',
			];
		}

		// Dispatch from the same route that was authorized, not query or body overrides.
		$dispatch = $this->resolve_fallback_data_type( strtolower( (string) stristr( $request->get_route(), 'burst/v1/' ) ) );

		return [
			'success' => true,
			'type'    => sanitize_title( $dispatch['type'] ),
		];
	}

	/**
	 * Process and sanitize request arguments for data requests.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @param string           $type The data type being requested.
	 * @param array            $base_args Base arguments to include in the result.
	 * @return array<string, mixed> Sanitized arguments from the request.
	 */
	public function normalize_values( \WP_REST_Request $request, string $type, array $base_args = [] ): array {
		$available_args = $this->get_data_available_args( $type );

		foreach ( $available_args as $arg ) {
			if ( $request->get_param( $arg ) ) {
				$base_args[ $arg ] = $this->normalize_value( $arg, $request->get_param( $arg ) );
			}
		}
		return $base_args;
	}

	/**
	 * Sanitize argument based on its type.
	 *
	 * @param string $arg The argument name.
	 * @param mixed  $value The value to sanitize.
	 * @return mixed Sanitized value.
	 */
	// phpcs:disable
	public function normalize_value( string $arg, $value ) {
		// phpcs:enable

		switch ( $arg ) {
			case 'filters':
				return array_filter(
					$this->ensure_array_if_applicable( $value ),
					static function ( $item ) {
						// Keep values that are not false and not empty string, OR are exactly zero (int or string).
						if ( $item === 0 || $item === '0' ) {
							return true;
						}
						return $item !== false && $item !== '';
					}
				);
			case 'group_by':
			case 'order_by':
			case 'metrics':
				$processed_value = $this->ensure_array_if_applicable( $value );
				if ( is_array( $processed_value ) ) {
					return $processed_value;
				} else {
					return [ $processed_value ];
				}
			case 'goal_id':
				return $value === 'all' ? 'all' : absint( $value );
			case 'compare_mode':
				$allowed = [ 'previous_period', 'year_over_year' ];
				return in_array( $value, $allowed, true ) ? $value : '';
			case 'compare_date_start':
				return $this->normalize_date( $value . ' 00:00:00' );
			case 'compare_date_end':
				return $this->normalize_date( $value . ' 23:59:59' );
			case 'date_start':
				return $this->normalize_date( $value . ' 00:00:00' );
			case 'date_end':
				return $this->normalize_date( $value . ' 23:59:59' );
			case 'page_id':
				return absint( $value );
			case 'page_url':
				if ( ! is_string( $value ) ) {
					return '';
				}
				$val = wp_strip_all_tags( $value );
				$val = preg_replace( '/[^\w\-.~:\/?#\[\]@!$&\'()*+,;=%]/u', '', $val );
				return (string) $val;
			default:
				// Allow other plugins/extensions to handle custom argument sanitization.
				// Apply smart transformation for consistent filter interface.
				$processed_value = $this->ensure_array_if_applicable( $value );
				$sanitized_value = apply_filters( 'burst_sanitize_arg', null, $arg, $processed_value );
				if ( $sanitized_value !== null ) {
					return $sanitized_value;
				}
				return $value;
		}
	}

	/**
	 * Get the capability each action and data type needs.
	 *
	 * The single source of truth for the catch-all routes do_action/{action},
	 * get_action/{action} and data/{type}. The dispatchers look the requested
	 * name up here before any handler runs: a name that is not listed, or a
	 * user without the capability, gets an empty response and no handler is
	 * called. A handler may still check more (a network capability, a share
	 * link permission), never less. Names are listed as the dispatcher compares
	 * them, after sanitize_title(). Pro adds its entries through the
	 * burst_action_capabilities filter. Datatables are not listed here: they
	 * declare their capability in get_datatable_config().
	 *
	 * @return array{do_action: array<string, string>, get_action: array<string, string>, data: array<string, string>} Capability per name, per route kind.
	 */
	public function get_action_capabilities(): array {
		$capabilities = [
			'do_action'  => [
				'plugin_actions'              => 'manage_burst_statistics',
				'fix_task'                    => 'manage_burst_statistics',
				'dismiss_task'                => 'manage_burst_statistics',
				'dismiss_opportunity'         => 'manage_burst_statistics',
				'snooze_opportunity'          => 'manage_burst_statistics',
				'save_pinned_filters'         => 'manage_burst_statistics',
				'reset'                       => 'manage_burst_statistics',
				'gsc_connect'                 => 'manage_burst_statistics',
				'gsc_connect_service_account' => 'manage_burst_statistics',
				'gsc_cancel'                  => 'manage_burst_statistics',
				'gsc_disconnect'              => 'manage_burst_statistics',
				'chat'                        => 'manage_burst_statistics',
				'chat_status'                 => 'manage_burst_statistics',
				'chat_models'                 => 'manage_burst_statistics',
				'check_green_hosting'         => 'manage_burst_statistics',
				'delete_search_terms'         => 'manage_burst_statistics',
				'tour_progress'               => 'manage_burst_statistics',
				'tour_complete_feature'       => 'manage_burst_statistics',
				'tour_dismiss'                => 'manage_burst_statistics',
				'tour_reset'                  => 'manage_burst_statistics',
				'tour_resume'                 => 'manage_burst_statistics',
				'tour_start'                  => 'manage_burst_statistics',
				'export_start'                => 'manage_burst_statistics',
				'export_chunk'                => 'manage_burst_statistics',
				'export_pause'                => 'manage_burst_statistics',
				'export_cancel'               => 'manage_burst_statistics',
				'export_save_schedule'        => 'manage_burst_statistics',
				'export_delete'               => 'manage_burst_statistics',
				'start_import'                => 'manage_burst_statistics',
				'import_chunk'                => 'manage_burst_statistics',
				'cancel_import'               => 'manage_burst_statistics',
				'rollback_import'             => 'manage_burst_statistics',
				'clear_import_history'        => 'manage_burst_statistics',
				'report-create'               => 'manage_burst_statistics',
				'report-delete'               => 'manage_burst_statistics',
				'report-update'               => 'manage_burst_statistics',
				'report-send-report-now'      => 'manage_burst_statistics',
				'report-preview'              => 'manage_burst_statistics',
				'get_share_token'             => 'manage_burst_statistics',
				'revoke_share_link'           => 'manage_burst_statistics',
				'list_share_links'            => 'manage_burst_statistics',
				'send_feedback'               => 'manage_burst_statistics',
			],
			'get_action' => [
				'tasks'                 => 'view_burst_statistics',
				'opportunities'         => 'view_burst_statistics',
				'tracking'              => 'view_burst_statistics',
				'get_article_data'      => 'view_burst_statistics',
				'get_filter_options'    => 'view_burst_statistics',
				'otherpluginsdata'      => 'view_burst_statistics',
				'get_gsc_status'        => 'view_burst_statistics',
				'story-report-data'     => 'view_burst_statistics',
				'tour_steps'            => 'manage_burst_statistics',
				'export_status'         => 'manage_burst_statistics',
				'import_progress'       => 'manage_burst_statistics',
				'import_sources_status' => 'manage_burst_statistics',
				'import_history'        => 'manage_burst_statistics',
			],
			'data'       => [
				'live-visitors'            => 'view_burst_statistics',
				'live-traffic'             => 'view_burst_statistics',
				'today'                    => 'view_burst_statistics',
				'goals'                    => 'view_burst_statistics',
				'goals_overview'           => 'view_burst_statistics',
				'live-goals'               => 'view_burst_statistics',
				'insights'                 => 'view_burst_statistics',
				'compare'                  => 'view_burst_statistics',
				'devicestitleandvalue'     => 'view_burst_statistics',
				'devicessubtitle'          => 'view_burst_statistics',
				'geo'                      => 'view_burst_statistics',
				'search_terms'             => 'view_burst_statistics',
				'search_term_suggestions'  => 'view_burst_statistics',
				'reading_engagement'       => 'view_burst_statistics',
				'page_weight'              => 'view_burst_statistics',
				'not_found_pages'          => 'view_burst_statistics',
				'not_found_page_referrers' => 'view_burst_statistics',
				'year-in-review'           => 'view_burst_statistics',
			],
		];

		/**
		 * Filter the capability each action and data type needs.
		 *
		 * An action or data type that is not listed here is never dispatched,
		 * so a handler on burst_do_action, burst_get_action or burst_get_data
		 * registers its names here as well.
		 *
		 * @param array<string, array<string, string>> $capabilities Capability per name, keyed by do_action, get_action and data.
		 */
		return (array) apply_filters( 'burst_action_capabilities', $capabilities );
	}

	/**
	 * Whether the current user may run an action or read a data type.
	 *
	 * Fails closed: a name without an entry, or with a capability Burst does
	 * not know, is refused. Besides Burst's own capabilities an entry may name
	 * manage_network, for an action or data type that covers the whole network:
	 * every site administrator holds the Burst capabilities for their own site,
	 * so those never open network data. A refused name that has no entry at all is reported
	 * with _doing_it_wrong(), so a handler that was added without a registry
	 * entry shows up in the debug log and fails the tests that call it,
	 * instead of only returning an empty response.
	 *
	 * @param string                $kind    Route kind: do_action, get_action or data.
	 * @param string                $name    Action name or data type, as dispatched.
	 * @param \WP_REST_Request|null $request The dispatched request, so a share link is checked against its own route.
	 * @return bool True when a handler may run.
	 */
	public function user_can_run_action( string $kind, string $name, ?\WP_REST_Request $request = null ): bool {
		$capability = $this->get_action_capabilities()[ $kind ][ $name ] ?? '';
		if ( '' === $capability ) {
			_doing_it_wrong( __METHOD__, esc_html( "The $kind name $name is not registered through burst_action_capabilities, so it is not dispatched." ), '3.7.6' );
			return false;
		}

		// The AJAX fallback dispatches with a request it built itself, without a
		// route: a share link is then checked against the current request instead.
		$request = null !== $request && '' !== $request->get_route() ? $request : null;

		return match ( $capability ) {
			'manage_burst_statistics'     => $this->user_can_manage(),
			'view_sales_burst_statistics' => $this->user_can_view_sales( $request ),
			'view_burst_statistics'       => $this->user_can_view( $request ),
			'manage_network'              => is_multisite() && current_user_can( 'manage_network' ),
			default                       => false,
		};
	}

	/**
	 * Get datatable configuration (metrics and capability requirements).
	 * Single source of truth for all datatable access control and metrics.
	 *
	 * @return array<string, array{metrics: string[], capability: string}> Datatable config.
	 */
	public function get_datatable_config(): array {
		if ( null !== $this->cached_datatable_configs ) {
			return $this->cached_datatable_configs;
		}

		$config = [
			// Sales metrics (sales, revenue, ...) are a Pro feature: Pro appends them
			// to these allow-lists via the burst_datatable_config filter. Free has no
			// ecommerce data, so it registers these tables without sales metrics.
			'statistics_pages'      => [
				'metrics'    => [ 'page_url', 'pageviews', 'visitors', 'sessions', 'bounce_rate', 'avg_time_on_page', 'entrances', 'exit_rate', 'conversions', 'conversion_rate' ],
				'capability' => 'view_burst_statistics',
			],
			'statistics_parameters' => [
				'metrics'    => [ 'parameter', 'parameters', 'visitors', 'sessions', 'bounce_rate', 'avg_time_on_page', 'conversions' ],
				'capability' => 'view_burst_statistics',
			],
			// In free sources_referrers becomes statistics_referrers.
			'statistics_referrers'  => [
				'metrics'    => [ 'referrer', 'source_category', 'source', 'visitors', 'sessions', 'bounce_rate', 'conversions' ],
				'capability' => 'view_burst_statistics',
			],
			'outgoing-links'        => [
				'metrics'    => [ 'url', 'clicks', 'previous_clicks', 'previous_clicks_yoy' ],
				'capability' => 'view_burst_statistics',
			],
			// Country-level locations are free. Pro extends this with region/city and
			// ecommerce metrics via the burst_datatable_config filter.
			'sources_countries'     => [
				'metrics'    => [ 'country_code', 'visitors', 'bounce_rate' ],
				'capability' => 'view_burst_statistics',
			],
		];

		$this->cached_datatable_configs = apply_filters( 'burst_datatable_config', $config );

		return $this->cached_datatable_configs;
	}

	/**
	 * Get the metric allow-list for each datatable (backward compatibility).
	 *
	 * @return array<string, string[]> Datatable ID => list of allowed metric keys.
	 */
	public function get_datatable_metric_allow_list(): array {
		$config     = $this->get_datatable_config();
		$allow_list = [];

		foreach ( $config as $datatable_id => $datatable_cfg ) {
			$allow_list[ $datatable_id ] = $datatable_cfg['metrics'] ?? [];
		}

		return $allow_list;
	}

	/**
	 * Get the required capability for accessing each datatable.
	 *
	 * @return array<string, string> Datatable ID => required capability.
	 */
	public function get_datatable_capability_requirements(): array {
		$config = $this->get_datatable_config();

		return array_map(
			function ( $datatable_cfg ) {
				return $datatable_cfg['capability'];
			},
			$config
		);
	}

	/**
	 * Check if user has permission to access a specific datatable.
	 * For shared link viewers, trust the route-level permission check which validates tab routing.
	 * For regular users, enforce capability requirements.
	 *
	 * @param string $datatable_id The datatable ID to check.
	 * @return bool True if user can access the datatable, false otherwise.
	 */
	public function user_can_access_datatable( string $datatable_id ): bool {
		// Shared link viewers are identified by burst_viewer role and have their access
		// controlled by share configuration at the route level. If they pass the route's
		// permission check, trust that decision.
		if ( self::is_shareable_link_viewer() ) {
			return true;
		}

		$requirements = $this->get_datatable_capability_requirements();
		$required_cap = $requirements[ $datatable_id ] ?? 'view_burst_statistics';

		return current_user_can( $required_cap );
	}

	/**
	 * Get data from the REST API.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return \WP_REST_Response The REST response object.
	 */
	public function get_data( \WP_REST_Request $request ): \WP_REST_Response {
		// Process common request patterns.
		$processed = $this->process_rest_request( $request );

		if ( $processed['success'] === false ) {
			return $this->create_rest_response( $processed, 403 );
		}

		$type = $processed['type'];

		// Hard block: Generic datatable endpoints are forbidden for all users.
		// All requests must use the granular data/datatable/{id} endpoints.
		if ( 'datatable' === $type || 'ecommerce-datatable' === $type ) {
			return $this->create_rest_response(
				[
					'success' => false,
					'message' => __( 'Generic datatable endpoints are not allowed. Please use granular datatable endpoints.', 'burst-statistics' ),
				],
				403
			);
		}

		// Datatables declare their capability in get_datatable_config(). Every
		// other data type needs an entry in get_action_capabilities(): without it,
		// or without the capability, no handler runs.
		if ( ! str_starts_with( $type, 'datatable-' ) && ! $this->user_can_run_action( 'data', $type, $request ) ) {
			return $this->create_rest_response( [] );
		}

		$args = apply_filters( 'burst_get_data_request_args', $this->normalize_values( $request, $type ), $type, $request );

		// Every data type accepts metrics[], not only the datatables: Pro strips
		// sales metrics here for users who may not view sales (e.g. data/insights).
		// Free registers no sales metrics, so this is a no-op there.
		if ( isset( $args['metrics'] ) && is_array( $args['metrics'] ) ) {
			$args['metrics'] = apply_filters( 'burst_datatable_metrics', $args['metrics'], $request );
			// Nothing left: fall back to the data type's own default metrics.
			if ( empty( $args['metrics'] ) ) {
				unset( $args['metrics'] );
			}
		}

		// Handle per-datatable endpoints and enforce metric allow-lists for all users.
		if ( str_starts_with( $type, 'datatable-' ) ) {
			$type = str_replace( 'datatable-', '', $type );

			if ( ! $this->is_data_type_enabled( $type ) ) {
				return $this->create_rest_response(
					[
						'columns' => [],
						'data'    => [],
						'metrics' => [],
					]
				);
			}

			$allow_list = $this->get_datatable_metric_allow_list();

			if ( isset( $allow_list[ $type ] ) ) {
				// Enforce capability requirements for gated datatables (e.g., ecommerce data).
				if ( ! $this->user_can_access_datatable( $type ) ) {
					return $this->create_rest_response(
						[
							'success' => false,
							'message' => __( 'Access denied.', 'burst-statistics' ),
						],
						403
					);
				}

				// Enforce metric allow-list: intersect if caller provided metrics, otherwise default to the full allow-list.
				if ( isset( $args['metrics'] ) && is_array( $args['metrics'] ) && ! empty( $args['metrics'] ) ) {
					$args['metrics'] = array_intersect( $args['metrics'], $allow_list[ $type ] );
				} else {
					// No metrics in request — use all allowed metrics for this datatable.
					$args['metrics'] = $allow_list[ $type ];
				}

				// Pro appends sales metrics to the allow-lists of non-ecommerce
				// datatables and strips them here for users who may not view sales.
				// Free registers no sales metrics, so this is a no-op there.
				$args['metrics'] = apply_filters( 'burst_datatable_metrics', $args['metrics'], $request );

				$args['id'] = $type;

				$data = burst_loader()->admin->statistics->get_datatables_data( $args );
				return $this->create_rest_response( $data );
			} else {
				return $this->create_rest_response(
					[
						'success' => false,
						'message' => __( 'Unknown datatable endpoint.', 'burst-statistics' ),
					],
					404
				);
			}
		}

		if ( ! $this->is_data_type_enabled( $type ) ) {
			return $this->create_rest_response( [] );
		}

		switch ( $type ) {
			case 'live-visitors':
				$is_onboarding = $request->get_param( 'isOnboarding' );
				if ( $is_onboarding && ! wp_next_scheduled( 'burst_clear_test_visit' ) ) {
					$clear_delay = ( ( defined( 'BURST_CI_ACTIVE' ) && BURST_CI_ACTIVE ) || self::is_test() ) ? DAY_IN_SECONDS : HOUR_IN_SECONDS;
					wp_schedule_single_event( time() + $clear_delay, 'burst_clear_test_visit' );
				}
				$count = burst_loader()->admin->statistics->get_live_visitors_data();
				$data  = [ 'visitors' => $count ];
				break;
			case 'live-traffic':
				$data = burst_loader()->admin->statistics->get_live_traffic_data();
				break;
			case 'today':
				$data = burst_loader()->admin->statistics->get_today_data( $args );
				$data = apply_filters( 'burst_today_data', $data );
				break;
			case 'goals':
				$goal_statistics = new Goal_Statistics();
				$data            = $goal_statistics->get_goals_data( $args );
				break;
			case 'goals_overview':
				$data = ( new Goal_Statistics() )->get_goals_overview( $args );
				break;
			case 'live-goals':
				$goal_statistics = new Goal_Statistics();
				$goals_count     = $goal_statistics->get_live_goals_count( $args );
				$data            = [ 'goals_count' => $goals_count ];
				break;
			case 'insights':
				$data = burst_loader()->admin->statistics->get_insights_data( $args );
				break;
			case 'compare':
				if ( isset( $args['filters']['goal_id'] ) ) {
					$data = burst_loader()->admin->statistics->get_compare_goals_data( $args );
				} else {
					$data = burst_loader()->admin->statistics->get_compare_data( $args );
				}
				$data = apply_filters( 'burst_compare_data', $data, $args );
				break;
			case 'devicestitleandvalue':
				$data = burst_loader()->admin->statistics->get_devices_title_and_value_data( $args );
				break;
			case 'devicessubtitle':
				$data = burst_loader()->admin->statistics->get_devices_subtitle_data( $args );
				break;
			default:
				$data = apply_filters( 'burst_get_data', [], $type, $args, $request );
		}

		return $this->create_rest_response( $data );
	}

	/**
	 * Create standardized REST response
	 *
	 * @param array $data Response data.
	 * @param int   $status HTTP status code.
	 * @return \WP_REST_Response The REST response object.
	 */
	private function create_rest_response( array $data, int $status = 200 ): \WP_REST_Response {
		if ( ob_get_length() ) {
			ob_clean();
		}

		if ( ( isset( $data['success'] ) && ! $data['success'] ) || $status !== 200 ) {
			unset( $data['success'] );

			if ( isset( $data['message'] ) ) {
				$refusal = [
					'message' => $data['message'],
					'success' => false,
				];
				// A refusal carries its message only. The one addition is the link that solves it, by name, so a
				// handler cannot expose other data through a failure.
				if ( isset( $data['upgradeUrl'] ) && is_string( $data['upgradeUrl'] ) ) {
					$refusal['upgradeUrl'] = esc_url_raw( $data['upgradeUrl'] );
				}
				return new \WP_REST_Response( $refusal, $status );
			} else {
				return new \WP_REST_Response(
					[
						'data'    => $data,
						'success' => false,
					],
					$status
				);
			}
		}

		return new \WP_REST_Response(
			[
				'data'            => $data,
				'request_success' => true,
				'success'         => true,
			],
			$status
		);
	}

	/**
	 * Save multiple Burst settings fields via REST API
	 */
	public function rest_api_fields_set( \WP_REST_Request $request, array $ajax_data = [] ): \WP_REST_Response {
		if ( ! $this->user_can_manage() ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => 'You do not have permission to perform this action.',
				]
			);
		}

		// Get and validate data.
		try {
			$data = empty( $ajax_data ) ? $request->get_json_params() : $ajax_data;
			if ( ! isset( $data['nonce'], $data['fields'] ) || ! is_array( $data['fields'] ) ) {
				return new \WP_REST_Response(
					[
						'success' => false,
						'message' => 'Invalid request format.',
					]
				);
			}

			if ( ! $this->verify_nonce( $data['nonce'], 'burst_nonce' ) ) {
				return new \WP_REST_Response(
					[
						'success' => false,
						'message' => 'Invalid nonce.',
					]
				);
			}

			if ( empty( $ajax_data ) ) {
				$this->remove_fallback_notice();
			}

			// Get config fields and index them by ID for faster lookup.
			$config_fields = array_column( $this->fields->get( false ), null, 'id' );

			// Get current options.
			$options = get_option( 'burst_options_settings', [] );

			// Handle case where options are stored as JSON string.
			if ( is_string( $options ) ) {
				$decoded = json_decode( $options, true );
				if ( json_last_error() === JSON_ERROR_NONE ) {
					$options = $decoded;
				} else {
					$options = [];
				}
			}

			// Ensure options is an array.
			if ( ! is_array( $options ) ) {
				$options = [];
			}

			// Track which fields were actually updated, and their value before
			// this save: $options is overwritten in the loop below, so the
			// after-save hook cannot read the previous value from it.
			$updated_fields  = [];
			$prev_values     = [];
			$rejected_fields = [];
			foreach ( $data['fields'] as $field_id => $value ) {
				// Validate field exists in config.
				if ( ! isset( $config_fields[ $field_id ] ) ) {
					continue;
				}

				$config_field = $config_fields[ $field_id ];
				$type         = $this->sanitize_field_type( $config_field['type'] );
				$prev_value   = $options[ $field_id ] ?? false;

				// Allow modification before save.
				// deprecated.
				do_action( 'burst_before_save_option', $field_id, $value, $prev_value, $type );
				// Sanitize the value. A refused value (wrong type, or not one of the
				// field's options) keeps the stored value instead of overwriting it.
				$sanitized_value = $this->sanitize_field( $value, $type, $config_field );
				if ( null === $sanitized_value ) {
					$rejected_fields[] = $field_id;
					continue;
				}
				do_action( 'burst_before_save_field', $field_id, $sanitized_value, $prev_value, $type );

				// Allow filtering of sanitized value.
				$sanitized_value = apply_filters(
					'burst_fieldvalue',
					$sanitized_value,
					$field_id,
					$type
				);

				$options[ $field_id ]        = $sanitized_value;
				$updated_fields[ $field_id ] = $sanitized_value;
				$prev_values[ $field_id ]    = $prev_value;
			}

			// Only save if we have updates.
			if ( ! empty( $updated_fields ) ) {
				$updated = update_option( 'burst_options_settings', $options, true );

				// Process after-save actions only for updated fields.
				foreach ( $updated_fields as $field_id => $value ) {

					$type       = $config_fields[ $field_id ]['type'];
					$prev_value = $prev_values[ $field_id ] ?? false;
					do_action( 'burst_after_save_field', $field_id, $value, $prev_value, $type );
				}
				do_action( 'burst_after_saved_fields', $updated_fields );
			}

			// The valid fields are saved; a refused field is reported, so the
			// caller never reads "saved" for a value that was not stored. Like
			// the nonce and format errors above, this answers 200 without
			// request_success: the client shows the message as an error, while
			// a 4xx would make it retry the whole save through the AJAX fallback.
			if ( ! empty( $rejected_fields ) ) {
				return new \WP_REST_Response(
					[
						'success'         => false,
						'rejected_fields' => $rejected_fields,
						'message'         => sprintf(
							// translators: %s: comma-separated list of setting ids.
							__( 'These settings were not saved because their value is not allowed: %s', 'burst-statistics' ),
							implode( ', ', $rejected_fields )
						),
					],
					200
				);
			}

			// Return success response.
			return new \WP_REST_Response(
				[
					'success'         => true,
					'request_success' => true,
					'message'         => ! empty( $updated_fields )
						? __( 'Settings saved successfully', 'burst-statistics' )
						: __( 'No changes were made', 'burst-statistics' ),
				],
				200
			);

		} catch ( \Exception $e ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => $e->getMessage(),
				]
			);
		} catch ( \Throwable $e ) {
			// A PHP error (such as a TypeError) still answers in JSON instead of the
			// critical error page. Its message can hold file paths, so it is logged,
			// not returned.
			self::error_log( 'Saving settings failed: ' . $e->getMessage() );
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => __( 'The settings could not be saved.', 'burst-statistics' ),
				],
				500
			);
		}
	}

	/**
	 * Get the rest api fields
	 */
	public function rest_api_fields_get( \WP_REST_Request $request ): \WP_REST_Response {

		if ( ! $this->user_can_view() ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => 'You do not have permission to perform this action.',
				]
			);
		}

		$nonce = $request->get_param( 'nonce' );
		if ( ! $this->verify_nonce( $nonce, 'burst_nonce' ) ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => $this->nonce_expired_feedback,
				]
			);
		}

		$output = [];
		$fields = $this->fields->get();
		$menu   = $this->menu->get();
		foreach ( $fields as $index => $field ) {
			$fields[ $index ] = $field;
		}

		// remove empty menu items.
		foreach ( $menu as $key => $menu_group ) {
			$menu_group['menu_items'] = $this->drop_empty_menu_items( $menu_group['menu_items'], $fields );
			$menu[ $key ]             = $menu_group;
		}
		$output['fields']          = $fields;
		$output['request_success'] = true;
		$output['progress']        = burst_loader()->admin->tasks->get();

		$output = apply_filters( 'burst_rest_api_fields_get', $output );
		if ( ob_get_length() ) {
			ob_clean();
		}

		return new \WP_REST_Response( $output, 200 );
	}

	/**
	 * Get goals for the react dashboard
	 */
	public function rest_api_goals_get( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! $this->user_can_view() ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => 'You do not have permission to perform this action.',
				]
			);
		}

		// Independent can_filter boundary: goals are a filter-dependent resource,
		// so deny shared viewers without that permission regardless of how
		// execution reached this handler (defense-in-depth for the routing).
		if ( $this->shared_viewer_cannot_filter() ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => 'You do not have permission to perform this action.',
				]
			);
		}

		$nonce = $request->get_param( 'nonce' );
		if ( ! $this->verify_nonce( $nonce, 'burst_nonce' ) ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => $this->nonce_expired_feedback,
				]
			);
		}

		$goal_object = new Goals();
		$goals       = $goal_object->get_goals();

		$goals = apply_filters( 'burst_rest_api_goals_get', $goals );

		$predefined_goals = $goal_object->get_predefined_goals();
		if ( ob_get_length() ) {
			ob_clean();
		}

		global $wpdb;
		$is_pro_valid = burst_license_is_valid();
		$goal_limit   = $is_pro_valid ? -1 : \Burst\Frontend\Goals\Goal::LIMIT_FREE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$active_goals_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}burst_goals WHERE status = 'active'" );

		return new \WP_REST_Response(
			[
				'request_success'    => true,
				'goals'              => $goals,
				'predefinedGoals'    => $predefined_goals,
				'goal_limit'         => $goal_limit,
				'active_goals_count' => $active_goals_count,
			],
			200
		);
	}

	/**
	 * Save goals via REST API
	 */
	public function rest_api_goals_set( \WP_REST_Request $request, array $ajax_data = [] ): \WP_REST_Response {
		if ( ! $this->user_can_manage() ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => 'You do not have permission to perform this action.',
				]
			);
		}
		$data  = empty( $ajax_data ) ? $request->get_json_params() : $ajax_data;
		$nonce = $data['nonce'];
		$goals = $data['goals'];
		// get the nonce.
		if ( ! $this->verify_nonce( $nonce, 'burst_nonce' ) ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => $this->nonce_expired_feedback,
				]
			);
		}

		foreach ( $goals as $index => $goal_data ) {
			$id = (int) $goal_data['id'];
			unset( $goal_data['id'] );

			$goal = new Goal( $id );
			foreach ( $goal_data as $name => $value ) {
				if ( property_exists( $goal, $name ) ) {
					$goal->{$name} = $value;
				}
			}
			$saved = $goal->save();
			if ( false === $saved ) {
				$response = new \WP_REST_Response(
					[
						'request_success' => false,
						'message'         => __( 'Failed to save goal.', 'burst-statistics' ),
					]
				);
				$response->set_status( 400 );
				return $response;
			}
		}
		// ensure bundled script update.
		do_action( 'burst_after_updated_goals' );

		if ( ob_get_length() ) {
			ob_clean();
		}
		$response = new \WP_REST_Response(
			[
				'request_success' => true,
			]
		);
		$response->set_status( 200 );

		return $response;
	}

	/**
	 * Delete a goal via REST API
	 */
	public function rest_api_goals_delete( \WP_REST_Request $request, array $ajax_data = [] ): \WP_REST_Response {
		if ( ! $this->user_can_manage() ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => 'You do not have permission to perform this action.',
				]
			);
		}
		$data  = empty( $ajax_data ) ? $request->get_json_params() : $ajax_data;
		$nonce = $data['nonce'];
		if ( ! $this->verify_nonce( $nonce, 'burst_nonce' ) ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => $this->nonce_expired_feedback,
				]
			);
		}
		$id = isset( $data['id'] ) ? (int) $data['id'] : 0;
		if ( $id === 0 ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => 'Invalid goal ID.',
				],
				200
			);
		}

		$goal    = new Goal( $id );
		$deleted = $goal->delete();

		// get resulting goals, in case the last one was deleted, and a new one was created.
		// ensure at least one goal.
		$goals = ( new Goals() )->get_goals();

		// ensure bundled js file updates.
		do_action( 'burst_after_updated_goals' );

		// if not null return true.
		$response_data = [
			'deleted'         => $deleted,
			'request_success' => true,
		];
		if ( ob_get_length() ) {
			ob_clean();
		}
		$response = new \WP_REST_Response( $response_data );
		$response->set_status( 200 );

		return $response;
	}

	/**
	 * Add predefined goals through REST API
	 *
	 * @param \WP_REST_Request $request The REST API request object.
	 * @param array            $ajax_data Optional AJAX data to process.
	 * @return \WP_REST_Response The response object or error.
	 */
	public function rest_api_goals_add_predefined( \WP_REST_Request $request, array $ajax_data = [] ): \WP_REST_Response {
		if ( ! $this->user_can_manage() ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => 'You do not have permission to perform this action.',
				]
			);
		}
		$data  = empty( $ajax_data ) ? $request->get_json_params() : $ajax_data;
		$nonce = $data['nonce'];
		if ( ! $this->verify_nonce( $nonce, 'burst_nonce' ) ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => $this->nonce_expired_feedback,
				]
			);
		}
		$id = $data['id'];

		$goal    = new Goal();
		$goal_id = $goal->add_predefined( $id );

		if ( ob_get_length() ) {
			ob_clean();
		}

		if ( ! ( $goal_id > 0 ) ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => __( 'Failed to add predefined goal. You might have reached your active goal limit.', 'burst-statistics' ),
				],
				400
			);
		}

		$goal = new Goal( $goal_id );

		$response = new \WP_REST_Response(
			[
				'request_success' => true,
				'goal'            => $goal,
			]
		);
		$response->set_status( 200 );
		return $response;
	}

	/**
	 * Add a new goal via REST API
	 *
	 * @param \WP_REST_Request $request The REST API request object.
	 * @param array            $ajax_data Optional AJAX data to process.
	 * @return \WP_REST_Response $response
	 */
	public function rest_api_goals_add( \WP_REST_Request $request, array $ajax_data = [] ): \WP_REST_Response {
		if ( ! $this->user_can_manage() ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => 'You do not have permission to perform this action.',
				]
			);
		}
		$goal = empty( $ajax_data ) ? $request->get_json_params() : $ajax_data;

		if ( ! $this->verify_nonce( $goal['nonce'], 'burst_nonce' ) ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => $this->nonce_expired_feedback,
				]
			);
		}

		$goal    = new Goal();
		$success = $goal->save();

		if ( ! $success ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => __( 'Failed to add goal. You might have reached your active goal limit.', 'burst-statistics' ),
				],
				400
			);
		}

		// ensure bundled js file updates.
		do_action( 'burst_after_updated_goals' );

		if ( ob_get_length() ) {
			ob_clean();
		}
		$response = new \WP_REST_Response(
			[
				'request_success' => true,
				'goal'            => $goal,
			]
		);
		$response->set_status( 200 );

		return $response;
	}

	/**
	 * Upsert a goal from the block editor context.
	 * Enforces the server-side goal limit check.
	 *
	 * @param \WP_REST_Request $request The REST API request.
	 * @param array            $ajax_data Fallback data.
	 * @return \WP_REST_Response The response object.
	 */
	public function rest_api_goals_upsert_for_block( \WP_REST_Request $request, array $ajax_data = [] ): \WP_REST_Response {
		if ( ! $this->user_can_manage() ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => 'You do not have permission to perform this action.',
				]
			);
		}

		$data = empty( $ajax_data ) ? $request->get_json_params() : $ajax_data;

		$nonce = isset( $data['nonce'] ) ? $data['nonce'] : '';
		if ( ! $this->verify_nonce( $nonce, 'burst_nonce' ) ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => $this->nonce_expired_feedback,
				]
			);
		}

		// Sanitize and resolve uid — the unique identifier stored in the block attribute.
		$uid  = isset( $data['uid'] ) ? sanitize_key( $data['uid'] ) : '';
		$goal = null;

		// Idempotent lookup: if a uid is provided, try to find an existing goal by its selector.
		if ( $uid !== '' ) {
			$goal = Goal::get_by_uid( $uid );
		}

		// Fall back to a goal_id / id if no uid match found.
		if ( $goal === null ) {
			$goal_id = isset( $data['id'] ) ? (int) $data['id'] : 0;
			if ( $goal_id === 0 && isset( $data['goal_id'] ) ) {
				$goal_id = (int) $data['goal_id'];
			}
			if ( $goal_id > 0 ) {
				$goal = new Goal( $goal_id );
			}
		}

		// A valid block/element goal must have a UID unless deleting with an existing ID.
		if ( $goal === null && empty( $uid ) ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => __( 'Goal UID is required.', 'burst-statistics' ),
				],
				400
			);
		}

		// If the goal doesn't exist, we only allow creating it if it is an explicit activation (status: active) with a title.
		// If it's a partial update without status or title, we 404.
		if ( $goal === null || ! ( $goal->id > 0 ) ) {
			$status = isset( $data['status'] ) ? sanitize_text_field( $data['status'] ) : '';
			$title  = isset( $data['title'] ) ? sanitize_text_field( $data['title'] ) : '';
			if ( $status !== 'active' || empty( $title ) ) {
				return new \WP_REST_Response(
					[
						'success' => false,
						'code'    => 'goal_not_found',
						'message' => __( 'Goal not found.', 'burst-statistics' ),
					],
					404
				);
			}
			// Create a new instance for insert.
			$goal = new Goal();
		}

		// Handle goal deletion if requested.
		if ( isset( $data['status'] ) && $data['status'] === 'delete' ) {
			if ( $goal->id > 0 ) {
				$deleted = $goal->delete();
				if ( $deleted ) {
					do_action( 'burst_after_updated_goals' );
					return new \WP_REST_Response(
						[
							'success' => true,
							'deleted' => true,
						]
					);
				}
			}
			return new \WP_REST_Response(
				[
					'success' => false,
					'message' => 'Failed to delete goal.',
				]
			);
		}

		// If it's a new goal, check if we can add a new goal.
		if ( ! ( $goal->id > 0 ) ) {
			if ( ! $goal->can_add_goal() ) {
				return new \WP_REST_Response(
					[
						'success' => false,
						'message' => __( 'Upgrade to Pro for unlimited goals', 'burst-statistics' ),
					],
					200
				);
			}
		}

		// Set the fields from request payload.
		if ( isset( $data['title'] ) ) {
			$goal->title = sanitize_text_field( $data['title'] );
		}
		if ( isset( $data['type'] ) ) {
			$goal->type = sanitize_text_field( $data['type'] );
		}

		// Build selector from uid; never let the client override the uid-based selector.
		if ( $uid !== '' ) {
			$goal->selector = '[data-burst-goal="' . $uid . '"]';
		} elseif ( isset( $data['selector'] ) ) {
			$goal->selector = sanitize_text_field( $data['selector'] );
		}

		if ( isset( $data['status'] ) ) {
			$goal->status = sanitize_text_field( $data['status'] );
		} else {
			// Default to active for block editor.
			$goal->status = 'active';
		}
		if ( isset( $data['page_or_website'] ) ) {
			$goal->page_or_website = sanitize_text_field( $data['page_or_website'] );
		}
		if ( isset( $data['specific_page'] ) ) {
			$goal->specific_page = sanitize_text_field( $data['specific_page'] );
		}
		if ( isset( $data['conversion_metric'] ) ) {
			$goal->conversion_metric = sanitize_text_field( $data['conversion_metric'] );
		}

		if ( isset( $data['page_id'] ) ) {
			$goal->page_id = (int) $data['page_id'];
		}

		// Mark this goal as originating from the block editor.
		if ( ! ( $goal->id > 0 ) ) {
			$goal->block_goal = 1;
		}

		$saved = $goal->save();

		if ( $saved ) {
			// Ensure bundled JS file updates.
			do_action( 'burst_after_updated_goals' );

			if ( ob_get_length() ) {
				ob_clean();
			}

			return new \WP_REST_Response(
				[
					'success' => true,
					'goal_id' => $goal->id,
					'goal'    => $goal,
				],
				200
			);
		}

		return new \WP_REST_Response(
			[
				'success' => false,
				'message' => __( 'Failed to save goal.', 'burst-statistics' ),
			],
			200
		);
	}

	/**
	 * Search WordPress action hooks declared by active plugins and the active theme.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response Response with matching hook names.
	 */
	public function rest_api_goals_hooks( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! $this->user_can_manage() ) {
			return new \WP_REST_Response(
				[
					'request_success' => false,
					'message'         => 'You do not have permission to perform this action.',
				],
				403
			);
		}

		$raw_nonce = $request->get_param( 'nonce' );
		$nonce     = is_scalar( $raw_nonce ) ? (string) $raw_nonce : '';
		if ( ! $this->verify_nonce( $nonce, 'burst_nonce' ) ) {
			return new \WP_REST_Response(
				[
					'request_success' => false,
					'success'         => false,
					'message'         => $this->nonce_expired_feedback,
				],
				403
			);
		}

		$raw_search = $request->get_param( 'search' );
		$search     = is_scalar( $raw_search ) ? sanitize_text_field( (string) $raw_search ) : '';
		$hooks      = Hook_Scanner::get_matching_hooks( $search, 20 );

		return new \WP_REST_Response(
			[
				'request_success' => true,
				'hooks'           => $hooks,
			],
			200
		);
	}

	/**
	 * Get the menu for the settings page in Burst
	 *
	 * @param \WP_REST_Request $request The REST API request object.
	 * @return array<int, array<string, mixed>> List of field definitions.
	 */
	public function rest_api_menu( \WP_REST_Request $request ): array {
		// Unused parameter, but required by the method signature.
		unset( $request );
		if ( ! $this->user_can_manage() ) {
			return [];
		}
		if ( ob_get_length() ) {
			ob_clean();
		}

		return $this->fields->get();
	}

	/**
	 * Removes menu items that have no associated fields from a nested menu structure.
	 *
	 * @param array<int, array<string, mixed>> $menu_items Array of menu items to filter.
	 * @param array<int, array{menu_id: int}>  $fields Array of fields referencing menu items.
	 * @return array<int, array<string, mixed>> Filtered array of menu items with only those linked to fields.
	 */
	public function drop_empty_menu_items( array $menu_items, array $fields ): array {
		if ( ! $this->user_can_manage() ) {
			return $menu_items;
		}
		$new_menu_items = $menu_items;
		foreach ( $menu_items as $key => $menu_item ) {
			$search_result = in_array( $menu_item['id'], array_column( $fields, 'menu_id' ), true );
			if ( $search_result === false ) {
				unset( $new_menu_items[ $key ] );
				// reset array keys to prevent issues with react.
				$new_menu_items = array_values( $new_menu_items );
			} elseif ( isset( $menu_item['menu_items'] ) ) {
				$new_menu_items[ $key ]['menu_items'] = $this->drop_empty_menu_items( $menu_item['menu_items'], $fields );
			}
		}

		return $new_menu_items;
	}

	/**
	 * Get raw posts array
	 *
	 * @return array<int, array<string, mixed>>
	 *         Returns a list of plugin arrays.
	 */
	private function get_articles(): array {
		// posts.json ships with every release, so each plugin update refreshes the articles.
		$json_path = __DIR__ . '/posts.json';
		if ( ! is_readable( $json_path ) ) {
			return [];
		}

		// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$json = file_get_contents( $json_path );
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $json ) {
			return [];
		}
		// decode the json file.
		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) ) {
			return [];
		}

		// Shuffle array and take 6 random entries.
		shuffle( $decoded );
		return array_slice( $decoded, 0, 6 );
	}

	/**
	 * Get the pages the goals "select page" picker can choose from.
	 *
	 * @param \WP_REST_Request $request The REST API request object.
	 * @param array             $ajax_data Optional AJAX data to process.
	 * @return \WP_REST_Response|\WP_Error The response object or error.
	 */
	//phpcs:ignore
	public function get_posts( \WP_REST_Request $request, array $ajax_data = [] ) {
		if ( ! $this->user_can_manage() ) {
			return new \WP_Error( 'rest_forbidden', 'You do not have permission to perform this action.', [ 'status' => 403 ] );
		}

		$data   = empty( $ajax_data ) ? $request->get_params() : $ajax_data;
		$nonce  = isset( $data['nonce'] ) ? (string) $data['nonce'] : '';
		$search = isset( $data['search'] ) ? sanitize_text_field( (string) $data['search'] ) : '';

		if ( ! $this->verify_nonce( $nonce, 'burst_nonce' ) ) {
			return new \WP_Error( 'rest_invalid_nonce', $this->nonce_expired_feedback, [ 'status' => 400 ] );
		}

		// do full search for string length above 3, but set a cap at 1000.
		$max_post_count = strlen( $search ) > 3 ? 1000 : 100;

		// The page dictionary carries one canonical url per post id for every
		// post type with traffic, so the picker lists WooCommerce products and
		// other plugin post types with the url the tracker stores. The
		// dictionary path never calls get_permalink(): burst/v1 requests run
		// with plugin post types unregistered (REST optimizer), which makes it
		// return a wrong url for those. Legacy post/page list until the seed
		// completed.
		$pages = $this->page_dictionary_ready()
			? $this->get_goal_pages_from_dictionary( $search, $max_post_count )
			: $this->get_goal_pages_from_posts( $search, $max_post_count );

		if ( ob_get_length() ) {
			ob_clean();
		}

		return new \WP_REST_Response(
			[
				'request_success' => true,
				'posts'           => $this->add_pageviews_to_goal_pages( $pages ),
				'max_post_count'  => $max_post_count,
			],
			200
		);
	}

	/**
	 * Canonical dictionary rows (one url per post id) joined to the published
	 * post for its title, any post type. A LIKE over the dictionary's
	 * thousands of rows replaces the old GROUP BY scan over the statistics
	 * table.
	 *
	 * @param string $search Search term, matched against the url and the title.
	 * @param int    $limit  Maximum number of rows.
	 * @return array<int, array{page_url: string, page_id: int, post_title: string, pageviews: int}>
	 */
	private function get_goal_pages_from_dictionary( string $search, int $limit ): array {
		global $wpdb;
		$where = '';
		if ( '' !== $search ) {
			$like  = '%' . $wpdb->esc_like( $search ) . '%';
			$where = $wpdb->prepare( 'AND ( d.page_url LIKE %s OR p.post_title LIKE %s )', $like, $like );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is prepared above.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT d.page_url, d.page_id, p.post_title
				FROM {$wpdb->prefix}burst_page_urls d
				INNER JOIN {$wpdb->posts} p ON p.ID = d.page_id
				WHERE d.is_canonical = 1 AND d.page_id > 0 AND p.post_status = 'publish' {$where}
				ORDER BY p.post_title ASC
				LIMIT %d",
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable

		return array_map(
			fn( array $row ): array => $this->format_goal_page( (string) $row['page_url'], (int) $row['page_id'], (string) $row['post_title'] ),
			is_array( $rows ) ? $rows : []
		);
	}

	/**
	 * Legacy list for the migration window before the page dictionary is
	 * seeded: published posts and pages from wp_posts. Only these two core
	 * post types are listed, and core post types stay registered on burst/v1
	 * requests, so get_permalink() resolves correctly here.
	 *
	 * @param string $search Search term, matched against the title.
	 * @param int    $limit  Maximum number of rows.
	 * @return array<int, array{page_url: string, page_id: int, post_title: string, pageviews: int}>
	 */
	private function get_goal_pages_from_posts( string $search, int $limit ): array {
		global $wpdb;
		$where = '';
		if ( '' !== $search ) {
			$where = $wpdb->prepare( 'AND post_title LIKE %s', '%' . $wpdb->esc_like( $search ) . '%' );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is prepared above.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title
				FROM {$wpdb->posts}
				WHERE post_type IN ('post', 'page') AND post_status = 'publish' {$where}
				ORDER BY post_title ASC
				LIMIT %d",
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable

		$site_url = site_url();
		return array_map(
			fn( array $row ): array => $this->format_goal_page( str_replace( $site_url, '', (string) get_permalink( (int) $row['ID'] ) ), (int) $row['ID'], (string) $row['post_title'] ),
			is_array( $rows ) ? $rows : []
		);
	}

	/**
	 * One picker row in the response shape usePostsStore expects.
	 *
	 * @param string $page_url   Url path of the page.
	 * @param int    $page_id    WP post id.
	 * @param string $post_title Post title.
	 * @return array{page_url: string, page_id: int, post_title: string, pageviews: int}
	 */
	private function format_goal_page( string $page_url, int $page_id, string $post_title ): array {
		return [
			'page_url'   => $page_url,
			'page_id'    => $page_id,
			'post_title' => $post_title,
			'pageviews'  => 0,
		];
	}

	/**
	 * Pageview totals for the listed pages only: an indexed IN lookup on
	 * statistics.page_id through the query executor (timeout cap, result
	 * cache, single-flight), never a GROUP BY over the whole table.
	 *
	 * @param array<int, array{page_url: string, page_id: int, post_title: string, pageviews: int}> $pages Picker rows.
	 * @return array<int, array{page_url: string, page_id: int, post_title: string, pageviews: int}>
	 */
	private function add_pageviews_to_goal_pages( array $pages ): array {
		$page_ids = array_values( array_filter( array_column( $pages, 'page_id' ), static fn( int $id ): bool => $id > 0 ) );
		if ( empty( $page_ids ) ) {
			return $pages;
		}

		$rows = Statistics_Query::create( 'goal_pages_pageviews' )
			->select_raw( 'statistics.page_id AS page_id, COUNT(statistics.ID) AS pageviews' )
			->where_in( 'statistics.page_id', $page_ids, '%d' )
			->group_by( 'statistics.page_id' )
			->fetch( ARRAY_A );

		$pageviews = array_column( $rows, 'pageviews', 'page_id' );
		foreach ( $pages as $index => $page ) {
			$pages[ $index ]['pageviews'] = (int) ( $pageviews[ $page['page_id'] ] ?? 0 );
		}
		return $pages;
	}

	/**
	 * If the track_network_wide option is saved, we update the site_option which is used to handle this behaviour.
	 *
	 * @param string $name The name of the option.
	 * @param mixed  $value The new value of the option.
	 * @param mixed  $prev_value The previous value of the option.
	 * @param string $type The type of the option.
	 */
	// $value and $prev_value are mixed types, only supported as of php 8.
	// phpcs:ignore
	public function update_for_multisite( string $name, $value, $prev_value, string $type ): void {
		// The site option redirects the tracking of every subsite, so only a
		// network admin may write it, whoever reaches this save hook.
		if ( 'track_network_wide' !== $name || ! $this->user_can_manage_network() ) {
			return;
		}

		Network_Guard::update_site_option( 'burst_track_network_wide', (bool) $value );
	}
}
