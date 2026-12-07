import { useCallback, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { getSites, type SiteListQuery, type SiteRow } from './api';

/**
 * Resolve drawer selections and Sites-screen deep links independently of list rendering.
 *
 * @param sites Current list rows.
 * @param query The selected range and list query.
 * @param isPlaceholderData Whether the displayed rows belong to an earlier request.
 * @return Drawer selection, focused check and navigation callbacks.
 */
const useSiteDrawer = ( sites: SiteRow[], query: SiteListQuery, isPlaceholderData: boolean ) => {
	const [ selectedId, setSelectedId ] = useState<number | null>( () => {
		const linkedId = Number( new URLSearchParams( window.location.search ).get( 'site' ) );
		return Number.isSafeInteger( linkedId ) && 0 < linkedId ? linkedId : null;
	});
	const [ focus, setFocus ] = useState( '' );
	const { data: selectedSite } = useQuery({
		queryKey: [ 'burst-network-selected-site', selectedId, query.range_key ],
		queryFn: async() => {
			const found = await getSites({ ...query, view: 'all', page: 0, search: '', site_id: selectedId as number });
			return found.data[0] ?? null;
		},
		initialData: isPlaceholderData ? undefined : sites.find( ( site ) => site.blog_id === selectedId ),
		enabled: null !== selectedId
	});

	/**
	 * Open a site's drawer, optionally on one check.
	 *
	 * A site named by an insight or a link can be on another page of the list,
	 * so its row is fetched by id when it is not among the rows on screen.
	 *
	 * @param blogId    Which site.
	 * @param withFocus The check to highlight.
	 */
	const open = ( blogId: number, withFocus = '' ) => {
		setFocus( withFocus );
		setSelectedId( blogId );
	};

	/** Close the selection so pending requests cannot reopen the drawer. */
	const close = useCallback( () => setSelectedId( null ), []);

	return { openSite: null !== selectedId ? selectedSite ?? null : null, isOpen: null !== selectedId, focus, open, close };
};

export default useSiteDrawer;
