<?php
namespace Burst\Admin\Year_In_Review;

use Burst\Admin\Database\Query_Executor;
use Burst\Admin\Statistics\Statistics_Query;
use Burst\Traits\Database_Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Shared plumbing for the classes that count the sections of a year in review:
 * running queries through Burst's executor, refusing failed results and naming
 * pages. The free sections and the Pro sections both extend it.
 */
abstract class Year_In_Review_Queries {
	use Database_Helper;

	/**
	 * Pages that are plumbing rather than content, left out of the top pages.
	 */
	protected const UTILITY_PAGES = '#/(cart|checkout|my-account|order-received|wp-login)(/|$)#';

	/**
	 * Fetch all rows of a statistics query, or throw when it failed.
	 *
	 * @param Statistics_Query $query The query to run.
	 * @return array<int, array<string, mixed>>
	 * @throws Year_In_Review_Query_Failed When the query failed or timed out.
	 */
	protected function fetch_rows( Statistics_Query $query ): array {
		$rows = $query->fetch( ARRAY_A );
		if ( $query->failed() ) {
			throw new Year_In_Review_Query_Failed( esc_html( $query->get_id() ) );
		}
		return $rows;
	}

	/**
	 * Fetch the first row of a statistics query, or throw when it failed.
	 *
	 * @param Statistics_Query $query The query to run.
	 * @return array<string, mixed>
	 * @throws Year_In_Review_Query_Failed When the query failed or timed out.
	 */
	protected function fetch_one( Statistics_Query $query ): array {
		$row = $query->fetch_row( ARRAY_A );
		if ( $query->failed() ) {
			throw new Year_In_Review_Query_Failed( esc_html( $query->get_id() ) );
		}
		return is_array( $row ) ? $row : [];
	}

	/**
	 * Run hand-written SQL that Statistics_Query cannot express, with Burst's
	 * timeout and without the result cache: it runs once, from cron.
	 *
	 * @param string $fingerprint Name of the query, for the query stats.
	 * @param string $sql         Prepared SQL.
	 * @param string $method      One of get, get_row or get_var.
	 * @return array<int|string, mixed>|string|int|float|null Rows for get, a row for get_row, a value for get_var.
	 * @throws Year_In_Review_Query_Failed When the query failed or timed out.
	 */
	protected function run_sql( string $fingerprint, string $sql, string $method = 'get' ): array|string|int|float|null {
		$timeout  = $this->resolve_query_timeout_ms( 'burst_query_timeout_ms', 'burst_query_timeout_ms_background' );
		$executor = Query_Executor::create()
			->fingerprint( 'year_in_review_' . $fingerprint )
			->cache_ttl( 0 )
			->timeout_ms( $timeout );
		$result   = $executor->run( $this->add_query_timeout_hint( $sql, $timeout ), $method, ARRAY_A );
		if ( $executor->failed ) {
			throw new Year_In_Review_Query_Failed( esc_html( $fingerprint ) );
		}
		if ( 'get' === $method ) {
			return is_array( $result ) ? $result : [];
		}
		return $result;
	}

	/**
	 * Sources kept per year: enough for the top sources, the rising source and
	 * the best converting one, without loading a long tail into PHP.
	 */
	private const SOURCE_ROWS = 2000;

	/**
	 * Visits per source over the year, the SOURCE_ROWS sources with the most
	 * visits first, with the visits of the first and the last quarter. Shares
	 * need the full totals: see source_categories().
	 *
	 * The sources and the sales sections both read this, so it is kept for
	 * the rest of the run instead of scanning the year twice.
	 *
	 * @param Year_In_Review_Period $period The year.
	 * @return array<int, array{source: string, source_category: string, sessions: int, early: int, late: int}>
	 * @throws Year_In_Review_Query_Failed When the query failed.
	 */
	protected function source_rows( Year_In_Review_Period $period ): array {
		static $cache = [];
		if ( isset( $cache[ $period->year ] ) ) {
			return $cache[ $period->year ];
		}
		global $wpdb;
		$quarter = (int) ( ( $period->end - $period->start ) / 4 );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name is a fixed Burst table.
		$rows = (array) $this->run_sql(
			'sources',
			$wpdb->prepare(
				"SELECT source, source_category, COUNT(*) AS sessions, SUM(start_time < %d) AS early, SUM(start_time >= %d) AS late
				FROM {$this->table( 'sessions' )} WHERE start_time BETWEEN %d AND %d
				GROUP BY source, source_category ORDER BY sessions DESC LIMIT %d",
				$period->start + $quarter,
				$period->end - $quarter,
				$period->start,
				$period->end,
				self::SOURCE_ROWS
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$cache[ $period->year ] = array_map(
			static fn( array $row ): array => [
				'source'          => (string) $row['source'],
				'source_category' => (string) $row['source_category'],
				'sessions'        => (int) $row['sessions'],
				'early'           => (int) $row['early'],
				'late'            => (int) $row['late'],
			],
			$rows
		);
		return $cache[ $period->year ];
	}

	/**
	 * Visits per source category over the year, all sessions counted.
	 *
	 * @param Year_In_Review_Period $period The year.
	 * @return array<string, int> Visits by category, most first.
	 * @throws Year_In_Review_Query_Failed When the query failed.
	 */
	protected function source_categories( Year_In_Review_Period $period ): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name is a fixed Burst table.
		$rows = (array) $this->run_sql(
			'source_categories',
			$wpdb->prepare(
				"SELECT source_category, COUNT(*) AS sessions FROM {$this->table( 'sessions' )}
				WHERE start_time BETWEEN %d AND %d GROUP BY source_category ORDER BY sessions DESC",
				$period->start,
				$period->end
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$categories = [];
		foreach ( $rows as $row ) {
			$category                = $this->source_of( $row )['category'];
			$categories[ $category ] = ( $categories[ $category ] ?? 0 ) + (int) $row['sessions'];
		}
		arsort( $categories );
		return $categories;
	}

	/**
	 * The prefixed name of a Burst table.
	 *
	 * @param string $name Table name without the prefix, e.g. sessions.
	 */
	protected function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'burst_' . $name;
	}

	/**
	 * Whether a tracked url is plumbing, such as the cart or checkout.
	 *
	 * @param string $url The tracked page url.
	 */
	protected function is_utility_page( string $url ): bool {
		return 1 === preg_match( self::UTILITY_PAGES, $url );
	}

	/**
	 * A readable title for a tracked url.
	 *
	 * The story can be downloaded as an image and passed around, so only a
	 * public post lends its title. Other urls get a title from their slug.
	 *
	 * @param string $url The tracked page url, a path.
	 */
	protected function page_title( string $url ): string {
		if ( '' === $url || '/' === $url ) {
			return '/';
		}
		$post_id = url_to_postid( home_url( $url ) );
		if ( $post_id > 0 && is_post_publicly_viewable( $post_id ) ) {
			$title = get_the_title( $post_id );
			if ( '' !== $title ) {
				return html_entity_decode( $title, ENT_QUOTES );
			}
		}
		$slug = basename( untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
		return '' === $slug ? $url : ucwords( str_replace( [ '-', '_' ], ' ', $slug ) );
	}

	/**
	 * A source as the dashboard shows it: the name and its category.
	 *
	 * @param array<string, mixed> $row A row with source and source_category.
	 * @return array{name: string, category: string}
	 */
	protected function source_of( array $row ): array {
		$category = (string) ( $row['source_category'] ?? '' );
		return [
			'name'     => (string) ( $row['source'] ?? '' ),
			'category' => '' === $category ? 'direct' : $category,
		];
	}
}
