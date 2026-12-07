import { getVisitorFlowData, VisitorFlowData } from '@/api/getVisitorFlowData';
import { PageBaseQueryOptions, PageQueryOptions, useDashboardPageOptions, usePageBaseQuery } from '@/hooks/usePageQuery';

/**
 * Base React Query hook for fetching visitor flow diagram data with explicit options.
 *
 * @param {PageBaseQueryOptions} options - Page identification, date range and filter options.
 * @return React Query result containing VisitorFlowData.
 */
export function useVisitorFlowBaseData( options: PageBaseQueryOptions = {}) {
	return usePageBaseQuery<VisitorFlowData>( 'visitor-flow', getVisitorFlowData, options );
}

/**
 * React Query hook for fetching visitor flow diagram data in dashboard context.
 *
 * @param {PageQueryOptions} options - Page identification options.
 * @return React Query result containing VisitorFlowData.
 */
export function useVisitorFlowData( options: PageQueryOptions = {}) {
	return useVisitorFlowBaseData( useDashboardPageOptions( options ) );
}
