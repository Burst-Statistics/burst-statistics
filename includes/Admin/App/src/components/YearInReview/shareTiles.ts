import { __ } from '@wordpress/i18n';
import { formatNumber } from '@/utils/formatting';
import { formatDayMonth, formatHour, formatInt, formatWeekday } from './yirFormat';
import { personaText } from './personaText';
import type { YirSections } from './types';

export interface ShareTile {
	label: string;
	value: string;

	/** Text that wraps over lines instead of a big figure. */
	isText: boolean;
}

/**
 * Compact numbers for the share image, such as 12K.
 *
 * @param value The number.
 */
const compact = ( value: number ): string => formatNumber( value, 1, true );

/**
 * The six tiles of the share image. Sales never go on it: the image is made
 * to be posted, and revenue is not for everyone who sees it.
 *
 * @param sections The counted sections.
 * @return At most six tiles, figures first.
 */
// fallow-ignore-next-line complexity
export function shareTiles( sections: YirSections ): ShareTile[] {
	const figures: ShareTile[] = [];
	const texts: ShareTile[] = [];
	const traffic = sections.traffic;
	if ( traffic ) {
		figures.push({ label: __( 'Visitors', 'burst-statistics' ), value: compact( traffic.visitors ), isText: false });
		figures.push({ label: __( 'Pages viewed', 'burst-statistics' ), value: compact( traffic.pageviews ), isText: false });
	}
	if ( sections.world && 1 < sections.world.countries ) {
		figures.push({ label: __( 'Countries', 'burst-statistics' ), value: formatInt( sections.world.countries ), isText: false });
	}
	if ( sections.rhythm && 0 < sections.rhythm.peak.sessions ) {
		figures.push({
			label: __( 'Rush hour', 'burst-statistics' ),
			value: `${formatWeekday( sections.rhythm.peak.weekday, 'short' )} ${formatHour( sections.rhythm.peak.hour )}`,
			isText: false
		});
	}
	if ( sections.peak_day ) {
		figures.push({ label: __( 'Busiest day', 'burst-statistics' ), value: formatDayMonth( sections.peak_day.date, 'short' ), isText: false });
	}
	const pages = sections.pages?.top ?? [];
	const star = pages.find( ( page ) => '/' !== page.url ) ?? pages[0];
	if ( star ) {
		texts.push({ label: __( 'Most wanted page', 'burst-statistics' ), value: star.title, isText: true });
	}
	if ( sections.persona ) {
		texts.push({ label: __( 'Site personality', 'burst-statistics' ), value: personaText( sections.persona.type ).title, isText: true });
	}

	// Two text tiles at most, and an even number of tiles so the grid has no hole.
	const tiles = [ ...figures.slice( 0, 6 - Math.min( 2, texts.length ) ), ...texts.slice( 0, 2 ) ];
	return tiles.slice( 0, 0 === tiles.length % 2 ? tiles.length : tiles.length - 1 );
}
