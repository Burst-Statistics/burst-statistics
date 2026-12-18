import { __ } from '@wordpress/i18n';
import CardLayout from './CardLayout';
import Eyebrow from '../Visuals/Eyebrow';
import Headline from '../Visuals/Headline';
import Line from '../Visuals/Line';
import Rise from '../Visuals/Rise';
import { burst_get_website_url } from '@/utils/lib';

/**
 * In the free plugin: what the story would also show with Burst Pro.
 */
const UpgradeCard = () => {
	const items = [
		__( 'How visitors found you, and the source that grew most', 'burst-statistics' ),
		__( 'The countries and city your visits came from', 'burst-statistics' ),
		__( 'Your rush hour, and how many visitors came back', 'burst-statistics' ),
		__( 'Your goals, and this year against last year', 'burst-statistics' )
	];
	return (
		<CardLayout
			copy={
				<>
					<Eyebrow step={0} text={__( 'There is more to your year', 'burst-statistics' )} />
					<Headline size="sm" step={1} lines={[ __( 'Burst Pro tells the rest of the story.', 'burst-statistics' ) ]} />
					<Line step={2}>{__( 'Upgrade and next January’s story also shows:', 'burst-statistics' )}</Line>
				</>
			}
			visual={
				<>
					<ul className="m-0 grid list-none gap-3 p-0">
						{items.map( ( item, index ) => (
							<Rise key={item} step={3 + index} className="flex gap-3 text-[clamp(17px,1.6vw,22px)] font-semibold text-(--yir-fg)">
								<span className="text-(--yir-accent)" aria-hidden="true">★</span>
								{item}
							</Rise>
						) )}
					</ul>
					<Rise step={8} className="mt-8">
						<a
							href={burst_get_website_url( '/pricing/', { utm_source: 'year-in-review', utm_content: 'upgrade-card' })}
							target="_blank"
							rel="noopener noreferrer"
							className="inline-block rounded-full bg-(--yir-fg) px-6 py-3 font-bold text-(--yir-bg) no-underline hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--yir-accent)"
						>
							{__( 'See Burst Pro', 'burst-statistics' )}
						</a>
					</Rise>
				</>
			}
		/>
	);
};

export default UpgradeCard;
