import apiFetch from '@wordpress/api-fetch';
import { getDatatableData } from '@/utils/api';

export interface ContentRecommendationIdea {
	id: string;
	title: string;
	alternate_titles: string[];
	context: string;

	/** Search terms behind the idea, with the volume Burst measured. */
	terms: Array<{ term: string; count: number }>;

	/** Sum of the term volumes; 0 when the provider returned no known term. */
	searches: number;
	outline: Array<{ heading: string; description?: string }>;
	estimated_words: number;
	closest_post: {
		post_id: number;
		title: string;
		url: string;
		edit_url: string;
		clicks: number;
		impressions: number;
		recommendation: string;
	} | null;
}

export interface AiAvailability {
	enabled: boolean;
	ai_client_loaded: boolean;
	ai_provider_active: boolean;
	has_configured_provider: boolean;
	has_approved_connectors: boolean;
	missing_approvals: string[];
}

export interface ContentRecommendationsStatus {
	success: boolean;
	ai: AiAvailability;

	/** All recorded site searches, for the collection progress bar. */
	total_search_count: number;
	target_count: number;

	/** Terms without results in the last 30 days. */
	unanswered_count: number;
}

export interface ContentRecommendationsIdeasResponse {
	success: boolean;
	ideas: ContentRecommendationIdea[];
	cached: boolean;
	generated_at: number;

	/** Seconds until a generation may start; above 0 while another one is running. */
	retry_after: number;

	/** Site searches in the selected period. */
	search_count: number;
}

export interface ContentRecommendationSettings {
	track_search: boolean;
	ai_min_searches: number;
	ai_blocklist: string;
}

export interface ContentRecommendationSettingsResponse {
	success: boolean;
	settings: ContentRecommendationSettings;

	/** Exactly what a generation sends to the AI provider. */
	preview: {
		terms: Array<{ term: string; volume: number }>;
		post_titles: string[];
	};
}

export interface DraftContentResponse {
	success: boolean;
	title: string;

	/** Serialized blocks for the editor to insert. */
	content: string;
}

export interface PostSearchTerm {
	term: string;

	/** Searches after which the next pageview in the session was this post. */
	searches: number;

	/** Of those, searches without native results where SmartMatch suggested this post. */
	suggested_without_results: number;
}

export interface UnansweredSearchTerm {
	term: string;
	volume: number;
}

export const getContentRecommendationsStatus = async(): Promise<ContentRecommendationsStatus> => {
	return apiFetch({ path: 'burst/v1/content-recommendations/status' });
};

export const getContentRecommendationsIdeas = async(
	period: string
): Promise<ContentRecommendationsIdeasResponse> => {
	return apiFetch({
		path: `burst/v1/content-recommendations/ideas?period=${ encodeURIComponent( period ) }`
	});
};

export const regenerateContentIdeas = async(
	period: string
): Promise<ContentRecommendationsIdeasResponse> => {
	return apiFetch({
		path: 'burst/v1/content-recommendations/regenerate',
		method: 'POST',
		data: { period }
	});
};

/**
 * Fetch the title and block content of a draft; the editor inserts it into the open post.
 *
 * @param title        - Draft title.
 * @param outline      - Sections to include.
 * @param mode         - 'outline' for headings only, 'full' to let the AI provider write the text.
 * @param instructions - Optional writing instructions for a full draft.
 * @return Title and serialized blocks.
 */
export const getDraftContent = async(
	title: string,
	outline: Array<{ heading: string }>,
	mode: 'outline' | 'full',
	instructions: string
): Promise<DraftContentResponse> => {
	return apiFetch({
		path: 'burst/v1/content-recommendations/draft-content',
		method: 'POST',
		data: { title, outline, mode, instructions }
	});
};

export const getRecommendationSettings = async(): Promise<ContentRecommendationSettingsResponse> => {
	return apiFetch({ path: 'burst/v1/content-recommendations/settings' });
};

export const saveRecommendationSettings = async(
	settings: ContentRecommendationSettings
): Promise<ContentRecommendationSettingsResponse> => {
	return apiFetch({
		path: 'burst/v1/content-recommendations/settings',
		method: 'POST',
		data: settings
	});
};

/**
 * Fetch the site searches that led visitors to one post.
 *
 * @param postId    - Post to fetch the terms for.
 * @param startDate - Range start (yyyy-MM-dd).
 * @param endDate   - Range end (yyyy-MM-dd).
 * @param range     - Range key, such as last-30-days.
 * @return Terms, most searches first.
 */
export const getPostSearchTerms = async(
	postId: number,
	startDate: string,
	endDate: string,
	range: string
): Promise<PostSearchTerm[]> => {
	const res = await getDatatableData( 'post-search-terms', false, startDate, endDate, range, { page_id: postId });
	const rows: Array<Record<string, unknown>> = res?.data?.data ?? [];

	return rows.map( ( row ) => ({
		term: String( row.term ?? '' ),
		searches: Number( row.searches ) || 0,
		suggested_without_results: Number( row.suggested_without_results ) || 0
	}) );
};

/**
 * Fetch the search terms that still need a page, from the search-terms datatable.
 *
 * @param startDate - Range start (yyyy-MM-dd).
 * @param endDate   - Range end (yyyy-MM-dd).
 * @param range     - Range key, such as last-30-days.
 * @return Terms with the Write action, highest volume first.
 */
export const getUnansweredSearchTerms = async(
	startDate: string,
	endDate: string,
	range: string
): Promise<UnansweredSearchTerm[]> => {
	const res = await getDatatableData( 'search-terms', false, startDate, endDate, range );
	const rows: Array<Record<string, unknown>> = res?.data?.data ?? [];

	return rows
		.filter( ( row ) => 'write' === row.action )
		.map( ( row ) => ({
			term: String( row.term ?? '' ),
			volume: Number( row.volume ) || 0
		}) )
		.sort( ( a, b ) => b.volume - a.volume );
};
