/**
 * Colour of a day in the 30-day uptime bar, from the minutes of downtime the service reports for it.
 */

// An hour or more of downtime in a day counts as a major outage, as for the incident-based ticks.
const MAJOR_OUTAGE_MINUTES = 60;

export interface DowntimeTick {
	bgClass: string;
	minutes: number;
}

/**
 * Tick for a day with downtime, or null for a day without.
 *
 * @param minutes Minutes of downtime the service reports for the day; anything else counts as none.
 * @return The tick colour and minutes, or null.
 */
export const getDowntimeTick = ( minutes: unknown ): DowntimeTick | null => {
	const downtime = Number( minutes );
	if ( ! ( 0 < downtime ) ) {
		return null;
	}
	return {
		bgClass: MAJOR_OUTAGE_MINUTES <= downtime ? 'bg-red' : 'bg-orange',
		minutes: Math.round( downtime )
	};
};

const DAY_MS = 86400000;

/**
 * Whole days between the time the service computed its daily summary and now.
 *
 * @param anchorIso When the service computed the days.
 * @param now       The browser's current time in milliseconds.
 * @return Whole days, never negative; 0 without a valid anchor.
 */
const getDaysBehind = ( anchorIso: unknown, now: number ): number => {
	const anchor = 'string' === typeof anchorIso ? Date.parse( anchorIso ) : NaN;
	return isNaN( anchor ) ? 0 : Math.max( 0, Math.round( ( now - anchor ) / DAY_MS ) );
};

/**
 * End of the last tick of the 30-day bar.
 *
 * The ticks follow the service's days, so an incident and the daily summary always fall on the same tick:
 * the summary's end moved forward by whole days. The date labels can then be off by up to half a day, the
 * same uncertainty a cached summary has anyway. Without a valid anchor the bar ends now.
 *
 * @param anchorIso When the service computed the days.
 * @param now       The browser's current time in milliseconds.
 * @return End of the last tick in milliseconds.
 */
export const getBarEnd = ( anchorIso: unknown, now: number ): number => {
	const anchor = 'string' === typeof anchorIso ? Date.parse( anchorIso ) : NaN;
	return isNaN( anchor ) ? now : anchor + getDaysBehind( anchorIso, now ) * DAY_MS;
};

/**
 * Minutes of downtime for a tick of the bar, from the service's daily summary.
 *
 * The summary's days end at the time the service computed it, which can be minutes or, after failed
 * refreshes, days before the browser's now. Shifting by the whole days in between keeps an outage on
 * the day it happened; getBarEnd() moves the ticks by the same days.
 *
 * @param days      Minutes per day from the service, oldest first, last entry ending at anchorIso.
 * @param anchorIso When the service computed the days; without it they are taken to end now.
 * @param index     Tick index, 0 for the oldest of 30 days and 29 for the last day.
 * @param now       The browser's current time in milliseconds.
 * @return Minutes of downtime, or 0 when the summary does not cover that day.
 */
export const getDowntimeMinutesForTick = ( days: unknown, anchorIso: unknown, index: number, now: number ): number => {
	if ( ! Array.isArray( days ) ) {
		return 0;
	}
	const position = days.length - 30 + index + getDaysBehind( anchorIso, now );
	return Number( days[ position ]) || 0;
};
