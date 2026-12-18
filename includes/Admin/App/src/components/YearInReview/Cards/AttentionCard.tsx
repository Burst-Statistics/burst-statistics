import { __, _n, sprintf } from '@wordpress/i18n';
import CardLayout from './CardLayout';
import Eyebrow from '../Visuals/Eyebrow';
import BigNumber from '../Visuals/BigNumber';
import Line from '../Visuals/Line';
import { formatAttention, formatStoryDuration, formatInt } from '../yirFormat';
import { fill } from '../yirText';
import type { YirStory } from '../types';

/**
 * The total time visitors spent on the site.
 */
const AttentionCard = ({ story }: { story: YirStory }) => {
	const traffic = story.sections.traffic;
	if ( ! traffic ) {
		return null;
	}
	const attention = formatAttention( traffic.time_ms );
	const hours = Math.round( attention.hours );
	return (
		<CardLayout
			centered
			copy={
				<>
					<Eyebrow step={0} text={__( 'They gave you', 'burst-statistics' )} />
					<BigNumber step={1} value={attention.value} unit={attention.unit} />
					<Line step={3}>
						{fill(
							sprintf(

								// translators: %s is the average time of a visit, e.g. "2m 10s". Keep <hours/> as it is.
								_n( '<hours/> hour of reading, browsing and deciding. The average visit lasted %s.', '<hours/> hours of reading, browsing and deciding. The average visit lasted %s.', hours, 'burst-statistics' ),
								formatStoryDuration( traffic.time_ms / Math.max( 1, traffic.sessions ) )
							),
							{ hours: formatInt( hours ) }
						)}
					</Line>
				</>
			}
		/>
	);
};

export default AttentionCard;
