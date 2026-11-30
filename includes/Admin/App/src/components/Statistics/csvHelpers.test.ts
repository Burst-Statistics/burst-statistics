import { test } from 'node:test';
import assert from 'node:assert/strict';
import { mkConfig } from 'export-to-csv';
import { filterAndGenerateCsv } from './csvHelpers';

/**
 * Generate the CSV for one row with one `value` column and return its data line.
 *
 * @param value Cell value.
 * @return The CSV line below the header.
 */
const csvCell = ( value: unknown ): string =>
	String( filterAndGenerateCsv([ { value } ], mkConfig({ useKeysAsHeaders: true }) ) ).split( '\n' )[1].trim();

test( 'cells that start a spreadsheet formula get an apostrophe prefix', () => {
	for ( const value of [ '=HYPERLINK(http://evil.example,x)', '+1+1', '-2+3|cmd\'/Ccalc\'!A0', '@SUM(1+1)', '\tx', '\rx' ]) {
		assert.equal( csvCell( value ), `"'${ value }"` );
	}
});

test( 'plain text, numbers and empty values are left alone', () => {
	assert.equal( csvCell( 'utm_source=google' ), '"utm_source=google"' );
	assert.equal( csvCell( '/pricing/' ), '"/pricing/"' );
	assert.equal( csvCell( '-5' ), '"-5"' );
	assert.equal( csvCell( -5 ), '-5' );
	assert.equal( csvCell( 12.5 ), '12.5' );
	assert.equal( csvCell( null ), '""' );
});

test( 'nested cells are neutralized too', () => {
	const csv = String( filterAndGenerateCsv(
		[ { meta: { referrer: '@SUM(1+1)' } } ],
		mkConfig({ useKeysAsHeaders: true })
	) );
	assert.ok( csv.includes( '"\'@SUM(1+1)"' ), csv );
});
