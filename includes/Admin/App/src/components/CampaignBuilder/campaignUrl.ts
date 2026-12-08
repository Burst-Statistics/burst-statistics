import { __ } from '@wordpress/i18n';

export type CampaignPresetId = 'newsletter' | 'linkedin' | 'facebook' | 'x' | 'instagram' | 'other';

export interface CampaignPreset {
	id: CampaignPresetId;
	label: string;
	source: string;
	medium: string;
	shareBaseUrl?: string;
}

export interface CampaignUtmFields {
	source?: string;
	medium?: string;
	campaign?: string;
	term?: string;
	content?: string;
}

export interface CampaignQueryPart {
	sep: '?' | '&';
	key: string;
	rawVal: string;
	val: string;
}

/**
 * Channel presets displayed in the Campaign URL builder popover.
 * Only LinkedIn, Facebook, and X expose direct web share intents.
 *
 * @return {CampaignPreset[]} Preset definitions.
 */
export function getCampaignPresets(): CampaignPreset[] {
	return [
		{
			id: 'newsletter',
			label: __( 'Newsletter', 'burst-statistics' ),
			source: 'newsletter',
			medium: 'email'
		},
		{
			id: 'linkedin',
			label: __( 'LinkedIn', 'burst-statistics' ),
			source: 'linkedin',
			medium: 'social',
			shareBaseUrl: 'https://www.linkedin.com/sharing/share-offsite/?url='
		},
		{
			id: 'facebook',
			label: __( 'Facebook', 'burst-statistics' ),
			source: 'facebook',
			medium: 'social',
			shareBaseUrl: 'https://www.facebook.com/sharer/sharer.php?u='
		},
		{
			id: 'x',
			label: __( 'X', 'burst-statistics' ),
			source: 'x',
			medium: 'social',
			shareBaseUrl: 'https://x.com/intent/post?url='
		},
		{
			id: 'instagram',
			label: __( 'Instagram', 'burst-statistics' ),
			source: 'instagram',
			medium: 'social'
		},
		{
			id: 'other',
			label: __( 'Other', 'burst-statistics' ),
			source: '',
			medium: ''
		}
	];
}

const MAX_UTM_PARAM_LENGTH = 191;

const PERCENT_OCTET = /%[a-f0-9]{2}/i;

/**
 * Remove percent-encoded octets until none are left, like sanitize_text_field() does.
 *
 * @param {string} value - Input string.
 * @return {string} String without %XX sequences.
 */
function stripPercentOctets( value: string ): string {
	let result = value;
	let match = result.match( PERCENT_OCTET );
	while ( match ) {
		result = result.split( match[0]).join( '' );
		match = result.match( PERCENT_OCTET );
	}
	return result;
}

/**
 * Normalize a UTM field value the same way as PHP Campaign_Url_Helper::clean_utm_value():
 * angle brackets and percent-encoded octets removed, trimmed, lowercased, whitespace
 * replaced by hyphens, and truncated to 191 characters to match database column constraints.
 * The copied URL is built from this value before the save, so both must agree.
 * Slices by Unicode code points to prevent splitting surrogate pairs and malformed URIs.
 *
 * @param {unknown} value - Raw user input.
 * @return {string} Normalized parameter value.
 */
export function cleanUtmValue( value: unknown ): string {
	const normalized = stripPercentOctets( String( value ?? '' ).replace( /[<>]/g, '' ) )
		.trim()
		.toLowerCase()
		.replace( /\s+/g, '-' );
	return Array.from( normalized ).slice( 0, MAX_UTM_PARAM_LENGTH ).join( '' );
}

/**
 * Trim any characters in `chars` from the end of `value` in linear time.
 *
 * @param {string} value - Input string.
 * @param {string} chars - Set of trailing characters to strip.
 * @return {string} Trimmed string.
 */
function trimTrailingChars( value: string, chars: string ): string {
	let end = value.length;
	while ( 0 < end && chars.includes( value[ end - 1 ]) ) {
		end--;
	}
	return value.slice( 0, end );
}

/**
 * Split a URL string into base+query vs trailing #fragment while stripping dangling ? or & separators.
 *
 * @param {string} rawBase - Raw target base URL.
 * @return {{ cleanBase: string; fragment: string; hasExistingQuery: boolean }} Parsed segments.
 */
export function splitBaseAndFragment( rawBase: string ): { cleanBase: string; fragment: string; hasExistingQuery: boolean } {
	const trimmed = String( rawBase || '' ).trim();
	const hashIdx = trimmed.indexOf( '#' );
	const withoutHash = -1 === hashIdx ? trimmed : trimmed.slice( 0, hashIdx );
	const fragment = -1 === hashIdx ? '' : trimmed.slice( hashIdx );
	const cleanBase = trimTrailingChars( withoutHash, '?&' );
	return {
		cleanBase,
		fragment,
		hasExistingQuery: cleanBase.includes( '?' )
	};
}

/**
 * Resolve a safe preset ID from a saved/stored value.
 *
 * @param {string} raw - Stored preset identifier.
 * @return {CampaignPresetId} Validated preset key.
 */
export function resolvePresetId( raw?: string ): CampaignPresetId {
	const valid: CampaignPresetId[] = [ 'newsletter', 'linkedin', 'facebook', 'x', 'instagram', 'other' ];
	const normalized = String( raw ?? '' ).trim().toLowerCase() as CampaignPresetId;
	return valid.includes( normalized ) ? normalized : 'newsletter';
}

/**
 * Resolve the ordered non-empty UTM query parts for rendering and URL construction.
 *
 * @param {string}            baseUrl - Target page URL.
 * @param {CampaignUtmFields} params  - UTM parameters.
 * @return {CampaignQueryPart[]} Formatted query parts.
 */
