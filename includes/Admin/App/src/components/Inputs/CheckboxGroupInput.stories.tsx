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

export const WithDescriptions: Story = {
	args: {
		id: 'spam_blocking_presets',
		label: 'Browser and bot blocking presets',
		value: [ 'ancient_browsers' ],
		options: {
			ancient_browsers: 'Ancient browsers (pre-2022 and Internet Explorer)',
			outdated_browsers: 'Outdated browsers (more than 2 years old)'
		},
		optionDescriptions: {
			ancient_browsers: 'Blocks Internet Explorer plus Chrome, Edge and Firefox below version 100, Safari below 13 and Opera below 85.',
			outdated_browsers: 'Blocks Chrome, Edge and Firefox below version 126, Safari below 18, Opera below 110 and Internet Explorer.'
		}
	}
};
