import { __, sprintf } from '@wordpress/i18n';
import CardLayout from './CardLayout';
import Eyebrow from '../Visuals/Eyebrow';
import Headline from '../Visuals/Headline';
import Line from '../Visuals/Line';
import { formatMultiple, formatShare } from '../yirFormat';
import { fill, sourceLabel } from '../yirText';
import type { YirStory } from '../types';

/**
 * The source whose visitors bought most often.
 */
const ConvertsCard = ({ story }: { story: YirStory }) => {
	const best = story.sections.sales?.best_source;
	if ( ! best ) {
		return null;
	}
	return (
		<CardLayout
			centered
			copy={
				<>
					<Eyebrow step={0} text={__( 'Your best customers came from', 'burst-statistics' )} />
					<Headline size="md" step={1} lines={[ sourceLabel( best ) ]} />
					<Line step={2}>
						{fill(

							// translators: %s is a share, e.g. 3.2%. Keep <multiple/> as it is.
							sprintf( __( 'They bought <multiple/> as often as your average visitor. %s of those visits ended in an order.', 'burst-statistics' ), formatShare( best.rate ) ),
							{ multiple: formatMultiple( best.multiple ) }
						)}
					</Line>
				</>
			}
		/>
	);
};

export default ConvertsCard;
