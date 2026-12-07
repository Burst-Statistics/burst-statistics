import React from 'react';
import { __ } from '@wordpress/i18n';
import { formatCurrency, formatNumber } from '@/utils/formatting';
import type { RevisionSales } from '@/api/getPageRevisionsData';
import RevisionComparisonLine, { getComparisonTrend } from './RevisionComparisonLine';

interface RevisionSalesLinesProps {
	sales: RevisionSales;
	countsNote?: string;
}

/**
 * Sales lines: orders per 100 sessions and revenue per session once both windows have enough orders, plain order counts before that.
 *
 * @param {RevisionSalesLinesProps} props - Sales figures of the revision, and the note that says why only counts show.
 * @return {JSX.Element} The sales lines.
 */
// fallow-ignore-next-line complexity
const RevisionSalesLines: React.FC<RevisionSalesLinesProps> = ({ sales, countsNote }) => {
	const {
		currency,
		hasEnoughOrders,
		ordersBefore,
		ordersAfter,
		ordersPer100SessionsBefore,
		ordersPer100SessionsAfter,
		revenuePerSessionBefore,
		revenuePerSessionAfter
	} = sales;

	if (
		! hasEnoughOrders ||
		null === ordersPer100SessionsBefore ||
		null === ordersPer100SessionsAfter ||
		null === revenuePerSessionBefore ||
		null === revenuePerSessionAfter
	) {
		return (
			<>
				<RevisionComparisonLine
					label={__( 'Orders', 'burst-statistics' )}
					before={formatNumber( ordersBefore, 0, false )}
					after={formatNumber( ordersAfter, 0, false )}
				/>
				{countsNote && <p className="m-0 text-xs text-text-gray-light">{countsNote}</p>}
			</>
		);
	}

	return (
		<>
			<RevisionComparisonLine
				label={__( 'Orders per 100 sessions', 'burst-statistics' )}
				before={formatNumber( ordersPer100SessionsBefore, 1, false )}
				after={formatNumber( ordersPer100SessionsAfter, 1, false )}
				trend={getComparisonTrend( ordersPer100SessionsBefore, ordersPer100SessionsAfter )}
			/>
			<RevisionComparisonLine
				label={__( 'Revenue per session', 'burst-statistics' )}
				before={formatCurrency( currency, revenuePerSessionBefore )}
				after={formatCurrency( currency, revenuePerSessionAfter )}
				trend={getComparisonTrend( revenuePerSessionBefore, revenuePerSessionAfter )}
			/>
		</>
	);
};

export default RevisionSalesLines;
