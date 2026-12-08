import { formatNumber, formatDateShort } from '../utils/formatting';

/**
 * A count as the overview shows it: the full figure, grouped.
 *
 * formatNumber() is compact by default (21,480 becomes 21.5K), and the
 * overview compares sites against each other, where the exact figure matters.
 *
 * @param value The number.
 */
export const fullNumber = ( value: number ): string => formatNumber( value, 0, false );

/**
 * A date from a unix timestamp, in the site's short format.
 *
 * @param timestamp Seconds since the epoch.
 */
export const shortDate = ( timestamp: number ): string => formatDateShort( new Date( timestamp * 1000 ) );

/**
 * The calendar day a series point stands for.
 *
 * @param start The first day of the window, as a timestamp.
 * @param index Which day of the window.
 */
export const dayOf = ( start: number, index: number ): string =>
	shortDate( start + index * 86400 );
