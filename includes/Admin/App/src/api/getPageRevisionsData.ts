import { getData } from '@/utils/api';
import { mapRevision } from '@/api/mapRevision';

/**
 * Orders and revenue around a revision group. Only present when the user may see sales.
 */
export interface RevisionSales {
	currency: string;
	ordersBefore: number;
	ordersAfter: number;
	revenueBefore: number;
	revenueAfter: number;
	hasEnoughOrders: boolean;
	ordersPer100SessionsBefore: number | null;
	ordersPer100SessionsAfter: number | null;
	revenuePerSessionBefore: number | null;
	revenuePerSessionAfter: number | null;
}

export interface RevisionMarker {
	id: number;
	postId: number;
	date: string;
	timestamp: number;
	firstTimestamp: number;
	author: string;
	authors: string[];
	revisionCount: number;
	overlapsOtherEdit: boolean;
	windowDays: number;
	visitorsAfter: number;
	scoreBefore: number;
	scoreAfter: number;
	changePercent: number;
	confidence: 'high' | 'moderate' | 'low';
	description: string;
	sessionsBefore: number;
	sessionsAfter: number;
	conversionsBefore: number;
	conversionsAfter: number;
	hasEnoughConversions: boolean;
	conversionRateBefore: number | null;
	conversionRateAfter: number | null;
	sales?: RevisionSales;
}

export interface PageRevisionsData {
	timestamps: number[];
	engagementSeries: number[];
	revisions: RevisionMarker[];
	hasError: boolean;
}

export interface RawRevisionMarker {
	id?: number;
	post_id?: number;
	date?: string;
	timestamp?: number;
	first_timestamp?: number;
	author?: string;
	authors?: string[];
	revision_count?: number;
	overlaps_other_edit?: boolean;
	window_days?: number;
	visitors_after?: number;
	score_before?: number;
	score_after?: number;
	change_percent?: number;
	confidence?: 'high' | 'moderate' | 'low';
	description?: string;
	sessions_before?: number;
	sessions_after?: number;
	conversions_before?: number;
	conversions_after?: number;
	has_enough_conversions?: boolean;
	conversion_rate_before?: number | null;
	conversion_rate_after?: number | null;
	currency?: string;
	orders_before?: number;
	orders_after?: number;
	revenue_before?: number;
	revenue_after?: number;
	has_enough_orders?: boolean;
	orders_per_100_sessions_before?: number | null;
	orders_per_100_sessions_after?: number | null;
	revenue_per_session_before?: number | null;
	revenue_per_session_after?: number | null;
}

interface RawPageRevisionsResponse {
	timestamps?: number[];
	engagement_series?: number[];
	revisions?: RawRevisionMarker[];
	has_error?: boolean;
}

interface GetPageRevisionsArgs {
	id?: string;
	pageUrl?: string;
	startDate?: string;
	endDate?: string;
	range?: string;
	filters?: Record<string, unknown>;
}

/**
 * Fetch page revision impact data from the Burst REST API.
 * Maps snake_case backend keys to frontend camelCase interface properties.
 *
 * @param {GetPageRevisionsArgs} args - Query arguments including page URL/ID and date range.
 * @return {Promise<PageRevisionsData>} Structured revision impact data.
 */
// fallow-ignore-next-line complexity
export async function getPageRevisionsData(
	args: GetPageRevisionsArgs
): Promise<PageRevisionsData> {
	const { id, pageUrl, startDate, endDate, range, filters } = args;

	const { data } = await getData(
		'page-revisions',
		startDate || '',
		endDate || '',
		range || '',
		{
			page_id: id,
			page_url: pageUrl,
			filters
		}
	);

	const raw = ( data || {}) as RawPageRevisionsResponse;

	const timestamps = Array.isArray( raw.timestamps ) ? raw.timestamps : [];
	const engagementSeries = Array.isArray( raw.engagement_series ) ?
		raw.engagement_series :
		[];
	const rawRevisions = Array.isArray( raw.revisions ) ? raw.revisions : [];

	return {
		timestamps,
		engagementSeries,
		revisions: rawRevisions.map( mapRevision ),
		hasError: true === raw.has_error
	};
}
