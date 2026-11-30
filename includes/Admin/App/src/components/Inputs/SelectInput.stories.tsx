import type { Meta, StoryObj } from '@storybook/react-vite';
import { useState } from 'react';
import SelectInput from './SelectInput';

const OPTIONS = {
	daily: 'Daily',
	weekly: 'Weekly',
	monthly: 'Monthly'
};

const meta = {
	title: 'Inputs/Select',
	component: SelectInput,
	args: {
		value: 'weekly',
		options: OPTIONS,
		onChange: () => {}
	},
	render: function Render( args ) {
		const [ value, setValue ] = useState( args.value );
		return <SelectInput {...args} value={value} onChange={setValue} />;
	}
} satisfies Meta<typeof SelectInput>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Default: Story = {};

export const Disabled: Story = { args: { disabled: true } };

export const DisabledOptions: Story = {
	name: 'Some options disabled',
	args: { disabled: [ 'monthly' ] }
};
