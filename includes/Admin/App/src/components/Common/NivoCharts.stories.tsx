import type { Meta, StoryObj } from '@storybook/react-vite';
import type { ReactNode } from 'react';
import { ResponsiveLine } from '@nivo/line';
import { ResponsiveBar } from '@nivo/bar';
import { ResponsivePie } from '@nivo/pie';
import { ResponsiveFunnel } from '@nivo/funnel';
import { ResponsiveHeatMap } from '@nivo/heatmap';
import { ResponsiveSankey } from '@nivo/sankey';
import { LINE_CHART_AXIS_BASE, LINE_CHART_BASE_PROPS } from './nivoLineConfig';
import { ChartLegend } from './ChartLegend';
import { METRIC_COLORS, METRIC_LABELS } from '@/components/Statistics/insightsConfig';
import { getSourceCategoryMeta } from '@/api/getDataTableData';

/* eslint-disable @typescript-eslint/no-explicit-any */

/** Grid and axis styling the app's bar and line charts share. */
const AXIS_THEME = LINE_CHART_BASE_PROPS.theme;

const DAYS = [ '2026-11-11', '2026-11-12', '2026-11-13', '2026-11-14', '2026-11-15', '2026-11-16', '2026-11-17' ];
const VISITORS = [ 110, 127, 132, 124, 109, 98, 92 ];
const PAGEVIEWS = [ 160, 185, 190, 184, 160, 137, 133 ];
const SOURCE_KEYS = [ 'search', 'social', 'referral', 'paid', 'email', 'direct' ];

/**
 * Card around a chart: Responsive Nivo charts need a parent with a height.
 *
 * @param props          Component props.
 * @param props.title    Conclusion-first title.
 * @param props.children Chart and legend.
 * @param props.height   Chart height in pixels.
 * @param props.legend   Optional legend next to the title.
 * @return The card.
 */
const ChartCard = ({ title, children, height = 320, legend }: { title: string; children: ReactNode; height?: number; legend?: ReactNode }) => (
	<div className="max-w-3xl rounded-xl border border-gray-200 bg-white p-6">
		<div className="mb-4 flex items-center justify-between gap-4">
			<h2 className="text-lg font-semibold">{title}</h2>
			{legend}
		</div>
		<div style={{ height }}>{children}</div>
	</div>
);

/**
 * Tooltip shell matching ChartTooltip, for Nivo's `tooltip` props.
 *
 * @param props          Component props.
 * @param props.children Tooltip content.
 * @return The tooltip.
 */
const Tip = ({ children }: { children: ReactNode }) => (
	<div className="rounded-md border border-gray-200 bg-white px-3 py-2 text-sm text-text-black shadow-layered-mid-b">{children}</div>
);

const meta = {
	title: 'Charts/Nivo',
	parameters: {
		docs: {
			description: {
				component:
					'Every Nivo chart type the app uses, styled the way the app styles it: token colors, gray grid and axes, flat 2D. Start a new visualisation from the closest story. Props are editable in the Controls panel. Line charts share `nivoLineConfig.ts`; the other types set their theme per block.'
			}
		}
	}
} satisfies Meta;

export default meta;
type Story = StoryObj<any>;

export const Line: Story = {
	args: {
		curve: LINE_CHART_BASE_PROPS.curve,
		lineWidth: LINE_CHART_BASE_PROPS.lineWidth,
		pointSize: LINE_CHART_BASE_PROPS.pointSize,
		enableArea: false
	},
	argTypes: {
		curve: { control: 'select', options: [ 'catmullRom', 'monotoneX', 'linear', 'step' ] }
	},
	render: ( args ) => (
		<ChartCard
			title="Visitors dipped after the weekend"
			legend={<ChartLegend items={[ 'visitors', 'pageviews' ].map( ( key ) => ({ key, color: METRIC_COLORS[ key as 'visitors' ], label: METRIC_LABELS[ key as 'visitors' ] }) )} />}
		>
			<ResponsiveLine
				{ ...( LINE_CHART_BASE_PROPS as any ) }
				{ ...args }
				data={[ 'visitors', 'pageviews' ].map( ( key ) => ({
					id: METRIC_LABELS[ key as 'visitors' ],
					color: METRIC_COLORS[ key as 'visitors' ],
					data: DAYS.map( ( day, i ) => ({ x: new Date( day ), y: ( 'visitors' === key ? VISITORS : PAGEVIEWS )[ i ] }) )
				}) )}
				axisBottom={{ ...LINE_CHART_AXIS_BASE, format: '%a %d', tickValues: 'every 1 day' }}
				axisLeft={{ ...LINE_CHART_AXIS_BASE, tickValues: 4 }}
				gridYValues={4}
				sliceTooltip={({ slice }: any ) => (
					<Tip>
						{slice.points.map( ( point: any ) => (
							<div key={point.id}>{point.seriesId}: <strong>{point.data.yFormatted}</strong></div>
						) )}
					</Tip>
				)}
			/>
		</ChartCard>
	)
};

