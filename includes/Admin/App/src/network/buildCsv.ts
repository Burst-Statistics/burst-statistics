import { __ } from '@wordpress/i18n';

import type { SiteRow } from './api';
import { statusOf } from './status';
import { neutralizeCsvCell } from '@/utils/neutralizeCsvCell';

/**
 * One CSV field, quoted when it has to be, and defused when it could be read
 * as a spreadsheet formula. A site name is typed by whoever runs that site, so
 * "=HYPERLINK(...)" must reach the file as text, not as a formula.
 *
 * @param value The field.
 */
const field = ( value: string | number | null ): string => {
	const text = null === value ? '' : String( neutralizeCsvCell( value ) );

	return /[",\n\r]/.test( text ) ? `"${text.replace( /"/g, '""' )}"` : text;
};

/**
 * The CSV text for a list of sites.
 *
 * The change is a plain number of percent, so a spreadsheet can sort and sum
 * it; "-12%" would be text, and would need the formula guard on every drop.
 *
 * @param rows The sites to export.
 * @return The file contents, header first.
 */
export const buildCsv = ( rows: SiteRow[]): string => {
	const header = [
		__( 'Site', 'burst-statistics' ),
		__( 'Domain', 'burst-statistics' ),
		__( 'Status', 'burst-statistics' ),
		__( 'Visitors', 'burst-statistics' ),
		__( 'Change (%)', 'burst-statistics' ),
		__( 'Pageviews', 'burst-statistics' ),
		__( 'Sessions', 'burst-statistics' )
	];

	const lines = rows.map( ( site ) => [
		site.name,
		site.domain,
		statusOf( site ).label,
		site.visitors,
		null === site.change ? null : Math.round( site.change * 100 ),
		site.pageviews,
		site.sessions
	].map( field ).join( ',' ) );

	return [ header.map( field ).join( ',' ), ...lines ].join( '\n' );
};
