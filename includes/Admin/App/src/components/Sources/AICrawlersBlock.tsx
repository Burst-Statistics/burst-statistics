import React, { useMemo, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Link } from '@tanstack/react-router';
import { Block } from '@/components/Blocks/Block';
import { BlockHeading } from '@/components/Blocks/BlockHeading';
import { BlockContent } from '@/components/Blocks/BlockContent';
import { BlockFooter } from '@/components/Blocks/BlockFooter';
import ButtonInput from '@/components/Inputs/ButtonInput';
import HelpTooltip from '@/components/Common/HelpTooltip';
import Icon from '@/utils/Icon';
import { formatNumber, getRelativeTime } from '@/utils/formatting';
import {
	useAICrawlerData,
	type AICrawlerStatus,
	type AICrawlerSummary,
	type AICrawlerTopPage
} from '@/hooks/useAICrawlerData';

import { AICrawlerSkeleton } from '@/components/Sources/AICrawlerSkeleton';
import { AICrawlerModals } from '@/components/Sources/AICrawlerModals';
import { AICrawlerOverview } from '@/components/Sources/AICrawlerOverview';
import { AICrawlerLegend } from '@/components/Sources/AICrawlerLegend';

/**
 * AI Crawlers block displaying bot request measurements split by purpose.
 *
 * Visualizes model training, answer indexing, and live-fetch requests
 * with source verification indicators, stacked daily charts, and top live pages.
 */
