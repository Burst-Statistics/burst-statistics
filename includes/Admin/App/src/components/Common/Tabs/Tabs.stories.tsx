import type { Meta, StoryObj } from '@storybook/react-vite';
import { TabsList, TabsContent } from './index';

const TABS = [
	{ id: 'pages', title: 'Pages' },
	{ id: 'referrers', title: 'Referrers' },
	{ id: 'campaigns', title: 'Campaigns' }
];

const meta = {
	title: 'Navigation/Tabs',
	component: TabsList,
	args: { tabConfig: TABS, tabGroup: 'storybook-tabs' }
} satisfies Meta<typeof TabsList>;

export default meta;
type Story = StoryObj<typeof meta>;

export const WithBadgeAndColours: Story = {
	args: {
		tabGroup: 'storybook-tabs-badge',
		tabConfig: [
			{ id: 'activity', title: 'Activity', activeStyle: 'blue' },
			{ id: 'opportunities', title: 'Opportunities', activeStyle: 'orange', badge: 5 },
			{ id: 'live-visitors', title: 'Live visitors', activeStyle: 'green' }
		]
	},
	render: ( args ) => (
		<div className="max-w-md">
			<TabsList {...args} />
		</div>
	)
};

export const Default: Story = {
	render: ( args ) => (
		<div className="flex max-w-md flex-col gap-4">
			<TabsList {...args} />
			{TABS.map( ( tab ) => (
				<TabsContent key={tab.id} group={args.tabGroup} id={tab.id}>
					<p className="text-base text-text-gray">{tab.title} content</p>
				</TabsContent>
			) )}
		</div>
	)
};
