import type { Meta, StoryObj } from '@storybook/react-vite';
import { fn } from 'storybook/test';
import ButtonInput from './ButtonInput';

const meta = {
	title: 'Inputs/Button',
	component: ButtonInput,
	args: {
		children: 'Save settings',
		onClick: fn()
	},
	parameters: {
		docs: {
			description: {
				component:
					'One primary button per view. Secondary (blue) is the default. Tertiary for low-emphasis actions, danger only for destructive ones. Pass `link` to render a router link.'
			}
		}
	}
} satisfies Meta<typeof ButtonInput>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Primary: Story = { args: { btnVariant: 'primary' } };

export const Secondary: Story = { args: { btnVariant: 'secondary' } };

export const Tertiary: Story = { args: { btnVariant: 'tertiary', children: 'Cancel' } };

export const Danger: Story = { args: { btnVariant: 'danger', children: 'Delete goal' } };

export const Disabled: Story = { args: { btnVariant: 'primary', disabled: true } };

export const Overview: Story = {
	render: ( args ) => (
		<div className="flex flex-col gap-4">
			{([ 'sm', 'md', 'lg' ] as const ).map( ( size ) => (
				<div key={size} className="flex items-center gap-3">
					<code className="w-8 text-sm text-text-gray">{size}</code>
					<ButtonInput {...args} size={size} btnVariant="primary">Primary</ButtonInput>
					<ButtonInput {...args} size={size} btnVariant="secondary">Secondary</ButtonInput>
					<ButtonInput {...args} size={size} btnVariant="tertiary">Tertiary</ButtonInput>
					<ButtonInput {...args} size={size} btnVariant="danger">Danger</ButtonInput>
				</div>
			) )}
		</div>
	)
};
