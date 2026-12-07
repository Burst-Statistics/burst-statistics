import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { doNetworkAction, type NetworkPrefs } from './api';

/**
 * Persist viewer preferences and pin changes without owning list or drawer state.
 *
 * @param initialPrefs Preferences localized for the current viewer.
 * @return Saved preferences and the actions that update them.
 */
const useNetworkPreferences = ( initialPrefs: NetworkPrefs ) => {
	const [ prefs, setPrefs ] = useState( initialPrefs );
	const queryClient = useQueryClient();

	/**
	 * Store a preference and show it immediately.
	 *
	 * @param changes What changed.
	 */
	const savePrefs = async( changes: Partial<NetworkPrefs> ) => {
		const next = { ...prefs, ...changes };
		setPrefs( next );
		const response = await doNetworkAction( 'network_save_prefs', { prefs: next });
		if ( response?.prefs ) {
			setPrefs( response.prefs );
		}
	};

	/**
	 * Pin or unpin a site.
	 *
	 * @param blogId   Which site.
	 * @param isPinned Whether it should be pinned.
	 */
	const togglePin = async( blogId: number, isPinned: boolean ) => {
		const response = await doNetworkAction( 'network_save_prefs', { pin_site: blogId, pinned: isPinned });
		if ( response?.prefs ) {
			setPrefs( response.prefs );
		}
		await queryClient.invalidateQueries({ queryKey: [ 'burst-network-sites' ] });
	};

	return { prefs, savePrefs, togglePin };
};

export default useNetworkPreferences;
