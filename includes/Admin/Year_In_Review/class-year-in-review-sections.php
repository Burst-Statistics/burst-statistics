<?php
namespace Burst\Admin\Year_In_Review;

use Burst\Admin\Statistics\Statistics_Query;
use Burst\Admin\Statistics\Visitor_Bitmaps;
use function Burst\burst_loader;

defined( 'ABSPATH' ) || exit;

/**
 * The sections every site gets: the year's traffic, its biggest day and its
 * top pages. Totals come from Statistics_Query, so they match the dashboard.
 */
class Year_In_Review_Sections extends Year_In_Review_Queries {
	/**
	 * Register the free sections.
	 *
	 * @param array<string, array{callback: callable, order: int}> $sections Registered sections.
	 * @return array<string, array{callback: callable, order: int}>
	 */
	public function register( array $sections ): array {
		$sections['traffic']  = [
			'callback' => [ $this, 'traffic' ],
			'order'    => 10,
		];
		$sections['peak_day'] = [
			'callback' => [ $this, 'peak_day' ],
			'order'    => 20,
		];
		$sections['pages']    = [
			'callback' => [ $this, 'pages' ],
			'order'    => 30,
		];
		return $sections;
	}

	/**
	 * Totals for the year and visitors per day.
	 *
	 * @param Year_In_Review_Period $period The year.
	 * @return array<string, mixed>
	 * @throws Year_In_Review_Query_Failed When a query failed.
	 */
	public function traffic( Year_In_Review_Period $period ): array {
		$totals = $this->fetch_one(
			Statistics_Query::create( 'year_in_review_totals' )
				->date_range( $period->start, $period->end )
				->select( [ 'visitors', 'sessions', 'pageviews', 'bounce_rate' ] )
		);

		global $wpdb;
		$time_ms = (float) $this->run_sql(
			'time_on_page',
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name is a fixed Burst table.
			$wpdb->prepare( "SELECT COALESCE(SUM(time_on_page), 0) FROM {$this->table( 'statistics' )} WHERE time BETWEEN %d AND %d", $period->start, $period->end ),
			'get_var'
		);

		$daily = array_values( $this->visitors_per_day( $period ) );
		$first = null;
		foreach ( $daily as $index => $visitors ) {
			if ( $visitors > 0 ) {
				$first = $index;
				break;
			}
		}

		return [
			'visitors'     => (int) ( $totals['visitors'] ?? 0 ),
			'sessions'     => (int) ( $totals['sessions'] ?? 0 ),
			'pageviews'    => (int) ( $totals['pageviews'] ?? 0 ),
			'bounce_rate'  => round( (float) ( $totals['bounce_rate'] ?? 0 ), 1 ),
			'time_ms'      => $time_ms,
			'median_daily' => Year_In_Review_Rules::median_of_active_days( $daily ),
			'first_day'    => null === $first ? '' : array_keys( $period->days() )[ $first ],
			'daily'        => $daily,
		];
	}

