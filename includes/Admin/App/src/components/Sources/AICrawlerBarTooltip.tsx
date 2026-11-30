import React from 'react';
import { ChartTooltip } from '@/components/Common/ChartTooltip';
import { formatNumber } from '@/utils/formatting';
import { BUCKET_LABELS, type AICrawlerChartDatum } from '@/components/Sources/aiCrawlerBuckets';

export interface TooltipBarDatum {
	id: string | number;
	value: number | string;
	color: string;
	data: AICrawlerChartDatum;
}

/**
 * Custom tooltip for the stacked daily AI crawler chart.
 *
 * @param {TooltipBarDatum} props - The hovered bar segment from Nivo.
 * @return {JSX.Element} The tooltip with the day, bucket and request count.
 */
export const AICrawlerBarTooltip = ({ id, value, color, data }: TooltipBarDatum ) => {
	const bucketKey = String( id );
	const bucketLabel = BUCKET_LABELS[ bucketKey ] || bucketKey;

	return (
		<ChartTooltip>
			<div className="flex flex-col gap-1.5">
				<p className="font-semibold text-text-black">{ data.date }</p>
				<div className="flex items-center justify-between gap-3 text-xs">
					<span className="flex items-center gap-1.5">
						<span
							className="inline-block h-2 w-2 rounded-full"
							style={{ backgroundColor: color }}
						/>
						{ bucketLabel }
					</span>
					<span className="font-medium text-text-black">
						{ formatNumber( Number( value ), 0 ) }
					</span>
				</div>
			</div>
		</ChartTooltip>
	);
};
