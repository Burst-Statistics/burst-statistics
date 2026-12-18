export type OpportunityPriority = 'critical' | 'recommended' | 'opportunity';

export type OpportunitySource = 'ai' | 'sales';

export interface OpportunityItem {
	key: string;
	type: OpportunityPriority | string;
	title: string;
	message: string;
	recommendation: string;
	url?: string | null;
	source?: OpportunitySource | string;

	/** Page title, device or referrer an AI suggestion is about; '' for the whole site. */
	target_label?: string;

	/** Link to that page on the site; '' when the target is not a page. */
	target_url?: string;
}

export interface OpportunitiesResponse {
	opportunities: OpportunityItem[];
	ai_connected: boolean;
	ai_enabled: boolean;

	/** The last run that stored AI suggestions is too old for them to show. */
	ai_stale: boolean;
	generated_at: number;
}

const PRIORITY_ORDER: Record<string, number> = {
	critical: 0,
	recommended: 1,
	opportunity: 2
};

const getPriorityRank = ( type: string | undefined ): number => {
	if ( type && Object.prototype.hasOwnProperty.call( PRIORITY_ORDER, type ) ) {
		return PRIORITY_ORDER[ type ];
	}

	return 3;
};

/**
 * Resolves the source of an opportunity, defaulting to `'sales'` when omitted.
 *
 * @param item - Opportunity item.
 * @return Normalized opportunity source.
 */
export const getOpportunitySource = (
	item: Pick<OpportunityItem, 'source'>
): OpportunitySource => ( 'ai' === item.source ? 'ai' : 'sales' );

/**
 * Builds a stable identity key combining source and item key.
 *
 * @param item - Opportunity item or key/source descriptor.
 * @return Unique composite key.
 */
export const getOpportunityItemKey = (
	item: Pick<OpportunityItem, 'key' | 'source'>
): string => `${getOpportunitySource( item )}:${item.key}`;

/**
 * Returns a new array of opportunities sorted by priority (`critical` -> `recommended` -> `opportunity`)
 * while preserving original order for equal priorities.
 *
 * @param items - Unsorted opportunity items.
 * @return Sorted copy of items.
 */
export const sortOpportunitiesByPriority = (
	items: OpportunityItem[]
): OpportunityItem[] => [ ...items ].sort(
	( a, b ) => getPriorityRank( a.type ) - getPriorityRank( b.type )
);

/**
 * Returns a copy of opportunities with the matching item removed (used for optimistic dismiss/snooze).
 *
 * @param items  - Existing opportunity list.
 * @param key    - Target item key.
 * @param source - Target item source.
 * @return Filtered list without the removed opportunity.
 */
export const removeOpportunityByKey = (
	items: OpportunityItem[],
	key: string,
	source: OpportunitySource
): OpportunityItem[] => items.filter(
	( item ) => ! ( item.key === key && getOpportunitySource( item ) === source )
);