	/**
	 * The day with the most visitors, and the source and page behind it.
	 *
	 * @param Year_In_Review_Period $period The year.
	 * @param array<string, mixed>  $draft  Sections counted so far.
	 * @return array<string, mixed>|null Null when the year had no visitors.
	 * @throws Year_In_Review_Query_Failed When a query failed.
	 */
	public function peak_day( Year_In_Review_Period $period, array $draft ): ?array {
		$daily = $draft['traffic']['daily'] ?? [];
		$index = Year_In_Review_Rules::key_of_max( $daily );
		if ( null === $index ) {
			return null;
		}
		$day             = array_keys( $period->days() )[ (int) $index ];
		[ $start, $end ] = Year_In_Review_Period::day_bounds( $day );

		global $wpdb;
		$sessions = $this->table( 'sessions' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name is a fixed Burst table.
		$source       = (array) $this->run_sql(
			'peak_source',
			$wpdb->prepare(
				"SELECT source, source_category, COUNT(*) AS sessions FROM {$sessions} WHERE start_time BETWEEN %d AND %d
				GROUP BY source, source_category ORDER BY sessions DESC LIMIT 1",
				$start,
				$end
			),
			'get_row'
		);
		$day_sessions = (int) $this->run_sql(
			'peak_sessions',
			$wpdb->prepare( "SELECT COUNT(*) FROM {$sessions} WHERE start_time BETWEEN %d AND %d", $start, $end ),
			'get_var'
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$day_pageviews = (int) ( $this->fetch_one(
			Statistics_Query::create( 'year_in_review_peak_pageviews' )
				->date_range( $start, $end )
				->select( [ 'pageviews' ] )
		)['pageviews'] ?? 0 );
		$page          = $this->fetch_rows(
			Statistics_Query::create( 'year_in_review_peak_page' )
				->date_range( $start, $end )
				->apply_args(
					[
						'select'   => [ 'page_url', 'pageviews' ],
						'group_by' => 'page_url',
						'order_by' => 'pageviews DESC',
					]
				)
				->limit( 1 )
		)[0] ?? null;

		$visitors = (int) $daily[ $index ];
		return [
			'date'         => $day,
			'index'        => (int) $index,
			'visitors'     => $visitors,
			'multiple'     => Year_In_Review_Rules::multiple( $visitors, (float) ( $draft['traffic']['median_daily'] ?? 0 ) ),
			'source'       => [] === $source ? null : $this->source_of( $source ),
			'source_share' => [] === $source ? 0 : round( (int) $source['sessions'] / max( 1, $day_sessions ), 3 ),
			'page'         => null === $page ? null : [
				'title' => $this->page_title( (string) $page['page_url'] ),
				'url'   => (string) $page['page_url'],
			],
			'page_share'   => null === $page ? 0 : round( (int) $page['pageviews'] / max( 1, $day_pageviews ), 3 ),
		];
	}

	/**
	 * The most viewed pages, and the page people stayed on longest.
	 *
	 * @param Year_In_Review_Period $period The year.
	 * @param array<string, mixed>  $draft  Sections counted so far.
	 * @return array<string, mixed>
	 * @throws Year_In_Review_Query_Failed When a query failed.
	 */
	public function pages( Year_In_Review_Period $period, array $draft ): array {
		$rows = $this->fetch_rows(
			Statistics_Query::create( 'year_in_review_pages' )
				->date_range( $period->start, $period->end )
				->apply_args(
					[
						'select'   => [ 'page_url', 'pageviews', 'avg_time_on_page' ],
						'group_by' => 'page_url',
						'order_by' => 'pageviews DESC',
					]
				)
				->limit( 40 )
		);
		$rows = array_values( array_filter( $rows, fn( array $row ): bool => ! $this->is_utility_page( (string) $row['page_url'] ) ) );

		// "Most absorbing" needs enough views to mean something.
		$floor     = max( 200, (int) ( (int) ( $draft['traffic']['pageviews'] ?? 0 ) * 0.002 ) );
		$most_read = null;
		foreach ( $rows as $row ) {
			if ( (int) $row['pageviews'] >= $floor && ( null === $most_read || (float) $row['avg_time_on_page'] > (float) $most_read['avg_time_on_page'] ) ) {
				$most_read = $row;
			}
		}

		return [
			'top'       => array_map( [ $this, 'page_row' ], array_slice( $rows, 0, 5 ) ),
			'most_read' => null === $most_read ? null : $this->page_row( $most_read ),
		];
	}

	/**
	 * One page as the story shows it.
	 *
	 * @param array<string, mixed> $row A row with page_url, pageviews and avg_time_on_page.
	 * @return array{title: string, url: string, views: int, avg_ms: int}
	 */
	private function page_row( array $row ): array {
		return [
			'title'  => $this->page_title( (string) $row['page_url'] ),
			'url'    => (string) $row['page_url'],
			'views'  => (int) $row['pageviews'],
			'avg_ms' => (int) $row['avg_time_on_page'],
		];
	}

	/**
	 * Visitors per day of the year, zero-filled.
	 *
	 * Read from the visitor bitmaps when they cover the year, which costs one
	 * indexed read instead of a COUNT(DISTINCT) per day.
	 *
	 * @param Year_In_Review_Period $period The year.
	 * @return array<string, int> Visitors per site-local Y-m-d.
	 * @throws Year_In_Review_Query_Failed When a query failed.
	 */
	private function visitors_per_day( Year_In_Review_Period $period ): array {
		$days   = $period->days();
		$series = ( new Visitor_Bitmaps() )->get_visitors_by_day( $period->start, $period->end );
		if ( null !== $series ) {
			foreach ( $series as $day => $visitors ) {
				if ( isset( $days[ $day ] ) ) {
					$days[ $day ] = (int) $visitors;
				}
			}
			return $days;
		}

		$rows = $this->fetch_rows(
			Statistics_Query::create( 'year_in_review_daily' )
				->date_range( $period->start, $period->end )
				->select( [ 'visitors' ] )
				->group_by( 'period' )
				->order_by( 'period' )
				->limit( 0 )
				->set_date_modifiers( burst_loader()->admin->statistics->get_insights_date_modifiers( $period->start, $period->end, 'day' ) )
		);
		foreach ( $rows as $row ) {
			$day = (string) ( $row['period'] ?? '' );
			if ( isset( $days[ $day ] ) ) {
				$days[ $day ] = (int) ( $row['visitors'] ?? 0 );
			}
		}
		return $days;
	}
}
