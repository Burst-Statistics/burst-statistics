import useShareableLinkStore from '@/store/useShareableLinkStore';
import { useTourStore } from '@/store/useTourStore';

/**
 * Whether the visitor may delete search terms. The tour shows example terms, which
 * must not delete real ones with the same text.
 *
 * @return {boolean} True for users who can manage Burst, outside share links and the tour.
 */
export function useCanDeleteSearchTerms(): boolean {
	const isShareableLinkViewer = useShareableLinkStore( ( state ) => state.isShareableLinkViewer );
	const tourActive = useTourStore( ( state ) => state.tourActive );

	return ! isShareableLinkViewer && ! tourActive && Boolean( window.burst_settings?.manage_burst_statistics );
}
