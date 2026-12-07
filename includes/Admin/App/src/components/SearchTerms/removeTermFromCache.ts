import type { QueryClient } from '@tanstack/react-query';

type TermRow = { term: string };
type CachedTable = { data?: TermRow[] };

/**
 * Remove a deleted term from every loaded search-terms table.
 *
 * Edits the loaded rows instead of fetching them again, so the table does not
 * flash a loading state. A request under way may have read the term before it was
 * deleted, so its rows are edited when it finishes.
 *
 * @param {QueryClient} queryClient - The query client.
 * @param {string}      term        - The deleted search term.
 * @return {Promise<void>} Resolves when no loaded table has the term.
 */
export const removeTermFromCache = async( queryClient: QueryClient, term: string ): Promise<void> => {
	const queryKey = [ 'search_terms' ];
	const keep = ( row: TermRow ) => row.term !== term;

	const removeRows = () => queryClient.setQueriesData<TermRow[] | CachedTable>({ queryKey }, ( cached ) => {

		// The block caches a list of rows, the expanded table an object with rows and columns.
		if ( Array.isArray( cached ) ) {
			return cached.filter( keep );
		}
		return Array.isArray( cached?.data ) ? { ...cached, data: cached.data.filter( keep ) } : cached;
	});

	// fetch() on a query that is already fetching returns the running request.
	const running = queryClient.getQueryCache().findAll({ queryKey, fetchStatus: 'fetching' });
	await Promise.all( running.map( ( query ) => query.fetch().catch( () => undefined ) ) );
	removeRows();
};
