import apiFetch from '@wordpress/api-fetch';
import type { NetworkLicenseData } from '@/types/burst-settings';
export type { NetworkLicenseData } from '@/types/burst-settings';

/**
 * The overview's own REST calls.
 *
 * `src/utils/api.js` is not reused here: its `buildBaseQueryParams()` copies a
 * fixed list of keys onto every request, so the arguments this page needs
 * (range_key, view, order_by, order, page, per_page, search) would be dropped
 * on the way out, and its `makeRequest` is module-private. The shape of the
 * query is what differs, so the query builder is what is written again; the
 * transport is still @wordpress/api-fetch.
 *
 * Known gap against the dashboard client: no AJAX fallback when the REST API
 * is blocked. Worth revisiting if network admins hit it.
 */

declare const burst_network: {
	rest_url: string;
	nonce: string;
	burst_nonce: string;
	datatable_id: string;
	detail_type: string;
	ranges: string[];
	sortable: string[];
	sort_defaults: Record<string, 'ASC' | 'DESC'>;
	columns: string[];
	prefs: NetworkPrefs;
	network_name: string;
	site_count: number;
	sites_url: string;
	root_id: string;
	version: string;
	license: NetworkLicenseData;
};

/** Distinct domains prevent confusing a health filter with a list/grid preference. */
export type SiteFilter = 'all' | 'attention' | 'growing' | 'dropping';
export type SiteDisplay = 'list' | 'grid';
export type RowDensity = 'comfortable' | 'compact' | 'spacious';
export type NetworkSiteAction = 'network_activate_site' | 'network_refresh_site';
export type NetworkLicenseAction = 'network_activate_license' | 'network_deactivate_license' | 'network_finish_license_handover';
type NetworkAction = NetworkSiteAction | NetworkLicenseAction | 'network_save_prefs';

export type NetworkPrefs = {
	pinned: number[];
	columns: Record<string, boolean>;
	density: RowDensity;
	view: SiteDisplay;
	order_by: string;
	order: string;
	range_key: string;
};

export type SiteRow = {
	blog_id: number;
	name: string;
	domain: string;
	path: string;
	is_active: boolean;
	is_stale: boolean;
	is_dropping: boolean;
	severity: number;
	health: Record<string, string>;
	series: number[];
	visitors: number | null;
	pageviews: number | null;
	sessions: number | null;
	revenue: number | null;
	change: number | null;
	pageviews_change: number | null;
	sessions_change: number | null;
	url: string;
	dashboard_url: string;
	updated_at: number | null;
};

export type Insight = {
	kind: 'grew' | 'dropped' | 'tracking' | 'cron';
	blog_id: number;
	name: string;
	visitors: number;
	change: number | null;
	gained: number | null;
};

export type Check = {
	key: string;
	state: string;
	tone: string;
	change?: number;
	days?: string[];
};

export type SiteDetail = {
	license_status: string;
	blog_id: number;
	name: string;
	domain: string;
	dashboard: string;
	url: string;
	is_active: boolean;
	range_key: string;
	range: { start: number; end: number };
	chart: { current: number[]; previous: number[] };
	top_pages: { label: string; pageviews: number }[];
	sources: { label: string; visitors: number }[];
	checks: Check[];
};

export type Summary = {
	total: number;
	counts: { all: number; attention: number; growing: number; dropping: number };
	totals: {
		visitors: number;
		pageviews: number;
		sessions: number;
		change: {
			visitors: number | null;
			pageviews: number | null;
			sessions: number | null;
		};
	};
	chart: { current: number[]; previous: number[] };
	insights: Insight[];
	range: { start: number; end: number };
};

const EMPTY_SUMMARY: Summary = {
	total: 0,
	counts: { all: 0, attention: 0, growing: 0, dropping: 0 },
	totals: {
		visitors: 0,
		pageviews: 0,
		sessions: 0,
		change: { visitors: null, pageviews: null, sessions: null }
	},
	chart: { current: [], previous: [] },
	insights: [],
	range: { start: 0, end: 0 }
};

export type SiteListQuery = {
	range_key: string;
	view: SiteFilter;
	order_by: string;
	order: string;
	page: number;
	per_page: number;
	search: string;

	/** Narrow the list to one site, by blog id. */
	site_id?: number;
};

type Envelope<T> = {
	data?: T;
	success?: boolean;
	message?: string;

	/** Sent with a refusal the user solves by upgrading the license. */
	upgradeUrl?: string;
};

export const settings = () => burst_network;

/**
 * Join a path to the REST root, respecting plain permalinks.
 *
 * @param path  The burst/v1 path.
 * @param query The query arguments.
 */
const buildUrl = ( path: string, query: Record<string, string | number> ): string => {
	const root = burst_network.rest_url.replace( /\/$/, '' );
	const plain = -1 !== burst_network.rest_url.indexOf( '?' );
	const glue = plain ? '&' : '?';
	const search = new URLSearchParams(
		Object.entries( query ).reduce( ( carry: Record<string, string>, [ key, value ]) => {
			carry[ key ] = String( value );
			return carry;
		}, {})
	);

	return `${root}/${path}${glue}${search.toString()}`;
};

/**
 * One page of sites, with the pager total and the tab counts.
 *
 * @param query What the list is showing.
 */
