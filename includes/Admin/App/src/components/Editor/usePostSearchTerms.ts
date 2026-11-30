import { useQuery } from '@tanstack/react-query';
import { getPostSearchTerms, PostSearchTerm } from '@/api/getContentRecommendationsData';
import { DEFAULT_CONTENT_IDEAS_PERIOD, resolvePeriodRange } from './contentIdeasPeriod';

/**
 * Fetch the site searches that led visitors to a post in the last 30 days.
 *
 * @param postId  - Post to fetch the terms for.
 * @param enabled - False skips the request, for example for drafts or without Pro.
 * @return The terms; empty while loading, when disabled or when the request fails.
 */
export const usePostSearchTerms = ( postId: number, enabled: boolean ): PostSearchTerm[] => {
	const { rangeKey, startDate, endDate } = resolvePeriodRange( DEFAULT_CONTENT_IDEAS_PERIOD );

	const { data } = useQuery({
		queryKey: [ 'content-recommendations-post-search-terms', postId, startDate, endDate, rangeKey ],
		queryFn: () => getPostSearchTerms( postId, startDate, endDate, rangeKey ),
		enabled: enabled && 0 < postId
	});

	return data ?? [];
};
