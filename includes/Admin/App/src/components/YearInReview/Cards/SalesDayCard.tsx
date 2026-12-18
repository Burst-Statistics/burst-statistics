import { __, sprintf } from '@wordpress/i18n';
import CardLayout from './CardLayout';
import Eyebrow from '../Visuals/Eyebrow';
import Headline from '../Visuals/Headline';
import Line from '../Visuals/Line';
import { formatDayMonth, formatStoryDuration, formatInt, formatMoney, formatMultiple, formatWeekdayOf } from '../yirFormat';
import { fill } from '../yirText';
import type { YirStory } from '../types';

/**
 * The day with the most sales.
 */
const SalesDayCard = ({ story }: { story: YirStory }) => {
	const sales = story.sections.sales;
	const day = sales?.best_day;
	if ( ! sales || ! day ) {
		return null;
	}
	return (
		<CardLayout
			centered
			copy={
				<>
					<Eyebrow step={0} text={__( 'Your best day of sales', 'burst-statistics' )} />
					<Headline size="md" step={1} lines={[ formatDayMonth( day.date ) ]} />
					<Line step={2}>
						{fill(

							// translators: 1: a weekday, e.g. Tuesday, 2: a multiple, e.g. 3.4×. Keep <revenue/> as it is.
							sprintf( __( '<revenue/> on a single %1$s. %2$s a normal day.', 'burst-statistics' ), formatWeekdayOf( day.date ), formatMultiple( day.multiple ) ),
							{ revenue: formatMoney( day.revenue, sales.currency ) }
						)}
					</Line>
					<Line step={3} note>
						{sprintf(

							// translators: 1: number of orders, 2: a duration, e.g. "2h 15m".
							__( '%1$s orders. One every %2$s, around the clock.', 'burst-statistics' ),
							formatInt( day.orders ),
							formatStoryDuration( 86400000 / Math.max( 1, day.orders ) )
						)}
					</Line>
				</>
			}
		/>
	);
};

export default SalesDayCard;
