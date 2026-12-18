import { __ } from '@wordpress/i18n';
import CardLayout from './CardLayout';
import Eyebrow from '../Visuals/Eyebrow';
import Headline from '../Visuals/Headline';
import Line from '../Visuals/Line';
import Rise from '../Visuals/Rise';
import { personaText, traitText } from '../personaText';
import type { YirStory } from '../types';

/**
 * A light-hearted personality for the site, from where and when people came.
 */
const PersonaCard = ({ story }: { story: YirStory }) => {
	const persona = story.sections.persona;
	if ( ! persona ) {
		return null;
	}
	const text = personaText( persona.type );
	const traits = persona.traits.map( traitText ).filter( Boolean );
	return (
		<CardLayout
			centered
			copy={
				<>
					<Eyebrow step={0} text={__( 'If your site were a person', 'burst-statistics' )} />
					<Headline size="md" step={1} lines={[ text.title ]} />
					<Line step={2}>{text.line}</Line>
					{0 < traits.length && (
						<Rise step={3} className="mt-6 flex flex-wrap justify-center gap-2.5">
							{traits.map( ( trait ) => (
								<span key={trait} className="rounded-full border border-(--yir-line) px-3.5 py-1.5 text-sm font-semibold text-(--yir-fg)">{trait}</span>
							) )}
						</Rise>
					)}
				</>
			}
		/>
	);
};

export default PersonaCard;
