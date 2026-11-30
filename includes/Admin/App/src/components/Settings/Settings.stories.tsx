import type { Meta, StoryObj } from '@storybook/react-vite';
import { SettingsPageStory } from '../../../.storybook/SettingsPageStory';
import { SETTINGS_PAGES } from '../../../.storybook/fixtures/settingsPages';

const meta = {
	title: 'Fields/Settings pages',
	component: SettingsPageStory,
	parameters: {
		docs: {
			description: {
				component:
					'The settings pages as the plugin renders them, built from the field definitions in `config/fields.php`. Conditional fields, recommended badges, validation and the save footer all work. Switch the License toolbar to see Pro locks and overlays. Save logs the changed values in the Actions panel.'
			}
		}
	}
} satisfies Meta<typeof SettingsPageStory>;

export default meta;
type Story = StoryObj<typeof meta>;

export const General: Story = { args: { page: SETTINGS_PAGES.general } };

export const Features: Story = {
	args: { page: SETTINGS_PAGES.features },
	parameters: { docs: { description: { story: 'Switch on "Track custom events" to reveal the fields that depend on it.' } } }
};

export const Advanced: Story = { args: { page: SETTINGS_PAGES.advanced } };

export const Data: Story = {
	args: { page: SETTINGS_PAGES.data },
	parameters: { docs: { description: { story: 'Choose "Automatically Delete" to reveal the retention and confirmation fields.' } } }
};

export const Notifications: Story = { args: { page: SETTINGS_PAGES.notifications } };

export const ReportCustomization: Story = {
	name: 'Report customization',
	args: { page: SETTINGS_PAGES.customization },
	parameters: { docs: { description: { story: 'Agency-tier fields. Set the License toolbar to Agency to unlock them.' } } }
};
