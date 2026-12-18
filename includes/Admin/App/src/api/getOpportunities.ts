import { doAction, getAction } from '@/utils/api';
import {
	sortOpportunitiesByPriority,
	type OpportunitiesResponse,
	type OpportunityItem,
	type OpportunitySource
} from '@/utils/opportunities';

export interface OpportunityMutationPayload {
	id: string;
	source: OpportunitySource;
	days?: number;
}

export interface OpportunityMutationResponse {
	success: boolean;
	message?: string;
}

const readShouldLoadEcommerce = (): boolean => {
	if ( 'undefined' === typeof window || ! window.burst_settings ) {
		return false;
	}

	return Boolean( window.burst_settings.shouldLoadEcommerce );
};

/**
 * Response used before the first fetch and for an unreadable response: no cards, AI off.
 */
export const EMPTY_OPPORTUNITIES_RESPONSE: OpportunitiesResponse = {
	opportunities: [],
	ai_connected: false,
	ai_enabled: false,
	ai_stale: false,
	generated_at: 0
};

const normalizeOpportunitiesResponse = ( response: unknown ): OpportunitiesResponse => {
	if ( ! response || 'object' !== typeof response ) {
		return EMPTY_OPPORTUNITIES_RESPONSE;
	}

	const payload = response as Record<string, unknown>;
	const rawItems = Array.isArray( payload.opportunities ) ?
		( payload.opportunities as OpportunityItem[]) :
		[];

	return {
		opportunities: sortOpportunitiesByPriority( rawItems ),
		ai_connected: Boolean( payload.ai_connected ),
		ai_enabled: Boolean( payload.ai_enabled ),
		ai_stale: Boolean( payload.ai_stale ),
		generated_at: Number( payload.generated_at ) || 0
	};
};

/**
 * Fetch active Overview opportunities (Sales + AI suggestions) and AI provider availability.
 *
 * Passes `should_load_ecommerce` so the REST API optimizer keeps ecommerce plugins active
 * when Pro's Quick Wins need to merge Sales opportunities on dashboard load.
 *
 * @return Opportunities response normalized and sorted by priority.
 */
export const getOpportunities = async(): Promise<OpportunitiesResponse> => {
	const response = await getAction(
		'opportunities',
		{ should_load_ecommerce: readShouldLoadEcommerce() },
		true
	);

	return normalizeOpportunitiesResponse( response );
};

/**
 * Dismiss an opportunity permanently for its source (`ai` or `sales`).
 *
 * @param payload - Opportunity identifier and source.
 * @return Mutation result from the API.
 */
export const dismissOpportunity = async({
	id,
	source
}: OpportunityMutationPayload ): Promise<OpportunityMutationResponse> => {
	const response = await doAction( 'dismiss_opportunity', { id, source });

	return {
		success: Boolean( response?.success ),
		message: response?.message
	};
};

/**
 * Snooze an opportunity for a number of days (defaults to 30 on the server).
 *
 * @param payload - Opportunity identifier, source, and optional days.
 * @return Mutation result from the API.
 */
export const snoozeOpportunity = async({
	id,
	source,
	days = 30
}: OpportunityMutationPayload ): Promise<OpportunityMutationResponse> => {
	const response = await doAction( 'snooze_opportunity', { id, source, days });

	return {
		success: Boolean( response?.success ),
		message: response?.message
	};
};
