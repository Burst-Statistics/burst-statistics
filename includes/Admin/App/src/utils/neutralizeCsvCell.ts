/**
 * Characters that make a spreadsheet read a cell as a formula. Exported values
 * such as parameters, referrers, page URLs and site names come from people
 * other than the one opening the file, so a formula planted in one must reach
 * the file as text.
 */
const CSV_FORMULA_TRIGGERS = [ '=', '+', '-', '@', '\t', '\r' ];

/**
 * Prefix a string cell with an apostrophe when a spreadsheet would run it as a formula.
 * Numbers and numeric strings stay as they are: a negative number is no formula.
 *
 * @param value Cell value.
 * @return The value, prefixed with an apostrophe when it starts with a formula trigger.
 */
export const neutralizeCsvCell = <T>( value: T ): T | string => {
	if ( 'string' !== typeof value || '' === value.trim() || ! Number.isNaN( Number( value ) ) ) {
		return value;
	}

	return CSV_FORMULA_TRIGGERS.includes( value[0]) ? `'${ value }` : value;
};
