import type { Meta, StoryObj } from '@storybook/react-vite';
import { useState } from 'react';
import CheckboxGroupInput from './CheckboxGroupInput';

const meta = {
	title: 'Inputs/Checkbox group',
	component: CheckboxGroupInput,
	args: {
		id: 'user_role_blocklist',
		label: 'Exclude roles',
		value: [ 'administrator' ],
		options: {
			administrator: 'Administrator',
			editor: 'Editor',
			author: 'Author',
			subscriber: 'Subscriber'
		},
		onChange: () => {}
	},
	render: function Render( args ) {
		const [ value, setValue ] = useState( args.value );
		return <CheckboxGroupInput {...args} value={value} onChange={setValue} />;
	}
} satisfies Meta<typeof CheckboxGroupInput>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Default: Story = {};

export const Disabled: Story = { args: { disabled: true } };
