import type { Meta, StoryObj } from '@storybook/react-vite';
import { DashboardGrid } from '../../../.storybook/DashboardGrid';
import LiveVisitorsBlock from './LiveVisitorsBlock';

const meta = {
	title: 'Blocks/Live visitors block',
	component: LiveVisitorsBlock,
	parameters: {
		route: '/',
		docs: {
			description: {
				component: 'Live visitors as their own block, in the Goals block\'s place when essentials mode hides goals. With goals on, live visitors stay a tab of the Overview block. Uses the product tour\'s mock data.'
			}
		}
	},
	decorators: [ ( Story ) => <DashboardGrid><Story /></DashboardGrid> ]
} satisfies Meta<typeof LiveVisitorsBlock>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Default: Story = {};
