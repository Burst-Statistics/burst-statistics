import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import HelpTooltip from '@/components/Common/HelpTooltip';
import { formatNumber } from '@/utils/formatting';
import type { AICrawlerBuckets } from '@/hooks/useAICrawlerData';
import { BUCKET_COLORS, BUCKET_DESCRIPTIONS, BUCKET_LABELS } from '@/components/Sources/aiCrawlerBuckets';

interface AICrawlerBucketCardProps {

	/** Purpose bucket this card shows. */
	bucket: keyof AICrawlerBuckets;

	/** Totals for the bucket. */
	totals: AICrawlerBuckets[ keyof AICrawlerBuckets ];

	/** Minimum tracking undercounts cached visits, so the total gets a "+" suffix. */
	isMinimum: boolean;

	/** False leaves out the help tooltip, for the sample data behind the upsell overlay. */
	showHelp: boolean;
}

/**
 * Card with the request total of one purpose bucket and its verified and claimed split.
 *
 * @param {AICrawlerBucketCardProps} props - Component props.
 * @return {JSX.Element} The bucket card.
 */
export const AICrawlerBucketCard: React.FC<AICrawlerBucketCardProps> = ({ bucket, totals, isMinimum, showHelp }) => (
	<div className="flex flex-col justify-between rounded-lg border border-gray-200 bg-white p-4 shadow-xs">
		<div>
			<div className="flex items-center justify-between gap-2">
				<span className="flex items-center gap-2 text-sm font-semibold text-text-black">
					<span className="h-2.5 w-2.5 rounded-full" style={{ backgroundColor: BUCKET_COLORS[ bucket ] }} />
					{ BUCKET_LABELS[ bucket ] }
				</span>
				{ showHelp && <HelpTooltip content={ BUCKET_DESCRIPTIONS[ bucket ] } side="top" /> }
			</div>
			<p className="mt-2 text-2xl font-bold text-text-black">
				{ formatNumber( totals.hits, 0 ) }
				{ isMinimum && '+' }
			</p>
		</div>
		<div className="mt-3 border-t border-gray-100 pt-2 text-xs text-text-gray-light">
			{ sprintf(

				/* translators: 1: verified hits count, 2: claimed hits count */
				__( '%1$s verified · %2$s claimed', 'burst-statistics' ),
				formatNumber( totals.verified, 0 ),
				formatNumber( totals.claimed, 0 )
			) }
		</div>
	</div>
);
