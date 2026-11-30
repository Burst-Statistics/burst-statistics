/**
 * Decides what the uptime "Website status" block shows, apart from the translated copy.
 */

const COPY_KEYS = [ 'good', 'warn', 'bad', 'down', 'blocked' ];

export interface UptimeStatusView {
	intervalMinutes: number;
	copyKey: string;
	showAllowLink: boolean;
	showUpsell: boolean;
}

/**
 * Whether to show the Pro upsell: right after failed checks, when faster checks and a recovery email matter.
 *
 * @param checkStatus Check status from the API.
 * @param isPro       Whether this site runs Burst Pro with a valid license.
 * @return True for a site without Pro whose checks failed.
 */
const shouldShowUpsell = ( checkStatus: string, isPro: boolean ): boolean => ! isPro && [ 'down', 'bad' ].includes( checkStatus );

/**
 * What the status block shows for a check status.
 *
 * @param checkInterval Minutes between two checks, as the plugin reports the service's cycle; missing until the status loads.
 * @param checkStatus   Check status from the API.
 * @param isPro         Whether this site runs Burst Pro with a valid license.
 * @return The view: check interval, which copy to use, and which extras to show.
 */
export const getUptimeStatusView = ( checkInterval: unknown, checkStatus: string, isPro: boolean ): UptimeStatusView => ({

	// The status is missing while it loads or after a failed request; the site's own tier is the best guess then.
	intervalMinutes: Number( checkInterval ) || ( isPro ? 5 : 20 ),
	copyKey: COPY_KEYS.includes( checkStatus ) ? checkStatus : 'checking',
	showAllowLink: 'blocked' === checkStatus,
	showUpsell: shouldShowUpsell( checkStatus, isPro )
});
