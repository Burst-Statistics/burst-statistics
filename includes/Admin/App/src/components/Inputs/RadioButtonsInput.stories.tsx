import type { Meta, StoryObj } from '@storybook/react-vite';
import { useState } from 'react';
import RadioButtonsInput from './RadioButtonsInput';

const meta = {
	title: 'Inputs/Radio buttons',
	component: RadioButtonsInput,
	args: {
		inputId: 'goal_type',
		value: 'clicks',
		columns: 3,
		options: {
			clicks: { type: 'clicks', label: 'Clicks', icon: 'mouse', description: 'Track clicks on an element' },
			views: { type: 'views', label: 'Views', icon: 'eye', description: 'Track when an element is seen' },
			visits: { type: 'visits', label: 'Visits', icon: 'visitors', description: 'Track visits to a page' }
		},
		onChange: () => {}
	},
	render: function Render( args ) {
		const [ value, setValue ] = useState( args.value );
		return <RadioButtonsInput {...args} value={value} onChange={setValue} />;
	}
} satisfies Meta<typeof RadioButtonsInput>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Default: Story = {};

export const WithProOption: Story = {
	args: {
		options: {
			clicks: { type: 'clicks', label: 'Clicks', icon: 'mouse' },
			views: { type: 'views', label: 'Views', icon: 'eye' },
			hook: { type: 'hook', label: 'Hook', icon: 'code', pro: true }
		}
	}
};
