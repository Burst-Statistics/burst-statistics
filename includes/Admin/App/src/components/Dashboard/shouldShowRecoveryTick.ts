/**
 * Whether the 30-day uptime bar ends with a green "online now" tick.
 */

// Check statuses of a site that responded at its last check.
const UP_STATUSES = [ 'good', 'warn', 'bad' ];

/**
 * After an outage today the last tick is red or orange, which reads as "still down"; a green tick behind it shows
 * the site is back.
 *
 * @param status           Check status from the API.
 * @param hasDowntimeToday Whether today's tick comes from real downtime (incidents or the daily summary), not from
 *                         the colour a warn or bad status gives every day.
 * @return True when the site is up now and had downtime today.
 */
export const shouldShowRecoveryTick = ( status: string, hasDowntimeToday: boolean ): boolean =>
	UP_STATUSES.includes( status ) && hasDowntimeToday;
