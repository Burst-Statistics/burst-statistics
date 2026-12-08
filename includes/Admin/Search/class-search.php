<?php
namespace Burst\Admin\Search;

use Burst\Admin\Database\Query;
use Burst\Admin\Database\Query_Executor;
use Burst\Admin\Statistics\Post_Visibility;
use Burst\Admin\Statistics\Statistics_Query;
use Burst\Traits\Admin_Helper;
use Burst\Traits\Database_Helper;
use Burst\Traits\Helper;

defined( 'ABSPATH' ) || die( 'you do not have access to this page!' );

class Search {
	use Admin_Helper;
	use Database_Helper;
	use Helper;

	/**
	 * The plugin version this file belongs to. See Upgrade::check_upgrade().
	 *
	 * @var string
	 */
	public const BUILD = '3.7.7';

	/**
	 * Times SmartMatch must have shown a suggestion before its click rate says anything about the match.
	 */
	public const MIN_SHOWN_FOR_STATUS = 20;

	/**
	 * Click rate, in percent, below which a SmartMatch suggestion counts as a weak match.
	 */
	public const WEAK_MATCH_CLICK_RATE = 20;

	/**
	 * Most search terms one delete request may name.
	 */
	public const MAX_TERMS_PER_DELETE = 100;

	/**
	 * Rows removed per DELETE, so a popular term does not hold locks on a table the tracker writes to.
	 */
	private const DELETE_BATCH_SIZE = 5000;

	/**
	 * Object cache group that holds the version mixed into the search result cache keys.
	 */
	private const CACHE_VERSION_GROUP = 'burst_search_terms';

	/**
	 * Register install hooks
	 */
	public function init(): void {
		add_action( 'burst_install_tables', [ $this, 'install_searches_table' ], 10 );
		add_action( 'burst_install_tables', [ $this, 'install_statistics_searches_table' ], 10 );
		add_action( 'burst_monthly', [ $this, 'cleanup_single_occurrence_searches' ] );
		add_filter( 'burst_daily_jobs', [ $this, 'register_daily_jobs' ] );
		add_filter( 'burst_get_data', [ $this, 'get_search_terms_data' ], 10, 3 );
		add_filter( 'burst_datatable_config', [ $this, 'register_search_terms_datatable' ] );
		add_filter( 'burst_datatable_id_tab_map', [ $this, 'register_search_terms_tab_mapping' ] );
		add_filter( 'burst_datatable_pre_data', [ $this, 'get_search_terms_datatable_data' ], 10, 2 );
		add_filter( 'burst_get_data', [ $this, 'get_search_term_suggestions_data' ], 10, 3 );
		add_filter( 'burst_get_data_request_args', [ $this, 'add_search_term_arg' ], 10, 3 );
		add_filter( 'burst_endpoint_tab_map', [ $this, 'register_search_term_suggestions_tab_mapping' ] );
		add_filter( 'burst_do_action', [ $this, 'handle_do_action' ], 10, 3 );
	}

	/**
	 * Check whether SmartMatch Search is active.
	 *
	 * True when the plugin booted in this request, or when it is in the active
	 * plugins list. On burst/v1 REST requests the optimizer leaves SmartMatch
	 * out of that list, so this returns false there: callers on those requests
	 * use the recorded suggestions instead (see query_search_terms()).
	 *
	 * @return bool True when SmartMatch is loaded or active.
	 */
	public static function is_smartmatch_active(): bool {
		if ( class_exists( '\SmartMatch_Search\SmartMatch_Search' ) && null !== \SmartMatch_Search\SmartMatch_Search::instance() ) {
			return true;
		}

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( 'smartmatch-search/smartmatch-search.php' )
			|| ( is_multisite() && is_plugin_active_for_network( 'smartmatch-search/smartmatch-search.php' ) );
	}

