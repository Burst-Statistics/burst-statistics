<?php

namespace Burst\Admin\Share\Services;

use Burst\Admin\Reports\DomainTypes\Report_Date_Range;
use Burst\Admin\Reports\DomainTypes\Report_Format;
use Burst\Admin\Reports\Report;
use Burst\Admin\Statistics\Statistics_Data;
use Burst\Traits\Admin_Helper;
use Burst\Traits\Save;
use Burst\Traits\Sanitize;
use Burst\Admin\Share\Share;

class Share_Routing {
	use Admin_Helper;
	use Save;
	use Sanitize;

	public Share $share;

	/**
	 * The story window the REST request was limited to. Queries built inside the
	 * endpoint belong to the same block, also when their dates fit another one.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $request_story_window = null;

	/**
	 * Constructor.
	 *
	 * @param Share $share The main Share class instance.
	 */
	public function __construct( Share $share ) {
		$this->share = $share;
	}

	/**
	 * Resource mapping for report blocks.
	 * Maps block IDs to allowed endpoints, tabs, or datatable IDs.
	 *
	 * @var array<string, array<string, string[]>>
	 */
	private const BLOCK_RESOURCE_MAP = [
		'insights'           => [ 'endpoints' => [ 'data/insights' ] ],
		'compare_story'      => [ 'endpoints' => [ 'data/compare' ] ],
		'compare'            => [ 'endpoints' => [ 'data/compare' ] ],
		'devices'            => [ 'endpoints' => [ 'data/devicesTitleAndValue', 'data/devicesSubtitle' ] ],
		'world'              => [ 'endpoints' => [ 'data/geo' ] ],
		'pages'              => [ 'datatable_ids' => [ 'statistics_pages' ] ],
		'referrers'          => [ 'datatable_ids' => [ 'statistics_referrers', 'sources_referrers' ] ],
		'locations'          => [ 'datatable_ids' => [ 'sources_countries' ] ],
		'campaigns'          => [ 'datatable_ids' => [ 'sources_campaigns' ] ],
		'sales'              => [ 'endpoints' => [ 'data/ecommerce/sales' ] ],
		'top_performers'     => [ 'endpoints' => [ 'data/ecommerce/top-performers' ] ],
		'funnel'             => [ 'endpoints' => [ 'data/ecommerce/sales-funnel' ] ],
		'most_visited_pages' => [ 'datatable_ids' => [ 'statistics_pages' ] ],
		'top_referrers'      => [ 'datatable_ids' => [ 'statistics_referrers' ] ],
		'top_campaigns'      => [ 'datatable_ids' => [ 'sources_campaigns' ] ],
	];

	/**
	 * Get the endpoint-to-tab map.
	 *
	 * Returns the base (free-tier) mapping and applies the
	 * 'burst_endpoint_tab_map' filter so Pro can append its own entries.
	 *
	 * @return array<string, string> Endpoint path => tab slug.
	 */
	public function get_endpoint_tab_map(): array {
		$map = [
			// Statistics / Insights tab (shareable).
			'data/insights'                 => 'statistics',
			'data/compare'                  => 'statistics',
			'data/devicesTitleAndValue'     => 'statistics',
			'data/devicesSubtitle'          => 'statistics',
			'data/reading_engagement'       => 'engagement',

			// Sources tab — the world map (country data) is free.
			'data/geo'                      => 'sources',

			// Dashboard tab (NOT shareable). The goals block only exists on the
			// dashboard and counts from the creation of a goal, not a period.
			'data/goals'                    => 'dashboard',
			'data/live-goals'               => 'dashboard',
			'data/live-traffic'             => 'dashboard',
			'data/live-visitors'            => 'dashboard',
			'data/today'                    => 'dashboard',
			'get_action/otherpluginsdata'   => 'dashboard',
			'get_action/tracking'           => 'dashboard',
			'get_action/get_article_data'   => 'dashboard',
			'get_action/tasks'              => 'dashboard',
			'get_action/opportunities'      => 'dashboard',
			'do_action/fix_task'            => 'dashboard',
			'do_action/dismiss_task'        => 'dashboard',
			'do_action/dismiss_opportunity' => 'dashboard',
			'do_action/snooze_opportunity'  => 'dashboard',
			'do_action/plugin_actions'      => 'dashboard',

			'get_action/story-report-data'  => 'story',

			// The year in review: its own share links and the year in review report.
			'data/year-in-review'           => 'year-in-review',
		];

		/**
		 * Filter the endpoint-to-tab map.
		 *
		 * Pro modules use this filter to register their own endpoint-to-tab
		 * mappings (sources, sales, settings, etc.).
		 *
		 * @param array<string, string> $map Endpoint path => tab slug.
		 */
		return apply_filters( 'burst_endpoint_tab_map', $map );
	}

