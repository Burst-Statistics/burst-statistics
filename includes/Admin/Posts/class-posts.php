<?php
namespace Burst\Admin\Posts;

use Burst\Traits\Database_Helper;
use Burst\Traits\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Posts {
	use Database_Helper;
	use Helper;

	/**
	 * Map of primed post IDs per range key "{blog_id}:{start}:{end}".
	 *
	 * @var array<string, array<int, bool>>
	 */
	private array $primed_post_ids = [];

	private array $time_range_options = [];
	private string $default_option    = '30_days';
	/**
	 * Initialize the posts class
	 */
	public function init(): void {
		add_action( 'admin_init', [ $this, 'add_burst_admin_columns' ], 1 );
		add_action( 'pre_get_posts', [ $this, 'posts_orderby_total_pageviews' ], 1 );
		add_action( 'load-edit.php', [ $this, 'add_screen_options' ] );
		add_filter( 'init', [ $this, 'load_screen_options' ], 10 );
		add_filter( 'init', [ $this, 'save_screen_option' ], 10 );
	}

	/**
	 * Load screen options for Burst.
	 */
	public function load_screen_options(): void {
		$this->time_range_options = [
			'today'    => __( 'Today', 'burst-statistics' ),
			'7_days'   => __( '7 days', 'burst-statistics' ),
			'30_days'  => __( '30 days', 'burst-statistics' ),
			'3_months' => __( '3 months', 'burst-statistics' ),
			'1_year'   => __( '1 year', 'burst-statistics' ),
			'all_time' => __( 'All time', 'burst-statistics' ),
		];
	}

	/**
	 * Sanitize the time range string.
	 */
	private function sanitize_time_range( string $time_range ): string {
		$keys = array_keys( $this->time_range_options );
		if ( ! in_array( $time_range, $keys, true ) ) {
			return $this->default_option;
		}
		return $time_range;
	}

	/**
	 * Save our screen option.
	 */
	public function save_screen_option(): void {
		if ( isset( $_POST['burst_pageviews_timerange'] ) ) {

			check_admin_referer( 'screen-options-nonce', 'screenoptionnonce' );
			update_user_meta(
				get_current_user_id(),
				'burst_pageviews_timerange',
				$this->sanitize_time_range( sanitize_text_field( wp_unslash( $_POST['burst_pageviews_timerange'] ) ) )
			);
		}
	}
	/**
	 * Add screen options for pageview timerange
	 *
	 * @since 1.1
	 */
	public function add_screen_options(): void {
		$screen = get_current_screen();
		if ( is_null( $screen ) || ! in_array( $screen->post_type, $this->get_burst_column_post_types(), true ) ) {
			return;
		}

		if ( ! $this->user_can_view() ) {
			return;
		}

		add_screen_option(
			'burst_pageviews_timerange',
			[
				'label'   => __( 'Pageviews date range', 'burst-statistics' ),
				'default' => '30_days',
				'option'  => 'burst_pageviews_timerange',
			]
		);
		add_filter( 'screen_settings', [ $this, 'add_timerange_dropdown' ], 10, 2 );
	}

	/**
	 * Add time range dropdown to screen options.
	 *
	 * @param string|null $settings Screen settings HTML.
	 * @param \WP_Screen  $screen Current screen object.
	 * @return string Modified screen settings HTML.
	 */
	public function add_timerange_dropdown( ?string $settings, \WP_Screen $screen ): string {
		if ( ! in_array( $screen->post_type, $this->get_burst_column_post_types(), true ) ) {
			return $settings;
		}

		if ( ! $this->user_can_view() ) {
			return $settings;
		}

		$timerange      = $this->get_selected_timerange();
		$dropdown_html  = '<fieldset class="burst-pageviews-timerange">';
		$dropdown_html .= '<legend>' . esc_html__( 'Pageviews time range', 'burst-statistics' ) . '</legend>';
		$dropdown_html .= '<select name="burst_pageviews_timerange" id="burst-pageviews-timerange">';

		foreach ( $this->time_range_options as $value => $label ) {
			$selected       = selected( $timerange, $value, false );
			$dropdown_html .= sprintf(
				'<option value="%s" %s>%s</option>',
				esc_attr( $value ),
				$selected,
				esc_html( $label )
			);
		}

		$dropdown_html .= '</select>';
		$dropdown_html .= '</fieldset>';

		return $settings . $dropdown_html;
	}

	/**
	 * Get the selected time range
	 */
	private function get_selected_timerange(): string {
		return $this->sanitize_time_range( get_user_meta( get_current_user_id(), 'burst_pageviews_timerange', true ) );
	}

	/**
	 * Get start timestamp based on timerange
	 */
	private function get_start_timestamp( string $time_range ): int {
		$start_of_today = self::convert_date_to_unix( gmdate( 'Y-m-d', strtotime( 'today' ) ) . ' 00:00:00' );
		switch ( $time_range ) {
			case 'today':
				return $start_of_today;
			case '7_days':
				return $start_of_today - WEEK_IN_SECONDS;
			case '3_months':
				return $start_of_today - 3 * MONTH_IN_SECONDS;
			case '1_year':
				return $start_of_today - YEAR_IN_SECONDS;
			case 'all_time':
				// earliest possible start timestamp, is date of burs release.
				$first_burst_release = 1640995200;
				return get_option( 'burst_activation_time', $first_burst_release );
			default:
				return $start_of_today - 30 * DAY_IN_SECONDS;
		}
	}

	/**
	 * Get start timestamp based on timerange
	 */
	private function get_end_timestamp( string $time_range ): int {
		$start_of_today = self::convert_date_to_unix( gmdate( 'Y-m-d', strtotime( 'today' ) ) . ' 00:00:00' );
		switch ( $time_range ) {
			case 'today':
				return time();
			case '7_days':
			case '3_months':
			case '1_year':
			case 'all_time':
			default:
				return $start_of_today;
		}
	}

	/**
	 * Get burst column post types
	 */
	private function get_burst_column_post_types(): array {
		return apply_filters(
			'burst_column_post_types',
			get_post_types( [ 'public' => true ] )
		);
	}

	/**
	 * Add counts column
	 *
	 * @since 1.1
	 */
	public function add_admin_column( string $column_name, string $column_title, string $post_type, bool $sortable, callable $cb ): void {
		// Add column.
		add_filter(
			'manage_' . $post_type . '_posts_columns',
			function ( $columns ) use ( $column_name, $column_title ) {
				$columns[ $column_name ] = $column_title;

				return $columns;
			}
		);

		add_action(
			'admin_head',
			function (): void {
				if ( get_current_screen()->post_type === 'product' ) {
					echo '<style>
			.wp-list-table .column-pageviews {
				width: 14%;
			}
		</style>';
				}
			}
		);

		// Add column content.
		add_action(
			'manage_' . $post_type . '_posts_custom_column',
			function ( $column, $post_id ) use ( $column_name, $cb ): void {
				if ( $column_name === $column ) {
					$cb( $post_id );
				}
			},
			10,
			2
		);

		// Add sortable column.
		if ( $sortable ) {
			add_filter(
				'manage_edit-' . $post_type . '_sortable_columns',
				function ( $columns ) use ( $column_name ) {
					$columns[ $column_name ] = $column_name;

					return $columns;
				}
			);
		}
	}

	/**
	 * Function to add pageviews column to post table
	 *
	 * @since 1.1
	 */
	public function add_burst_admin_columns(): void {
		if ( ! $this->user_can_view() ) {
			return;
		}

		$burst_column_post_types = $this->get_burst_column_post_types();
		$time_range              = $this->get_selected_timerange();
		$start                   = $this->get_start_timestamp( $time_range );
		$end                     = $this->get_end_timestamp( $time_range );

		$time_range_label = $this->time_range_options[ $time_range ];
		foreach ( $burst_column_post_types as $post_type ) {
			$this->add_admin_column(
				'pageviews',
				'<span title="' . esc_attr( $this->get_column_title( $time_range ) ) . '">' . __( 'Pageviews', 'burst-statistics' ) . ' </span>',
				$post_type,
				true,
				function ( $post_id ) use ( $start, $end ): void {
					$this->prime_list_table_pageviews( $start, $end, (int) $post_id );
					$page_views = Post_Pageviews_Lookup::get_post_pageviews( (int) $post_id, $start, $end );
					echo esc_html( $this->format_number_short( $page_views ) );
					do_action( 'burst_posts_pageviews_column_after', (int) $post_id, $start, $end );
				}
			);
		}
	}

	/**
	 * Get column title based on time range
	 */
	private function get_column_title( string $time_range ): string {
		switch ( $time_range ) {
			case 'today':
				return __( 'Total number of pageviews for today.', 'burst-statistics' );
			case '7_days':
				return __( 'Total number of pageviews of the past 7 days.', 'burst-statistics' );
			case '3_months':
				return __( 'Total number of pageviews of the past 3 months.', 'burst-statistics' );
			case '1_year':
				return __( 'Total number of pageviews of the past year.', 'burst-statistics' );
			case 'all_time':
				return __( 'Total number of pageviews, all time.', 'burst-statistics' );
			default:
				return __( 'Total number of pageviews of the past 30 days.', 'burst-statistics' );
		}
	}

	/**
	 * Hook pageviews ordering via posts_clauses so filters stay scoped to the main query.
	 */
	public function posts_orderby_total_pageviews( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || ! $this->user_can_view() ) {
			return;
		}

		if ( 'pageviews' === $query->get( 'orderby' ) && $this->table_exists( 'burst_statistics' ) ) {
			add_filter( 'posts_clauses', [ $this, 'orderby_pageviews_clauses' ], 20, 2 );
			add_filter( 'posts_request', [ $this, 'add_orderby_posts_request_timeout' ], 20, 2 );
		}
	}

	/**
	 * Inject statement timeout hint onto the main WP_Query when sorting by pageviews.
	 */
	public function add_orderby_posts_request_timeout( string $sql, \WP_Query $query ): string {
		if ( ! is_admin() || ! $query->is_main_query() || 'pageviews' !== $query->get( 'orderby' ) ) {
			return $sql;
		}

		remove_filter( 'posts_request', [ $this, 'add_orderby_posts_request_timeout' ], 20 );

		$timeout_ms = $this->resolve_query_timeout_ms( 'burst_query_timeout_ms', 'burst_query_timeout_ms_background' );
		return $this->add_query_timeout_hint( $sql, $timeout_ms );
	}

	/**
	 * Apply pageview join, select, groupby, and orderby clauses only when the active
	 * WP_Query is the main query sorting by pageviews.
	 *
	 * Scoping inside posts_clauses prevents leaking into nested secondary WP_Query calls
	 * or persisting when a query uses fields => 'ids' / 'id=>parent' (which skips the_posts).
	 *
	 * @param array<string, string> $clauses Query SQL clauses.
	 * @return array<string, string>
	 */
	public function orderby_pageviews_clauses( array $clauses, \WP_Query $query ): array {
		if ( ! is_admin() || ! $query->is_main_query() || 'pageviews' !== $query->get( 'orderby' ) || ! $this->user_can_view() ) {
			return $clauses;
		}

		if ( ! $this->table_exists( 'burst_statistics' ) || false !== strpos( (string) ( $clauses['join'] ?? '' ), ' burst_stats ' ) ) {
			return $clauses;
		}

		remove_filter( 'posts_clauses', [ $this, 'orderby_pageviews_clauses' ], 20 );

		$clauses['join']    = $this->join_pageviews_table( (string) ( $clauses['join'] ?? '' ), $query );
		$clauses['fields']  = $this->select_pageviews_field( (string) ( $clauses['fields'] ?? '' ) );
		$clauses['orderby'] = $this->orderby_pageviews( (string) ( $clauses['orderby'] ?? '' ), $query );
		$clauses['groupby'] = $this->groupby_post_id( (string) ( $clauses['groupby'] ?? '' ) );

		return $clauses;
	}

	/**
	 * Join the pageviews for the ordering
	 */
	public function join_pageviews_table( string $join, ?\WP_Query $query = null ): string {
		global $wpdb, $wp_query;

		if ( ! $this->table_exists( 'burst_statistics' ) ) {
			return $join;
		}

		$target_query = $query instanceof \WP_Query ? $query : $wp_query;
		$timerange    = $this->get_selected_timerange();
		$start        = $this->get_start_timestamp( $timerange );
		$end          = $this->get_end_timestamp( $timerange );
		$post_types   = $this->normalize_query_post_types( $target_query );

		if ( ! $this->table_exists( 'burst_page_urls' ) ) {
			return $join . $this->build_positive_only_join_sql( $start, $end, $post_types, $target_query );
		}

		$dict_table       = $wpdb->prefix . 'burst_page_urls';
		$negative_to_post = Post_Pageviews_Lookup::get_archive_negative_page_map( $post_types, $target_query );
		$case_clauses     = [];
		$case_params      = [];
		foreach ( $negative_to_post as $negative_page_id => $target_post_id ) {
			$case_clauses[] = 'WHEN raw_stats.page_id = %d THEN %d';
			$case_params[]  = (int) $negative_page_id;
			$case_params[]  = (int) $target_post_id;
		}

		$extra_when_sql = ! empty( $case_clauses ) ? ' ' . implode( ' ', $case_clauses ) : '';

		// Restrict burst_statistics aggregation to candidate post IDs and associated negative IDs.
		$where_params  = [];
		$where_clauses = [];

		$post__in = $target_query instanceof \WP_Query
			? array_values(
				array_filter(
					array_map( 'intval', (array) $target_query->get( 'post__in' ) ),
					static function ( int $id ): bool {
						return $id > 0;
					}
				)
			)
			: [];

		if ( ! empty( $post__in ) ) {
			$in_placeholders = implode( ',', array_fill( 0, count( $post__in ), '%d' ) );
			$positive_where  = "( raw_stats_table.page_id IN ({$in_placeholders}) OR ( raw_stats_table.page_id < 0 AND raw_stats_table.page_id IN ( SELECT -ID FROM {$dict_table} WHERE page_id IN ({$in_placeholders}) ) ) )";
			$where_params    = array_merge( $where_params, $post__in, $post__in );
		} elseif ( in_array( 'any', $post_types, true ) ) {
			$positive_where = "( raw_stats_table.page_id > 0 OR ( raw_stats_table.page_id < 0 AND raw_stats_table.page_id IN ( SELECT -ID FROM {$dict_table} WHERE page_id > 0 ) ) )";
		} else {
			$type_placeholders  = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
			$post_type_subquery = "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ({$type_placeholders})";
			$positive_where     = "( ( raw_stats_table.page_id > 0 AND raw_stats_table.page_id IN ({$post_type_subquery}) ) OR ( raw_stats_table.page_id < 0 AND raw_stats_table.page_id IN ( SELECT -ID FROM {$dict_table} WHERE page_id > 0 AND page_id IN ({$post_type_subquery}) ) ) )";
			$where_params       = array_merge( $where_params, $post_types, $post_types );
		}

		$neg_ids = array_map( 'intval', array_keys( $negative_to_post ) );
		if ( ! empty( $neg_ids ) ) {
			$neg_placeholders = implode( ',', array_fill( 0, count( $neg_ids ), '%d' ) );
			$where_clauses[]  = "( ({$positive_where}) OR raw_stats_table.page_id IN ({$neg_placeholders}) )";
			$where_params     = array_merge( $where_params, $neg_ids );
		} else {
			$where_clauses[] = "({$positive_where})";
		}

		if ( $start > 0 ) {
			$where_clauses[] = 'raw_stats_table.time >= %d AND raw_stats_table.time <= %d';
			$where_params[]  = $start;
			$where_params[]  = $end;
		}

		$stats_where_sql = implode( ' AND ', $where_clauses );
		$params          = array_merge( $case_params, $where_params );

		$subquery_sql = " LEFT JOIN (
			SELECT mapped.resolved_page_id AS page_id, SUM(mapped.raw_count) AS pageview_count
			FROM (
				SELECT
					CASE
						WHEN raw_stats.page_id > 0 THEN raw_stats.page_id
						WHEN dict.page_id > 0 THEN dict.page_id{$extra_when_sql}
						ELSE 0
					END AS resolved_page_id,
					raw_stats.raw_count
				FROM (
					SELECT page_id, COUNT(*) AS raw_count
					FROM {$wpdb->prefix}burst_statistics raw_stats_table
					WHERE {$stats_where_sql}
					GROUP BY page_id
				) raw_stats
				LEFT JOIN {$wpdb->prefix}burst_page_urls dict ON dict.ID = -raw_stats.page_id
			) mapped
			WHERE mapped.resolved_page_id > 0
			GROUP BY mapped.resolved_page_id
		) burst_stats ON {$wpdb->posts}.ID = burst_stats.page_id";

		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- dynamic CASE and WHERE placeholders match $params exactly.
			$join .= (string) $wpdb->prepare( $subquery_sql, $params );
		} else {
			$join .= $subquery_sql;
		}

		return $join;
	}

	/**
	 * Build fallback LEFT JOIN subquery when burst_page_urls is unavailable.
	 *
	 * @param int                $start      Start timestamp.
	 * @param int                $end        End timestamp.
	 * @param array<int, string> $post_types Target query post types.
	 * @param \WP_Query|null     $query      Target query instance.
	 */
	private function build_positive_only_join_sql( int $start, int $end, array $post_types, ?\WP_Query $query = null ): string {
		global $wpdb;

		$post__in = $query instanceof \WP_Query
			? array_values(
				array_filter(
					array_map( 'intval', (array) $query->get( 'post__in' ) ),
					static function ( int $id ): bool {
						return $id > 0;
					}
				)
			)
			: [];

		$where_clauses = [ 'page_id > 0' ];
		$params        = [];

		if ( ! empty( $post__in ) ) {
			$in_placeholders = implode( ',', array_fill( 0, count( $post__in ), '%d' ) );
			$where_clauses[] = "page_id IN ({$in_placeholders})";
			$params          = array_merge( $params, $post__in );
		} elseif ( ! in_array( 'any', $post_types, true ) ) {
			$type_placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
			$where_clauses[]   = "page_id IN ( SELECT ID FROM {$wpdb->posts} WHERE post_type IN ({$type_placeholders}) )";
			$params            = array_merge( $params, $post_types );
		}

		if ( $start > 0 ) {
			$where_clauses[] = 'time >= %d AND time <= %d';
			$params[]        = $start;
			$params[]        = $end;
		}

		$where_sql = implode( ' AND ', $where_clauses );
		$sql       = " LEFT JOIN (
			SELECT page_id, COUNT(*) AS pageview_count
			FROM {$wpdb->prefix}burst_statistics
			WHERE {$where_sql}
			GROUP BY page_id
		) burst_stats ON {$wpdb->posts}.ID = burst_stats.page_id";

		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			return (string) $wpdb->prepare( $sql, $params );
		}

		return $sql;
	}

	/**
	 * Normalize a WP_Query post_type var into a clean array of post type slugs.
	 *
	 * @return array<int, string>
	 */
	private function normalize_query_post_types( ?\WP_Query $query ): array {
		$raw_post_type = $query instanceof \WP_Query ? $query->get( 'post_type' ) : 'post';
		if ( is_array( $raw_post_type ) ) {
			$post_types = array_values(
				array_filter(
					array_map( 'sanitize_key', $raw_post_type ),
					static function ( string $type ): bool {
						return '' !== $type;
					}
				)
			);

			return ! empty( $post_types ) ? $post_types : [ 'post' ];
		}

		$post_type = sanitize_key( (string) $raw_post_type );
		return '' !== $post_type ? [ $post_type ] : [ 'post' ];
	}

	/**
	 * Prime per-request pageview cache for post IDs visible in the current admin list view.
	 *
	 * Batches all visible rows using the real per_page screen option, and primes the
	 * next window when a rendered row misses cache (e.g. hierarchical post tables).
	 *
	 * @param int $start           Start timestamp.
	 * @param int $end             End timestamp.
	 * @param int $trigger_post_id Post ID currently being rendered in a table row.
	 */
	private function prime_list_table_pageviews( int $start, int $end, int $trigger_post_id = 0 ): void {
		$range_key = get_current_blog_id() . ":{$start}:{$end}";
		if ( $trigger_post_id > 0 && isset( $this->primed_post_ids[ $range_key ][ $trigger_post_id ] ) ) {
			return;
		}

		global $wp_query;
		if ( ! ( $wp_query instanceof \WP_Query ) || ! is_array( $wp_query->posts ) || empty( $wp_query->posts ) ) {
			return;
		}

		$all_ids = [];
		foreach ( $wp_query->posts as $listed_post ) {
			// Hierarchical post types (e.g. pages on edit.php?post_type=page) use
			// fields => 'id=>parent', populating $wp_query->posts with stdClass{ID}.
			if ( is_object( $listed_post ) && property_exists( $listed_post, 'ID' ) && (int) $listed_post->ID > 0 ) {
				$all_ids[] = (int) $listed_post->ID;
			} elseif ( is_numeric( $listed_post ) && (int) $listed_post > 0 ) {
				$all_ids[] = (int) $listed_post;
			}
		}

		$all_ids = array_values( array_unique( $all_ids ) );
		if ( empty( $all_ids ) ) {
			return;
		}

		// Determine batch size from the active screen per_page option or query posts_per_page.
		$batch_limit = 20;
		if ( function_exists( 'get_current_screen' ) ) {
			$screen = get_current_screen();
			if ( $screen instanceof \WP_Screen && ! empty( $screen->post_type ) ) {
				$per_page = (int) get_user_option( "edit_{$screen->post_type}_per_page" );
				if ( $per_page > 0 ) {
					$batch_limit = $per_page;
				}
			}
		}

		if ( $batch_limit <= 20 ) {
			$query_per_page = (int) $wp_query->get( 'posts_per_page' );
			if ( $query_per_page > 0 ) {
				$batch_limit = max( $batch_limit, $query_per_page );
			}
		}

		// When visible items exceed the batch limit, prime the window containing the trigger post ID.
		$source_ids = $all_ids;
		$post_ids   = $all_ids;
		if ( count( $all_ids ) > $batch_limit ) {
			$cached_visible = [];
			foreach ( $all_ids as $candidate_id ) {
				if ( false !== wp_cache_get( $candidate_id, 'posts' ) || $candidate_id === $trigger_post_id ) {
					$cached_visible[] = $candidate_id;
				}
			}

			if ( ! empty( $cached_visible ) ) {
				$source_ids = $cached_visible;
			}

			$trigger_idx = $trigger_post_id > 0 ? array_search( $trigger_post_id, $source_ids, true ) : 0;
			$offset      = false !== $trigger_idx ? (int) $trigger_idx : 0;
			if ( $offset + $batch_limit > count( $source_ids ) ) {
				$offset = max( 0, count( $source_ids ) - $batch_limit );
			}
			$post_ids = array_slice( $source_ids, $offset, $batch_limit );
		}

		if ( function_exists( '_prime_post_caches' ) && count( $post_ids ) <= 100 ) {
			_prime_post_caches( $post_ids, false, false );
		}

		if ( ! isset( $this->primed_post_ids[ $range_key ] ) ) {
			$this->primed_post_ids[ $range_key ] = [];
		}
		foreach ( $post_ids as $pid ) {
			$this->primed_post_ids[ $range_key ][ $pid ] = true;
		}

		Post_Pageviews_Lookup::get_posts_pageviews_batch( $post_ids, $start, $end );
	}

	/**
	 * Select the pageviews for the ordering.
	 */
	public function select_pageviews_field( string $fields ): string {
		$fields .= ', COALESCE(burst_stats.pageview_count, 0) as pageviews';
		return $fields;
	}

	/**
	 * Actual ordering.
	 */
	public function orderby_pageviews( string $orderby, ?\WP_Query $query = null ): string {
		global $wp_query;
		$target_query = $query instanceof \WP_Query ? $query : $wp_query;
		if ( $target_query instanceof \WP_Query && 'pageviews' === $target_query->get( 'orderby' ) ) {
			$order   = 'ASC' === $target_query->get( 'order' ) ? 'ASC' : 'DESC';
			$orderby = "pageviews $order";
		}
		return $orderby;
	}

	/**
	 * Group by for ordering.
	 */
	public function groupby_post_id( string $groupby ): string {
		global $wpdb;
		if ( empty( $groupby ) ) {
			$groupby = "{$wpdb->posts}.ID";
		}
		return $groupby;
	}
}
