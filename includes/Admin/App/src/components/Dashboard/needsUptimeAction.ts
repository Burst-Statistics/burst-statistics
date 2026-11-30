/**
 * Whether the dashboard's uptime footer links to the settings, because the user has to act there.
 */

import { hasConfirmedEmail } from '@/components/Fields/hasConfirmedEmail';
import { hasPendingEmail } from '@/components/Fields/hasPendingEmail';

interface UptimeActionState {
	emails?: unknown;
	registerError?: unknown;
}

/**
 * A healthy monitor needs no settings link on the dashboard; the menu reaches the settings. The footer only links
 * there when monitoring cannot work until the user changes something: registration failed (the Retry button is on
 * the settings page), checks are blocked, or no address is confirmed, so no alert can go out. During the first check
 * a pending address is enough, because the footer already asks the user to confirm it.
 *
 * @param status Check status from the API.
 * @param uptime Uptime status from the API, with the list of addresses and the registration error.
 * @return True when the footer shows a link to the settings.
 */
export const needsUptimeAction = ( status: string, uptime: UptimeActionState | null | undefined ): boolean => {
	if ( uptime?.registerError || 'blocked' === status ) {
		return true;
	}
	if ( 'checking' === status ) {
		return hasPendingEmail( uptime );
	}
	return ! hasConfirmedEmail( uptime );
};