	/**
	 * Get the datatable-ID-to-tab map.
	 *
	 * Since `data/datatable` and `data/ecommerce/datatable` are generic endpoints,
	 * we use the datatable `id` query parameter to resolve which tab the request
	 * belongs to. The base map contains free-tier IDs; Pro appends its own via
	 * the 'burst_datatable_id_tab_map' filter.
	 *
	 * @return array<string, string> Datatable ID => tab slug.
	 */
	public function get_datatable_id_tab_map(): array {
		$map = [
			'statistics_pages'      => 'statistics',
			'statistics_referrers'  => 'statistics',
			'statistics_parameters' => 'statistics',
			// Locations (country) datatable is free.
			'sources_countries'     => 'sources',
		];

		/**
		 * Filter the datatable-ID-to-tab map.
		 *
		 * Pro modules use this filter to register their own datatable IDs
		 * (sources, sales).
		 *
		 * @param array<string, string> $map Datatable ID => tab slug.
		 */
		return apply_filters( 'burst_datatable_id_tab_map', $map );
	}

	/**
	 * Resolve the tab for the current REST endpoint path.
	 *
	 * For `data/datatable` and `data/ecommerce/datatable` endpoints, uses the
	 * `id` query parameter to look up the datatable-ID-to-tab map.
	 * For all other endpoints, uses the endpoint-to-tab map.
	 *
	 * @param string $endpoint_path The relative endpoint path (e.g. 'data/insights').
	 * @return string|null The tab slug, or null if not mapped.
	 */
	public function resolve_endpoint_tab( string $endpoint_path ): ?string {
		// Check if this is a datatable endpoint.
		if ( 'data/datatable' === $endpoint_path || 'data/ecommerce/datatable' === $endpoint_path ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reading the id param for access control mapping.
			$datatable_id = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '';
			if ( empty( $datatable_id ) ) {
				return null;
			}

			$datatable_map = self::get_datatable_id_tab_map();
			return $datatable_map[ $datatable_id ] ?? null;
		}

		// Handle per-datatable endpoints: data/datatable/{id} and data/ecommerce/datatable/{id}.
		$datatable_id = $this->get_datatable_id_from_path( $endpoint_path );

		if ( ! empty( $datatable_id ) ) {
			$datatable_map = self::get_datatable_id_tab_map();
			if ( isset( $datatable_map[ $datatable_id ] ) ) {
				return $datatable_map[ $datatable_id ];
			}
		}

		$endpoint_map = self::get_endpoint_tab_map();
		return $endpoint_map[ $endpoint_path ] ?? null;
	}

