import { useEffect, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query';
import { getSites, doNetworkAction, settings, type SiteFilter, type NetworkSiteAction } from './api';
import useNetworkPreferences from './useNetworkPreferences';
import { downloadCsv } from './csv';
import { SITES_PER_PAGE } from './networkOverviewViewModel';
import { toast } from '@/utils/toast';

/**
 * Own list requests, preferences and mutations without coupling them to rendering.
 *
 * @return The current list state and the actions that update it.
 */
const useNetworkSites = () => {
	const config = settings();
	const queryClient = useQueryClient();

	const [ view, setView ] = useState<SiteFilter>( 'all' );
	const [ page, setPage ] = useState( 0 );
	const [ search, setSearch ] = useState( '' );
	const [ debouncedSearch, setDebouncedSearch ] = useState( '' );
	const { prefs, savePrefs, togglePin } = useNetworkPreferences( config.prefs );
	const [ isExporting, setIsExporting ] = useState( false );
	const [ pendingSiteIds, setPendingSiteIds ] = useState<number[]>([]);

	// Keep typing immediate, and fetch once the search term has settled.
	useEffect( () => {
		if ( search === debouncedSearch ) {
			return;
		}

		const timeout = window.setTimeout( () => {
			setDebouncedSearch( search );
			setPage( 0 );
		}, 300 );

		return () => window.clearTimeout( timeout );
	}, [ search, debouncedSearch ]);

	const { columns, pinned, density, view: display } = prefs;

	// Without a stored direction the server applies the column's own default,
	// so the header and the next toggle must start from that same default.
	const sortOrder = prefs.order || config.sort_defaults[prefs.order_by] || 'ASC';

	const query = {
		range_key: prefs.range_key,
		view,
		order_by: prefs.order_by,
		order: prefs.order,
		page,
		per_page: SITES_PER_PAGE,
		search: debouncedSearch
	};

	const { data, isLoading, isError, isFetching, isPlaceholderData } = useQuery({
		queryKey: [ 'burst-network-sites', query ],
		queryFn: () => getSites( query ),
		placeholderData: keepPreviousData
	});

	/**
	 * Run one of the row actions, then show the result.
	 *
	 * A refusal comes back as success: false rather than an HTTP error, so it
	 * is turned into an error here; either way the user sees why nothing
	 * changed instead of a button that silently did nothing.
	 *
	 * Side effects: marks the site pending while its own request runs, refetches
	 * the list and the site's drawer on success, shows a toast on failure.
	 *
	 * @param action What to do.
	 * @param blogId Which site.
	 */
	const rowAction = async( action: NetworkSiteAction, blogId: number ) => {
		setPendingSiteIds( ( ids ) => [ ...ids, blogId ]);
		try {
			const result = await doNetworkAction( action, { blog_id: blogId });
			if ( ! result.success ) {
				throw new Error( result.message );
			}
			await Promise.all([
				queryClient.invalidateQueries({ queryKey: [ 'burst-network-sites' ] }),
				queryClient.invalidateQueries({ queryKey: [ 'burst-network-site', blogId ] }),
				queryClient.invalidateQueries({ queryKey: [ 'burst-network-selected-site', blogId ] })
			]);
		} catch ( error ) {
			toast.error( error instanceof Error && error.message ? error.message : __( 'The action could not be completed. Please try again.', 'burst-statistics' ) );
		} finally {
			setPendingSiteIds( ( ids ) => ids.filter( ( id ) => id !== blogId ) );
		}
	};

	/**
	 * Sort by a column, flipping the direction when it is already the sort.
	 *
	 * @param key Which column.
	 */
	const sortBy = ( key: string ) => {
		const isCurrent = query.order_by === key;
		const next = isCurrent ? ( 'ASC' === sortOrder ? 'DESC' : 'ASC' ) : config.sort_defaults[key] || 'ASC';
		savePrefs({ order_by: key, order: next });
		setPage( 0 );
	};

	/**
	 * Download everything the current view holds.
	 */
	const exportCsv = async() => {
		setIsExporting( true );
		try {
			await downloadCsv({ ...query, search });
		} finally {
			setIsExporting( false );
		}
	};

	/** Select a filter tab and reset its page. */
	const selectView = ( next: SiteFilter ) => {
		setView( next );
		setPage( 0 );
	};

	/** Return to the unfiltered first page. */
	const resetFilters = () => {
		setSearch( '' );
		setView( 'all' );
		setPage( 0 );
	};

	return {
		config, query, data, isLoading, isError, isFetching, isPlaceholderData,
		view, page, search, debouncedSearch, columns, pinned, density, display, isExporting, sortOrder, pendingSiteIds,
		selectView, resetFilters, setPage, setSearch, savePrefs, rowAction, togglePin, sortBy, exportCsv
	};
};

export default useNetworkSites;
