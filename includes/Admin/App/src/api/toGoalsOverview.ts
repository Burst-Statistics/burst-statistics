import type { GoalsOverview } from '@/types/api-endpoints';

const EMPTY_OVERVIEW: GoalsOverview = {
	totals: {
		conversions: 0,
		conversions_previous: 0,
		converting_visitors: 0,
		converting_visitors_previous: 0,
		conversion_rate: 0,
		conversion_rate_previous: 0
	},
	goals: []
};

/**
 * The goals overview in the shape the dashboard reads. The endpoint answers `[]`
 * when essentials mode turned goals off, which has no totals or goals.
 *
 * @param {unknown} data The goals_overview response data.
 * @return {GoalsOverview} The overview, empty when the response has no goals list.
 */
export const toGoalsOverview = ( data: unknown ): GoalsOverview => {
	const overview = data as Partial<GoalsOverview> | null | undefined;
	if ( ! overview || ! Array.isArray( overview.goals ) || ! overview.totals ) {
		return EMPTY_OVERVIEW;
	}

	return overview as GoalsOverview;
};
