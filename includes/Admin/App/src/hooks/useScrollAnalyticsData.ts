import { getScrollAnalyticsData, ScrollAnalyticsData } from '@/api/getScrollAnalyticsData';
import { PageBaseQueryOptions, PageQueryOptions, useDashboardPageOptions, usePageBaseQuery } from '@/hooks/usePageQuery';

/**
 * Base React Query hook for fetching scroll analytics data with explicit options.
 *
 * @param {PageBaseQueryOptions} options - Page identification, date range and filter options.
 * @return React Query result containing ScrollAnalyticsData.
 */
export function useScrollAnalyticsBaseData( options: PageBaseQueryOptions = {}) {
	return usePageBaseQuery<ScrollAnalyticsData>( 'scroll-analytics', getScrollAnalyticsData, options );
}

/**
 * React Query hook for fetching scroll analytics data in dashboard context.
 *
 * @param {PageQueryOptions} options - Page identification options.
 * @return React Query result containing ScrollAnalyticsData.
 */
export function useScrollAnalyticsData( options: PageQueryOptions = {}) {
	return useScrollAnalyticsBaseData( useDashboardPageOptions( options ) );
}
