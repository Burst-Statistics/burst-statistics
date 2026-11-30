import type { Meta, StoryObj } from '@storybook/react-vite';
import { Block } from './Block';
import { BlockHeadingStandard } from './BlockHeadingStandard';
import { BlockContent } from './BlockContent';
import { BlockFooter } from './BlockFooter';
import ButtonInput from '@/components/Inputs/ButtonInput';
import SelectInput from '@/components/Inputs/SelectInput';
import { InsightCallout } from '@/components/Common/InsightCallout';

const meta = {
	title: 'Blocks/Block',
	component: Block,
	parameters: {
		docs: {
			description: {
				component:
					'Every dashboard surface is a `Block` with `BlockHeadingStandard`, `BlockContent` and an optional `BlockFooter`. Titles state a conclusion ("Search brings in most visitors"), not a label ("Sources"). One control goes in the `controls` slot.'
			}
		}
	},
	decorators: [ ( Story ) => <div className="grid max-w-2xl grid-cols-12"><Story /></div> ]
} satisfies Meta<typeof Block>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Standard: Story = {
	args: { children: null },
	render: () => (
		<Block>
			<BlockHeadingStandard
				title="Search brings in most visitors"
				subtitle="Last 30 days"
				controls={<SelectInput value="30" onChange={() => {}} options={{ 7: 'Last 7 days', 30: 'Last 30 days' }} />}
			/>
			<BlockContent>
				<p className="text-3xl font-semibold">8,412</p>
				<p className="text-sm text-text-gray">visitors from organic search, 54% of all traffic</p>
			</BlockContent>
			<BlockFooter>
				<InsightCallout>Up 12% compared to the previous 30 days.</InsightCallout>
				<ButtonInput btnVariant="tertiary" size="sm">View sources</ButtonInput>
			</BlockFooter>
		</Block>
	)
};

export const Loading: Story = {
	args: { children: null },
	render: () => (
		<Block>
			<BlockHeadingStandard title="Top pages" isLoading />
			<BlockContent>
				<div className="h-24 animate-pulse rounded-md bg-gray-100" />
			</BlockContent>
		</Block>
	)
};

export const ProFeature: Story = {
	name: 'Pro feature',
	args: { children: null },
	render: () => (
		<Block>
			<BlockHeadingStandard title="Sales grew 8% this month" subtitle="Ecommerce" pro proId="sales" />
			<BlockContent>
				<p className="text-sm text-text-gray">Pro blocks show a Pro badge next to the title when the license does not cover them.</p>
			</BlockContent>
		</Block>
	)
};