	/**
	 * Add the search term to the args of the search-term suggestions endpoint.
	 *
	 * Read straight from the request: the generic arg pipeline splits values on
	 * commas, which would break a term like "invoice, vat".
	 *
	 * @param array            $args    Normalized request args.
	 * @param string           $type    The REST data type.
	 * @param \WP_REST_Request $request The REST request.
	 * @return array Args including the sanitized `term` for the suggestions type.
	 */
	public function add_search_term_arg( array $args, string $type, \WP_REST_Request $request ): array {
		if ( $type !== 'search_term_suggestions' ) {
			return $args;
		}

		$term         = $request->get_param( 'term' );
		$args['term'] = is_string( $term ) ? mb_substr( trim( sanitize_text_field( $term ) ), 0, 191 ) : '';
		return $args;
	}

	/**
	 * Map the search-term suggestions endpoint to the engagement tab, like the search-terms datatable.
	 *
	 * @param array<string, string> $map Endpoint path => tab slug.
	 * @return array<string, string> Map including the suggestions endpoint.
	 */
	public function register_search_term_suggestions_tab_mapping( array $map ): array {
		$map['data/search_term_suggestions'] = 'engagement';
		return $map;
	}

	/**
	 * Delete the search terms named in a `delete_search_terms` action.
	 *
	 * Runs behind App::do_action(), which checks the nonce and the capability
	 * from App::get_action_capabilities(). A request with a malformed term is
	 * refused as a whole, so nothing is deleted that the caller did not name.
	 *
	 * @param array  $output Output of earlier handlers.
	 * @param string $action Requested action.
	 * @param array  $data   Action data with a `terms` list.
	 * @return array `deleted` for this action: true when all terms are gone, otherwise the unchanged output.
	 */
	public function handle_do_action( array $output, string $action, array $data ): array {
		if ( 'delete_search_terms' !== $action ) {
			return $output;
		}

		if ( ! $this->user_can_manage() ) {
			return [ 'deleted' => false ];
		}

		$terms = $this->validate_terms( $data['terms'] ?? null );
		if ( empty( $terms ) ) {
			return [ 'deleted' => false ];
		}

		$deleted = true;
		foreach ( $terms as $term ) {
			$deleted = $this->delete_search_term( $term ) && $deleted;
		}

		return [ 'deleted' => $deleted ];
	}

	/**
	 * Check the list of terms to delete.
	 *
	 * Terms are matched exactly against the stored text, so they are not
	 * sanitized again: that could turn one stored term into another.
	 *
	 * @param mixed $terms Value from the request; mixed because its type is checked here.
	 * @return string[] The terms, or an empty list when the value is not a list of valid terms.
	 */
	private function validate_terms( mixed $terms ): array {
		if ( ! is_array( $terms ) || count( $terms ) > self::MAX_TERMS_PER_DELETE ) {
			return [];
		}

		foreach ( $terms as $term ) {
			if ( ! is_string( $term ) || '' === $term || mb_strlen( $term ) > 191 || wp_check_invalid_utf8( $term ) !== $term ) {
				return [];
			}
		}

		return array_values( $terms );
	}

