import React, { useMemo } from 'react';
import { __ } from '@wordpress/i18n';
import { Block } from '@/components/Blocks/Block';
import { BlockHeading } from '@/components/Blocks/BlockHeading';
import { BlockContent } from '@/components/Blocks/BlockContent';
import { BlockFooter } from '@/components/Blocks/BlockFooter';
import UpsellOverlay from '@/components/Upsell/UpsellOverlay';
import UpsellCopy from '@/components/Upsell/UpsellCopy';
import { AICrawlerOverview } from '@/components/Sources/AICrawlerOverview';
import { AICrawlerLegend } from '@/components/Sources/AICrawlerLegend';
import { getSampleBuckets, getSampleChartData, SAMPLE_TOP_PAGES } from '@/components/Sources/aiCrawlerSampleData';

/**
 * AI crawlers block for sites without an active Pro license: the real block
 * layout filled with sample data, blurred behind an upgrade card, so the
 * user sees what the feature shows before buying it.
 *
 * @return {JSX.Element} The upsell block.
 */
const AICrawlersUpsellBlock: React.FC = () => {
	const chartData = useMemo( () => getSampleChartData(), []);
	const buckets = useMemo( () => getSampleBuckets(), []);

	return (
		<Block className="col-span-12 row-span-2 flex flex-col overflow-hidden" data-testid="ai-crawlers-upsell">
			<BlockHeading
				title={ __( 'AI crawlers', 'burst-statistics' ) }
				subtitle={ __( 'Requests by AI bots, split by purpose', 'burst-statistics' ) }
			/>

			{ /* Sample data only: hidden from assistive tech, rendered without focusable tooltips. */ }
			<div aria-hidden="true" className="flex flex-col select-none pointer-events-none">
				<BlockContent className="flex flex-col gap-6 p-6">
					<AICrawlerOverview
						buckets={ buckets }
						chartData={ chartData }
						topPages={ SAMPLE_TOP_PAGES }
						isMinimum={ false }
						isInteractive={ false }
					/>
				</BlockContent>

				<BlockFooter>
					<AICrawlerLegend />
				</BlockFooter>
			</div>

			<UpsellOverlay
				className="flex items-start justify-center"
				containerClassName="pt-1 m-1 mt-8"
				cardClassName="mx-4 min-w-fit rounded-md border border-gray-300 bg-gray-100 px-6 py-6 shadow-sm"
			>
				<UpsellCopy type="ai_crawlers" compact={ true } />
			</UpsellOverlay>
		</Block>
	);
};

export default AICrawlersUpsellBlock;