export const StackedBar: Story = {
	name: 'Bar, stacked',
	args: { padding: 0.3, borderRadius: 2, groupMode: 'stacked', layout: 'vertical' },
	argTypes: {
		groupMode: { control: 'inline-radio', options: [ 'stacked', 'grouped' ] },
		layout: { control: 'inline-radio', options: [ 'vertical', 'horizontal' ] },
		padding: { control: { type: 'range', min: 0, max: 0.9, step: 0.05 } }
	},
	render: ( args ) => (
		<ChartCard
			title="Search brings in most visitors every day"
			legend={<ChartLegend items={SOURCE_KEYS.map( ( key ) => ({ key, color: getSourceCategoryMeta( key ).color, label: getSourceCategoryMeta( key ).label, square: true }) )} />}
		>
			<ResponsiveBar
				{ ...args }
				data={DAYS.map( ( day, i ) => ({
					day: day.slice( 5 ),
					search: Math.round( VISITORS[ i ] * 0.42 ),
					social: Math.round( VISITORS[ i ] * 0.16 ),
					referral: Math.round( VISITORS[ i ] * 0.1 ),
					paid: Math.round( VISITORS[ i ] * 0.04 ),
					email: Math.round( VISITORS[ i ] * 0.05 ),
					direct: Math.round( VISITORS[ i ] * 0.23 )
				}) )}
				keys={SOURCE_KEYS}
				indexBy="day"
				margin={{ top: 20, right: 24, bottom: 56, left: 56 }}
				colors={({ id }) => getSourceCategoryMeta( id ).color}
				enableLabel={false}
				axisBottom={{ tickSize: 0, tickPadding: 12 }}
				axisLeft={{ tickSize: 0, tickPadding: 12, tickValues: 4 }}
				gridYValues={4}
				enableGridX={false}
				theme={AXIS_THEME}
				tooltip={({ id, value }) => <Tip>{getSourceCategoryMeta( id ).label}: <strong>{value}</strong></Tip>}
			/>
		</ChartCard>
	)
};

export const Donut: Story = {
	args: { innerRadius: 0.55, padAngle: 1.5, cornerRadius: 3, activeOuterRadiusOffset: 6 },
	argTypes: {
		innerRadius: { control: { type: 'range', min: 0, max: 0.95, step: 0.05 } }
	},
	render: ( args ) => {
		const data = [
			{ id: 'search', value: 378 },
			{ id: 'direct', value: 243 },
			{ id: 'social', value: 153 },
			{ id: 'referral', value: 99 },
			{ id: 'email', value: 52 },
			{ id: 'paid', value: 23 }
		].map( ( row ) => ({ ...row, label: getSourceCategoryMeta( row.id ).label, color: getSourceCategoryMeta( row.id ).color }) );
		return (
			<ChartCard title="Search drives 4 in 10 visits" height={260}>
				<div className="flex h-full items-center gap-8">
					<div className="h-full w-64">
						<ResponsivePie
							{ ...args }
							data={data}
							colors={{ datum: 'data.color' }}
							margin={{ top: 24, right: 24, bottom: 24, left: 24 }}
							borderWidth={0}
							enableArcLinkLabels={false}
							enableArcLabels={false}
							tooltip={({ datum }) => <Tip>{datum.label}: <strong>{datum.value}</strong></Tip>}
						/>
					</div>
					<ChartLegend items={data.map( ( row ) => ({ key: row.id, color: row.color, label: row.label, square: true }) )} />
				</div>
			</ChartCard>
		);
	}
};

