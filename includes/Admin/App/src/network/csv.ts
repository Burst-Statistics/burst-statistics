import { getSites, type SiteListQuery, type SiteRow } from './api';
import { buildCsv } from './buildCsv';

/** The most rows the list endpoint returns per request. */
const PAGE_SIZE = 100;

/**
 * Every site the current view holds, not only the page on screen.
 *
 * The list endpoint pages, so this asks for pages of the largest size it
 * allows until it has them all — a few requests for a 250-site network, and no
 * new endpoint.
 *
 * @param query What the list is showing.
 */
const fetchAll = async( query: SiteListQuery ): Promise<SiteRow[]> => {
	const rows: SiteRow[] = [];
	let page = 0;
	let total = Infinity;

	while ( rows.length < total ) {
		const result = await getSites({ ...query, page, per_page: PAGE_SIZE });
		total = result.summary.total;
		rows.push( ...result.data );

		if ( 0 === result.data.length ) {
			break;
		}
		page++;
	}

	return rows;
};

/**
 * Download the current view as a CSV file.
 *
 * Built in the browser from the same data the list shows, so the file always
 * matches what the user filtered and searched for.
 *
 * @param query What the list is showing.
 */
export const downloadCsv = async( query: SiteListQuery ): Promise<void> => {
	const rows = await fetchAll( query );
	const blob = new Blob([ buildCsv( rows ) ], { type: 'text/csv;charset=utf-8' });
	const link = document.createElement( 'a' );
	link.href = URL.createObjectURL( blob );
	link.download = `network-sites-${query.range_key}.csv`;
	link.click();
	URL.revokeObjectURL( link.href );
};
