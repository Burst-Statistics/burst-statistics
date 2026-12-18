import { __, sprintf } from '@wordpress/i18n';
import CardLayout from './CardLayout';
import Callout from '../Visuals/Callout';
import Eyebrow from '../Visuals/Eyebrow';
import Headline from '../Visuals/Headline';
import Line from '../Visuals/Line';
import RankedList from '../Visuals/RankedList';
import { formatStoryDuration, formatInt } from '../yirFormat';
import { fill } from '../yirText';
import type { YirStory } from '../types';

/**
 * The pages people came for, and the one they read longest.
 */
const PagesCard = ({ story }: { story: YirStory }) => {
	const pages = story.sections.pages;
	if ( ! pages || ! pages.top.length ) {
		return null;
	}

	// The home page is where most visits land, so the star is the first other page.
	const star = pages.top.find( ( page ) => '/' !== page.url ) ?? pages.top[0];
	const mostRead = pages.most_read;
	return (
		<CardLayout
			copy={
				<>
					<Eyebrow step={0} text={__( 'What people came for', 'burst-statistics' )} />
					<Headline size="sm" step={1} lines={[ star.title ]} />
					<Line step={2}>{fill( __( 'Opened <views/> times.', 'burst-statistics' ), { views: formatInt( star.views ) })}</Line>
					{mostRead && (
						<Callout step={3} label={__( 'Read the longest', 'burst-statistics' )}>
							{fill(

								// translators: %s is a duration, e.g. "3m 10s". Keep <page/> as it is.
								sprintf( __( '<page/>. Readers stayed %s on average.', 'burst-statistics' ), formatStoryDuration( mostRead.avg_ms ) ),
								{ page: mostRead.title }
							)}
						</Callout>
					)}
				</>
			}
			visual={
				<RankedList
					step={4}
					rows={pages.top.map( ( page ) => ({ key: page.url, label: page.title, value: formatInt( page.views ), weight: page.views }) )}
				/>
			}
		/>
	);
};

export default PagesCard;
