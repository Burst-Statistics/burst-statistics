import { getData } from '@/utils/api';
import type { YearInReviewResponse, YirStatus } from '@/components/YearInReview/types';

const STATUSES: YirStatus[] = [ 'ready', 'counting', 'not_enough_data', 'unavailable' ];

/**
 * Get the year in review. The server decides which year: the dates only
 * satisfy the data route and are not used.
 *
 * @param year The year the dashboard expects.
 * @return The story, or a status saying why there is none.
 */
// fallow-ignore-next-line complexity
export const getYearInReview = async( year: number ): Promise<YearInReviewResponse> => {
	const { data } = await getData( 'year-in-review', `${year}-01-01`, `${year}-12-31`, 'custom' );
	const status = STATUSES.includes( data?.status ) ? data.status as YirStatus : 'unavailable';
	return {
		status,
		year: Number( data?.year ) || year,
		site: 'string' === typeof data?.site ? data.site : '',
		sections: 'ready' === status && data?.sections && 'object' === typeof data.sections ? data.sections : {}
	};
};
