import type { Meta, StoryObj } from '@storybook/react-vite';
import OpportunityCard from './OpportunityCard';

const noop = () => {}; // eslint-disable-line @typescript-eslint/no-empty-function

const meta = {
	title: 'Common/OpportunityCard',
	component: OpportunityCard,
	args: {
		canManage: true,
		onDismiss: noop,
		onSnooze: noop
	},
	decorators: [
		( Story ) => (
			<div className="max-w-xl bg-blue-50 p-4">
				<Story />
			</div>
		)
	]
} satisfies Meta<typeof OpportunityCard>;

export default meta;
type Story = StoryObj<typeof meta>;

export const CriticalSalesExpanded: Story = {
	args: {
		defaultExpanded: true,
		showBadge: true,
		item: {
			key: 'checkout-abandonment',
			type: 'critical',
			source: 'sales',
			title: 'Checkout abandonment is rising',
			message: 'More visitors than usual leave during checkout without completing their order.',
			recommendation: 'Shorten the checkout form and show shipping costs earlier.',
			url: 'https://burst-statistics.com/reduce-checkout-abandonment/'
		}
	}
};

export const RecommendedAICollapsed: Story = {
	args: {
		defaultExpanded: false,
		showBadge: true,
		item: {
			key: 'ai_posts_cta',
			type: 'recommended',
			source: 'ai',
			title: 'Your best-read posts have no call to action',
			message: 'Top blog articles drive 41% of organic entrances with low click-through rates.',
			recommendation: 'Add a clear internal link or product CTA mid-article.',
			url: null
		}
	}
};

export const OpportunityAICollapsed: Story = {
	args: {
		defaultExpanded: false,
		showBadge: true,
		item: {
			key: 'ai_mobile_pricing',
			type: 'opportunity',
			source: 'ai',
			title: 'Your pricing page loses most mobile visitors',
			message: 'Mobile sessions exit /pricing more often than desktop sessions.',
			recommendation: 'Move the plan comparison summary higher on mobile viewports.',
			url: null
		}
	}
};
