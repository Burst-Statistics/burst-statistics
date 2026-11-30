import { format } from 'date-fns';
import { availableRanges } from '@/utils/formatting';

type RangeDefinition = { range: () => { startDate: Date; endDate: Date } };

/** Periods the ideas can be generated for, in days, mapped to the shared range keys. */
const RANGE_KEYS: Record<string, string> = {
	'7': 'last-7-days',
	'30': 'last-30-days',
	'90': 'last-90-days'
};

export const DEFAULT_CONTENT_IDEAS_PERIOD = '30';

export interface PeriodRange {
	rangeKey: string;
	startDate: string;
	endDate: string;
}

/**
 * Resolve a content ideas period to the date range the datatable endpoints expect.
 *
 * @param period - Period in days, as a string.
 * @return Range key with start and end date (yyyy-MM-dd).
 */
export const resolvePeriodRange = ( period: string ): PeriodRange => {
	const rangeKey = RANGE_KEYS[ period ] ?? RANGE_KEYS[ DEFAULT_CONTENT_IDEAS_PERIOD ];
	const { startDate, endDate } = ( availableRanges as Record<string, RangeDefinition> )[ rangeKey ].range();

	return {
		rangeKey,
		startDate: format( startDate, 'yyyy-MM-dd' ),
		endDate: format( endDate, 'yyyy-MM-dd' )
	};
};
