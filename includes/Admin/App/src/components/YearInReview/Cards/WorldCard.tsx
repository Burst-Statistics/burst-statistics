import { __, _n } from '@wordpress/i18n';
import CardLayout from './CardLayout';
import Eyebrow from '../Visuals/Eyebrow';
import BigNumber from '../Visuals/BigNumber';
import Line from '../Visuals/Line';
import RankedList from '../Visuals/RankedList';
import { formatInt, formatShare } from '../yirFormat';
import { fill } from '../yirText';
import { getCountryName } from '@/utils/formatting';
import type { YirStory } from '../types';

/**
 * A country code as a flag emoji, from its two regional indicator letters.
 *
 * @param code Two-letter country code.
 */
const flag = ( code: string ): string =>
	/^[A-Z]{2}$/.test( code ) ? String.fromCodePoint( ...[ ...code ].map( ( char ) => 0x1f1e6 + char.charCodeAt( 0 ) - 65 ) ) : '';

/**
 * Where visits came from: countries, and the top city.
 */
const WorldCard = ({ story }: { story: YirStory }) => {
	const world = story.sections.world;
	if ( ! world ) {
		return null;
	}
	return (
		<CardLayout
			copy={
				<>
					<Eyebrow step={0} text={__( 'Around the world', 'burst-statistics' )} />
					<BigNumber step={1} value={formatInt( world.countries )} unit={_n( 'country', 'countries', world.countries, 'burst-statistics' )} />
					{world.top_city && (
						<Line step={3}>
							{fill( __( 'Your top city: <city/> <flag/>', 'burst-statistics' ), { city: world.top_city.city, flag: flag( world.top_city.country_code ) }, [ 'flag' ])}
						</Line>
					)}
				</>
			}
			visual={
				<RankedList
					step={4}
					rows={world.top_countries.map( ( country ) => ({
						key: country.code,
						label: `${flag( country.code )} ${getCountryName( country.code )}`,
						value: formatShare( country.share ),
						weight: country.share
					}) )}
				/>
			}
		/>
	);
};

export default WorldCard;
