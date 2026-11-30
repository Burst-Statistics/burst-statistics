/**
 * Whether the uptime monitor has an alert address that can receive an email.
 */

interface UptimeEmailItem {
	state?: unknown;
}

/**
 * Whether the status lists a confirmed address, which is what an alert email needs.
 *
 * @param status Uptime status from the API; the list of addresses is empty for users who cannot manage it.
 * @return True when at least one address is confirmed.
 */
export const hasConfirmedEmail = ( status: { emails?: unknown } | null | undefined ): boolean =>
	Array.isArray( status?.emails ) && status.emails.some( ( item: UptimeEmailItem | null ) => 'confirmed' === item?.state );
