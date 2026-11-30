import type { Meta, StoryObj } from '@storybook/react-vite';

const SHADOWS = [
	{ cls: 'shadow-xs', usage: 'Blocks' },
	{ cls: 'shadow-layered-low-b', usage: 'Raised controls' },
	{ cls: 'shadow-layered-mid-b', usage: 'Popovers, dropdowns' },
	{ cls: 'shadow-layered-high-b', usage: 'Sheets, drawers' },
	{ cls: 'shadow-stickyFooter', usage: 'Sticky footers' }
];

const RINGS = [
	{ cls: 'shadow-ringPrimary', usage: 'Primary button hover' },
	{ cls: 'shadow-ringSecondary', usage: 'Secondary button hover' },
	{ cls: 'shadow-ringNeutral', usage: 'Tertiary button hover' },
	{ cls: 'shadow-ringDanger', usage: 'Danger button hover' },
	{ cls: 'shadow-ringSubtle', usage: 'Dashed button hover' }
];

const Z_INDEX = [
	[ 'z-base', '1', 'Content' ],
	[ 'z-interactive', '10', 'Hover states, click to filter' ],
	[ 'z-sticky', '100', 'Sticky table headers' ],
	[ 'z-dropdown', '1000', 'Selects, menus' ],
	[ 'z-popover', '2000', 'Popovers' ],
	[ 'z-overlay', '100000', 'Full screen backdrops (above WP sidebar)' ],
	[ 'z-drawer', '100010', 'Sheets, drawers' ],
	[ 'z-modal', '100020', 'Dialogs' ],
	[ 'z-toast', '100050', 'Toasts, tooltips' ],
	[ 'z-max', '150000', 'Blocking overlays, select menus' ]
];

const ShadowGrid = ({ items }: { items: { cls: string; usage: string }[] }) => (
	<div className="grid grid-cols-5 gap-6">
		{items.map( ({ cls, usage }) => (
			<div key={cls} className="flex flex-col gap-2">
				<div className={`h-20 rounded-lg bg-white ${cls}`} />
				<code className="text-sm">{cls}</code>
				<span className="text-sm text-text-gray">{usage}</span>
			</div>
		) )}
	</div>
);

const meta = {
	title: 'Foundations/Elevation',
	parameters: {
		docs: {
			description: {
				component:
					'Depth stays subtle. Use the layered shadows and the named z-index scale; never a raw `z-[9999]`.'
			}
		}
	}
} satisfies Meta;

export default meta;
type Story = StoryObj<typeof meta>;

export const Shadows: Story = { render: () => <ShadowGrid items={SHADOWS} /> };

export const FocusRings: Story = { render: () => <ShadowGrid items={RINGS} /> };

export const ZIndex: Story = {
	name: 'Z-index scale',
	render: () => (
		<table className="w-full max-w-2xl text-left text-base">
			<thead className="text-sm text-text-gray">
				<tr>
					<th className="py-2">Class</th>
					<th>Value</th>
					<th>Use for</th>
				</tr>
			</thead>
			<tbody className="divide-y divide-gray-200">
				{Z_INDEX.map( ([ cls, value, usage ]) => (
					<tr key={cls}>
						<td className="py-2"><code>{cls}</code></td>
						<td>{value}</td>
						<td className="text-text-gray">{usage}</td>
					</tr>
				) )}
			</tbody>
		</table>
	)
};