	/**
	 * Delete a search term with every search recorded for it, in all periods.
	 *
	 * The term goes first: it then disappears from every report at once, and a
	 * new search for it starts a fresh row. Links left behind by a failed batch
	 * are removed by cleanup_single_occurrence_searches().
	 *
	 * @param string $term The stored term.
	 * @return bool True when the term is gone, also when it was not stored.
	 */
	private function delete_search_term( string $term ): bool {
		$search_id = $this->get_search_id( $term );
		if ( 0 === $search_id ) {
			return true;
		}

		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( false === $wpdb->delete( $wpdb->prefix . 'burst_searches', [ 'ID' => $search_id ], [ '%d' ] ) ) {
			return false;
		}

		do {
			$deleted = $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->prefix}burst_statistics_searches WHERE search_id = %d LIMIT %d",
					$search_id,
					self::DELETE_BATCH_SIZE
				)
			);
		} while ( self::DELETE_BATCH_SIZE === $deleted );
		// phpcs:enable

		wp_cache_set( 'last_changed', microtime(), self::CACHE_VERSION_GROUP );

		return true;
	}

	/**
	 * Remove search strings whose only occurrence is older than a month and returned no results.
	 * Hooked to `burst_monthly`.
	 */
	public function cleanup_single_occurrence_searches(): void {
		global $wpdb;

		if ( ! $this->table_exists( 'burst_searches' ) || ! $this->table_exists( 'burst_statistics_searches' ) ) {
			return;
		}

		$window_start = time() - MONTH_IN_SECONDS;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query(
			$wpdb->prepare(
				"DELETE s FROM {$wpdb->prefix}burst_searches s
				INNER JOIN (
					SELECT search_id
					FROM {$wpdb->prefix}burst_statistics_searches
					WHERE statistic_id IS NOT NULL
					GROUP BY search_id
					HAVING COUNT(*) = 1 AND MAX(created) < %d AND MAX(result_count) = 0
				) one_off ON one_off.search_id = s.ID",
				$window_start
			)
		);

		$orphans_removed = $wpdb->query(
			"DELETE ss FROM {$wpdb->prefix}burst_statistics_searches ss
			LEFT JOIN {$wpdb->prefix}burst_searches s ON s.ID = ss.search_id
			WHERE s.ID IS NULL"
		);
		// phpcs:enable
	}

	/**
	 * Register the search-terms datatable (metrics allow-list + capability).
	 *
	 * @param array $config Existing datatable config keyed by datatable id.
	 * @return array Config including the search-terms datatable.
	 */
	public function register_search_terms_datatable( array $config ): array {
		$config['search-terms'] = [
			'metrics'    => [ 'term', 'volume', 'results', 'ai_match', 'content', 'status', 'action', 'no_result_share' ],
			'capability' => 'view_burst_statistics',
		];
		return $config;
	}

	/**
	 * Map the search-terms datatable to the engagement tab for shared viewer access control.
	 *
	 * @param array<string, string> $map Datatable ID => tab slug.
	 * @return array<string, string> Map including the search-terms datatable.
	 */
	public function register_search_terms_tab_mapping( array $map ): array {
		$map['search-terms'] = 'engagement';
		return $map;
	}

	/**
	 * Provide search-term rows for the search-terms datatable endpoint.
	 *
	 * @param array|null $data The pre-data value (null to fall through to the default query).
	 * @param array      $args Arguments passed to get_datatables_data (includes id, date_start/date_end).
	 * @return array|null Rows for the search-terms datatable, otherwise the unchanged pre-data value.
	 */
	public function get_search_terms_datatable_data( ?array $data, array $args ): ?array {
		if ( ( $args['id'] ?? null ) !== 'search-terms' ) {
			return $data;
		}

		return $this->query_search_terms( $args, 0 );
	}

	/**
	 * Provide aggregated search-term data for the `search_terms` REST type.
	 *
	 * @param array  $data The pre-existing data (returned untouched for other types).
	 * @param string $type The requested data type.
	 * @param array  $args Normalized request args (includes date_start/date_end as unix timestamps).
	 * @return array Rows of { term, volume, results } for the search_terms type, otherwise $data.
	 */
	public function get_search_terms_data( array $data, string $type, array $args ): array {
		if ( $type !== 'search_terms' ) {
			return $data;
		}

		return $this->query_search_terms( $args );
	}

	/**
	 * Query the top search terms within a date range.
	 *
	 * Volume counts the recorded occurrences of each term; results is the
	 * largest result count seen for that term in the range. The ai_* fields
	 * describe the SmartMatch suggestions recorded at search time.
	 *
	 * @param array $args  Normalized request args with date_start/date_end.
	 * @param int   $limit Max rows to return; 0 means no limit.
	 * @return array<int, array{search_id: int, term: string, volume: int, results: int, no_result_count: int, no_result_share: float, ai_match: int|null, ai_shown: int, ai_none: int, ai_clicked: int, ai_click_rate: int|null, ai_post_id: int, ai_title: string, ai_url: string, ai_alternatives: int, status: string|null, action: string|null, content: string}>
	 */
	private function query_search_terms( array $args, int $limit = 100 ): array {
		$q = $this->searches_in_range_query( $args )
			->select(
				[
					's.search AS term',
					'ss.search_id',
					'COUNT(*) AS volume',
					'MAX(ss.result_count) AS results',
					'SUM(ss.result_count = 0) AS no_result_count',
					// Searches that showed a suggestion, and searches where the AI found nothing relevant.
					'SUM(ss.suggested_post_id > 0) AS ai_shown',
					'SUM(ss.suggested_post_id = 0) AS ai_none',
				]
			)
			->inner_join( 'burst_searches', 's.ID = ss.search_id', 's' )
			->group_by( 'ss.search_id, s.search' )
			->order_by( 'volume', 'DESC' );

		if ( $limit > 0 ) {
			$q->limit( $limit );
		}

		$rows = $this->run_searches_query( $q, 'search_terms', 'get' );
		if ( empty( $rows ) ) {
			return [];
		}

		$smartmatch_active = self::is_smartmatch_active();

		$rows = array_map(
			static function ( array $row ) use ( $smartmatch_active ): array {
				$volume          = (int) $row['volume'];
				$no_result_count = (int) ( $row['no_result_count'] ?? 0 );
				$no_result_share = $volume > 0 ? (float) ( $no_result_count / $volume ) : 0.0;
				$ai_shown        = (int) $row['ai_shown'];
				$results         = (int) $row['results'];

				$has_smartmatch = $smartmatch_active || $ai_shown > 0;
				$status_info    = self::compute_term_status( $results, $ai_shown, 0, $has_smartmatch );

				return [
					'search_id'       => (int) $row['search_id'],
					'term'            => (string) $row['term'],
					'volume'          => $volume,
					'results'         => $results,
					'no_result_count' => $no_result_count,
					'no_result_share' => $no_result_share,
					// Sort value for the AI match column.
					'ai_match'        => $ai_shown,
					'ai_shown'        => $ai_shown,
					'ai_none'         => (int) $row['ai_none'],
					'ai_clicked'      => 0,
					'ai_click_rate'   => null,
					'ai_post_id'      => 0,
					'ai_title'        => '',
					'ai_url'          => '',
					'ai_alternatives' => 0,
					'status'          => $status_info['status'],
					'action'          => $status_info['action'],
					'content'         => $status_info['action'] ?? $status_info['status'] ?? '',
				];
			},
			$rows
		);

		$rows = $this->add_top_suggestions( $rows, $args );

		// search_id is an internal key; the table only needs the term.
		return array_map(
			static function ( array $row ): array {
				unset( $row['search_id'] );
				return $row;
			},
			$rows
		);
	}

	/**
	 * Compute term recommendation status and action based on search results and SmartMatch metrics.
	 *
	 * @param int  $results           Max search result count.
	 * @param int  $ai_shown          Number of times SmartMatch suggested a page.
	 * @param int  $ai_clicked        Number of times the suggested page was visited next.
	 * @param bool $smartmatch_active Whether SmartMatch is active.
	 * @return array{status: ?string, action: ?string, click_rate: ?int}
	 */
	public static function compute_term_status( int $results, int $ai_shown, int $ai_clicked, bool $smartmatch_active ): array {
		if ( 0 < $results ) {
			return [
				'status'     => null,
				'action'     => null,
				'click_rate' => null,
			];
		}

		if ( ! $smartmatch_active || 0 === $ai_shown ) {
			return [
				'status'     => 'no_page',
				'action'     => 'write',
				'click_rate' => null,
			];
		}

		// When SmartMatch showed suggestions: threshold is at least 20 times shown to judge match quality.
		if ( self::MIN_SHOWN_FOR_STATUS > $ai_shown ) {
			return [
				'status'     => 'no_page',
				'action'     => 'write',
				'click_rate' => null,
			];
		}

		$click_rate = (int) round( ( $ai_clicked / $ai_shown ) * 100 );
		if ( self::WEAK_MATCH_CLICK_RATE > $click_rate ) {
			return [
				'status'     => 'weak_match',
				'action'     => 'improve',
				'click_rate' => $click_rate,
			];
		}

		return [
			'status'     => 'covered',
			'action'     => null,
			'click_rate' => $click_rate,
		];
	}

	/**
	 * Join condition that links a search hit (`st`) to the next non-search hit (`nxt`) in the same session.
	 *
	 * The search row is usually linked to the hit the visitor searched from, so
	 * the hit right after it is the search results page itself and is skipped.
	 * A correlated MIN(ID) is a seek on the session_id index per search row.
	 *
	 * @return string SQL condition for a join on burst_statistics aliased as `nxt`.
	 */
	public static function next_hit_join_sql(): string {
		global $wpdb;

		return "nxt.ID = ( SELECT MIN(n.ID) FROM {$wpdb->prefix}burst_statistics n WHERE n.session_id = st.session_id AND n.ID > st.ID AND n.page_type != 'search' )";
	}

	/**
	 * Attach the most-shown SmartMatch suggestion to each search-term row.
	 *
	 * Runs one grouped query for the returned terms only, and only when at least
	 * one row showed a suggestion, so sites without SmartMatch pay nothing extra.
	 *
	 * @param array<int, array<string, int|string|float|null>> $rows Search-term rows including search_id and ai_shown.
	 * @param array                                            $args Normalized request args with date_start/date_end and filters.
	 * @return array<int, array<string, int|string|float|null>> Rows with ai_post_id, ai_title, ai_url, click metrics, and status filled in.
	 */
	private function add_top_suggestions( array $rows, array $args ): array {
		$search_ids = [];
		foreach ( $rows as $row ) {
			if ( (int) $row['ai_shown'] > 0 ) {
				$search_ids[] = (int) $row['search_id'];
			}
		}

		if ( empty( $search_ids ) ) {
			return $rows;
		}

		$q = $this->searches_in_range_query( $args )
			->select(
				[
					'ss.search_id',
					'ss.suggested_post_id AS post_id',
					'COUNT(*) AS shown',
					'COALESCE( SUM(nxt.page_id = ss.suggested_post_id), 0 ) AS clicked',
				]
			)
			// Left join: a suggestion keeps counting as shown when its hit was archived or deleted,
			// as it did before the click count was added to this query.
			->left_join( 'burst_statistics', 'st.ID = ss.statistic_id', 'st' )
			->left_join( 'burst_statistics', self::next_hit_join_sql(), 'nxt' )
			->where_in( 'ss.search_id', $search_ids, '%d' )
			->where( 'ss.suggested_post_id', 0, '>', '%d' )
			->group_by( 'ss.search_id, ss.suggested_post_id' )
			->order_by( 'shown', 'DESC' );

		$suggestions = $this->run_searches_query( $q, 'search_terms_suggestions', 'get' );
		if ( empty( $suggestions ) ) {
			return $rows;
		}

		$posts = $this->get_suggested_posts( array_column( $suggestions, 'post_id' ) );

		// Rows arrive ordered by shown DESC, so the first existing post per term is the most shown.
		$by_search_id = [];
		foreach ( $suggestions as $suggestion ) {
			$post_id = (int) $suggestion['post_id'];
			if ( ! isset( $posts[ $post_id ] ) ) {
				continue;
			}
			$by_search_id[ (int) $suggestion['search_id'] ][] = [
				'post_id' => $post_id,
				'shown'   => (int) $suggestion['shown'],
				'clicked' => (int) $suggestion['clicked'],
			];
		}

		foreach ( $rows as $index => $row ) {
			$search_id   = (int) $row['search_id'];
			$suggestions = $by_search_id[ $search_id ] ?? [];
			if ( empty( $suggestions ) ) {
				continue;
			}

			$top_suggestion = $suggestions[0];
			$top_post_id    = $top_suggestion['post_id'];
			$top            = $posts[ $top_post_id ] ?? null;
			if ( ! is_array( $top ) ) {
				continue;
			}

			$ai_shown      = (int) $row['ai_shown'];
			$total_clicked = (int) array_sum( array_column( $suggestions, 'clicked' ) );
			// A stored suggestion proves SmartMatch ran for this term, whether or not it is active now.
			$status_info   = self::compute_term_status( (int) $row['results'], $ai_shown, $total_clicked, true );
			$ai_click_rate = $status_info['click_rate'];

			$rows[ $index ]['ai_post_id']      = $top_post_id;
			$rows[ $index ]['ai_title']        = $top['title'];
			$rows[ $index ]['ai_url']          = $top['url'];
			$rows[ $index ]['ai_alternatives'] = count( $suggestions ) - 1;
			$rows[ $index ]['ai_clicked']      = $total_clicked;
			$rows[ $index ]['ai_click_rate']   = $ai_click_rate;
			$rows[ $index ]['status']          = $status_info['status'];
			$rows[ $index ]['action']          = $status_info['action'];
			$rows[ $index ]['content']         = $status_info['action'] ?? $status_info['status'] ?? '';
		}

		return $rows;
	}

	/**
	 * Provide the suggestion history of one search term for the `search_term_suggestions` REST type.
	 *
	 * @param array  $data The pre-existing data (returned untouched for other types).
	 * @param string $type The requested data type.
	 * @param array  $args Normalized request args (term, date_start/date_end, filters).
	 * @return array Suggestion summary for the search_term_suggestions type, otherwise $data.
	 */
	public function get_search_term_suggestions_data( array $data, string $type, array $args ): array {
		if ( $type !== 'search_term_suggestions' ) {
			return $data;
		}

		return $this->query_search_term_suggestions( $args );
	}

	/**
	 * Summarize what SmartMatch showed for one search term within a date range.
	 *
	 * Clicked counts searches whose next pageview in the same session, skipping
	 * search result pages, was the suggested post. The search row is usually
	 * linked to the hit the visitor searched from, so the hit right after it is
	 * the search results page itself.
	 *
	 * @param array $args Normalized request args (term, date_start/date_end, filters).
	 * @return array{searches: int, shown: int, not_shown: int, ai_found_nothing: int, no_suggestion: int, rows: array<int, array{post_id: int, title: string, url: string, path: string, shown: int, clicked: int}>}
	 */
	private function query_search_term_suggestions( array $args ): array {
		$empty = [
			'searches'         => 0,
			'shown'            => 0,
			'not_shown'        => 0,
			'ai_found_nothing' => 0,
			'no_suggestion'    => 0,
			'rows'             => [],
		];

		$search_id = $this->get_search_id( (string) ( $args['term'] ?? '' ) );
		if ( $search_id === 0 ) {
			return $empty;
		}

		$totals_query = $this->searches_in_range_query( $args )
			->select(
				[
					'COUNT(*) AS searches',
					'COALESCE( SUM(ss.suggested_post_id > 0), 0 ) AS shown',
					'COALESCE( SUM(ss.suggested_post_id = 0), 0 ) AS ai_found_nothing',
					'COALESCE( SUM(ss.suggested_post_id IS NULL), 0 ) AS no_suggestion',
				]
			)
			->where( 'ss.search_id', $search_id, '=', '%d' );

		$totals = $this->run_searches_query( $totals_query, 'search_term_suggestion_totals', 'get_row' );
		if ( ! is_array( $totals ) || (int) $totals['searches'] === 0 ) {
			return $empty;
		}

		$rows_query = $this->searches_in_range_query( $args )
			->select(
				[
					'ss.suggested_post_id AS post_id',
					'COUNT(*) AS shown',
					'COALESCE( SUM(nxt.page_id = ss.suggested_post_id), 0 ) AS clicked',
				]
			)
			->inner_join( 'burst_statistics', 'st.ID = ss.statistic_id', 'st' )
			->left_join( 'burst_statistics', self::next_hit_join_sql(), 'nxt' )
			->where( 'ss.search_id', $search_id, '=', '%d' )
			->where( 'ss.suggested_post_id', 0, '>', '%d' )
			->group_by( 'ss.suggested_post_id' )
			->order_by( 'shown', 'DESC' );

		$suggestions = $this->run_searches_query( $rows_query, 'search_term_suggestion_rows', 'get' );
		$suggestions = is_array( $suggestions ) ? $suggestions : [];
		$posts       = $this->get_suggested_posts( array_column( $suggestions, 'post_id' ) );

		$rows = [];
		foreach ( $suggestions as $suggestion ) {
			$post_id = (int) $suggestion['post_id'];
			if ( ! isset( $posts[ $post_id ] ) ) {
				continue;
			}
			$rows[] = [
				'post_id' => $post_id,
				'title'   => $posts[ $post_id ]['title'],
				'url'     => $posts[ $post_id ]['url'],
				'path'    => $posts[ $post_id ]['path'],
				'shown'   => (int) $suggestion['shown'],
				'clicked' => (int) $suggestion['clicked'],
			];
		}

		$ai_found_nothing = (int) $totals['ai_found_nothing'];
		$no_suggestion    = (int) $totals['no_suggestion'];

		return [
			'searches'         => (int) $totals['searches'],
			'shown'            => (int) $totals['shown'],
			'not_shown'        => $ai_found_nothing + $no_suggestion,
			'ai_found_nothing' => $ai_found_nothing,
			'no_suggestion'    => $no_suggestion,
			'rows'             => $rows,
		];
	}

	/**
	 * Base query over the linked search rows in the requested date range and filters.
	 *
	 * Filters constrain the searches to statistics rows that match them. A correlated
	 * EXISTS stays scalable on all-time + filter queries and is dedup-safe for 1:many
	 * filter joins.
	 *
	 * @param array $args Normalized request args with date_start/date_end and filters.
	 * @return Query Query on burst_statistics_searches aliased as `ss`, without a SELECT list.
	 */
	private function searches_in_range_query( array $args ): Query {
		$start = isset( $args['date_start'] ) ? (int) $args['date_start'] : 0;
		$end   = isset( $args['date_end'] ) ? (int) $args['date_end'] : time();

		$q = Query::create()
			->from( 'burst_statistics_searches', 'ss' )
			->where( 'ss.statistic_id', null, 'IS NOT NULL' )
			->where_between( 'ss.created', $start, $end, '%d' );

		// Already prepared, so escape '%' to survive the outer prepare_sql() pass
		// (the query carries placeholder values).
		$filter_exists_sql = Statistics_Query::filtered_statistics_exists_sql( (array) ( $args['filters'] ?? [] ), $start, $end, 'ss.statistic_id' );
		if ( $filter_exists_sql !== '' ) {
			$q->where_raw( str_replace( '%', '%%', $filter_exists_sql ) );
		}

		return $q;
	}

	/**
	 * Run a search statistics query through the executor with the short result cache.
	 *
	 * @param Query  $q           The query to run.
	 * @param string $fingerprint Cache fingerprint for this query shape.
	 * @param string $method      wpdb method: 'get' or 'get_row'.
	 * @return array|null Result rows (ARRAY_A), a single row for get_row, or null.
	 */
	private function run_searches_query( Query $q, string $fingerprint, string $method ): ?array {
		$sql = $this->add_query_timeout_hint( $q->prepare_sql(), $this->resolve_query_timeout_ms( 'burst_query_timeout_ms', 'burst_query_timeout_ms_background' ) );

		$result = Query_Executor::create()
			->fingerprint( $fingerprint )
			->cache_ttl( 30 )
			->cache_group( 'burst_stats_query_results' )
			// Deleting a term changes the version, so a deleted term never comes back from the cache.
			->cache_salt( wp_cache_get_last_changed( self::CACHE_VERSION_GROUP ) )
			->single_flight( false )
			->run( $sql, $method, ARRAY_A );

		return is_array( $result ) ? $result : null;
	}

	/**
	 * Look up the id of a stored search term.
	 *
	 * @param string $term Sanitized search term.
	 * @return int The burst_searches ID, or 0 when the term is unknown.
	 */
	private function get_search_id( string $term ): int {
		if ( $term === '' ) {
			return 0;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->prefix}burst_searches WHERE search = %s LIMIT 1", $term ) );
	}

	/**
	 * Resolve title, url and path for suggested posts, skipping posts that no longer exist or that the current request may not see.
	 *
	 * Paths come from the page-url dictionary (see get_page_paths_by_post_id()),
	 * not from get_permalink(), which is unreliable on burst/v1 REST requests.
	 *
	 * @param array $post_ids Post ids.
	 * @return array<int, array{title: string, url: string, path: string}> Post id => display data.
	 */
	private function get_suggested_posts( array $post_ids ): array {
		$post_ids = array_values( array_unique( array_filter( array_map( 'intval', $post_ids ), static fn( int $id ): bool => $id > 0 ) ) );
		if ( empty( $post_ids ) ) {
			return [];
		}

		_prime_post_caches( $post_ids, false, false );
		$paths = $this->get_page_paths_by_post_id( $post_ids );

		$posts      = [];
		$visibility = Post_Visibility::create();
		foreach ( $post_ids as $post_id ) {
			$post = get_post( $post_id );
			// A post unpublished after it was suggested is only shown to users who may read it.
			if ( ! $post instanceof \WP_Post || ! $visibility->is_readable_post( $post ) ) {
				continue;
			}
			// A suggested post nobody visited yet has no dictionary row; fall back to its permalink.
			$url = ( $paths[ $post_id ] ?? '' ) !== '' ? home_url( $paths[ $post_id ] ) : (string) get_permalink( $post );

			$posts[ $post_id ] = [
				'title' => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
				'url'   => $url,
				'path'  => $paths[ $post_id ] ?? (string) wp_parse_url( $url, PHP_URL_PATH ),
			];
		}

		return $posts;
	}

	/**
	 * Register Search daily jobs.
	 *
	 * @param array<string, array{callback: callable, weight?: string, order?: int}> $jobs Registered daily jobs.
	 * @return array<string, array{callback: callable, weight?: string, order?: int}>
	 */
	public function register_daily_jobs( array $jobs ): array {
		$jobs['cleanup_pending_searches'] = [
			'callback' => [ $this, 'cleanup_pending_searches' ],
			'weight'   => 'light',
			'order'    => 100,
		];
		return $jobs;
	}

	/**
	 * Delete pending search rows (statistic_id IS NULL) older than one hour.
	 * Hooked to `burst_daily`.
	 */
	public function cleanup_pending_searches(): void {
		global $wpdb;

		if ( ! $this->table_exists( 'burst_statistics_searches' ) ) {
			return;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}burst_statistics_searches
				WHERE statistic_id IS NULL AND created < %d",
				time() - HOUR_IN_SECONDS
			)
		);
		// phpcs:enable
	}

	/**
	 * Schemas of the search tables, read by the installers and the schema check.
	 *
	 * @return array<string, array{columns: string, indexes?: array<int, string[]>}>
	 */
	protected function get_schema_definition(): array {
		return [
			'burst_searches'            => [
				'columns' => '
            `ID` int NOT NULL AUTO_INCREMENT,
            `search` varchar(191) NOT NULL,
            PRIMARY KEY (ID),
            UNIQUE KEY search_unique (search)
        ',
			],
			'burst_statistics_searches' => [
				'columns' => '
            `ID` int NOT NULL AUTO_INCREMENT,
            `statistic_id` int,
            `search_id` int NOT NULL,
            `result_count` int NOT NULL DEFAULT 0,
            `created` int NOT NULL DEFAULT 0,
            `suggested_post_id` int NULL DEFAULT NULL,
            PRIMARY KEY (ID),
            UNIQUE KEY statistic_search_unique (statistic_id, search_id)
        ',
				'indexes' => [
					[ 'statistic_id' ],
					[ 'search_id' ],
					[ 'created' ],
					[ 'suggested_post_id' ],
				],
			],
		];
	}

	/**
	 * Install searches table
	 */
	public function install_searches_table(): void {
		$this->install_schema( [ 'burst_searches' ] );
	}

	/**
	 * Install statistics ↔ searches table
	 */
	public function install_statistics_searches_table(): void {
		$this->install_schema( [ 'burst_statistics_searches' ] );
	}
}