export const Funnel: Story = {
	args: { direction: 'horizontal', shapeBlending: 0.66, spacing: 0, borderWidth: 0 },
	argTypes: {
		direction: { control: 'inline-radio', options: [ 'horizontal', 'vertical' ] },
		shapeBlending: { control: { type: 'range', min: 0, max: 1, step: 0.05 } }
	},
	render: ( args ) => (
		<ChartCard title="Most visitors leave before viewing a product" height={240}>
			<ResponsiveFunnel
				{ ...args }
				data={[
					{ id: 'visitors', value: 5100, label: 'Visitors' },
					{ id: 'product', value: 3204, label: 'Viewed a product' },
					{ id: 'cart', value: 684, label: 'Added to cart' },
					{ id: 'checkout', value: 314, label: 'Started checkout' },
					{ id: 'purchase', value: 182, label: 'Purchased' }
				]}
				margin={{ top: 8, right: 8, bottom: 8, left: 8 }}
				colors={[ 'var(--color-primary-500)' ]}
				labelColor="var(--color-text-white)"
				enableBeforeSeparators={false}
				enableAfterSeparators={false}
				currentPartSizeExtension={4}
				tooltip={({ part }: any ) => <Tip>{part.data.label}: <strong>{part.data.value}</strong></Tip>}
			/>
		</ChartCard>
	)
};

export const Heatmap: Story = {
	args: { xInnerPadding: 0.05, yInnerPadding: 0.05, borderRadius: 2 },
	render: ( args ) => {
		const cohorts = [
			[ 'Jul', [ 100, 92, 88, 85, 82 ] ],
			[ 'Aug', [ 100, 94, 89, 87 ] ],
			[ 'Sep', [ 100, 96, 91 ] ],
			[ 'Oct', [ 100, 95 ] ],
			[ 'Nov', [ 100 ] ]
		] as const;
		const data = cohorts.map( ([ id, values ]) => ({
			id,
			data: [ 0, 1, 2, 3, 4 ].map( ( month ) => ({ x: `Month ${ month }`, y: values[ month ] ?? null }) )
		}) );
		return (
			<ChartCard title="Nine in ten subscribers stay after three months" height={260}>
				<ResponsiveHeatMap
					{ ...args }
					data={data as any}
					margin={{ top: 32, right: 8, bottom: 8, left: 48 }}
					axisTop={{ tickSize: 0, tickPadding: 8 }}
					axisLeft={{ tickSize: 0, tickPadding: 8 }}
					colors={({ value }) => ( null === value ? 'var(--color-gray-100)' : 90 <= ( value as number ) ? 'var(--color-primary-500)' : 'var(--color-primary-300)' )}
					emptyColor="var(--color-gray-100)"
					labelTextColor="var(--color-text-black)"
					valueFormat={( value ) => `${ value }%`}
					theme={AXIS_THEME}
					tooltip={({ cell }) => <Tip>{cell.serieId}, {cell.data.x}: <strong>{cell.formattedValue}</strong></Tip>}
				/>
			</ChartCard>
		);
	}
};

export const Sankey: Story = {
	args: { nodeThickness: 14, nodeSpacing: 20, linkOpacity: 0.35, align: 'justify' },
	argTypes: {
		align: { control: 'inline-radio', options: [ 'justify', 'start', 'center', 'end' ] },
		linkOpacity: { control: { type: 'range', min: 0, max: 1, step: 0.05 } }
	},
	render: ( args ) => (
		<ChartCard title="Most Google visitors go on to pricing" height={300}>
			<ResponsiveSankey
				{ ...args }
				data={{
					nodes: [
						{ id: 'Google', color: 'var(--color-blue-500)' },
						{ id: 'Direct', color: 'var(--color-gray-500)' },
						{ id: 'Homepage', color: 'var(--color-gray-600)' },
						{ id: '/pricing', color: 'var(--color-orange-500)' },
						{ id: '/docs', color: 'var(--color-orange-500)' },
						{ id: 'Left site', color: 'var(--color-red-500)' }
					],
					links: [
						{ source: 'Google', target: 'Homepage', value: 420 },
						{ source: 'Direct', target: 'Homepage', value: 180 },
						{ source: 'Homepage', target: '/pricing', value: 260 },
						{ source: 'Homepage', target: '/docs', value: 140 },
						{ source: 'Homepage', target: 'Left site', value: 200 }
					]
				}}
				margin={{ top: 8, right: 96, bottom: 8, left: 72 }}
				colors={( node: any ) => node.color}
				nodeBorderWidth={0}
				linkBlendMode="normal"
				enableLinkGradient
				labelTextColor="var(--color-text-gray)"
				theme={{ labels: { text: { fontSize: 12 } } }}
			/>
		</ChartCard>
	)
};
