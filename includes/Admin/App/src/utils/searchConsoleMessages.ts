import { __, sprintf } from '@wordpress/i18n';

/**
 * Article section that explains what to check when the connected account has no access.
 */
export const SEARCH_CONSOLE_GUIDE_URL = 'https://burst-statistics.com/see-your-google-search-queries-right-in-your-burst-dashboard/#troubleshooting';

/**
 * Status line shown in the settings field while Search Console is connected.
 */
export interface SearchConsolePropertyMessage {
	text: string;
	isError: boolean;
}

/**
 * Explain that the connected Google account can't see this site. Shared by the
 * settings field and the dashboard blocks, so every place gives the same cause.
 *
 * @param siteUrl The site address Burst matches against the account's properties.
 * @return The translated message.
 */
export function getNoPropertyMessage( siteUrl: string ): string {
	return sprintf(

		/* translators: %s is the site address, for example https://example.com/. */
		__( 'The connected Google account has no access to a Search Console property for %s. Connect an account that has access to this site.', 'burst-statistics' ),
		siteUrl
	);
}

/**
 * Message builders per property state from the status payload. A state without a
 * builder, or a builder that returns null, shows no status line.
 */
const propertyMessageBuilders: Record<string, ( property: string, siteUrl: string, retryAt: string ) => SearchConsolePropertyMessage | null> = {
	matched: ( property ) => ( '' === property ? null : {

		/* translators: %s is a Search Console property, for example https://example.com/ or sc-domain:example.com. */
		text: sprintf( __( 'Showing search data from the Search Console property %s.', 'burst-statistics' ), property ),
		isError: false
	}),
	none: ( _property, siteUrl ) => ({
		text: getNoPropertyMessage( siteUrl ),
		isError: true
	}),
	paused: ( _property, _siteUrl, retryAt ) => ({

		/* translators: %s is the time when Search Console property resolution will retry. */
		text: sprintf( __( 'Search Console access was temporarily denied. Stored data is retained and syncing will retry after %s.', 'burst-statistics' ), retryAt ),
		isError: false
	}),
	pending: () => ({
		text: __( 'Checking your Google Search Console properties…', 'burst-statistics' ),
		isError: false
	})
};

/**
 * Describe which Search Console property a connection uses, so the admin can
 * tell right after connecting whether Burst found the right site.
 *
 * @param propertyStatus Property state from the status payload: matched, none, paused or pending.
 * @param property       The matched property, for example https://example.com/ or sc-domain:example.com.
 * @param siteUrl        The site address Burst matches against the account's properties.
 * @param retryAt        Formatted time of the next property check, used while access is paused.
 * @return The status line, or null when there is nothing to show.
 */
export function getSearchConsolePropertyMessage(
	propertyStatus: string | null,
	property: string,
	siteUrl: string,
	retryAt: string
): SearchConsolePropertyMessage | null {
	const build = propertyMessageBuilders[ propertyStatus ?? '' ];
	return build ? build( property, siteUrl, retryAt ) : null;
}

/**
 * Explain why a Search Console connection entered the needs-reconnect state.
 *
 * @param reconnectReason Stored error reason from the status payload, for example invalid_grant.
 * @return The translated explanation, or null when no specific reason is recorded.
 */
export function getSearchConsoleReconnectMessage( reconnectReason: string ): string | null {
	if ( 'invalid_grant' !== reconnectReason ) {
		return null;
	}
	return __( 'Google no longer accepts this connection. Reconnect to resume syncing.', 'burst-statistics' );
}
