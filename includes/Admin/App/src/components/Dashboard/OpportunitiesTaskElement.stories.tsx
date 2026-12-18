import type { Meta, StoryObj } from '@storybook/react-vite';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import OpportunitiesTaskElement from './OpportunitiesTaskElement';
import type { OpportunitiesResponse } from '@/utils/opportunities';

const renderWithSeededData = ( seeded: OpportunitiesResponse ) => {
	const client = new QueryClient({
		defaultOptions: { queries: { retry: false, staleTime: Infinity } }
	});
	client.setQueryData([ 'opportunities' ], seeded );

	return (
		<QueryClientProvider client={client}>
			<div className="max-w-xl bg-blue-50 p-6">
				<OpportunitiesTaskElement />
			</div>
		</QueryClientProvider>
	);
};

const meta = {
	title: 'Dashboard/OpportunitiesTaskElement',
	component: OpportunitiesTaskElement
} satisfies Meta<typeof OpportunitiesTaskElement>;

export default meta;
type Story = StoryObj<typeof meta>;

export const SalesAndAi: Story = {
	render: () => renderWithSeededData({
		ai_connected: true,
		ai_enabled: true,
		ai_stale: false,
		generated_at: 1765000000,
		opportunities: [
			{ key: 'checkout-abandonment', type: 'critical', source: 'sales', title: 'Checkout abandonment is rising' },
			{ key: 'ai_mobile_pricing', type: 'opportunity', source: 'ai', title: 'Your pricing page loses most mobile visitors.' }
		]
	} as OpportunitiesResponse )
};
