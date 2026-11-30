import type { Meta, StoryObj } from '@storybook/react-vite';
import { useState } from 'react';
import SwitchInput from './SwitchInput';

const meta = {
	title: 'Inputs/Switch',
	component: SwitchInput,
	args: { value: true, onChange: () => {} },
	render: function Render( args ) {
		const [ checked, setChecked ] = useState( Boolean( args.value ) );
		return <SwitchInput {...args} value={checked} onChange={setChecked} />;
	}
} satisfies Meta<typeof SwitchInput>;

export default meta;
type Story = StoryObj<typeof meta>;

export const On: Story = {};

export const Off: Story = { args: { value: false } };

export const Small: Story = { args: { size: 'small' } };

export const Disabled: Story = { args: { disabled: true } };
