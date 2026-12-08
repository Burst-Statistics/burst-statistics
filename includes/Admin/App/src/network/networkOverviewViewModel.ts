import { __, sprintf, _n } from '@wordpress/i18n';
import { direction } from './spark';
import { fullNumber } from './format';
import type { Summary } from './api';
import type { Layout } from './useLayout';

export const SITES_PER_PAGE = 25;

/**
 * Explain the filter that produced an empty result without mixing in request errors.
 *
 * @param search The search term used by the completed query.
 * @param view The selected filter tab.
 * @return The localized empty-list heading and explanation.
 */
export const getEmptySiteListCopy = ( search: string, view: string ) => {
	if ( '' !== search ) {
		return {
			title: sprintf( /* translators: %s: the search term. */ __( 'No sites match “%s”', 'burst-statistics' ), search ),
			description: __( 'Search looks at site names and domains.', 'burst-statistics' )
		};
	}
	if ( 'attention' === view ) {
		return { title: __( 'Nothing needs attention', 'burst-statistics' ), description: __( 'Every site tracks, responds and runs cron as expected.', 'burst-statistics' ) };
	}
	return { title: __( 'No sites in this view', 'burst-statistics' ), description: __( 'Try another filter.', 'burst-statistics' ) };
};

/**
 * Match the table's headers and rows to the available layout.
 *
 * @param layout Available width category.
 * @param columns Optional columns enabled by the viewer.
 * @return Shared table geometry and layout flags.
 */
export const getSiteListLayout = ( layout: Layout, columns: Record<string, boolean> ) => {
	const isDesktop = 'desktop' === layout;
	const isPhone = 'phone' === layout;
	const sparkWidth = isDesktop ? 104 : 84;

	const gridCols = ( isDesktop ? [
		'minmax(220px,1.25fr)',
		'minmax(300px,1.6fr)',
		'104px',
		`${sparkWidth + 8}px`,
		columns.pageviews ? '96px' : '',
		columns.sessions ? '96px' : '',
		'32px'
	] : [
		'minmax(150px,1fr)',
		'minmax(170px,1.2fr)',
		'84px',
		`${sparkWidth + 4}px`,
		'32px'
	]).filter( Boolean ).join( ' ' );

	return { isDesktop, isPhone, sparkWidth, gridCols };
};

/**
 * Describe the traffic comparison without mixing it with health status.
 *
 * @param change Visitor change ratio, or no comparison yet.
 * @return The localized traffic sentence.
 */
const getTrafficSentence = ( change: number | null ): string => {
	const dir = direction( change );
	const percent = null === change ? 0 : Math.abs( Math.round( change * 100 ) );
	if ( 'up' === dir ) {
		return sprintf( /* translators: %d: percent. */ __( 'Traffic is up %d%% across your network.', 'burst-statistics' ), percent );
	}
	if ( 'down' === dir ) {
		return sprintf( /* translators: %d: percent. */ __( 'Traffic is down %d%% across your network.', 'burst-statistics' ), percent );
	}
	return __( 'Traffic is steady across your network.', 'burst-statistics' );
};

/**
 * Choose the heading for unavailable data, first run, attention or ordinary traffic.
 *
 * @param summary Current network summary, when loaded.
 * @return Heading copy and the first-run state.
 */
export const getNetworkHeading = ( summary: Summary | undefined ) => {
	if ( ! summary ) {
		return { title: getTrafficSentence( null ), subtitle: __( 'All sites are healthy.', 'burst-statistics' ), isFirstRun: false, attention: 0 };
	}
	const attention = summary.counts.attention;
	const isFirstRun = 0 === summary.totals.visitors && null === summary.totals.change.visitors;
	if ( isFirstRun ) {
		return { title: __( 'Your first numbers arrive tomorrow', 'burst-statistics' ), subtitle: __( 'Burst is collecting data. Health checks already run.', 'burst-statistics' ), isFirstRun, attention };
	}
	const traffic = getTrafficSentence( summary.totals.change.visitors );
	if ( 0 < attention ) {
		return {
			title: sprintf(

				/* translators: %d: number of sites that need attention. */
				_n( '%d site needs attention', '%d sites need attention', attention, 'burst-statistics' ),
				attention
			),
			subtitle: traffic, isFirstRun, attention
		};
	}
	return { title: traffic, subtitle: __( 'All sites are healthy.', 'burst-statistics' ), isFirstRun, attention };
};

/**
 * Describe only the page currently requested by the viewer.
 *
 * @param total Matching site count.
 * @param page Current zero-based page.
 * @param pageCount Number of pages.
 * @return Localized pager summary.
 */
export const getSiteListFooter = ( total: number, page: number, pageCount: number ): string => {
	const first = page * SITES_PER_PAGE + 1;
	const footText = 1 < pageCount ?
		sprintf(

			/* translators: %1$d: first site shown. %2$d: last site shown. %3$s: number of sites. */
			__( 'Showing %1$d to %2$d of %3$s sites', 'burst-statistics' ),
			first,
			Math.min( total, ( page + 1 ) * SITES_PER_PAGE ),
			fullNumber( total )
		) :
		sprintf( /* translators: %d: number of sites. */ _n( '%d site', '%d sites', total, 'burst-statistics' ), total );

	return footText;
};
