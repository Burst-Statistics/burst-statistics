import { __, sprintf } from '@wordpress/i18n';
import CardLayout from './CardLayout';
import Callout from '../Visuals/Callout';
import Eyebrow from '../Visuals/Eyebrow';
import Headline from '../Visuals/Headline';
import Line from '../Visuals/Line';
import RankedList from '../Visuals/RankedList';
import { formatMultiple, formatShare } from '../yirFormat';
import { categoryLabel, fill, sourceLabel } from '../yirText';
import type { YirStory } from '../types';

/**
 * How visitors found the site, and the source that grew most.
 */
const SourcesCard = ({ story }: { story: YirStory }) => {
	const sources = story.sections.sources;
	if ( ! sources || ! sources.categories.length ) {
		return null;
	}
	const top = sources.categories[0];
	const rising = sources.rising;
	return (
		<CardLayout
			copy={
				<>
					<Eyebrow step={0} text={__( 'How they found you', 'burst-statistics' )} />
					<Headline size="md" step={1} lines={[ categoryLabel( top.key ) ]} />
					<Line step={2}>{fill( __( '<share/> of your visits started there.', 'burst-statistics' ), { share: formatShare( top.share ) })}</Line>
					{rising && (
						<Callout step={3} label={__( 'One to watch', 'burst-statistics' )}>
							{fill(

								// translators: %s is a multiple, e.g. 3.4×. Keep <source/> as it is.
								sprintf( __( '<source/>. Its visits grew %s from the first quarter of the year to the last.', 'burst-statistics' ), formatMultiple( rising.multiple ) ),
								{ source: sourceLabel( rising ) }
							)}
						</Callout>
					)}
				</>
			}
			visual={
				<RankedList
					step={4}
					rows={sources.categories.slice( 0, 6 ).map( ( category ) => ({
						key: category.key,
						label: categoryLabel( category.key ),
						value: formatShare( category.share ),
						weight: category.share
					}) )}
				/>
			}
		/>
	);
};

export default SourcesCard;
