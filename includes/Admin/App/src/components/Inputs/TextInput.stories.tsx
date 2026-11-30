import type { Meta, StoryObj } from '@storybook/react-vite';
import TextInput from './TextInput';
import TextAreaInput from './TextAreaInput';

const meta = {
	title: 'Inputs/Text',
	component: TextInput,
	args: { placeholder: 'https://example.com/thank-you' },
	decorators: [ ( Story ) => <div className="max-w-md"><Story /></div> ]
} satisfies Meta<typeof TextInput>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Default: Story = {};

export const Filled: Story = { args: { defaultValue: 'https://burst-statistics.com/pricing' } };

export const Disabled: Story = { args: { disabled: true, defaultValue: 'Read only' } };

export const TextArea: Story = {
	render: () => <TextAreaInput placeholder="One IP address per line" rows={4} />
};
