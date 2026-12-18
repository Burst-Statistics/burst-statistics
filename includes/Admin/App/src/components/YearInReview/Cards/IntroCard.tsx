import { __, sprintf } from '@wordpress/i18n';
import CardLayout from './CardLayout';
import Eyebrow from '../Visuals/Eyebrow';
import Headline from '../Visuals/Headline';
import Line from '../Visuals/Line';
import type { YirStory } from '../types';

/**
 * The opening card: the year and the site.
 */
const IntroCard = ({ story }: { story: YirStory }) => (
	<CardLayout
		centered
		copy={
			<>
				<Eyebrow step={0} text={__( 'Burst Statistics presents', 'burst-statistics' )} />
				<Headline
					as="h1"
					size="md"
					step={1}

					// translators: %d is the year, e.g. 2026.
					lines={[ sprintf( __( 'Your %d,', 'burst-statistics' ), story.year ), __( 'counted.', 'burst-statistics' ) ]}
				/>
				<Line step={3}>{story.site}</Line>
				<Line step={4} note>{__( 'Press → or click to begin.', 'burst-statistics' )}</Line>
			</>
		}
	/>
);

export default IntroCard;
