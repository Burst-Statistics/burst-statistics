import { createRoot } from '@wordpress/element';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';

import NetworkApp from './NetworkApp';
import { ThemeProvider } from '@/hooks/useTheme';
import { settings } from './api';
import { BurstToastContainer } from '@/components/Common/Toast/ToastContainer';

/**
 * Mount the network overview into the page Network_Page renders.
 *
 * Its own entry, not a route of the dashboard app: nothing in the per-site
 * router can run in network admin.
 */
const queryClient = new QueryClient({
	defaultOptions: {
		queries: {

			// The list is served from a snapshot written once a day, so there
			// is nothing to gain from refetching it on every window focus.
			refetchOnWindowFocus: false,
			staleTime: 60 * 1000,
			retry: 1
		}
	}
});

const container = document.getElementById( settings().root_id );

if ( container ) {
	createRoot( container ).render(
		<QueryClientProvider client={queryClient}>
			<ThemeProvider>
				<NetworkApp />
				<BurstToastContainer />
			</ThemeProvider>
		</QueryClientProvider>
	);
}
