import useShareableLinkStore from '@/store/useShareableLinkStore';
import { useTourStore } from '@/store/useTourStore';

/**
 * Whether the visitor manages Burst on this site and is looking at real data:
 * not on a share link, and not in the tour, which shows mock data. Use it for
 * actions that change data or reach outside the dashboard.
 *
 * @return {boolean} True for users who can manage Burst, outside share links and the tour.
 */
export function useCanManageDashboard(): boolean {
	const isShareableLinkViewer = useShareableLinkStore( ( state ) => state.isShareableLinkViewer );
	const tourActive = useTourStore( ( state ) => state.tourActive );

	return ! isShareableLinkViewer && ! tourActive && Boolean( window.burst_settings?.manage_burst_statistics );
}
