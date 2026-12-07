import { useQuery } from '@tanstack/react-query';
import { useDate } from '@/store/useDateStore';
import { useFilters } from '@/hooks/useFilters';

/** Arguments every per-page data request takes. */
interface PageQueryArgs {
	id?: string;
	pageUrl?: string;
	startDate?: string;
	endDate?: string;
	range?: string;
	filters?: Record<string, unknown>;
}

export interface PageBaseQueryOptions extends PageQueryArgs {
	enabled?: boolean;
}

export interface PageQueryOptions {
	id?: string;
	pageUrl?: string;

	/** False skips the request, e.g. when essentials mode turned the feature off. */
	enabled?: boolean;
}

/**
 * Fetch data of one page with an explicit date range and filters.
 *
 * @param {string}               key     - First part of the query key.
 * @param {Function}             fetcher - Request for the data.
 * @param {PageBaseQueryOptions} options - Page identification, date range and filter options.
 * @return React Query result containing the fetched data.
 */
export function usePageBaseQuery<T>( key: string, fetcher: ( args: PageQueryArgs ) => Promise<T>, options: PageBaseQueryOptions ) {
	const { id, pageUrl, startDate, endDate, range, filters = {}, enabled } = options;
	const filtersKey = JSON.stringify( filters );
	const isEnabled = undefined !== enabled ? enabled : Boolean( id || pageUrl );

	return useQuery<T>({
		queryKey: [ key, id, pageUrl, startDate, endDate, range, filtersKey ],
		queryFn: () =>
			fetcher({
				id,
				pageUrl,
				startDate,
				endDate,
				range,
				filters
			}),
		enabled: isEnabled
	});
}

/**
 * Add the date range and filters of the dashboard to page options.
 *
 * @param {PageQueryOptions} options - Page identification options.
 * @return {PageBaseQueryOptions} Options for usePageBaseQuery().
 */
export function useDashboardPageOptions( options: PageQueryOptions ): PageBaseQueryOptions {
	const { id, pageUrl, enabled = true } = options;

	const startDate = useDate( ( state ) => state.startDate );
	const endDate = useDate( ( state ) => state.endDate );
	const range = useDate( ( state ) => state.range );
	const { getActiveFilters } = useFilters();

	return {
		id,
		pageUrl,
		startDate,
		endDate,
		range,
		filters: getActiveFilters(),
		enabled: enabled && Boolean( id || pageUrl )
	};
}
