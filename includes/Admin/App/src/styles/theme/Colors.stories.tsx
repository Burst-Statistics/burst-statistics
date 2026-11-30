import type { Meta, StoryObj } from '@storybook/react-vite';
import { METRIC_COLORS, METRIC_LABELS } from '@/components/Statistics/insightsConfig';
import { getSourceCategoryMeta } from '@/api/getDataTableData';

/**
 * Color tokens from `tokens.css`. Swatches read the CSS variables directly, so
 * the dark theme toolbar toggle shows the dark-scope overrides.
 */
const STEPS = [ '50', '100', '200', '300', '400', '500', '600', '700', '800', '900', '950' ];

const FAMILIES = [
	{ name: 'gray', usage: 'Foundation. Surfaces, borders, muted text. Most of the UI lives here.' },
	{ name: 'primary', usage: 'Brand green. Primary actions, positive change, Pro. Use sparingly.' },
	{ name: 'blue', usage: 'Secondary actions, links, info states.' },
	{ name: 'yellow', usage: 'Brand secondary. Highlights only.' },
	{ name: 'orange', usage: 'Warnings, insights.' },
	{ name: 'red', usage: 'Errors, destructive actions, negative change.' }
];

const TEXT_TOKENS = [
	{ token: 'text-black', usage: 'Headings, primary numbers, body text' },
	{ token: 'text-gray', usage: 'Subtitles, descriptions, secondary values' },
	{ token: 'text-gray-light', usage: 'Hints, placeholders, icons' },
	{ token: 'text-white', usage: 'Text on primary, blue and red surfaces' }
];

// Tailwind v4 only emits theme variables that a class uses. A hatched swatch
// means no component uses that step yet.
const UNUSED_PATTERN = 'repeating-linear-gradient(45deg, transparent 0 4px, rgb(0 0 0 / 0.08) 4px 8px)';

const Swatch = ({ variable, label }: { variable: string; label: string }) => (
	<div className="flex flex-col gap-1">
		<div
			className="h-12 rounded-md border border-gray-200"
			style={{ background: `var(${variable}, ${UNUSED_PATTERN})` }}
		/>
		<span className="text-xs text-text-gray">{label}</span>
	</div>
);

const Palette = () => (
	<div className="flex flex-col gap-8">
		{FAMILIES.map( ({ name, usage }) => (
			<section key={name}>
				<h3 className="text-md font-semibold">{name}</h3>
				<p className="mb-3 text-sm text-text-gray">{usage}</p>
				<div className="grid grid-cols-11 gap-2">
					{STEPS.map( ( step ) => (
						<Swatch
							key={step}
							variable={`--color-${name}-${step}`}
							label={step}
						/>
					) )}
				</div>
			</section>
		) )}
	</div>
);

const TextColors = () => (
	<div className="flex flex-col gap-3">
		{TEXT_TOKENS.map( ({ token, usage }) => (
			<div
				key={token}
				className="flex items-center gap-4 rounded-md border border-gray-200 p-3"
				style={'text-white' === token ? { background: 'var(--color-primary)' } : undefined}
			>
				<span className="w-40 text-lg font-semibold" style={{ color: `var(--color-${token})` }}>
					1,284 visitors
				</span>
				<code className="text-sm" style={{ color: `var(--color-${token})` }}>
					text-{token}
				</code>
				<span className="text-sm" style={{ color: `var(--color-${token})` }}>
					{usage}
				</span>
			</div>
		) )}
	</div>
);

const meta = {
	title: 'Foundations/Colors',
	parameters: {
		docs: {
			description: {
				component:
					'Ten shades of gray carry the interface. Color is reserved for meaning: an action, a state or a data series. Never use ad hoc hex values, `slate-*` or `zinc-*`. Hatched swatches are steps no component uses yet, so Tailwind leaves them out of the CSS.'
			}
		}
	}
} satisfies Meta;

export default meta;
type Story = StoryObj<typeof meta>;

export const Scales: Story = { render: () => <Palette /> };

export const Text: Story = { render: () => <TextColors /> };

const SOURCE_CATEGORIES = [ 'search', 'social', 'referral', 'paid', 'email', 'direct' ];

const DataSwatch = ({ color, label, token }: { color: string; label: string; token: string }) => (
	<div className="flex items-center gap-3">
		<span className="h-4 w-8 rounded-sm" style={{ background: color }} />
		<span className="w-32 text-base">{label}</span>
		<code className="text-sm text-text-gray">{token}</code>
	</div>
);

export const DataColors: Story = {
	name: 'Data colors',
	parameters: {
		docs: {
			description: {
				story: 'Series colors for charts. Metrics come from `insightsConfig.js`, source categories from `getSourceCategoryMeta()`. Reuse these so the same metric has the same color on every chart.'
			}
		}
	},
	render: () => (
		<div className="flex gap-16">
			<section className="flex flex-col gap-2">
				<h3 className="mb-1 text-md font-semibold">Metrics</h3>
				{Object.entries( METRIC_COLORS ).map( ([ key, color ]) => (
					<DataSwatch key={key} color={color} label={METRIC_LABELS[ key as keyof typeof METRIC_LABELS ] || key} token={color} />
				) )}
			</section>
			<section className="flex flex-col gap-2">
				<h3 className="mb-1 text-md font-semibold">Source categories</h3>
				{SOURCE_CATEGORIES.map( ( key ) => {
					const { label, color } = getSourceCategoryMeta( key );
					return <DataSwatch key={key} color={color} label={label} token={color} />;
				})}
			</section>
		</div>
	)
};