	/**
	 * Extract the Burst REST endpoint path from the current request.
	 *
	 * When a dispatched `WP_REST_Request` is available (the real REST API path),
	 * the endpoint is resolved *exclusively* from the route WordPress actually
	 * matched (`$request->get_route()`). This is the authoritative source: it is
	 * the same route whose callback executes. Attacker-controlled `rest_action` /
	 * `path` params are ignored in this case.
	 *
	 * The route only stays in sync with what executes when the callback also
	 * dispatches on the route's own values. A callback that reads a route
	 * segment with `get_param()` can be steered by a query or body parameter of
	 * the same name, which WordPress gives precedence over the route; the
	 * get_action and do_action handlers therefore read the action through
	 * `App::get_requested_action()`.
	 *
	 * For real REST API requests where no request object is passed
	 * (`/wp-json/burst/v1/...`), the endpoint is resolved from REQUEST_URI.
	 *
	 * Only for AJAX fallback requests (admin-ajax.php), where Burst itself
	 * dispatches from `rest_action` / `path`, are those params consulted — there
	 * the auth source and the execution source are identical, so no desync.
	 *
	 * @param \WP_REST_Request|null $request The dispatched REST request, when available.
	 * @return string The relative endpoint path (e.g. 'data/insights'), or empty string if not a Burst REST request.
	 */
	public function get_current_rest_endpoint_path( ?\WP_REST_Request $request = null ): string {
		// Authoritative source: resolve from the route WordPress dispatched, so
		// the authorization decision uses the exact endpoint that will execute.
		// Regex: `#burst/v1/(.+?)$#i` matches WordPress's case-insensitive route namespace.
		// Example: route `/burst/v1/data/today` -> `data/today`.
		if ( $request instanceof \WP_REST_Request ) {
			$route = $request->get_route();
			if ( is_string( $route ) && preg_match( '#burst/v1/(.+?)$#i', $route, $matches ) ) {
				return trim( $matches[1], '/' );
			}
		}

		// Without a request object, the route WordPress resolved still beats the URL:
		// a rest_route parameter overrides the path, and REQUEST_URI would name another
		// endpoint than the one that runs. Empty until WordPress has parsed the request.
		$dispatched_route = $GLOBALS['wp']->query_vars['rest_route'] ?? '';
		if ( is_string( $dispatched_route ) && '' !== $dispatched_route ) {
			return preg_match( '#burst/v1/(.+?)$#i', $dispatched_route, $matches ) ? trim( $matches[1], '/' ) : '';
		}

		// Standard REST API: resolve from REQUEST_URI (pretty-permalink REST path).
		// Skip this entirely during admin-ajax: there the endpoint is dispatched
		// from Burst's own rest_action / POST 'path' fields, and the script name can
		// be padded with attacker-controlled trailing PATH_INFO
		// (/wp-admin/admin-ajax.php/burst/v1/data/<granted>). The unanchored match
		// below would otherwise accept that injected segment as the endpoint, letting
		// a share viewer pass the tab check for one endpoint while another dispatches.
		if ( ! wp_doing_ajax() ) {
			if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
				$path = '';
			} else {
				$request_uri = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
				$path        = wp_parse_url( $request_uri, PHP_URL_PATH );
				if ( ! is_string( $path ) ) {
					$path = '';
				}
			}

			// Regex: `#burst/v1/(.+?)$#` extracts the path after `burst/v1/` to end-of-string (no query string here).
			// Example: `/wp-json/burst/v1/data/insights` -> `data/insights`.
			if ( preg_match( '#burst/v1/(.+?)$#', $path, $matches ) ) {
				return trim( $matches[1], '/' );
			}
		}

