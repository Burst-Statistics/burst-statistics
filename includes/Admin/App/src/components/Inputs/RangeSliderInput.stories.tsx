import type { Meta, StoryObj } from '@storybook/react-vite';
import { useState } from 'react';
import RangeSliderInput from './RangeSliderInput';

const meta = {
	title: 'Inputs/Range slider',
	component: RangeSliderInput,
	args: {
		min: 0,
		max: 100,
		value: [ 20, 80 ],
		label: 'Scroll depth',
		formatValue: ( value: number ) => `${value}%`
	},
	decorators: [ ( Story ) => <div className="max-w-md"><Story /></div> ],
	render: function Render( args ) {
		const [ value, setValue ] = useState( args.value );
		return <RangeSliderInput {...args} value={value} onChange={setValue} />;
	}
} satisfies Meta<typeof RangeSliderInput>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Default: Story = {};

export const Disabled: Story = { args: { disabled: true } };
