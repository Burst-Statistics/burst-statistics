import type { Meta, StoryObj } from '@storybook/react-vite';
import { fn } from 'storybook/test';
import IconButton from './IconButton';

const meta = {
	title: 'Inputs/Icon button',
	component: IconButton,
	args: {
		icon: 'filter',
		label: 'Add filter',
		onClick: fn()
	},
	parameters: {
		docs: {
			description: {
				component:
					'Icon-only buttons are round and need an `ariaLabel`. `dashed` is reserved for "add" triggers in the filter row. `default` and `solid` are legacy aliases for `secondary` and `tertiary`.'
			}
		}
	}
} satisfies Meta<typeof IconButton>;

export default meta;
type Story = StoryObj<typeof meta>;

export const WithLabel: Story = { args: { variant: 'tertiary' } };

export const Dashed: Story = { args: { variant: 'dashed', icon: 'plus' } };

export const IconOnly: Story = {
	args: { label: undefined, ariaLabel: 'Settings', icon: 'cog', variant: 'tertiary' }
};

export const Overview: Story = {
	render: ( args ) => (
		<div className="flex flex-wrap items-center gap-3">
			{([ 'primary', 'secondary', 'tertiary', 'danger', 'dashed' ] as const ).map( ( variant ) => (
				<IconButton key={variant} {...args} variant={variant} label={variant} />
			) )}
			<IconButton {...args} label={undefined} ariaLabel="Settings" icon="cog" />
		</div>
	)
};
