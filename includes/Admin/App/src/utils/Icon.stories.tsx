import type { Meta, StoryObj } from '@storybook/react-vite';
import Icon, { ICON_NAMES } from './Icon';

const meta = {
	title: 'Foundations/Icons',
	component: Icon,
	args: { name: 'visitors', size: 18, color: 'black' },
	parameters: {
		docs: {
			description: {
				component:
					'Lucide icons behind a Burst name map in `src/utils/Icon.tsx`. Add new icons to that map instead of importing from `lucide-react` directly. Icons support a metric, they never replace its label.'
			}
		}
	}
} satisfies Meta<typeof Icon>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Playground: Story = {};

export const ColourFromClassName: Story = {
	name: 'Colour from className',
	parameters: {
		docs: {
			description: {
				story: 'Without `color`, a text colour class in `className` sets the colour; without either, the icon follows the default text colour. Pass one of the two, not both.'
			}
		}
	},
	render: () => (
		<div className="flex items-center gap-4">
			<Icon name="error" size={24} className="text-red-700" />
			<Icon name="circle-check" size={24} className="text-green-700" />
			<Icon name="warning" size={24} className="text-amber-600" />
			<Icon name="visitors" size={24} />
		</div>
	)
};

export const Gallery: Story = {
	render: () => (
		<div className="grid grid-cols-[repeat(auto-fill,minmax(120px,1fr))] gap-2">
			{ICON_NAMES.map( ( name ) => (
				<div key={name} className="flex flex-col items-center gap-2 rounded-md border border-gray-200 bg-white p-3">
					<Icon name={name} size={20} color="gray" />
					<code className="text-xs text-text-gray">{name}</code>
				</div>
			) )}
		</div>
	)
};
