import { __ } from '@wordpress/i18n';
import CardLayout from './CardLayout';
import Eyebrow from '../Visuals/Eyebrow';
import BigNumber from '../Visuals/BigNumber';
import Line from '../Visuals/Line';
import Rise from '../Visuals/Rise';
import Sparkline from '../Visuals/Sparkline';
import StatPairs from '../Visuals/StatPairs';
import { crowdLine, formatDecimal, formatInt } from '../yirFormat';
import type { YirStory } from '../types';

/**
 * Visitors in the year, with the daily line and visits and pageviews.
 */
const VisitorsCard = ({ story }: { story: YirStory }) => {
	const traffic = story.sections.traffic;
	if ( ! traffic ) {
		return null;
	}
	return (
		<CardLayout
			copy={
				<>
					<Eyebrow step={0} text={__( 'This year you welcomed', 'burst-statistics' )} />
					<BigNumber step={1} value={formatInt( traffic.visitors )} unit={__( 'visitors', 'burst-statistics' )} />
					<Line step={3}>{crowdLine( traffic.visitors )}</Line>
				</>
			}
			visual={
				<>
					<Rise step={4}>
						<Sparkline step={4} values={traffic.daily} firstDay={traffic.first_day} />
					</Rise>
					<StatPairs
						step={5}
						pairs={[
							{ value: formatInt( traffic.sessions ), label: __( 'visits', 'burst-statistics' ) },
							{ value: formatInt( traffic.pageviews ), label: __( 'pages viewed', 'burst-statistics' ) },
							{ value: formatDecimal( traffic.pageviews / Math.max( 1, traffic.sessions ) ), label: __( 'pages per visit', 'burst-statistics' ) }
						]}
					/>
				</>
			}
		/>
	);
};

export default VisitorsCard;
