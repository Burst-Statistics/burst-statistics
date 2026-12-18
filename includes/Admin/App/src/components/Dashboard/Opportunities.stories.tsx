import type { Meta, StoryObj } from '@storybook/react-vite';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import Opportunities from './Opportunities';
import type { OpportunitiesResponse } from '@/utils/opportunities';

const renderWithSeededData = ( seeded: OpportunitiesResponse ) => {
	const client = new QueryClient({
		defaultOptions: { queries: { retry: false, staleTime: Infinity } }
	});
	client.setQueryData([ 'opportunities' ], seeded );

	return (
		<QueryClientProvider client={client}>
			<div className="max-w-xl bg-blue-50 p-6">
				<Opportunities />
			</div>
		</QueryClientProvider>
	);
};

const meta = {
	title: 'Dashboard/Opportunities',
	component: Opportunities
} satisfies Meta<typeof Opportunities>;

export default meta;
type Story = StoryObj<typeof meta>;

export const WithAiDisconnected: Story = {
	render: () => renderWithSeededData({
		ai_connected: false,
		ai_enabled: false,
		ai_stale: false,
		generated_at: 0,
		opportunities: [
			{
				key: 'checkout-abandonment',
				type: 'critical',
				source: 'sales',
				title: 'Checkout abandonment is rising',
				message: 'More visitors than usual leave during checkout without completing their order.',
				recommendation: 'Shorten the checkout form and show shipping costs earlier.',
				url: 'https://burst-statistics.com/reduce-checkout-abandonment/'
			},
			{
				key: 'repeat-bundles',
				type: 'recommended',
				source: 'sales',
				title: 'Returning customers respond well to bundles',
				message: 'Repeat buyers spend more per order when bundle options are visible.',
				recommendation: 'Offer complementary products on the cart page.',
				url: null
			}
		]
	})
};

export const WithAiConnectedNotSwitchedOn: Story = {
	render: () => renderWithSeededData({
		ai_connected: true,
		ai_enabled: false,
		ai_stale: false,
		generated_at: 0,
		opportunities: []
	})
};

export const WithAiConnected: Story = {
	render: () => renderWithSeededData({
		ai_connected: true,
		ai_enabled: true,
		ai_stale: false,
		generated_at: 1700000000,
		opportunities: [
			{
				key: 'checkout-abandonment',
				type: 'critical',
				source: 'sales',
				title: 'Checkout abandonment is rising',
				message: 'More visitors than usual leave during checkout without completing their order.',
				recommendation: 'Shorten the checkout form and show shipping costs earlier.',
				url: 'https://burst-statistics.com/reduce-checkout-abandonment/'
			},
			{
				key: 'ai_mobile_pricing',
				type: 'opportunity',
				source: 'ai',
				title: 'Your pricing page loses most mobile visitors',
				message: 'Mobile sessions exit /pricing more often than desktop sessions.',
				recommendation: 'Move the key comparison table above the fold on mobile.',
				url: null
			},
			{
				key: 'repeat-bundles',
				type: 'recommended',
				source: 'sales',
				title: 'Returning customers respond well to bundles',
				message: 'Repeat buyers spend more per order when bundle options are visible.',
				recommendation: 'Offer complementary products on the cart page.',
				url: null
			},
			{
				key: 'ai_posts_cta',
				type: 'recommended',
				source: 'ai',
				title: 'Your best-read posts have no call to action',
				message: 'Top blog articles drive organic entrances with low conversion flow.',
				recommendation: 'Add a clear CTA block inside top articles.',
				url: null
			}
		]
	})
};
