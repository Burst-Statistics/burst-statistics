/**
 * Whether an alert address of the uptime monitor still waits for its confirmation.
 */

interface UptimeEmailItem {
	state?: unknown;
}

/**
 * Whether the status lists an address that is not confirmed yet.
 *
 * @param status Uptime status from the API; the list of addresses is empty for users who cannot manage it.
 * @return True when at least one address waits for the link in its confirmation email.
 */
export const hasPendingEmail = ( status: { emails?: unknown } | null | undefined ): boolean =>
	Array.isArray( status?.emails ) && status.emails.some( ( item: UptimeEmailItem | null ) => 'pending' === item?.state );
