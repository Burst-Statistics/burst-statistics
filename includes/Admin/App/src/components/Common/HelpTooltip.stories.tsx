import type { Meta, StoryObj } from '@storybook/react-vite';
import HelpTooltip from './HelpTooltip';

const meta = {
	title: 'Overlays/Help tooltip',
	component: HelpTooltip,
	args: {
		content: 'Bounce rate is the share of sessions with only one pageview.',
		children: <span className="cursor-default border-b border-dashed border-gray-500 text-base">Bounce rate</span>
	},
	parameters: {
		docs: {
			description: {
				component:
					'Progressive disclosure for definitions. Keep content to one or two sentences. Use `rich` for metric explainers with more structure.'
			}
		}
	},
	decorators: [ ( Story ) => <div className="pt-24"><Story /></div> ]
} satisfies Meta<typeof HelpTooltip>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Default: Story = {};

export const Rich: Story = {
	args: {
		variant: 'rich',
		content: (
			<div className="flex flex-col gap-1">
				<strong className="text-base">Bounce rate</strong>
				<span className="text-sm">The share of sessions with only one pageview. Lower usually means visitors find a next step.</span>
			</div>
		)
	}
};
