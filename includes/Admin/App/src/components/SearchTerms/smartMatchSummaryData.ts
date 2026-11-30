/**
 * The search-terms row fields the SmartMatch summary reads.
 */
export type SmartMatchSummaryRow = {
	volume: number | string;
	results: number | string;
	ai_shown?: number | string;
};

export type SmartMatchSummaryData = {

	/** Searches without native results that showed an AI match. */
	answered: number;

	/** Searches without native results. */
	emptySearches: number;

	/** Terms without native results that never showed an AI match. */
	termsWithoutPage: number;

	/** Terms with weak SmartMatch coverage (low click rate). */
	weakMatches?: number;
};

/**
 * Summarize how SmartMatch covered the searches that found nothing natively.
 *
 * @param {SmartMatchSummaryRow[]} rows Search-term rows (all rows, not just the visible page).
 * @return {SmartMatchSummaryData} The counts for the summary line.
 */
export const summarizeSmartMatchRows = ( rows: ( SmartMatchSummaryRow & { status?: string | null; action?: string | null })[]): SmartMatchSummaryData => {
	const summary: SmartMatchSummaryData = { answered: 0, emptySearches: 0, termsWithoutPage: 0 };
	let weakMatches = 0;

	rows.forEach( ( row ) => {
		if ( 'weak_match' === row.status || 'improve' === row.action ) {
			weakMatches += 1;
		}
		if ( 0 !== Number( row.results ) ) {
			return;
		}
		const shown = Number( row.ai_shown ?? 0 );
		summary.answered += shown;
		summary.emptySearches += Number( row.volume );
		if ( 0 === shown || 'no_page' === row.status || 'write' === row.action ) {
			summary.termsWithoutPage += 1;
		}
	});

	if ( 0 < weakMatches ) {
		summary.weakMatches = weakMatches;
	}

	return summary;
};