export function buildCampaignQueryParts( baseUrl: string, params: CampaignUtmFields ): CampaignQueryPart[] {
	const entries: Array<[string, string | undefined]> = [
		[ 'utm_source', params.source ],
		[ 'utm_medium', params.medium ],
		[ 'utm_campaign', params.campaign ],
		[ 'utm_term', params.term ],
		[ 'utm_content', params.content ]
	];

	const { hasExistingQuery } = splitBaseAndFragment( baseUrl );
	const parts: CampaignQueryPart[] = [];

	entries.forEach( ([ key, raw ]) => {
		const cleaned = cleanUtmValue( raw );
		if ( '' === cleaned ) {
			return;
		}
		parts.push({
			sep: 0 === parts.length && ! hasExistingQuery ? '?' : '&',
			key,
			rawVal: cleaned,
			val: encodeURIComponent( cleaned )
		});
	});

	return parts;
}

/**
 * Construct the complete tagged URL, preserving any #fragment after query parameters.
 *
 * @param {string}            baseUrl - Target page permalink or path.
 * @param {CampaignUtmFields} params  - UTM fields.
 * @return {string} Full campaign URL.
 */
export function buildCampaignUrl( baseUrl: string, params: CampaignUtmFields ): string {
	const { cleanBase, fragment } = splitBaseAndFragment( baseUrl );
	const parts = buildCampaignQueryParts( baseUrl, params );
	return `${ cleanBase }${ parts.map( ( p ) => `${ p.sep }${ p.key }=${ p.val }` ).join( '' ) }${ fragment }`;
}

/**
 * Build the secondary share intent URL when supported by the selected channel.
 *
 * @param {CampaignPresetId} presetId - Active preset.
 * @param {string}           url      - Tagged campaign URL.
 * @return {string|null} Share dialog URL or null when network has no web share intent.
 */
export function getShareIntentUrl( presetId: CampaignPresetId, url: string ): string | null {
	const preset = getCampaignPresets().find( ( p ) => p.id === presetId );
	if ( ! preset?.shareBaseUrl ) {
		return null;
	}
	return preset.shareBaseUrl + encodeURIComponent( url );
}

/**
 * Normalize a UTM parameter value to the tracker's stored lowercased representation.
 *
 * @param {unknown} value - Raw or saved UTM parameter value.
 * @return {string} Tracker-normalized representation.
 */
function normalizeTrackerValue( value: unknown ): string {
	const str = String( value ?? '' ).trim();
	if ( ! str ) {
		return '';
	}
	try {
		const decoded = decodeURIComponent( str );
		const cleaned = cleanUtmValue( decoded );
		return encodeURIComponent( cleaned ).toLowerCase();
	} catch {
		return cleanUtmValue( str ).toLowerCase();
	}
}

/**
 * Build a normalized composite key matching backend Campaign_Links_Store::build_row_key.
 *
 * @param {CampaignUtmFields} fields - Row or link fields.
 * @return {string} Composite lookup key.
 */
export function buildCampaignRowKey( fields: CampaignUtmFields ): string {
	return [
		fields.campaign,
		fields.source,
		fields.medium,
		fields.term,
		fields.content
	]
		.map( normalizeTrackerValue )
		.join( '|' );
}

/**
 * Resolve a human-readable channel label for saved link rows.
 *
 * @param {string} presetId - Stored preset ID.
 * @param {string} source   - Stored utm_source fallback.
 * @return {string} Display label.
 */
export function getPresetDisplayLabel( presetId: string, source: string ): string {
	const match = getCampaignPresets().find( ( p ) => p.id === presetId && 'other' !== p.id );
	if ( match ) {
		return match.label;
	}
	if ( source ) {
		return source.charAt( 0 ).toUpperCase() + source.slice( 1 );
	}
	return __( 'Custom link', 'burst-statistics' );
}

/**
 * Construct the deep-link URL into Burst Statistics -> Sources -> Campaigns block.
 *
 * @param {string} dashboardUrl - Base Burst admin URL (window.burst_settings?.dashboard_url).
 * @param {string} campaign     - Single or comma-separated campaign filter value.
 * @return {string} Dashboard URL targeting /sources with active filter and focus flag.
 */
export function getCampaignDashboardUrl( dashboardUrl: string, campaign: string ): string {
	const base = ( dashboardUrl || 'admin.php?page=burst' ).split( '#' )[0];
	const searchParams = new URLSearchParams();
	if ( '' !== campaign.trim() ) {
		searchParams.set( 'utm_campaign', campaign.trim() );
	}
	searchParams.set( 'focus', 'campaigns' );
	return `${ base }#/sources?${ searchParams.toString() }`;
}

/**
 * Copy text to clipboard with an accessible fallback for non-HTTPS contexts.
 *
 * @param {string} text - Text to copy.
 * @return {Promise<boolean>} True if copy succeeded.
 */
export async function copyTextToClipboard( text: string ): Promise<boolean> {
	try {
		if ( navigator?.clipboard?.writeText ) {
			await navigator.clipboard.writeText( text );
			return true;
		}
	} catch {

		// Fall through to legacy textarea fallback below.
	}

	try {
		const textarea = document.createElement( 'textarea' );
		textarea.value = text;
		textarea.setAttribute( 'readonly', 'readonly' );
		textarea.style.position = 'fixed';
		textarea.style.left = '-9999px';
		document.body.appendChild( textarea );
		textarea.select();
		const ok = document.execCommand( 'copy' );
		document.body.removeChild( textarea );
		return ok;
	} catch {
		return false;
	}
}
