import { useEffect, type RefObject, type Dispatch, type SetStateAction } from 'react';

/**
 * Keep keyboard navigation separate from data requests and page presentation.
 *
 * @param searchRef Search input to focus.
 * @param isOpen Whether a drawer selection is open or loading.
 * @param onClose Close the drawer selection.
 * @param setSearch Update or clear the search input.
 * @return Registers and cleans up the page keyboard listener.
 */
const useNetworkShortcuts = ( searchRef: RefObject<HTMLInputElement>, isOpen: boolean, onClose: () => void, setSearch: Dispatch<SetStateAction<string>> ) => {

	// "/" focuses the search unless the caret is already in a field; Escape
	// closes the drawer first, then clears the search.
	useEffect( () => {

		// fallow-ignore-next-line complexity -- Keyboard shortcuts: "/" and Escape.
		const onKey = ( event: KeyboardEvent ) => {
			const tag = ( event.target as HTMLElement )?.tagName ?? '';

			if ( '/' === event.key && 'INPUT' !== tag && 'TEXTAREA' !== tag ) {
				event.preventDefault();
				searchRef.current?.focus();
			}
			if ( 'Escape' === event.key ) {
				if ( isOpen ) {
					onClose();
				} else if ( 'INPUT' === tag ) {
					setSearch( '' );
					( event.target as HTMLElement ).blur();
				}
			}
		};

		document.addEventListener( 'keydown', onKey );
		return () => document.removeEventListener( 'keydown', onKey );
	}, [ isOpen, searchRef, onClose, setSearch ]);

};

export default useNetworkShortcuts;
