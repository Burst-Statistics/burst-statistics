import { getPageRevisionsData, PageRevisionsData } from '@/api/getPageRevisionsData';
import { PageBaseQueryOptions, PageQueryOptions, useDashboardPageOptions, usePageBaseQuery } from '@/hooks/usePageQuery';

/**
 * Base React Query hook for fetching page revision impact data with explicit options.
 *
 * @param {PageBaseQueryOptions} options - Page identification, date range and filter options.
 * @return React Query result containing PageRevisionsData.
 */
export function usePageRevisionsBaseData( options: PageBaseQueryOptions = {}) {
	return usePageBaseQuery<PageRevisionsData>( 'page-revisions', getPageRevisionsData, options );
}

/**
 * React Query hook for fetching page revision impact data in dashboard context.
 *
 * @param {PageQueryOptions} options - Page identification options.
 * @return React Query result containing PageRevisionsData.
 */
export function usePageRevisionsData( options: PageQueryOptions = {}) {
	return usePageRevisionsBaseData( useDashboardPageOptions( options ) );
}
