import type { RawRevisionMarker, RevisionMarker, RevisionSales } from '@/api/getPageRevisionsData';

/**
 * Map the sales fields of a raw revision. The backend leaves them out when the user may not see sales.
 *
 * @param {RawRevisionMarker} rev - Raw revision row.
 * @return {RevisionSales | undefined} The sales figures, undefined when the backend sent none.
 */
// fallow-ignore-next-line complexity
function mapSales( rev: RawRevisionMarker ): RevisionSales | undefined {
	if ( undefined === rev.currency || undefined === rev.orders_before ) {
		return undefined;
	}

	return {
		currency: rev.currency,
		ordersBefore: rev.orders_before,
		ordersAfter: rev.orders_after ?? 0,
		revenueBefore: rev.revenue_before ?? 0,
		revenueAfter: rev.revenue_after ?? 0,
		hasEnoughOrders: rev.has_enough_orders ?? false,
		ordersPer100SessionsBefore: rev.orders_per_100_sessions_before ?? null,
		ordersPer100SessionsAfter: rev.orders_per_100_sessions_after ?? null,
		revenuePerSessionBefore: rev.revenue_per_session_before ?? null,
		revenuePerSessionAfter: rev.revenue_per_session_after ?? null
	};
}

/**
 * Map a raw revision row from snake_case to the camelCase marker the dashboard uses.
 *
 * @param {RawRevisionMarker} rev - Raw revision row.
 * @return {RevisionMarker} The revision marker.
 */
// fallow-ignore-next-line complexity
export function mapRevision( rev: RawRevisionMarker ): RevisionMarker {
	const author = rev.author ?? '';
	const timestamp = rev.timestamp ?? 0;

	return {
		id: rev.id ?? 0,
		postId: rev.post_id ?? 0,
		date: rev.date ?? '',
		timestamp,
		firstTimestamp: rev.first_timestamp ?? timestamp,
		author,
		authors: rev.authors ?? [ author ],
		revisionCount: rev.revision_count ?? 1,
		overlapsOtherEdit: rev.overlaps_other_edit ?? false,
		windowDays: rev.window_days ?? 14,
		visitorsAfter: rev.visitors_after ?? 0,
		scoreBefore: rev.score_before ?? 0,
		scoreAfter: rev.score_after ?? 0,
		changePercent: rev.change_percent ?? 0,
		confidence: rev.confidence ?? 'low',
		description: rev.description ?? '',
		sessionsBefore: rev.sessions_before ?? 0,
		sessionsAfter: rev.sessions_after ?? 0,
		conversionsBefore: rev.conversions_before ?? 0,
		conversionsAfter: rev.conversions_after ?? 0,
		hasEnoughConversions: rev.has_enough_conversions ?? false,
		conversionRateBefore: rev.conversion_rate_before ?? null,
		conversionRateAfter: rev.conversion_rate_after ?? null,
		sales: mapSales( rev )
	};
}
