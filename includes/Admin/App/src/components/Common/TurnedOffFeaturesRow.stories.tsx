import type { Meta, StoryObj } from '@storybook/react-vite';
import TurnedOffFeaturesRow from './TurnedOffFeaturesRow';

const meta = {
	title: 'Blocks/Turned off features row',
	component: TurnedOffFeaturesRow,
	parameters: {
		docs: {
			description: {
				component: 'Sits at the bottom of a dashboard page and lists the blocks hidden because their feature is off. Plain toggles turn on in place, Essentials mode and Search Console link to their settings. Renders nothing for viewers.'
			}
		}
	},

	// The row only renders for users who can change settings. Restore the flag
	// afterwards, so stories of the viewer state keep rendering as viewers.
	beforeEach: () => {
		const previous = window.burst_settings.manage_burst_statistics;
		window.burst_settings.manage_burst_statistics = true;
		return () => {
			window.burst_settings.manage_burst_statistics = previous;
		};
	},
	decorators: [ ( Story ) => <div className="grid grid-cols-12"><Story /></div> ]
} satisfies Meta<typeof TurnedOffFeaturesRow>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Engagement: Story = {
	args: { features: [ 'outgoing_links', 'custom_events', 'co2' ] }
};

export const SingleFeature: Story = {
	args: { features: [ 'search_console' ] }
};
