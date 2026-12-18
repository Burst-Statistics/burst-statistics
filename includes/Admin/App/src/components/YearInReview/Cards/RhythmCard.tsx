import { __ } from '@wordpress/i18n';
import CardLayout from './CardLayout';
import Eyebrow from '../Visuals/Eyebrow';
import Headline from '../Visuals/Headline';
import Heatmap from '../Visuals/Heatmap';
import Line from '../Visuals/Line';
import { formatHour, formatShare, formatWeekday } from '../yirFormat';
import { fill } from '../yirText';
import type { YirStory } from '../types';

/**
 * The busiest hour of the week, and the share of visits from phones.
 */
const RhythmCard = ({ story }: { story: YirStory }) => {
	const rhythm = story.sections.rhythm;
	if ( ! rhythm ) {
		return null;
	}
	const phone = rhythm.devices.find( ( device ) => 'mobile' === device.name );
	return (
		<CardLayout
			copy={
				<>
					<Eyebrow step={0} text={__( 'Rush hour', 'burst-statistics' )} />
					<Headline
						size="md"
						step={1}
						lines={[ formatWeekday( rhythm.peak.weekday ), formatHour( rhythm.peak.hour ) ]}
					/>
					<Line step={3}>{__( 'No other hour of the week was busier.', 'burst-statistics' )}</Line>
					{phone && (
						<Line step={4} note>{fill( __( '<share/> of visits came from a phone.', 'burst-statistics' ), { share: formatShare( phone.share ) })}</Line>
					)}
				</>
			}
			visual={<Heatmap step={5} grid={rhythm.grid} peak={rhythm.peak} />}
		/>
	);
};

export default RhythmCard;
