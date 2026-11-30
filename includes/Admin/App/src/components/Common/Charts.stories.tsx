import type { Meta, StoryObj } from '@storybook/react-vite';
import ExplanationAndStatsItem from './ExplanationAndStatsItem';
import { ChartLegend } from './ChartLegend';
import { ChartTooltip } from './ChartTooltip';
import { ChartEmptyState } from './ChartEmptyState';
import { ChartErrorNotice } from './ChartErrorNotice';
import CommunityComparisonIndicator from './CommunityComparisonIndicator';
import { METRIC_COLORS, METRIC_LABELS } from '@/components/Statistics/insightsConfig';

const meta = {
	title: 'Charts/Building blocks',
	parameters: {
		docs: {
			description: {
				component:
					'The pieces every dashboard block is built from: the stat row, legends, tooltips and empty and error states. Charts themselves are Nivo, configured per block; see Dashboards for them in context.'
			}
		}
	},
	decorators: [ ( Story ) => <div className="max-w-md rounded-xl border border-gray-200 bg-white p-6"><Story /></div> ]
} satisfies Meta;

export default meta;
type Story = StoryObj<typeof meta>;

export const StatRow: Story = {
	name: 'Stat row',
	render: () => (
		<div className="flex flex-col">
			<ExplanationAndStatsItem iconKey="pageviews" title="Pageviews" subtitle="1.4 pageviews per session" value="5.4K" exactValue={5420} change="↑ 15.8%" changeStatus="positive" />
			<ExplanationAndStatsItem iconKey="bounces" title="Bounce rate" subtitle="1,335 visitors bounced" value="32%" exactValue={null} change="↓ 4.4%" changeStatus="negative" />
			<ExplanationAndStatsItem iconKey="time" title="Avg. time on page" subtitle="Across 5.4K pageviews" value="02:34" exactValue={null} change="0%" changeStatus="neutral" />
		</div>
	)
};

export const CommunityComparison: Story = {
	render: () => (
		<div className="flex flex-col gap-3">
			{([ 'active', 'pending', 'filtered', 'disabled' ] as const ).map( ( state ) => (
				<div key={state} className="flex items-center gap-4">
					<code className="w-20 text-sm text-text-gray">{state}</code>
					<CommunityComparisonIndicator comparison={{ state, text: 'Better than 72% of similar sites' }} />
				</div>
			) )}
		</div>
	)
};

export const Legend: Story = {
	render: () => (
		<ChartLegend
			items={[
				{ key: 'visitors', color: METRIC_COLORS.visitors, label: METRIC_LABELS.visitors },
				{ key: 'pageviews', color: METRIC_COLORS.pageviews, label: METRIC_LABELS.pageviews },
				{ key: 'previous', color: 'var(--color-gray-500)', label: 'Previous period', dashed: true }
			]}
		/>
	)
};

export const Tooltip: Story = {
	render: () => (
		<ChartTooltip>
			<p className="text-sm font-semibold">Thu 13 November</p>
			<p className="text-sm text-text-gray">Visitors: 1,284</p>
			<p className="text-sm text-text-gray">Pageviews: 2,940</p>
		</ChartTooltip>
	)
};

export const EmptyState: Story = {
	render: () => <ChartEmptyState message="No data for this period yet." />
};

export const ErrorState: Story = {
	render: () => <ChartErrorNotice message="Could not load the chart. Try again later." />
};
