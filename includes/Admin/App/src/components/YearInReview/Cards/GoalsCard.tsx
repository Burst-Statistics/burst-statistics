import { __ } from '@wordpress/i18n';
import CardLayout from './CardLayout';
import Eyebrow from '../Visuals/Eyebrow';
import BigNumber from '../Visuals/BigNumber';
import Line from '../Visuals/Line';
import Rise from '../Visuals/Rise';
import { formatStoryDuration, formatInt } from '../yirFormat';
import { fill } from '../yirText';
import type { YirStory } from '../types';

const YEAR_MS = 365 * 86400000;

/**
 * The goal reached most often, with the runners-up.
 */
const GoalsCard = ({ story }: { story: YirStory }) => {
	const goals = story.sections.goals ?? [];
	const top = goals[0];
	if ( ! top ) {
		return null;
	}
	return (
		<CardLayout
			centered
			copy={
				<>
					<Eyebrow step={0} text={__( 'Your top goal', 'burst-statistics' )} />
					<BigNumber step={1} value={formatInt( top.completions )} unit={top.title} />
					<Line step={3}>
						{fill( __( 'Reached once every <interval/>, all year.', 'burst-statistics' ), { interval: formatStoryDuration( YEAR_MS / Math.max( 1, top.completions ) ) })}
					</Line>
					{1 < goals.length && (
						<Rise step={4} className="mt-6 flex flex-wrap justify-center gap-2.5">
							{goals.slice( 1 ).map( ( goal ) => (
								<span key={goal.title} className="rounded-full border border-(--yir-line) px-3.5 py-1.5 text-sm font-semibold text-(--yir-fg)">
									{goal.title} · {formatInt( goal.completions )}
								</span>
							) )}
						</Rise>
					)}
				</>
			}
		/>
	);
};

export default GoalsCard;
