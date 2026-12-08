import { addQueryArgs, safeDecodeURI as wpSafeDecodeURI } from '@wordpress/url';

/**
 * Build a Burst website link using the calling app's branding context.
 *
 * @param {string} url Website path.
 * @param {Object} params Link query arguments.
 * @param {{is_pro: boolean|string, burst_version: string, installed_by?: string}} context App branding, defaulting to the per-site dashboard.
 * @return {string} The website URL with campaign attribution.
 */
export const burst_get_website_url = ( url = '/', params = {}, context = burst_settings ) => {
	const baseUrl = 'https://burst-statistics.com/';

	// Remove leading slash if present
	url = url.replace( /^\//, '' );

	// Make sure the url ends with a slash
	url = url.replace( /\/?$/, '/' );
	const version = context.is_pro ? 'pro' : 'free';
	const versionNr = context.burst_version.replace( /#.*$/, '' );

	const defaultParams = {
		utm_campaign: `burst-${version}-${versionNr}`
	};

	// Merge default params with provided params, but force our default utm_campaign with the version.
	const { ...cleanParams } = params;
	const mergedParams = { ...defaultParams, ...cleanParams };

	// Add or override utm_source if context.installed_by is not empty
	if ( context.installed_by && 0 < context.installed_by.length ) {
		mergedParams.utm_source = 'onboarding-' + context.installed_by;
	}

	// Use WordPress addQueryArgs utility to handle URL parameters properly
	return addQueryArgs( baseUrl + url, mergedParams );
};

/**
 * Safely decodes a URI using WordPress's safeDecodeURI utility.
 * Falls back to the original URI if decoding fails.
 *
 * @param {string} uri - The URI to decode.
 * @return {string} The decoded URI or the original URI if decoding fails.
 */
export const safeDecodeURI = ( uri ) => {

	// Use WordPress's safeDecodeURI utility which has built-in error handling
	return wpSafeDecodeURI( uri );
};
