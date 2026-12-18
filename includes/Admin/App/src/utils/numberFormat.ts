/**
 * Resolve maximum fraction digits matching compact and integer rules.
 *
 * @param {number}  numeric  - Numeric value.
 * @param {number}  decimals - Requested decimal places.
 * @param {boolean} compact  - Compact notation flag.
 * @return {number} Fraction digit cap.
 */
function resolveFractionDigits( numeric: number, decimals: number, compact: boolean ): number {
	if ( compact && 1000 > numeric ) {
		return 0;
	}
	if ( ! compact && Number.isInteger( numeric ) ) {
		return 0;
	}
	return decimals;
}

/**
 * Resolve a BCP-47 locale tag from window.burst_settings?.locale safely.
 */
export function resolveIntlLocale(): string | undefined {
	const settings = ( globalThis as { burst_settings?: { locale?: string } }).burst_settings;
	if ( ! settings?.locale ) {
		return undefined;
	}
	return String( settings.locale ).replace( /_/g, '-' );
}

/**
 * Lightweight locale-aware number formatter separated from formatting.ts so
 * lightweight entrypoints (Posts list, Block Editor) do not pull in date-fns or @wordpress/date.
 *
 * @param {number|string} value    - The number to format.
 * @param {number}        decimals - Maximum fractional digits.
 * @param {boolean}       compact  - When true, formats large numbers in compact notation.
 * @return {string} Formatted numeric string.
 */
export function formatNumber( value: number | string, decimals: number = 1, compact: boolean = true ): string {
	const parsed = Number( value );
	const numeric = isNaN( parsed ) ? 0 : parsed;
	const options: Intl.NumberFormatOptions = {
		style: 'decimal',
		maximumFractionDigits: resolveFractionDigits( numeric, decimals, compact )
	};

	if ( compact ) {
		options.notation = 'compact';
		options.compactDisplay = 'short';
	}

	const locale = resolveIntlLocale();
	try {
		return new Intl.NumberFormat( locale, options ).format( numeric );
	} catch {
		return new Intl.NumberFormat( undefined, options ).format( numeric );
	}
}

/**
 * Format a Unix timestamp in seconds as a concise localized day/month label.
 * Lives alongside formatNumber() so lightweight bundles avoid loading date-fns.
 *
 * @param {number} timestamp - Unix timestamp in seconds.
 * @return {string} Formatted short date or empty string when missing.
 */
export function formatShortDate( timestamp: number ): string {
	if ( 0 >= timestamp ) {
		return '';
	}
	const date = new Date( timestamp * 1000 );
	const options: Intl.DateTimeFormatOptions = {
		day: 'numeric',
		month: 'short'
	};
	const locale = resolveIntlLocale();
	try {
		return new Intl.DateTimeFormat( locale, options ).format( date );
	} catch {
		try {
			return new Intl.DateTimeFormat( undefined, options ).format( date );
		} catch {
			return '';
		}
	}
}