		// Try AJAX fallback first: rest_action query param.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['rest_action'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$rest_action = sanitize_text_field( wp_unslash( $_GET['rest_action'] ) );
			// Regex: `#burst/v1/(.+?)(?:\\?|$)#` extracts the path after `burst/v1/` up to `?` or end-of-string.
			// Example: `...rest_action=/wp-json/burst/v1/data/insights?foo=1` -> `data/insights`.
			if ( preg_match( '#burst/v1/(.+?)(?:\?|$)#', $rest_action, $matches ) ) {
				return trim( $matches[1], '/' );
			}
		}

		// Try AJAX fallback: POST body path.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( isset( $_POST['path'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$post_path = sanitize_text_field( wp_unslash( $_POST['path'] ) );
			// Regex: `#burst/v1/(.+?)(?:\\?|$)#` extracts the path after `burst/v1/` up to `?` or end-of-string.
			// Example: `/wp-json/burst/v1/data/datatable?id=foo` -> `data/datatable`.
			if ( preg_match( '#burst/v1/(.+?)(?:\?|$)#', $post_path, $matches ) ) {
				return trim( $matches[1], '/' );
			}
		} else {
			// Handle JSON payloads for AJAX fallback.
			$input = file_get_contents( 'php://input' );
			if ( ! empty( $input ) ) {
				$json = json_decode( $input, true );
				if ( is_array( $json ) && isset( $json['path'] ) ) {
					$post_path = sanitize_text_field( wp_unslash( $json['path'] ) );
					// Regex: `#burst/v1/(.+?)(?:\\?|$)#` extracts the path after `burst/v1/` up to `?` or end-of-string.
					// Example: `{ "path": "/wp-json/burst/v1/goals/get?goal_id=1" }` -> `goals/get`.
					if ( preg_match( '#burst/v1/(.+?)(?:\?|$)#', $post_path, $matches ) ) {
						return trim( $matches[1], '/' );
					}
				}
			}
		}

		return '';
	}

	/**
	 * Add custom query var.
	 *
	 * @param array $vars Query vars.
	 * @return array Modified query vars.
	 */
	public function add_query_vars( array $vars ): array {
		$vars[] = 'burst_share_page';
		$vars[] = 'burst_share_path';
		$vars[] = 'burst_share_token';
		return $vars;
	}

	/**
	 * Add custom rewrite rule for /burst/dashboard.
	 */
	public function add_rewrite_rules(): void {
		add_rewrite_rule(
			'^burst-dashboard(?:/([^/]+))?/?$',
			'index.php?burst_share_page=1&burst_share_path=$matches[1]',
			'top'
		);
	}

	/**
	 * Flush rewrite rules if the transient is set.
	 */
	public function maybe_flush_rewrite_rules(): void {
		if ( get_transient( 'burst_flush_rewrite_rules' ) ) {
			flush_rewrite_rules();
			delete_transient( 'burst_flush_rewrite_rules' );
		}
	}

	/**
	 * Resolve the currently accessed shared-dashboard tab from the request.
	 *
	 * For direct shared-page loads we can read the routed path. For API requests
	 * triggered from the shared dashboard, fall back to the referrer path.
	 *
	 * @return string The requested tab slug, or an empty string when unknown.
	 */
	public function get_current_shared_request_tab(): string {
		// We can't use get_query_var function in this as, this function is called in user_can_view_sales which is getting called before global $wp_query is defined, and get_query_var relies on $wp_query.
		$request_target = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		if ( empty( $request_target ) || ! is_string( $request_target ) ) {
			return '';
		}

		$path = wp_parse_url( $request_target, PHP_URL_PATH );
		if ( ! is_string( $path ) ) {
			$path = $request_target;
		}

		// Regex: `#/burst-dashboard/([^/]+)/?$#` captures a single path segment after `/burst-dashboard/`.
		// Example: `/burst-dashboard/statistics/` -> `statistics` (rejects `/burst-dashboard/statistics/foo/`).
		if ( preg_match( '#/burst-dashboard/([^/]+)/?$#', $path, $matches ) ) {
			return $this->share->sanitize_tab( $matches[1] );
		}

		return '';
	}

	/**
	 * Check whether the currently accessed shared-dashboard tab is allowed for
	 * the active share token.
	 *
	 * For REST API requests, resolves the tab from the actual endpoint path
	 * using the endpoint-to-tab map (not spoofable).
	 * For non-API requests (initial page loads), uses the routed path.
	 *
	 * Implements deny-by-default: unmapped endpoints are denied for shared viewers.
	 *
	 * @param \WP_REST_Request|null $request The dispatched REST request, when available.
	 * @return bool True when the current shared request is allowed.
	 */
	public function current_shared_request_tab_is_allowed( ?\WP_REST_Request $request = null ): bool {
		$share_link = $this->share->tokens->get_current_share_link_data();
		if ( empty( $share_link ) ) {
			return false;
		}

		$report_id = (int) ( $share_link['report_id'] ?? 0 );

		// For REST API / AJAX requests, resolve the tab from the endpoint path.
		$endpoint_path = $this->get_current_rest_endpoint_path( $request );
		if ( ! empty( $endpoint_path ) ) {
			// Report-based share links allow 'story' endpoints, and any endpoints mapped to shareable tabs.
			if ( $report_id > 0 ) {
				return $this->is_story_request_allowed( $report_id, $endpoint_path );
			}

			// Special case: Filter-dependent endpoints are only allowed if the share link has the can_filter permission.
			$filter_dependent_endpoints = [ 'get_action/get_filter_options', 'goals/get', 'posts', 'posts/' ];
			if ( in_array( $endpoint_path, $filter_dependent_endpoints, true ) ) {
				$permissions = $this->share->tokens->get_current_share_link_permissions();
				return ! empty( $permissions['can_filter'] );
			}

			// Resolve the tab from the endpoint path or datatable ID.
			$resolved_tab = self::resolve_endpoint_tab( $endpoint_path );

			// Deny-by-default: if the endpoint is not mapped, deny access.
			if ( null === $resolved_tab ) {
				return false;
			}

			if ( 'all' === $resolved_tab ) {
				return true;
			}

			return $this->is_tab_shared( $resolved_tab );
		}

		// Non-API requests (initial page loads): use the routed path.
		$requested_tab = $this->get_current_shared_request_tab();
		if ( empty( $requested_tab ) ) {
			return false;
		}

		if ( $report_id > 0 ) {
			return Report_Format::share_tab( ( new Report( $report_id ) )->format ) === $requested_tab;
		}

		return $this->is_tab_shared( $requested_tab );
	}

	/**
	 * Check if a specific tab is shared for the current share token.
	 *
	 * @param string $tab The tab to check.
	 * @return bool True if the tab is in the shared tabs, false otherwise.
	 */
	public function is_tab_shared( string $tab ): bool {
		$share_link = $this->share->tokens->get_current_share_link_data();
		if ( empty( $share_link ) ) {
			return false;
		}

		$shared_tabs = $share_link['shared_tabs'] ?? [];

		return in_array( $tab, $shared_tabs, true );
	}


	/**
	 * Filter wrapper for `burst_get_data_request_args` so enforced dates/filters
	 * land in $args before raw-SQL callers (sales, quick-wins, funnel) read them.
	 *
	 * @param array            $args    Request arguments.
	 * @param string           $type    Data type (unused).
	 * @param \WP_REST_Request $request REST request (unused).
	 */
	public function apply_share_link_restrictions_filter( array $args, string $type, \WP_REST_Request $request ): array {
		unset( $type );
		return $this->apply_share_link_restrictions( $args, $request );
	}

	/**
	 * Apply share-link restrictions to request arguments.
	 * If the current request is from a shared viewer with restricted permissions,
	 * override date_start, date_end, and filters with values from the share token's initial_state.
	 *
	 * @param array                 $args    The request arguments (date_start, date_end, filters, etc.).
	 * @param \WP_REST_Request|null $request The dispatched REST request, when available.
	 * @return array Modified arguments with share-link restrictions applied.
	 */
	public function apply_share_link_restrictions( array $args, ?\WP_REST_Request $request = null ): array {
		// Only enforce restrictions if the current user is a shared link viewer.
		// This prevents admins who happen to have a share token from being restricted.
		if ( ! self::is_shareable_link_viewer() ) {
			return $args;
		}

		$token = $this->share->tokens->get_current_token();

		if ( empty( $token ) ) {
			return $args;
		}

		$share_links = $this->share->tokens->get_share_links( 'all', $token );

		if ( empty( $share_links ) ) {
			return $args;
		}

		// Only one result when token is specified.
		$share_link  = $share_links[0];
		$permissions = $this->share->tokens->get_current_share_link_permissions();

		$report_id = (int) ( $share_link['report_id'] ?? 0 );
		if ( $report_id > 0 ) {
			// Story Mode restrictions: Apply block-specific filters and dates.
			$endpoint_path = $this->get_current_rest_endpoint_path( $request );
			if ( empty( $endpoint_path ) ) {
				return $args;
			}

			$report = new Report( $report_id );
			if ( empty( $report->id ) ) {
				return $args;
			}

			// A shared story never sees the schedule (Report::to_array() reports it as
			// off), so it runs on the stored end date. This instance is never saved.
			$report->scheduled = false;

			$datatable_id = $this->get_datatable_id_from_path( $endpoint_path );

			$windows = [];
			foreach ( $report->content as $block ) {
				if ( $this->is_block_match( $block, $endpoint_path, $datatable_id ) ) {
					$windows[] = $this->get_story_window( $block, $report );
				}
			}

			if ( empty( $windows ) ) {
				return $args;
			}

			// Datatables have no comparison. Without a request this is a query built
			// inside the endpoint, which may be the comparison query of that endpoint.
			$is_comparison_query = null === $request && '' === $datatable_id;

			if ( null === $request && null !== $this->request_story_window ) {
				$windows = [ $this->request_story_window ];
			}

			$window = $this->find_story_window(
				$windows,
				(int) ( $args['date_start'] ?? 0 ),
				(int) ( $args['date_end'] ?? 0 ),
				$is_comparison_query
			);

			if ( null === $window ) {
				$window             = $windows[0];
				$args['date_start'] = (string) $window['start'];
				$args['date_end']   = (string) $window['end'];
				unset( $args['compare_date_start'], $args['compare_date_end'] );
			}

			if ( null !== $request ) {
				$this->request_story_window = $window;
			}

			return $this->apply_story_window( $args, $window );
		}

		$initial_state = $share_link['initial_state'] ?? [];

		// If can_change_date is false, enforce the stored date_range from initial_state.
		// An incomplete stored period is completed, so the link never falls back to the requested dates.
		if ( ! ( $permissions['can_change_date'] ?? false ) ) {
			$stored_range = $initial_state['date_range'] ?? [];
			$date_range   = Share_Tokens::complete_date_range( is_array( $stored_range ) ? $stored_range : [] );
			if ( ! $this->is_previous_period_query( $args, $date_range, $request ) ) {
				$args = $this->apply_stored_date_range( $args, $date_range );
			}
		}

		// If can_filter is false, enforce the stored filters from initial_state.
		if ( ! ( $permissions['can_filter'] ?? false ) ) {
			if ( isset( $initial_state['filters'] ) && is_array( $initial_state['filters'] ) ) {
				$args['filters'] = $initial_state['filters'];
			}
		}

		return $args;
	}

	/**
	 * Force the period of a share link and limit the comparison to the period before it.
	 *
	 * @param array                 $args       The request arguments.
	 * @param array<string, string> $date_range The stored start and end date (Y-m-d).
	 * @return array The arguments with the stored period and no comparison dates of their own.
	 */
	private function apply_stored_date_range( array $args, array $date_range ): array {
		// Not normalize_date(): that returns '' for a midnight skipped by daylight
		// saving, and a date of 0 removes the time clause from the query.
		if ( ! empty( $date_range['start'] ) ) {
			$args['date_start'] = (string) self::convert_date_to_unix( $date_range['start'] . ' 00:00:00' );
		}
		if ( ! empty( $date_range['end'] ) ) {
			$args['date_end'] = (string) self::convert_date_to_unix( $date_range['end'] . ' 23:59:59' );
		}

		unset( $args['compare_date_start'], $args['compare_date_end'] );

		return $this->limit_compare_mode( array_merge( $args, $this->get_previous_period( $date_range ) ) );
	}

	/**
	 * Whether this is the query an endpoint builds for the period before a share
	 * link's period. The arguments of a request are always forced to the stored
	 * period, so only the endpoint itself can ask for it.
	 *
	 * @param array                 $args       The query arguments.
	 * @param array<string, string> $date_range The stored start and end date (Y-m-d).
	 * @param \WP_REST_Request|null $request    The dispatched REST request, when available.
	 * @return bool True when the query only covers the previous period.
	 */
	private function is_previous_period_query( array $args, array $date_range, ?\WP_REST_Request $request ): bool {
		// Datatables stay on the stored period: only the compare endpoints read the previous one.
		if ( null !== $request || '' !== $this->get_datatable_id_from_path( $this->get_current_rest_endpoint_path() ) ) {
			return false;
		}

		$previous = $this->get_previous_period( $date_range );
		if ( empty( $previous ) ) {
			return false;
		}

		// One day of slack: the period lengths differ per caller by up to a day.
		return $this->is_period_inside(
			(int) ( $args['date_start'] ?? 0 ),
			(int) ( $args['date_end'] ?? 0 ),
			(int) $previous['compare_date_start'] - DAY_IN_SECONDS,
			(int) $previous['compare_date_end'] + 1
		);
	}

	/**
	 * Get the whole days before a share link's period, of the same length.
	 *
	 * @param array<string, string> $date_range The stored start and end date (Y-m-d).
	 * @return array<string, string> The compare dates, empty when the stored period is incomplete.
	 */
	private function get_previous_period( array $date_range ): array {
		// Calendar days: in the site's timezone a midnight skipped by daylight saving shortens the count.
		$timezone = new \DateTimeZone( 'UTC' );
		$start    = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date_range['start'] ?? '', $timezone );
		$end      = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date_range['end'] ?? '', $timezone );
		if ( ! $start || ! $end ) {
			return [];
		}

		$days = $start->diff( $end )->days + 1;

		return [
			'compare_date_start' => (string) self::convert_date_to_unix( $start->modify( "-{$days} days" )->format( 'Y-m-d' ) . ' 00:00:00' ),
			'compare_date_end'   => (string) self::convert_date_to_unix( $start->modify( '-1 day' )->format( 'Y-m-d' ) . ' 23:59:59' ),
		];
	}

	/**
	 * A share link with fixed dates only compares with the period before them.
	 *
	 * @param array $args The request arguments.
	 * @return array The arguments with any comparison set to the previous period.
	 */
	private function limit_compare_mode( array $args ): array {
		if ( ! empty( $args['compare_mode'] ) ) {
			$args['compare_mode'] = 'previous_period';
		}

		return $args;
	}

	/**
	 * Force the filters of a story window and limit the comparison to it.
	 *
	 * @param array                $args   The request arguments, with dates inside the window.
	 * @param array<string, mixed> $window The window of the block serving this request.
	 * @return array The arguments with filters and comparison limited to the window.
	 */
	private function apply_story_window( array $args, array $window ): array {
		if ( null !== $window['filters'] ) {
			$args['filters'] = $window['filters'];
		}

		$args = $this->limit_compare_mode( $args );

		$is_compare_period_allowed = $this->is_period_inside(
			(int) ( $args['compare_date_start'] ?? 0 ),
			(int) ( $args['compare_date_end'] ?? 0 ),
			$window['compare_start'],
			(int) $args['date_start']
		);
		if ( ! $is_compare_period_allowed ) {
			// Without them the comparison falls back to the period before date_start.
			unset( $args['compare_date_start'], $args['compare_date_end'] );
		}

		return $args;
	}

	/**
	 * Find the window a period belongs to: the block with exactly that period, or
	 * else the block with the shortest period it fits.
	 *
	 * @param array<int, array<string, mixed>> $windows             The windows to search.
	 * @param int                              $start               Start of the period.
	 * @param int                              $end                 End of the period.
	 * @param bool                             $is_comparison_query Whether the previous period counts as inside a window.
	 * @return array<string, mixed>|null The window, or null when the period fits none.
	 */
	private function find_story_window( array $windows, int $start, int $end, bool $is_comparison_query ): ?array {
		foreach ( $windows as $window ) {
			if ( $start === $window['start'] && $end === $window['end'] ) {
				return $window;
			}
		}

		usort(
			$windows,
			static fn( array $a, array $b ): int => ( $a['end'] - $a['start'] ) <=> ( $b['end'] - $b['start'] )
		);

		foreach ( $windows as $window ) {
			$earliest = $is_comparison_query ? $window['compare_start'] : $window['earliest'];
			if ( $this->is_period_inside( $start, $end, $earliest, $window['end'] ) ) {
				return $window;
			}
		}

		return null;
	}

	/**
	 * Whether a period is valid and lies between two moments.
	 *
	 * @param int $start    Start of the period.
	 * @param int $end      End of the period.
	 * @param int $earliest Earliest allowed start.
	 * @param int $latest   Latest allowed end.
	 * @return bool True when the period lies inside the bounds.
	 */
	private function is_period_inside( int $start, int $end, int $earliest, int $latest ): bool {
		return $start >= $earliest && $end >= $start && $end <= $latest;
	}

	/**
	 * Get the window a report block allows, as unix timestamps in the site's timezone.
	 *
	 * @param array<string, mixed> $block  The report block.
	 * @param Report               $report The report behind the share link.
	 * @return array{start: int, end: int, earliest: int, compare_start: int, filters: array<string, mixed>|null} The block's own start and end, the earliest start the story view can ask for, the earliest start of its previous period, and the block's filters.
	 */
	private function get_story_window( array $block, Report $report ): array {
		// Not normalize_date(): that returns '' for a midnight skipped by daylight
		// saving, and a date of 0 removes the time clause from the query.
		$start    = self::convert_date_to_unix( Report_Date_Range::get_start_date( $block, $report ) . ' 00:00:00' );
		$end      = self::convert_date_to_unix( Report_Date_Range::get_end_date( $block, $report ) . ' 23:59:59' );
		$earliest = self::convert_date_to_unix( Report_Date_Range::get_earliest_start_date( $block, $report ) . ' 00:00:00' );
		$previous = Statistics_Data::calculate_comparison_dates( $earliest, $end, [] );

		return [
			'start'         => $start,
			'end'           => $end,
			'earliest'      => $earliest,
			// One day of slack: the period lengths differ per caller by up to a day.
			'compare_start' => $previous['start'] - DAY_IN_SECONDS,
			'filters'       => $block['filters'] ?? null,
		];
	}

	/**
	 * Verify if a Story mode request is allowed based on report content and permissions.
	 *
	 * @param int    $report_id     The ID of the report.
	 * @param string $endpoint_path The requested API endpoint path.
	 * @return bool True if allowed, false otherwise.
	 */
	private function is_story_request_allowed( int $report_id, string $endpoint_path ): bool {
		$resolved_tab = $this->resolve_endpoint_tab( $endpoint_path );
		if ( 'all' === $resolved_tab || 'story' === $resolved_tab ) {
			return true;
		}

		// Get the report to check its content.
		$report = new Report( $report_id );

		// The link of a year in review report opens the year in review only.
		if ( 'year-in-review' === $resolved_tab ) {
			return ! empty( $report->id ) && $report->enabled && Report_Format::YEAR_IN_REVIEW === $report->format;
		}
		// Report::to_array() hides a disabled report from its link; its data follows.
		if ( empty( $report->id ) || ! $report->enabled ) {
			return false;
		}

		$datatable_id = $this->get_datatable_id_from_path( $endpoint_path );

		foreach ( $report->content as $block ) {
			// Allow filter options if the block has filters applied.
			if ( 'get_action/get_filter_options' === $endpoint_path && ! empty( $block['filters'] ) ) {
				return true;
			}

			if ( $this->is_block_match( $block, $endpoint_path, $datatable_id ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The datatable id of a per-datatable endpoint path (data/datatable/{id},
	 * data/ecommerce/datatable/{id}). Story requests take the id from here
	 * only. There is deliberately no fallback to `$_GET['id']` for them:
	 * any endpoint would then pass as a report block's datatable, so
	 * `data/ecommerce/sales?id=statistics_pages` was allowed on a story link
	 * with only a pages block. The generic datatable endpoints that read the
	 * id from the query string are blocked anyway.
	 *
	 * @param string $endpoint_path The requested API endpoint path.
	 * @return string The datatable id, or an empty string for any other endpoint.
	 */
	private function get_datatable_id_from_path( string $endpoint_path ): string {
		foreach ( [ 'data/ecommerce/datatable/', 'data/datatable/' ] as $prefix ) {
			if ( str_starts_with( $endpoint_path, $prefix ) ) {
				return substr( $endpoint_path, strlen( $prefix ) );
			}
		}
		return '';
	}

	/**
	 * Checks if a report block matches the current request resource.
	 *
	 * @param array  $block         The block configuration.
	 * @param string $endpoint_path The requested API endpoint path.
	 * @param string $datatable_id  The requested datatable ID.
	 * @return bool True if it matches, false otherwise.
	 */
	private function is_block_match( array $block, string $endpoint_path, string $datatable_id ): bool {
		$block_id = $block['id'] ?? '';

		if ( ! isset( self::BLOCK_RESOURCE_MAP[ $block_id ] ) ) {
			return false;
		}

		$resources = self::BLOCK_RESOURCE_MAP[ $block_id ];

		if ( isset( $resources['endpoints'] ) && in_array( $endpoint_path, $resources['endpoints'], true ) ) {
			return true;
		}

		if ( ! empty( $datatable_id ) && isset( $resources['datatable_ids'] ) && in_array( $datatable_id, $resources['datatable_ids'], true ) ) {
			return true;
		}

		return false;
	}
}
