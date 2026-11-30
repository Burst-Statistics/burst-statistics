import type { Meta, StoryObj } from '@storybook/react-vite';
import ProBadge from './ProBadge';
import NewBadge from './NewBadge';
import RecommendBadge from './RecommendBadge';
import DisabledBadge from './DisabledBadge';

const meta = {
	title: 'Feedback/Badges',
	parameters: {
		docs: {
			description: {
				component:
					'Badges label a feature, never a metric. `ProBadge` hides itself once the license covers the feature. `NewBadge` hides itself after its window passes, based on `VERSION_RELEASE_DATES`.'
			}
		}
	}
} satisfies Meta;

export default meta;
type Story = StoryObj<typeof meta>;

export const All: Story = {
	render: () => (
		<div className="flex flex-col gap-4">
			<div className="flex items-center gap-4">
				<code className="w-40 text-sm text-text-gray">ProBadge</code>
				<ProBadge id="sources" hasLink={false} />
				<ProBadge id="sources" label="Pro" hasLink={false} />
				<ProBadge id="sources" type="icon" hasLink={false} />
			</div>
			<div className="flex items-center gap-4">
				<code className="w-40 text-sm text-text-gray">NewBadge</code>
				<NewBadge version="3.7.5" days={36500} tooltipContent="Goals now have their own dashboard." />
			</div>
			<div className="flex items-center gap-4">
				<code className="w-40 text-sm text-text-gray">RecommendBadge</code>
				<RecommendBadge />
			</div>
			<div className="flex items-center gap-4">
				<code className="w-40 text-sm text-text-gray">DisabledBadge</code>
				<DisabledBadge />
			</div>
		</div>
	)
};
