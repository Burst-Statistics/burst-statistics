import React from 'react';
import { __ } from '@wordpress/i18n';
import { BUCKET_COLORS, BUCKET_LABELS, CHARTED_BUCKETS } from '@/components/Sources/aiCrawlerBuckets';

/**
 * Chart legend and retention note for the AI crawlers block footer.
 *
 * @return {JSX.Element} The color legend per purpose and the retention note.
 */
export const AICrawlerLegend: React.FC = () => (
	<div className="flex flex-wrap items-center gap-x-6 gap-y-2 text-xs text-text-gray">
		{ CHARTED_BUCKETS.map( ( bucket ) => (
			<span key={ bucket } className="flex items-center gap-1.5">
				<span className="h-2.5 w-2.5 rounded-full" style={{ backgroundColor: BUCKET_COLORS[ bucket ] }} />
				{ BUCKET_LABELS[ bucket ] }
			</span>
		) ) }
		<span className="w-full">{ __( 'Page details are kept for 90 days. Daily totals stay available.', 'burst-statistics' ) }</span>
	</div>
);
