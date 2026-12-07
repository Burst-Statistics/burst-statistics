import type { Meta, StoryObj } from '@storybook/react-vite';
import type { RevisionMarker } from '@/api/getPageRevisionsData';
import RevisionConversions from './RevisionConversions';

const revision: RevisionMarker = {
	id: 1,
	postId: 1,
	date: '2026-10-01 10:00:00',
	timestamp: 1790848800,
	firstTimestamp: 1790843400,
	author: 'Ann',
	authors: [ 'Ann', 'Bob' ],
	revisionCount: 3,
	overlapsOtherEdit: false,
	windowDays: 14,
	visitorsAfter: 840,
	scoreBefore: 68,
	scoreAfter: 84,
	changePercent: 23.5,
	confidence: 'high',
	description: '',
	sessionsBefore: 410,
	sessionsAfter: 460,
	conversionsBefore: 12,
	conversionsAfter: 21,
	hasEnoughConversions: true,
	conversionRateBefore: 2.9,
	conversionRateAfter: 4.6
};

const meta = {
	title: 'Pages/Revision conversions',
	component: RevisionConversions,
	parameters: {
		docs: {
			description: {
				component:
					'Conversion and sales lines under a revision group. Rates need at least 5 conversions in both windows. Below that only the counts show, without percentage or colour. The sales lines are left out for users who may not see sales.'
			}
		}
	}
} satisfies Meta<typeof RevisionConversions>;

export default meta;
type Story = StoryObj<typeof meta>;

export const ConversionRate: Story = {
	args: { revision }
};

export const TooFewConversions: Story = {
	args: {
		revision: {
			...revision,
			conversionsBefore: 2,
			conversionsAfter: 3,
			hasEnoughConversions: false,
			conversionRateBefore: null,
			conversionRateAfter: null
		}
	}
};

export const WithSales: Story = {
	args: {
		revision: {
			...revision,
			sales: {
				currency: 'EUR',
				ordersBefore: 6,
				ordersAfter: 9,
				revenueBefore: 410,
				revenueAfter: 920,
				hasEnoughOrders: true,
				ordersPer100SessionsBefore: 1.5,
				ordersPer100SessionsAfter: 2,
				revenuePerSessionBefore: 1,
				revenuePerSessionAfter: 2
			}
		}
	}
};

export const SalesTooFewOrders: Story = {
	args: {
		revision: {
			...revision,
			sales: {
				currency: 'EUR',
				ordersBefore: 1,
				ordersAfter: 2,
				revenueBefore: 40,
				revenueAfter: 90,
				hasEnoughOrders: false,
				ordersPer100SessionsBefore: null,
				ordersPer100SessionsAfter: null,
				revenuePerSessionBefore: null,
				revenuePerSessionAfter: null
			}
		}
	}
};

export const OverlappingEdit: Story = {
	args: {
		revision: {
			...revision,
			overlapsOtherEdit: true,
			hasEnoughConversions: false,
			conversionRateBefore: null,
			conversionRateAfter: null
		}
	}
};

export const NothingToCompare: Story = {
	args: {
		revision: {
			...revision,
			conversionsBefore: 0,
			conversionsAfter: 0,
			hasEnoughConversions: false,
			conversionRateBefore: null,
			conversionRateAfter: null
		}
	}
};
