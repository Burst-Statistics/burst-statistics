import { useMemo } from 'react';
import { useQuery } from '@tanstack/react-query';
import useDateRange from '@/hooks/useDateRange';
import useFilters from '@/hooks/useFilters';
import getSearchTermsData from '@/api/getSearchTermsData';
import { useSearchTermDeletionStore, withoutHiddenTerms } from './searchTermDeletionQueue';

/**
 * A single search-term data row.
 */
export type SearchTermRow = {

	/** The search query entered by the visitor. */
	term: string;

	/** Number of times this term was searched. */
	volume: number;

	/** Number of results returned for this term by the site search. */
	results: number;

	/** Searches that showed a SmartMatch suggestion. */
	ai_shown: number;

	/** Searches where the AI found nothing relevant. */
	ai_none: number;

	/** Title, URL, and post ID of the most-shown suggestion, empty when none. */
	ai_post_id?: number;
	ai_title: string;
	ai_url: string;

	/** Number of other pages that were suggested for the term. */
	ai_alternatives: number;

	/** Term coverage status: no_page, weak_match, covered, or null. */
	status?: 'no_page' | 'weak_match' | 'covered' | null;

	/** Suggested editorial action: write, improve, or null. */
	action?: 'write' | 'improve' | null;

	/** Metric alias for action. */
	content?: 'write' | 'improve' | null;

	/** Share of this term's searches that found nothing, as a fraction (0-1). */
	no_result_share?: number;

	/** Share of shown suggestions that were opened next (0-100), or null below 20 times shown. */
	ai_click_rate?: number | null;
};

type UseSearchTermsDataReturn = {

	/** All available rows, ordered by volume descending. */
	data: SearchTermRow[];

	/** Whether the request is in flight. */
	isLoading: boolean;

	/** Request error, if any. */
	error: Error | null;
};

/**
 * Returns search-term data for the current date range.
 *
 * @return {UseSearchTermsDataReturn} The search-term dataset and request state.
 */
export function useSearchTermsData(): UseSearchTermsDataReturn {
	const { startDate, endDate, range } = useDateRange();
	const { getActiveFilters } = useFilters();
	const filters = getActiveFilters();
	const hiddenTerms = useSearchTermDeletionStore( ( state ) => state.hiddenTerms );

	const { data, isLoading, isFetching, error } = useQuery({
		queryKey: [ 'search_terms', startDate, endDate, filters ],

		// fallow-ignore-next-line code-duplication -- Idiomatic React Query pattern; each hook owns its distinct query key and fetcher; shared abstraction would reduce type safety.
		queryFn: () => getSearchTermsData({ startDate, endDate, range, filters }),
		enabled: !! startDate && !! endDate
	});

	// The REST response can be a non-array (e.g. an error object).
	const visibleRows = useMemo( () => withoutHiddenTerms( Array.isArray( data ) ? data : [], hiddenTerms ), [ data, hiddenTerms ]);

	return {
		data: visibleRows,
		isLoading: isLoading || isFetching,
		error: ( error as Error | null ) ?? null
	};
}
