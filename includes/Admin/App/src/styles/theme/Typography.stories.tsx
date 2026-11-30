import type { Meta, StoryObj } from '@storybook/react-vite';

const SIZES = [
	{ cls: 'text-5xl', px: '56px', usage: 'Hero numbers' },
	{ cls: 'text-4xl', px: '30px', usage: '' },
	{ cls: 'text-3xl', px: '24px', usage: 'Primary metric in a block' },
	{ cls: 'text-2xl', px: '20px', usage: 'Page titles' },
	{ cls: 'text-xl', px: '18px', usage: '' },
	{ cls: 'text-lg', px: '16px', usage: 'Block and modal titles (font-semibold)' },
	{ cls: 'text-md', px: '14px', usage: 'Field labels (font-medium)' },
	{ cls: 'text-base', px: '13px', usage: 'Body, buttons, inputs' },
	{ cls: 'text-sm', px: '12px', usage: 'Subtitles, context text, small buttons' },
	{ cls: 'text-xs', px: '10px', usage: 'Badges' },
	{ cls: 'text-xxs', px: '9px', usage: 'Chart axis labels' }
];

const WEIGHTS = [
	{ cls: 'font-normal', usage: 'Body text' },
	{ cls: 'font-medium', usage: 'Labels, buttons' },
	{ cls: 'font-semibold', usage: 'Titles, primary numbers' }
];

const meta = {
	title: 'Foundations/Typography',
	parameters: {
		docs: {
			description: {
				component:
					'The scale is smaller than Tailwind\'s default to fit the WordPress admin (`text-base` is 13px). Hierarchy comes from size and weight, not color. One dominant number or title per block.'
			}
		}
	}
} satisfies Meta;

export default meta;
type Story = StoryObj<typeof meta>;

export const Scale: Story = {
	render: () => (
		<div className="flex flex-col divide-y divide-gray-200">
			{SIZES.map( ({ cls, px, usage }) => (
				<div key={cls} className="grid grid-cols-[120px_60px_1fr_260px] items-baseline gap-4 py-3">
					<code className="text-sm text-text-gray">{cls}</code>
					<span className="text-sm text-text-gray-light">{px}</span>
					<span className={`${cls} truncate text-text-black`}>Most visitors arrive from search</span>
					<span className="text-sm text-text-gray">{usage}</span>
				</div>
			) )}
		</div>
	)
};

export const Weights: Story = {
	render: () => (
		<div className="flex flex-col gap-3">
			{WEIGHTS.map( ({ cls, usage }) => (
				<div key={cls} className="flex items-baseline gap-4">
					<code className="w-32 text-sm text-text-gray">{cls}</code>
					<span className={`${cls} w-80 text-lg`}>Conversions grew 12% this week</span>
					<span className="text-sm text-text-gray">{usage}</span>
				</div>
			) )}
		</div>
	)
};

export const BlockHierarchy: Story = {
	name: 'Hierarchy in a block',
	render: () => (
		<div className="max-w-md rounded-xl border border-gray-200 bg-white p-6">
			<h2 className="text-lg font-semibold">Search brings in most visitors</h2>
			<p className="text-sm text-text-gray">Last 30 days compared to the period before</p>
			<p className="mt-6 text-3xl font-semibold">8,412</p>
			<p className="text-sm text-text-gray">visitors from organic search</p>
		</div>
	)
};