// fallow-ignore-next-line complexity
const AICrawlersBlock: React.FC = () => {
	const { status, summary, summaryError, isLoading, isFetching, syncCf, isSyncingCf, refetch } = useAICrawlerData();
	const crawlerStatus = status as AICrawlerStatus | undefined;
	const crawlerSummary = summary as AICrawlerSummary | undefined;

	const [ isWizardOpen, setIsWizardOpen ] = useState( false );

	const isEnabled = crawlerStatus?.enabled ?? false;
	const activeSource = crawlerSummary?.active_source ?? crawlerStatus?.active_source ?? 'php';
	const lastSync = crawlerSummary?.last_sync ?? 0;
	const buckets = crawlerSummary?.buckets;
	const topPages: AICrawlerTopPage[] = crawlerSummary?.top_live_pages ?? [];
	const isMinimum = 'php' === activeSource;
	const cfLastError = crawlerStatus?.cloudflare?.last_error;

	const sourceBadge = useMemo( () => {
		switch ( activeSource ) {
			case 'cf':
				return {
					label: __( 'Cloudflare', 'burst-statistics' ),
					className: 'bg-green-50 text-green-800 border-green-200'
				};
			case 'log':
				return {
					label: __( 'Server log', 'burst-statistics' ),
					className: 'bg-blue-50 text-blue-800 border-blue-200'
				};
			case 'php':
			default:
				return {
					label: __( 'Minimum', 'burst-statistics' ),
					className: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800/60'
				};
		}
	}, [ activeSource ]);

	// Format chart series for Nivo.
	const formattedChartData = useMemo( () => {
		const points = summary?.chart ?? [];
		return points.map( ( pt ) => ({
			date: pt.date,
			training: Number( pt.training ),
			indexing: Number( pt.indexing ),
			live_fetch: Number( pt.live_fetch )
		}) );
	}, [ summary?.chart ]);

	const modals = (
		<AICrawlerModals
			key="ai-crawler-modals"
			isWizardOpen={ isWizardOpen }
			onCloseWizard={ () => setIsWizardOpen( false ) }
			onFinishedWizard={ refetch }
		/>
	);

	// Show skeleton loader while AI crawler data is loading.
	if ( isLoading ) {
		return (
			<>
				<Block feedbackId="ai_crawlers" className="col-span-12 row-span-2 flex flex-col">
					<BlockHeading
						title={ __( 'AI crawlers', 'burst-statistics' ) }
						subtitle={ __( 'Requests by AI bots, split by purpose', 'burst-statistics' ) }
						isLoading={ true }
					/>

					<BlockContent className="flex flex-col gap-6 p-6">
						<AICrawlerSkeleton />
					</BlockContent>
				</Block>
				{ modals }
			</>
		);
	}

	if ( summaryError && isEnabled ) {
		return (
			<>
				<Block feedbackId="ai_crawlers" className="col-span-12 row-span-2 flex flex-col">
					<BlockHeading title={ __( 'AI crawlers', 'burst-statistics' ) } />
					<BlockContent className="flex flex-col items-start gap-4 p-6">
						<p role="alert" className="text-sm text-text-gray">
							{ __( 'AI crawler data is temporarily unavailable. Please try again.', 'burst-statistics' ) }
						</p>
						<ButtonInput btnVariant="secondary" size="sm" onClick={ refetch } disabled={ isFetching }>
							{ __( 'Retry now', 'burst-statistics' ) }
						</ButtonInput>
					</BlockContent>
				</Block>
				{ modals }
			</>
		);
	}

	// When feature is disabled, show the empty state CTA (Page 2).
	if ( ! isEnabled ) {
		return (
			<>
				<Block feedbackId="ai_crawlers" className="col-span-12 row-span-2 flex flex-col">
					<BlockHeading
						title={ __( 'AI crawlers', 'burst-statistics' ) }
						subtitle={ __( 'Requests by AI bots, split by purpose', 'burst-statistics' ) }
						isLoading={ isLoading || isFetching }
					/>

					<BlockContent className="flex flex-col items-center justify-center gap-4 py-16 px-6 text-center">
						<div className="max-w-md flex flex-col items-center gap-3">
							<h3 className="text-lg font-bold text-text-black">
								{ __( 'See which AI bots read your site', 'burst-statistics' ) }
							</h3>
							<p className="text-sm text-text-gray">
								{ __( 'Burst can count visits from ChatGPT, Claude, Perplexity and other AI bots, and show whether they train on your pages, index them for answers or fetch them for a user. Setup takes about 2 minutes.', 'burst-statistics' ) }
							</p>
							<div className="mt-3">
								<ButtonInput
									btnVariant="primary"
									size="md"
									onClick={() => setIsWizardOpen( true )}
								>
									{ __( 'Set up AI crawler tracking', 'burst-statistics' ) }
								</ButtonInput>
							</div>
							<p className="mt-2 text-[11px] text-text-gray-light">
								{ __( 'Daily bot totals and 90 days of page details are stored. Never IP addresses or log lines.', 'burst-statistics' ) }
							</p>
						</div>
					</BlockContent>
				</Block>
				{ modals }
			</>
		);
	}

	return (
		<>
			<Block feedbackId="ai_crawlers" className="col-span-12 row-span-2 flex flex-col">
			<BlockHeading
				title={ __( 'AI crawlers', 'burst-statistics' ) }
				subtitle={ __( 'Requests by AI bots, split by purpose', 'burst-statistics' ) }
				isLoading={ isLoading || isFetching }
				controls={
					<div className="flex items-center gap-3">
						<span
							className={ `inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-medium ${sourceBadge.className}` }
						>
							<span className="h-1.5 w-1.5 rounded-full bg-current" />
							{ sourceBadge.label }
						</span>

						{ 0 < lastSync && (
							<span className="text-xs text-text-gray-light">
								{ sprintf(

									/* translators: %s: relative elapsed time e.g. 5 minutes ago */
									__( 'Last synced %s', 'burst-statistics' ),
									getRelativeTime( lastSync * 1000 )
								) }
							</span>
						) }

						<HelpTooltip
							content={ __( 'Anthropic states all its bots honour robots.txt, while OpenAI, Perplexity, Google and Meta exempt user-triggered fetches. Blocking AI bots does not block what people assume it blocks.', 'burst-statistics' ) }
							side="bottom"
						/>
					</div>
				}
			/>

			<BlockContent className="flex flex-col gap-6 p-6">
				{ /* Last Sync Failed Alert with Retry Now */ }
				{ Boolean( cfLastError ) && (
					<div className="flex flex-col items-start gap-3 rounded-lg border border-red-200 bg-red-50 p-3.5 text-xs text-red-900 sm:flex-row sm:items-center sm:justify-between">
						<div className="flex items-center gap-2">
							<Icon name="error" size={ 16 } className="shrink-0 text-red-700" />
							<span>
								<strong>{ __( 'Last sync failed:', 'burst-statistics' ) }</strong> { cfLastError }
							</span>
						</div>
						{ /* A revoked or invalid token keeps failing on retry; reconnecting happens in the settings. */ }
						<div className="flex shrink-0 items-center gap-3">
							<Link
								to="/settings/$settingsId"
								params={{ settingsId: 'integrations' }}
								className="font-semibold text-red-900 underline hover:text-red-700"
							>
								{ __( 'Reconnect in settings', 'burst-statistics' ) }
							</Link>
							<ButtonInput
								btnVariant="secondary"
								size="sm"
								onClick={ () => syncCf() }
								disabled={ isSyncingCf }
							>
								{ isSyncingCf ? __( 'Retrying…', 'burst-statistics' ) : __( 'Retry now', 'burst-statistics' ) }
							</ButtonInput>
						</div>
					</div>
				)}

				{ /* Minimum Banner */ }
				{ isMinimum && (
					<div className="flex flex-col items-start justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50/70 p-4 sm:flex-row sm:items-center dark:border-amber-700/60 dark:bg-amber-950/40">
						<div className="flex flex-col gap-0.5">
							<p className="text-xs font-bold text-amber-900 dark:text-amber-200">
								{ __( 'These numbers are a minimum', 'burst-statistics' ) }
							</p>
							<p className="text-xs text-amber-800 dark:text-amber-300/90">
								{ __( 'For each crawler, day and page, Burst combines the larger WordPress or image count. Days with incomplete page detail keep their daily estimate. Cached visits can still be missed when crawlers skip the image.', 'burst-statistics' ) }
							</p>
						</div>
						<button
							type="button"
							onClick={ () => setIsWizardOpen( true ) }
							className="shrink-0 rounded-md border border-amber-300 bg-white px-3 py-1.5 text-xs font-semibold text-amber-900 shadow-xs hover:bg-amber-100/50 dark:border-amber-600/70 dark:bg-amber-500/15 dark:text-amber-200 dark:hover:bg-amber-500/25"
						>
							{ __( 'Check if your server supports direct log access', 'burst-statistics' ) }
						</button>
					</div>
				) }

				{ /* Uploaded Log Covered Range Banner */ }
				{ Boolean( crawlerSummary?.log_covered_range ) && (
					<div className="flex items-center gap-2 rounded-lg border border-blue-200 bg-blue-50/70 px-4 py-2.5 text-xs text-blue-900">
						<Icon name="circle-check" size={ 16 } className="shrink-0 text-blue-700" />
						<span>
							{ sprintf(

								/* translators: 1: start date, 2: end date, 3: number of hits */
								__( 'Uploaded server log covers %1$s – %2$s (%3$s requests).', 'burst-statistics' ),
								crawlerSummary?.log_covered_range?.min_date,
								crawlerSummary?.log_covered_range?.max_date,
								formatNumber( crawlerSummary?.log_covered_range?.hits ?? 0, 0 )
							) }
						</span>
					</div>
				) }

				{ /* Cloudflare Connected Banner (Page 14) */ }
				{ 'cf' === activeSource && (
					<div className="flex items-center gap-2 rounded-lg border border-green-200 bg-green-50/70 px-4 py-2.5 text-xs text-green-900">
						<Icon name="circle-check" size={ 16 } className="shrink-0 text-green-700" />
						<span>{ __( 'Connected to Cloudflare. Your numbers now include cached pages.', 'burst-statistics' ) }</span>
					</div>
				)}

				{ /* Server Log Connected Banner */ }
				{ 'log' === activeSource && (
					<div className="flex items-center gap-2 rounded-lg border border-blue-200 bg-blue-50/70 px-4 py-2.5 text-xs text-blue-900">
						<Icon name="circle-check" size={ 16 } className="shrink-0 text-blue-700" />
						<span>{ __( 'Connected to server log. Your numbers include cached pages.', 'burst-statistics' ) }</span>
					</div>
				)}

				<AICrawlerOverview
					buckets={ buckets }
					chartData={ formattedChartData }
					topPages={ topPages }
					isMinimum={ isMinimum }
				/>
			</BlockContent>

			<BlockFooter>
				<AICrawlerLegend />
			</BlockFooter>
		</Block>
		{ modals }
	</>
);
};

export default AICrawlersBlock;
