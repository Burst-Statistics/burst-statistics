import { __, sprintf } from '@wordpress/i18n';

/**
 * Article section that explains what to check when the connected account has no access.
 */
export const SEARCH_CONSOLE_GUIDE_URL = 'https://burst-statistics.com/see-your-google-search-queries-right-in-your-burst-dashboard/#troubleshooting';

/**
 * Step-by-step guide for connecting Search Console with a service account JSON key.
 */
export const SEARCH_CONSOLE_SERVICE_ACCOUNT_GUIDE_URL = 'https://burst-statistics.com/guides/how-to-connect-google-search-console-with-a-service-account/';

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

const MAX_SERVICE_ACCOUNT_FILE_BYTES = 65536;

function isPlainRecord( value: unknown ): value is Record<string, unknown> {
	return 'object' === typeof value && null !== value && ! Array.isArray( value );
}

function hasNonEmptyString( record: Record<string, unknown>, key: string ): boolean {
	const value = record[key];
	return 'string' === typeof value && 0 < value.trim().length;
}

/**
 * Validate a Google Cloud service account JSON string before sending it over REST.
 *
 * @param rawJson Pasted or uploaded JSON text.
 * @return A translated validation error, or null when the required fields are present.
 */
export function validateServiceAccountJson( rawJson: string ): string | null {
	if ( 0 === rawJson.trim().length ) {
		return __( 'Paste or upload your Google service account JSON key first.', 'burst-statistics' );
	}

	let parsed: unknown;
	try {
		parsed = JSON.parse( rawJson );
	} catch {
		return __( 'The service account key must be valid JSON.', 'burst-statistics' );
	}

	if ( ! isPlainRecord( parsed ) ) {
		return __( 'The service account key must be a JSON object.', 'burst-statistics' );
	}

	const fieldChecks: Array<[boolean, string]> = [
		[ 'service_account' === parsed.type, __( 'The JSON key must have "type" set to "service_account".', 'burst-statistics' ) ],
		[ hasNonEmptyString( parsed, 'client_email' ), __( 'The service account JSON must contain a valid "client_email".', 'burst-statistics' ) ],
		[ hasNonEmptyString( parsed, 'private_key' ), __( 'The service account JSON must contain a "private_key".', 'burst-statistics' ) ]
	];
	const failed = fieldChecks.find( ([ valid ]) => ! valid );
	return failed ? failed[1] : null;
}

/**
 * Validate and read a user-selected service account JSON key file.
 *
 * @param file File selected from the file input.
 * @return Object with either `{ contents }` or `{ error }`.
 */
export async function readServiceAccountJsonFile( file: File ): Promise<{ contents?: string; error?: string }> {
	const isJsonFile = 'application/json' === file.type || file.name.toLowerCase().endsWith( '.json' );
	if ( ! isJsonFile ) {
		return { error: __( 'Choose a .json service account key file.', 'burst-statistics' ) };
	}

	if ( file.size > MAX_SERVICE_ACCOUNT_FILE_BYTES ) {
		return { error: __( 'The uploaded JSON key is too large.', 'burst-statistics' ) };
	}

	try {
		return { contents: await file.text() };
	} catch {
		return { error: __( 'Could not read the selected JSON file.', 'burst-statistics' ) };
	}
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
