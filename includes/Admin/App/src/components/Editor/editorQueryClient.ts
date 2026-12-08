import { QueryClient } from '@tanstack/react-query';

/**
 * Shared React Query client for Gutenberg editor panels so Statistics and Campaign links share cached notices/queries.
 */
export const editorQueryClient = new QueryClient({
	defaultOptions: {
		queries: {
			refetchOnWindowFocus: false,
			staleTime: 60 * 1000,
			retry: 1
		}
	}
});
