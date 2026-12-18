import { __, sprintf } from '@wordpress/i18n';
import CardLayout from './CardLayout';
import Callout from '../Visuals/Callout';
import Eyebrow from '../Visuals/Eyebrow';
import BigNumber from '../Visuals/BigNumber';
import { formatInt, formatShare } from '../yirFormat';
import { fill } from '../yirText';
import type { YirStory } from '../types';

/**
 * How many visitors came back, and how often the most loyal one did. The
 * story only holds that visitor's counts.
 */
const LoyaltyCard = ({ story }: { story: YirStory }) => {
	const loyalty = story.sections.loyalty;
	if ( ! loyalty ) {
		return null;
	}
	const fan = loyalty.top_visitor;
	return (
		<CardLayout
			centered
			copy={
				<>
					<Eyebrow step={0} text={__( 'They kept coming back', 'burst-statistics' )} />
					<BigNumber step={1} value={formatShare( loyalty.returning_share )} unit={__( 'of visitors returned', 'burst-statistics' )} />
					{fan && (
						<Callout step={3} label={__( 'Your biggest fan', 'burst-statistics' )}>
							{fill(

								// translators: %s is a number of days. Keep <visits/> as it is.
								sprintf( __( 'One visitor came back <visits/> times, on %s different days.', 'burst-statistics' ), formatInt( fan.days ) ),
								{ visits: formatInt( fan.sessions ) }
							)}
						</Callout>
					)}
				</>
			}
		/>
	);
};

export default LoyaltyCard;
