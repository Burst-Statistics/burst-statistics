import { useEffect } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { useQueryClient } from '@tanstack/react-query';
import deleteSearchTerms from '@/api/deleteSearchTerms';
import { toast, useToastStore } from '@/utils/toast';
import type { ToastContentProps } from '@/utils/toast';
import DeletedTermToast from './DeletedTermToast';
import { removeTermFromCache } from './removeTermFromCache';
import { UNDO_WINDOW_MS, flushDeletions, scheduleDeletion, undoDeletion } from './searchTermDeletionQueue';

/**
 * Id of the toast that offers to undo a deletion.
 *
 * @param {string} term - The search term.
 * @return {string} The toast id.
 */
const getToastId = ( term: string ): string => `search-term-deleted-${ term }`;

/**
 * Delete a search term with the option to undo it.
 *
 * @return {Function} Takes the term: hides its row and shows the toast with "Undo".
 */
export function useDeleteSearchTerm(): ( term: string ) => void {
	const queryClient = useQueryClient();

	// Registered once for all rows: the listener is a module-level function.
	useEffect( () => {
		window.addEventListener( 'pagehide', flushDeletions );
	}, []);

	return ( term: string ) => {
		scheduleDeletion( term, {
			send: deleteSearchTerms,
			onDeleted: ( deletedTerm ) => removeTermFromCache( queryClient, deletedTerm ),
			onFailed: ( failedTerm ) => {

				/* translators: %s: search term. */
				toast.error( sprintf( __( 'Could not delete search term %s.', 'burst-statistics' ), failedTerm ) );
			},
			closeUndo: ( flushedTerm ) => useToastStore.getState().removeToast( getToastId( flushedTerm ) )
		});

		toast(
			({ closeToast }: ToastContentProps ) => (
				<DeletedTermToast
					term={ term }
					onUndo={ () => {
						undoDeletion( term );
						closeToast();
					} }
				/>
			),
			{ type: 'success', toastId: getToastId( term ), autoClose: UNDO_WINDOW_MS }
		);
	};
}
