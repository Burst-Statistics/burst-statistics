import { __, _n, sprintf } from '@wordpress/i18n';
import { formatNumber, formatPercentage, formatTimes } from '@/utils/formatting';
import { resolveIntlLocale } from '@/utils/numberFormat';

/**
 * Formatting the story needs on top of `utils/formatting`: money without
 * cents, durations in words, and names of days, months and hours. Numbers use
 * the shared formatters, so the story and the dashboard share one locale.
 */

const locale = resolveIntlLocale;

/** A whole number with grouping, such as 12,400. */
export const formatInt = ( value: number ): string => formatNumber( Math.round( value ), 0, false );

/** A number with at most one decimal. */
export const formatDecimal = ( value: number ): string => formatNumber( value, 1, false );

/** A share, 0.25 as 25%. Shares under 10% keep one decimal. */
export const formatShare = ( share: number ): string => formatPercentage( share * 100, 0.1 > share ? 1 : 0 );

/** A multiple, such as 3.4× or 12×. */
export const formatMultiple = ( multiple: number ): string =>
	10 <= multiple ? formatTimes( Math.round( multiple ) ) : sprintf(

		// translators: %s is a number, e.g. 3.4. The result reads "3.4×".
		__( '%s×', 'burst-statistics' ),
		formatDecimal( multiple )
	);

/**
 * An amount of money without cents, or a plain number when the currency is
 * unknown.
 *
 * @param value    The amount.
 * @param currency ISO currency code.
 */
export const formatMoney = ( value: number, currency: string ): string => {
	if ( ! /^[A-Z]{3}$/.test( currency ) ) {
		return formatInt( value );
	}
	return new Intl.NumberFormat( locale(), { style: 'currency', currency, maximumFractionDigits: 0 }).format( Math.round( value ) );
};

/**
 * A duration in words, at the coarsest unit that still says something.
 *
 * @param ms Milliseconds.
 */
export const formatStoryDuration = ( ms: number ): string => {
	const seconds = Math.round( ms / 1000 );
	if ( 172800 <= seconds ) {

		// translators: %s is a number of days, e.g. 3.5.
		return sprintf( __( '%s days', 'burst-statistics' ), formatDecimal( seconds / 86400 ) );
	}
	if ( 3600 <= seconds ) {

		// translators: 1: hours, 2: minutes. Reads "2h 05m".
		return sprintf( __( '%1$dh %2$sm', 'burst-statistics' ), Math.floor( seconds / 3600 ), String( Math.floor( ( seconds % 3600 ) / 60 ) ).padStart( 2, '0' ) );
	}
	if ( 60 <= seconds ) {

		// translators: 1: minutes, 2: seconds. Reads "3m 07s".
		return sprintf( __( '%1$dm %2$ss', 'burst-statistics' ), Math.floor( seconds / 60 ), String( seconds % 60 ).padStart( 2, '0' ) );
	}

	// translators: %d is a number of seconds.
	return sprintf( __( '%ds', 'burst-statistics' ), seconds );
};

/**
 * Total reading time as a headline number and its unit.
 *
 * @param ms Milliseconds of time on page in the year.
 */
export const formatAttention = ( ms: number ): { value: string; unit: string; hours: number } => {
	const hours = ms / 3600000;
	if ( 8766 * 1.5 <= hours ) {
		const years = hours / 8766;
		return { value: formatDecimal( years ), unit: _n( 'year of attention', 'years of attention', Math.round( years ), 'burst-statistics' ), hours };
	}
	if ( 72 <= hours ) {
		const days = Math.round( hours / 24 );
		return { value: formatInt( days ), unit: _n( 'day of attention', 'days of attention', days, 'burst-statistics' ), hours };
	}
	const whole = Math.round( hours );
	return { value: formatInt( whole ), unit: _n( 'hour of attention', 'hours of attention', whole, 'burst-statistics' ), hours };
};

/** A Y-m-d day as a local date, without a timezone shift. */
export const parseDay = ( ymd: string ): Date => {
	const [ year, month, day ] = ymd.split( '-' ).map( Number );
	return new Date( year, month - 1, day );
};

/** "4 March". */
export const formatDayMonth = ( ymd: string, month: 'long' | 'short' = 'long' ): string =>
	parseDay( ymd ).toLocaleDateString( locale(), { day: 'numeric', month });

/** "Tuesday", from a Y-m-d day. */
export const formatWeekdayOf = ( ymd: string ): string =>
	parseDay( ymd ).toLocaleDateString( locale(), { weekday: 'long' });

/**
 * A weekday by index, 0 is Sunday. 1 January 2023 was a Sunday.
 *
 * @param index 0 to 6.
 * @param style Long or short name.
 */
export const formatWeekday = ( index: number, style: 'long' | 'short' = 'long' ): string =>
	new Date( 2023, 0, 1 + index ).toLocaleDateString( locale(), { weekday: style });

/** A month by index, 0 is January. */
export const formatMonth = ( index: number, style: 'long' | 'short' | 'narrow' = 'long' ): string =>
	new Date( 2023, index, 1 ).toLocaleDateString( locale(), { month: style });

/**
 * An hour of the day. 24-hour locales return a bare number, which does not
 * read as a time, so those get ":00".
 *
 * @param hour 0 to 23.
 */
export const formatHour = ( hour: number ): string => {
	const label = new Date( 2023, 0, 1, hour ).toLocaleTimeString( locale(), { hour: 'numeric' });
	return /^\d+$/.test( label ) ? `${label.padStart( 2, '0' )}:00` : label;
};

/**
 * A comparison that makes a visitor count feel real. Wembley holds 90,000,
 * the O2 arena 20,000, a double-decker bus about 80.
 *
 * @param visitors Visitors in the year.
 */
export const crowdLine = ( visitors: number ): string => {
	if ( 135000 <= visitors ) {

		// translators: %s is a number, e.g. 4.2.
		return sprintf( __( 'That is Wembley Stadium, full, %s times over.', 'burst-statistics' ), formatDecimal( visitors / 90000 ) );
	}
	if ( 30000 <= visitors ) {

		// translators: %s is a number, e.g. 2.5.
		return sprintf( __( 'That is a sold-out O2 arena, %s times over.', 'burst-statistics' ), formatDecimal( visitors / 20000 ) );
	}
	if ( 400 <= visitors ) {
		const buses = Math.round( visitors / 80 );

		// translators: %s is a number of buses.
		return sprintf( _n( 'That is %s double-decker bus, every seat taken.', 'That is %s double-decker buses, every seat taken.', buses, 'burst-statistics' ), formatInt( buses ) );
	}
	return __( 'Every one of them chose to spend time with you.', 'burst-statistics' );
};
