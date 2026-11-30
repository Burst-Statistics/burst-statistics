/**
 * Times of uptime checks, derived from the last scheduled check the service reports.
 *
 * Kept free of i18n and React so the arithmetic can be unit tested on its own.
 */

/**
 * Parses the last check time from the status API.
 *
 * @param lastCheck ISO date string, or a Unix timestamp in seconds or milliseconds.
 * @return Timestamp in milliseconds, or null when it is missing or invalid.
 */
export const parseCheckTime = ( lastCheck: string | number | null | undefined ): number | null => {
	if ( ! lastCheck ) {
		return null;
	}
	const timestamp = 'number' === typeof lastCheck && 1e11 > lastCheck ? lastCheck * 1000 : new Date( lastCheck ).getTime();
	return isNaN( timestamp ) ? null : timestamp;
};

/**
 * Whole minutes since the last check, never negative.
 *
 * @param checkedAt Timestamp of the last check in milliseconds, or null.
 * @param now       Current time in milliseconds.
 * @return Minutes ago, or null when the check time is unknown.
 */
export const getMinutesAgo = ( checkedAt: number | null, now: number ): number | null => {
	if ( null === checkedAt ) {
		return null;
	}
	return Math.max( 0, Math.floor( ( now - checkedAt ) / 60000 ) );
};

/**
 * Time of the next scheduled check after now.
 *
 * The cached last check can be older than one cycle, so whole cycles are added until the result lies ahead.
 *
 * @param checkedAt       Timestamp of the last check in milliseconds, or null.
 * @param intervalMinutes Minutes between two checks.
 * @param now             Current time in milliseconds.
 * @return Timestamp of the next check in milliseconds, or null when it cannot be known.
 */
export const getNextCheckAt = ( checkedAt: number | null, intervalMinutes: number, now: number ): number | null => {
	if ( null === checkedAt || ! ( 0 < intervalMinutes ) ) {
		return null;
	}
	const intervalMs = intervalMinutes * 60000;
	const cyclesBehind = Math.max( 0, Math.floor( ( now - checkedAt ) / intervalMs ) );
	return checkedAt + ( cyclesBehind + 1 ) * intervalMs;
};
