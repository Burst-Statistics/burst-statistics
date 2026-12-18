import { __, sprintf } from '@wordpress/i18n';
import CardLayout from './CardLayout';
import Callout from '../Visuals/Callout';
import Eyebrow from '../Visuals/Eyebrow';
import Headline from '../Visuals/Headline';
import Line from '../Visuals/Line';
import Rise from '../Visuals/Rise';
import Sparkline from '../Visuals/Sparkline';
import { formatDayMonth, formatInt, formatMultiple, formatShare, formatWeekdayOf } from '../yirFormat';
import { fill, sourceLabel } from '../yirText';
import type { YirStory } from '../types';

/**
 * Least share of a day's visits a source or page needs to be named as its cause.
 */
const MIN_SOURCE_SHARE = 0.25;
const MIN_PAGE_SHARE = 0.15;

/**
 * The busiest day of the year, and what drove it when one source or page stood out.
 */
// fallow-ignore-next-line complexity
const PeakCard = ({ story }: { story: YirStory }) => {
	const peak = story.sections.peak_day;
	const traffic = story.sections.traffic;
	if ( ! peak || ! traffic ) {
		return null;
	}
	const showSource = null !== peak.source && MIN_SOURCE_SHARE <= peak.source_share;
	const showPage = null !== peak.page && MIN_PAGE_SHARE <= peak.page_share;
	return (
		<CardLayout
			copy={
				<>
					<Eyebrow step={0} text={__( 'Your busiest day', 'burst-statistics' )} />
					<Headline size="md" step={1} lines={[ formatDayMonth( peak.date ) ]} />
					<Line step={2}>
						{fill(

							// translators: 1: a weekday, e.g. Tuesday, 2: a multiple, e.g. 3.4×. Keep <visitors/> as it is.
							sprintf( __( '<visitors/> visitors on a %1$s. %2$s a normal day.', 'burst-statistics' ), formatWeekdayOf( peak.date ), formatMultiple( peak.multiple ) ),
							{ visitors: formatInt( peak.visitors ) }
						)}
					</Line>
					{( showSource || showPage ) && (
						<Callout step={3} label={__( 'What happened', 'burst-statistics' )}>
							{showSource && peak.source && fill(

								// translators: %s is a share, e.g. 40%. Keep <source/> as it is.
								sprintf( __( '<source/> sent %s of that day’s visits.', 'burst-statistics' ), formatShare( peak.source_share ) ),
								{ source: sourceLabel( peak.source ) }
							)}
							{showSource && showPage && ' '}
							{showPage && peak.page && fill( __( 'The page they wanted: <page/>.', 'burst-statistics' ), { page: peak.page.title })}
						</Callout>
					)}
				</>
			}
			visual={
				<Rise step={4}>
					<Sparkline step={4} values={traffic.daily} firstDay={traffic.first_day} mark={{ index: peak.index, label: formatDayMonth( peak.date, 'short' ) }} />
				</Rise>
			}
		/>
	);
};

export default PeakCard;
