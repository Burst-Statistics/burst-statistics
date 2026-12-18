/**
 * `getData()` first-argument types for `burst/v1/data/...` routes.
 *
 * Aligned with `includes/Admin/App/class-app.php` `get_data()` and Pro `burst_get_data` handlers.
 * Ecommerce types use path `burst/v1/data/ecommerce/{segment}` — pass as `ecommerce/{segment}` to `getData`.
 */

/** Handled in `App::get_data()` switch (lowercase type param). */
export type BurstCoreDataType =
	| 'insights'
	| 'compare'
	| 'today'
	| 'goals'
	| 'goals_overview'
	| 'live-visitors'
	| 'live-traffic'
	| 'live-goals'
	| 'devicestitleandvalue'
	| 'devicessubtitle'
	| 'year-in-review';

/** Pro / filter handlers (`burst_get_data`). */
export type BurstProDataType =
	| 'geo'
	| 'page_weight'
	| 'not_found_pages'
	| 'not_found_page_referrers'
	| 'page-parameters'
	| 'page-parameter-keys'
	| 'page-parameter-counts'
	| 'source-referrers'
	| 'sources-over-time'
	| 'visitor-flow'
	| 'page-revisions'
	| 'search-queries'
	| 'search_terms'
	| 'search_term_suggestions';

/** Ecommerce segment after `ecommerce/` (Pro). */
export type BurstEcommerceDataType =
	| 'ecommerce/sales'
	| 'ecommerce/sales-chart'
	| 'ecommerce/sales-forecast'
	| 'ecommerce/growth'
	| 'ecommerce/quick-wins'
	| 'ecommerce/top-performers'
	| 'ecommerce/sales-funnel'
	| 'ecommerce/subscriptions'
	| 'ecommerce/subscriptions-forecast';

/**
 * Health of one goal. Maps to PHP: `Goal_Statistics::get_goals_health()`.
 */
export interface GoalHealth {
	status: 'ok' | 'not_counting';

	// Unix timestamp of the latest conversion, null when the goal never converted.
	last_conversion: number | null;
}

/**
 * One goal's results in the selected period.
 */
export interface GoalsOverviewGoal {
	id: number;
	conversions: number;
	conversions_previous: number;
	converting_visitors: number;

	// converting_visitors / visitors in the period, in %.
	conversion_rate: number;
	health: GoalHealth;
}

/**
 * Maps to PHP: `Goal_Statistics::get_goals_overview()` (`goals_overview`).
 */
export interface GoalsOverview {
	totals: {

		// Sum over active goals.
		conversions: number;
		conversions_previous: number;

		// Unique visitors with at least one conversion on any active goal.
		converting_visitors: number;
		converting_visitors_previous: number;
		conversion_rate: number;
		conversion_rate_previous: number;
	};
	goals: GoalsOverviewGoal[];
}

export type ForecastSource = 'sales' | 'subscriptions';

export type ForecastMode = 'revenue' | 'sales';

export interface ForecastRow {
	timestamp: number;
	value: number;
}

export interface ForecastMetadata {
	growth_rate: number;
	limited_data: boolean;
	churn_rate?: number;
}

export interface ForecastData {
	interval: string;
	spans_multiple_years: boolean;
	rows: ForecastRow[];
	comparison_rows?: Array<{ timestamp: number; value: number | null }>;
	mode: ForecastMode;
	currency: string | null;
	metadata: ForecastMetadata;
}

/**
 * Maps to PHP: `Growth::get_data()` (`ecommerce/growth`).
 */
export interface GrowthRow {
	label: string;
	subtitle: string;
	value: number;
	rate_change: number | null;
	is_forecast: boolean;
}

export interface GrowthData {
	rows: Record<string, GrowthRow>;
	currency: string;
	metadata: {
		growth_rate: number;
		limited_data: boolean;
	};
}

/** All known `getData` type strings used in Admin App `src/api/`. */
export type BurstDataType =
	| BurstCoreDataType
	| BurstProDataType
	| BurstEcommerceDataType
	| string;

/**
 * Maps to PHP: `Statistics::get_insights_data()`.
 */
export interface InsightsChartDataset {
	data: number[];
	backgroundColor: string;
	borderColor: string;
	label: string;
	fill: string;
	metric_key?: string;
	is_comparison?: boolean;
	comparison_timestamps?: number[];
	compare_mode?: string;
}

export interface InsightsData {
	timestamps: number[];
	interval: string;
	spans_multiple_years: boolean;
	datasets: InsightsChartDataset[];
}

/**
 * Maps to PHP: `Sales_Chart::get_data()`.
 */
export interface SalesChartDataset {
	data: Array<number | null>;
	label: string;
	metric_key: string;
	is_comparison: boolean;
	is_forecast?: boolean;
	forecast_timestamps?: number[];
	comparison_timestamps?: Array<number | null>;
	compare_mode?: string;

	/**
	 * The forecast series starts with a copy of the last measured point so
	 * the solid and dashed lines connect; tooltips skip that bridge point.
	 */
	has_bridge_point?: boolean;

	/**
	 * Explicit x positions when the dataset covers more buckets than the
	 * shared timestamps (a comparison line extended across the forecast).
	 */
	x_timestamps?: number[];
}

export interface SalesChartData {
	timestamps: number[];
	interval: string;
	spans_multiple_years: boolean;
	mode: 'revenue' | 'sales';
	currency: string | null;
	datasets: SalesChartDataset[];
}
