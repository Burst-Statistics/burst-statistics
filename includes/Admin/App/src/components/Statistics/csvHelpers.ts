import { generateCsv, type CsvOutput, type mkConfig } from 'export-to-csv';

/**
 * Characters that make a spreadsheet read a cell as a formula. Table values
 * such as parameters, referrers and page URLs come from the public tracking
 * endpoint, so a visitor could otherwise plant a formula in the export.
 */
const CSV_FORMULA_TRIGGERS = [ '=', '+', '-', '@', '\t', '\r' ];

/**
 * Prefix a string cell with an apostrophe when a spreadsheet would run it as a formula.
 * Numbers and numeric strings stay as they are: a negative number is no formula.
 *
 * @param value Cell value.
 * @return The value, prefixed with an apostrophe when it starts with a formula trigger.
 */
const neutralizeCsvCell = <T>( value: T ): T | string => {
	if ( 'string' !== typeof value || '' === value.trim() || ! Number.isNaN( Number( value ) ) ) {
		return value;
	}

	return CSV_FORMULA_TRIGGERS.includes( value[0]) ? `'${ value }` : value;
};

// fallow-ignore-next-line complexity
const flattenObject = ( obj: any, parentKey = '', result: Record<string, any> = {}) => { // eslint-disable-line @typescript-eslint/no-explicit-any
	for ( const key in obj ) {
		const value = obj[key];
		const newKey = parentKey ? `${ parentKey }__${ key }` : key;

		if ( null === value ) {
			result[newKey] = '';
		} else if ( 'object' === typeof value && ! Array.isArray( value ) ) {
			flattenObject( value, newKey, result );
		} else {
			result[newKey] = neutralizeCsvCell( value );
		}
	}

	return result;
};

export const filterAndGenerateCsv = ( data: any[], csvConfig: ReturnType<typeof mkConfig> ): CsvOutput => { // eslint-disable-line @typescript-eslint/no-explicit-any
	const flattenedData = data.map( ( item ) => flattenObject( item ) );
	return generateCsv( csvConfig )( flattenedData );
};
