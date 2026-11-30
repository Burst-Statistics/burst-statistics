import React from 'react';
import { __ } from '@wordpress/i18n';
import { ResponsiveBar } from '@nivo/bar';
import HelpTooltip from '@/components/Common/HelpTooltip';
import { formatNumber } from '@/utils/formatting';
import type { AICrawlerBuckets, AICrawlerTopPage } from '@/hooks/useAICrawlerData';
import { BUCKET_COLORS, CHARTED_BUCKETS, type AICrawlerChartDatum } from '@/components/Sources/aiCrawlerBuckets';
import { AICrawlerBarTooltip, type TooltipBarDatum } from '@/components/Sources/AICrawlerBarTooltip';
import { AICrawlerBucketCard } from '@/components/Sources/AICrawlerBucketCard';

// Shown while the summary has no totals yet.
const EMPTY_BUCKET = { hits: 0, bytes: 0, verified: 0, claimed: 0 };

interface AICrawlerOverviewProps {

	/** Totals per purpose bucket for the selected period. */
	buckets?: AICrawlerBuckets;

	/** One stacked bar per day. */
	chartData: AICrawlerChartDatum[];

	/** Pages most often fetched live for a user. */
	topPages: AICrawlerTopPage[];

	/** Minimum tracking undercounts cached visits, so totals get a "+" suffix. */
	isMinimum: boolean;

	/** False renders a static chart without tooltips, for the sample data behind the upsell overlay. */
	isInteractive?: boolean;
}

/**
 * The AI crawler numbers: a card per purpose, the daily stacked chart and the
 * pages fetched live for a user. Shared by the real block and the Pro upsell,
 * which renders it with sample data.
 *
 * @param {AICrawlerOverviewProps} props - Component props.
 * @return {JSX.Element} The stat cards, chart and top pages table.
 */
// fallow-ignore-next-line complexity
export const AICrawlerOverview: React.FC<AICrawlerOverviewProps> = ({
	buckets,
	chartData,
	topPages,
	isMinimum,
	isInteractive = true
}) => {
	const hasChartData = chartData.some( ( d ) => 0 < d.training || 0 < d.indexing || 0 < d.live_fetch );

	return (
		<>
			{ /* 1. Purpose stat cards. */ }
			<div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
				{ CHARTED_BUCKETS.map( ( bucket ) => (
					<AICrawlerBucketCard
						key={ bucket }
						bucket={ bucket }
						totals={ buckets?.[ bucket ] ?? EMPTY_BUCKET }
						isMinimum={ isMinimum }
						showHelp={ isInteractive }
					/>
				) ) }
			</div>

			{ /* 2. Stacked bar chart. */ }
			<div className="h-64 w-full">
				{ hasChartData ? (
					<ResponsiveBar
						data={ chartData }
						keys={ [ ...CHARTED_BUCKETS ] }
						indexBy="date"
						groupMode="stacked"
						margin={{ top: 10, right: 16, bottom: 36, left: 48 }}
						padding={ 0.3 }
						colors={ ({ id }) => BUCKET_COLORS[ String( id ) ] || BUCKET_COLORS.mixed }
						borderRadius={ 2 }
						enableLabel={ false }
						animate={ isInteractive }
						isInteractive={ isInteractive }
						tooltip={ ( props ) => <AICrawlerBarTooltip { ...( props as unknown as TooltipBarDatum ) } /> }
						axisBottom={{
							tickSize: 0,
							tickPadding: 8
						}}
						axisLeft={{
							tickSize: 0,
							tickPadding: 8,
							format: ( val ) => formatNumber( Number( val ), 0 )
						}}
						enableGridX={ false }
						enableGridY={ true }
						theme={{
							grid: { line: { stroke: 'var(--color-gray-200)', strokeWidth: 1 } },
							axis: {
								ticks: { text: { fill: 'var(--color-gray-600)', fontSize: 11 } }
							}
						}}
					/>
				) : (
					<div className="flex h-full items-center justify-center rounded-lg border border-dashed border-gray-200 bg-gray-50/50">
						<p className="text-sm text-text-gray-light">
							{ __( 'No AI crawler requests recorded in this date range.', 'burst-statistics' ) }
						</p>
					</div>
				)}
			</div>

			{ /* 3. Top live-fetch pages (citations signal). */ }
			<div className="flex flex-col gap-2">
				<div className="flex items-center gap-2">
					<h4 className="text-sm font-semibold text-text-black">
						{ __( 'Pages fetched live for a user', 'burst-statistics' ) }
					</h4>
					{ isInteractive && (
						<HelpTooltip
							content={ __( 'URLs fetched on demand when an end user prompts an AI model (e.g. ChatGPT browsing). This represents direct AI citations and references.', 'burst-statistics' ) }
							side="top"
						/>
					) }
				</div>

				{ 0 < topPages.length ? (
					<div className="overflow-hidden rounded-lg border border-gray-200">
						<table className="w-full text-left text-sm">
							<thead className="border-b border-gray-200 bg-gray-50 text-xs font-semibold uppercase text-text-gray">
								<tr>
									<th className="px-4 py-2.5">{ __( 'Page', 'burst-statistics' ) }</th>
									<th className="px-4 py-2.5">{ __( 'Bot', 'burst-statistics' ) }</th>
									<th className="px-4 py-2.5 text-right">{ __( 'Requests', 'burst-statistics' ) }</th>
								</tr>
							</thead>
							<tbody className="divide-y divide-gray-100 bg-white">
								{ topPages.map( ( row, index ) => (
									<tr key={ `${row.page_url}-${row.bot}-${index}` } className="hover:bg-gray-50/50">
										<td className="px-4 py-2 font-mono text-xs text-text-black truncate max-w-xs">
											{ row.page_url }
										</td>
										<td className="px-4 py-2 text-text-gray">
											<span className="inline-flex items-center rounded-md bg-green-50 px-2 py-0.5 text-xs font-medium text-green-800 border border-green-200/50">
												{ row.bot }
											</span>
										</td>
										<td className="px-4 py-2 text-right font-medium text-text-black">
											{ formatNumber( Number( row.hits ), 0 ) }
										</td>
									</tr>
								) ) }
							</tbody>
						</table>
					</div>
				) : (
					<div className="rounded-lg border border-dashed border-gray-200 p-4 text-center text-xs text-text-gray-light">
						{ __( 'No page details are available for this period.', 'burst-statistics' ) }
					</div>
				) }
			</div>
		</>
	);
};
