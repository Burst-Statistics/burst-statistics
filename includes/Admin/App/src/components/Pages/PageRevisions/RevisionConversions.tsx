import React from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { formatNumber, formatPercentage } from '@/utils/formatting';
import type { RevisionMarker } from '@/api/getPageRevisionsData';
import RevisionComparisonLine, { getComparisonTrend } from './RevisionComparisonLine';
import RevisionSalesLines from './RevisionSalesLines';

interface RevisionConversionsProps {
	revision: RevisionMarker;
}

/**
 * Format a count of conversions or orders.
 *
 * @param {number} count - The count.
 * @return {string} The formatted count.
 */
const formatCount = ( count: number ): string => formatNumber( count, 0, false );

/**
 * Conversion and sales lines of one revision group. Rates need enough conversions in both
 * windows and no other edit inside them, below that only the counts show, without percentage
 * or colour. Nothing shows when there is nothing to compare, so a site without goals or
 * orders gets no zero-to-zero lines.
 *
 * @param {RevisionConversionsProps} props - The revision.
 * @return {JSX.Element | null} The lines, or null when there are no conversions or orders around the edit.
 */
// fallow-ignore-next-line complexity
const RevisionConversions: React.FC<RevisionConversionsProps> = ({ revision }) => {
	const {
		conversionsBefore,
		conversionsAfter,
		hasEnoughConversions,
		overlapsOtherEdit,
		windowDays,
		conversionRateBefore,
		conversionRateAfter,
		sales
	} = revision;

	const hasConversions = 0 < conversionsBefore + conversionsAfter;
	const hasOrders = undefined !== sales && 0 < sales.ordersBefore + sales.ordersAfter;

	if ( ! hasConversions && ! hasOrders ) {
		return null;
	}

	const showRates = hasEnoughConversions && null !== conversionRateBefore && null !== conversionRateAfter;
	const showConversionCounts = hasConversions && ! showRates;

	/* translators: %d: number of days of each window before and after the edit. */
	const overlapTemplate = _n( 'Another edit within %d day overlaps this comparison.', 'Another edit within %d days overlaps this comparison.', windowDays, 'burst-statistics' );
	const overlapNote = sprintf( overlapTemplate, windowDays );
	const countsNote = overlapsOtherEdit ?
		overlapNote :
		__( 'Too few conversions to compare before and after this edit.', 'burst-statistics' );

	// The overlap note is shown once: the order counts only repeat it when the conversion counts did not show it.
	const ordersNote = overlapsOtherEdit ?
		( showConversionCounts ? undefined : overlapNote ) :
		__( 'Too few orders to compare before and after this edit.', 'burst-statistics' );

	return (
		<div>
			{hasConversions && showRates && (
				<RevisionComparisonLine
					label={__( 'Conversion rate', 'burst-statistics' )}
					before={formatPercentage( conversionRateBefore )}
					after={formatPercentage( conversionRateAfter )}
					trend={getComparisonTrend( conversionRateBefore, conversionRateAfter )}
				/>
			)}
			{showConversionCounts && (
				<>
					<RevisionComparisonLine
						label={__( 'Conversions', 'burst-statistics' )}
						before={formatCount( conversionsBefore )}
						after={formatCount( conversionsAfter )}
					/>
					<p className="m-0 text-xs text-text-gray-light">{countsNote}</p>
				</>
			)}
			{hasOrders && sales && <RevisionSalesLines sales={sales} countsNote={ordersNote} />}
		</div>
	);
};

export default RevisionConversions;