// fallow-ignore-next-line complexity -- Whitelist of query keys.
export const getSites = async( query: SiteListQuery ): Promise<{ data: SiteRow[]; summary: Summary }> => {

	// The datatable handler adds its own columns/data/metrics layer inside
	// the envelope, and the summary rides along beside the rows.
	const response = await apiFetch<Envelope<{ data?: SiteRow[]; summary?: Summary }>>({
		url: buildUrl( `burst/v1/data/datatable/${burst_network.datatable_id}`, {
			nonce: burst_network.burst_nonce,
			range_key: query.range_key,
			view: query.view,
			order_by: query.order_by,
			order: query.order,
			page: query.page,
			per_page: query.per_page,
			search: query.search,
			site_id: query.site_id ?? 0
		}),
		headers: { 'X-WP-Nonce': burst_network.nonce }
	});

	const payload = response?.data;

	return {
		data: Array.isArray( payload?.data ) ? payload.data : [],
		summary: payload?.summary ?? EMPTY_SUMMARY
	};
};

/**
 * Everything the drawer shows for one site.
 *
 * @param blogId   Which site.
 * @param rangeKey Which range the drawer follows.
 */
export const getSiteDetail = async( blogId: number, rangeKey: string ): Promise<SiteDetail | null> => {
	const response = await apiFetch<Envelope<SiteDetail>>({
		url: buildUrl( `burst/v1/data/${burst_network.detail_type}`, {
			nonce: burst_network.burst_nonce,
			blog_id: blogId,
			range_key: rangeKey
		}),
		headers: { 'X-WP-Nonce': burst_network.nonce }
	});

	return response?.data ?? null;
};

/**
 * Send one of the overview's write actions.
 *
 * The burst_nonce goes in the body because App::do_action() reads it from
 * there, separately from the REST nonce in the header.
 *
 * @param action What to do.
 * @param data   The action's data.
 */
export const doNetworkAction = async( action: NetworkAction, data: Record<string, unknown> ): Promise<{ success?: boolean; message?: string; upgradeUrl?: string; prefs?: NetworkPrefs; license?: NetworkLicenseData }> => {
	const response = await apiFetch<Envelope<{ success?: boolean; message?: string; upgradeUrl?: string; prefs?: NetworkPrefs; license?: NetworkLicenseData }>>({
		url: buildUrl( `burst/v1/do_action/${action}`, {}),
		method: 'POST',
		headers: { 'X-WP-Nonce': burst_network.nonce },
		data: {
			nonce: burst_network.burst_nonce,
			action_data: data
		}
	});

	// A refused action has no payload: only the message, success: false and, for a license that needs an upgrade, the link.
	return response?.data ?? { success: false, message: response?.message, upgradeUrl: response?.upgradeUrl };
};

/**
 * A refused network license action, with the upgrade link the server sent along.
 */
class NetworkLicenseError extends Error {

	/** Set when the key is not an Agency license; '' when the server named no license to upgrade. */
	upgradeUrl?: string;

	/**
	 * @param message    The server's message.
	 * @param upgradeUrl The direct upgrade link, if the refusal carries one.
	 */
	constructor( message?: string, upgradeUrl?: string ) {
		super( message );
		this.name = 'NetworkLicenseError';
		this.upgradeUrl = upgradeUrl;
	}
}

/**
 * The upgrade link a failed license action carries.
 *
 * @param error What the action threw.
 * @return The link, '' when the key needs an upgrade but the server named no license, or null for any other failure.
 */
export const upgradeUrlOf = ( error: unknown ): string | null => error instanceof NetworkLicenseError && undefined !== error.upgradeUrl ? error.upgradeUrl : null;

/**
 * Require a successful license response without losing the server's retry message.
 *
 * @param response The authorized write response.
 * @return Safe network license state.
 */
const licenseFromResponse = ( response: Awaited<ReturnType<typeof doNetworkAction>> ): NetworkLicenseData => {
	if ( ! response.success || ! response.license ) {
		throw new NetworkLicenseError( response.message, response.upgradeUrl );
	}
	return response.license;
};

/**
 * Read safe background progress without repeating a license mutation.
 *
 * @return The current network license status, without its saved key.
 */
export const getNetworkLicenseStatus = async(): Promise<NetworkLicenseData> => {
	const response = await apiFetch<Envelope<{ networkLicense?: NetworkLicenseData }>>({
		url: buildUrl( 'burst/v1/get_action/network_license_status', { nonce: burst_network.burst_nonce }),
		headers: { 'X-WP-Nonce': burst_network.nonce }
	});
	if ( ! response.data?.networkLicense ) {
		throw new Error();
	}
	return response.data.networkLicense;
};

/**
 * Finish the resumable handover in bounded requests while keeping display state current.
 *
 * @param action Activation, deactivation or an explicitly resumed handover.
 * @param key Submitted key, sent only for the initial activation.
 * @param onUpdate Replace safe display state after each saved batch.
 * @return Resolves when all individual-license cleanup has completed.
 */
export const completeNetworkLicenseAction = async( action: NetworkLicenseAction, key: string, onUpdate: ( license: NetworkLicenseData ) => void ): Promise<void> => {
	let nextAction = action;
	let cleanupPending = true;
	while ( cleanupPending ) {
		const response = await doNetworkAction( nextAction, 'network_activate_license' === nextAction ? { license: key } : {});
		const license = licenseFromResponse( response );
		onUpdate( license );
		cleanupPending = license.cleanupPending;
		nextAction = 'network_deactivate_license' === action ? action : 'network_finish_license_handover';
	}
};
