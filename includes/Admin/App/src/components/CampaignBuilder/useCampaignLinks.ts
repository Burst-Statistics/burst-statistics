import { getNonce, glue, makeRequest } from '@/utils/api';
import type { CampaignPresetId } from './campaignUrl';

export interface CampaignLinkRecord {
	id: number;
	post_id: number;
	page_url: string;
	base_url: string;
	preset: string;
	campaign: string;
	source: string;
	medium: string;
	term: string;
	content: string;
	url: string;
	visitors: number;
	created_at: number;
	updated_at: number;
}

export interface CampaignLinksSummaryResponse {
	links: CampaignLinkRecord[];
	total_count: number;
	total_visitors: number;
	last_preset: CampaignPresetId;
}

export interface SaveCampaignLinkPayload {
	id?: number;
	post_id: number;
	base_url: string;
	page_url?: string;
	preset: CampaignPresetId;
	campaign: string;
	source: string;
	medium: string;
	term?: string;
	content?: string;
}

export interface SaveCampaignLinkResponse extends CampaignLinksSummaryResponse {
	success: boolean;
	link: CampaignLinkRecord;
}

export interface DeleteCampaignLinkResponse extends CampaignLinksSummaryResponse {
	success: boolean;
	deleted_id: number;
}

export interface CampaignPickerPost {
	id: number;
	title: string;
	slug: string;
	permalink: string;
	page_url: string;
}

/**
 * Fetch saved campaign links and aggregate visitor counts for a single post.
 * Uses Burst's makeRequest helper for MainWP and admin-ajax REST-fallback support.
 *
 * @param {number} postId - WordPress post ID.
 * @return {Promise<CampaignLinksSummaryResponse>} Summary response.
 */
export async function fetchPostCampaignLinks( postId: number ): Promise<CampaignLinksSummaryResponse> {
	const path = `burst/v1/campaign-links${ glue() }${ getNonce() }&post_id=${ encodeURIComponent( String( postId ) ) }`;
	return await makeRequest( path, 'GET' ) as Promise<CampaignLinksSummaryResponse>;
}

/**
 * Persist a campaign link and update the user's last selected preset.
 *
 * @param {SaveCampaignLinkPayload} payload - Normalized campaign link payload.
 * @return {Promise<SaveCampaignLinkResponse>} Saved record and updated post summary.
 */
export async function saveCampaignLink( payload: SaveCampaignLinkPayload ): Promise<SaveCampaignLinkResponse> {
	const path = `burst/v1/campaign-links/save${ glue() }${ getNonce() }`;
	return await makeRequest( path, 'POST', { ...payload }) as Promise<SaveCampaignLinkResponse>;
}

/**
 * Delete a persisted campaign link by ID and return the updated post summary.
 *
 * @param {number} linkId - Saved campaign link ID.
 * @return {Promise<DeleteCampaignLinkResponse>} Deletion result and updated post summary.
 */
export async function deleteCampaignLink( linkId: number ): Promise<DeleteCampaignLinkResponse> {
	const path = `burst/v1/campaign-links/delete${ glue() }${ getNonce() }`;
	return await makeRequest( path, 'POST', { id: linkId }) as Promise<DeleteCampaignLinkResponse>;
}

/**
 * Search published posts for the Campaigns block "Create campaign link" target picker.
 *
 * @param {string} search - Search query.
 * @return {Promise<CampaignPickerPost[]>} Matching post list.
 */
export async function fetchCampaignPickerPosts( search = '' ): Promise<CampaignPickerPost[]> {
	const path = `burst/v1/campaign-links/posts${ glue() }${ getNonce() }&search=${ encodeURIComponent( search ) }`;
	const response = await makeRequest( path, 'GET' ) as { posts?: CampaignPickerPost[] } | null;
	return Array.isArray( response?.posts ) ? response.posts : [];
}
