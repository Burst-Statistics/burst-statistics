import type { Meta, StoryObj } from '@storybook/react-vite';
import FieldWrapper from './FieldWrapper';
import TextInput from '@/components/Inputs/TextInput';
import SwitchInput from '@/components/Inputs/SwitchInput';

const meta = {
	title: 'Fields/Field wrapper',
	component: FieldWrapper,
	args: {
		label: 'Exclude IP addresses',
		inputId: 'ip_blocklist',
		children: <TextInput id="ip_blocklist" placeholder="127.0.0.1" />
	},
	parameters: {
		docs: {
			description: {
				component:
					'The shell around every settings field: label, badges, help tooltip, context text, error and warning. Settings fields in `config/fields.php` render through this. Switches align with the label; everything else stacks.'
			}
		}
	},
	decorators: [
		( Story ) => (
			<div className="max-w-2xl rounded-xl border border-gray-200 bg-white">
				<Story />
			</div>
		)
	]
} satisfies Meta<typeof FieldWrapper>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Default: Story = {};

export const WithHelpAndContext: Story = {
	name: 'Help and context',
	args: {
		help: 'Visits from these addresses are not counted.',
		context: { text: 'Use a new line for each address.', url: 'https://burst-statistics.com/', link_text: 'Read more' }
	}
};

export const Required: Story = { args: { required: true } };

export const Recommended: Story = { args: { recommended: true } };

export const Disabled: Story = {
	args: { disabled: true, children: <TextInput id="ip_blocklist" disabled /> }
};

export const Pro: Story = { args: { pro: {} } };

export const Error: Story = { args: { error: 'Enter a valid IP address.' } };

export const Warning: Story = { args: { warning: 'This also excludes your own visits.' } };

export const SwitchAligned: Story = {
	name: 'Switch aligned with label',
	args: {
		label: 'Enable turbo mode',
		inputId: 'enable_turbo_mode',
		alignWithLabel: true,
		help: 'Loads the tracking script in the footer.',
		children: <SwitchInput id="enable_turbo_mode" value onChange={() => {}} />
	}
};
